#!/usr/bin/env bash
# Proves make:api-crud on a stock Laravel 13 app: creates one, installs this checkout into it,
# generates a Widget resource and requires the generated code to pass Pint, Larastan at
# level max, the generated tests and the package's independent contract test.
#
# Usage: stock-app-smoke.sh <sanctum|passport|spatie> <stable|lowest> [work-dir]
set -euo pipefail

variant="${1:?variant: sanctum, passport or spatie}"
framework="${2:?framework: stable or lowest}"
package_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
app_dir="${3:-$(mktemp -d)}/app"

composer create-project laravel/laravel:^13.0 "$app_dir" --prefer-dist --no-interaction --no-progress
cd "$app_dir"

if [[ "$variant" == "passport" ]]; then
    php artisan install:api --passport --without-migration-prompt --no-interaction
    # The guard Passport documents; install:api asks the developer to add it.
    php -r '$file = "config/auth.php"; file_put_contents($file, preg_replace("/(\x27guards\x27 => \[\n)/", "\$1        \x27api\x27 => [\x27driver\x27 => \x27passport\x27, \x27provider\x27 => \x27users\x27],\n", file_get_contents($file), 1));'
    guard=api
else
    php artisan install:api --without-migration-prompt --no-interaction
    guard=sanctum
fi

permissions=gate
if [[ "$variant" == "spatie" ]]; then
    composer require spatie/laravel-permission --no-interaction --no-progress
    php artisan vendor:publish --provider='Spatie\Permission\PermissionServiceProvider' --no-interaction
    php -r '$file = "app/Models/User.php"; $s = file_get_contents($file); $s = str_replace("use Illuminate\\Notifications\\Notifiable;\n", "use Illuminate\\Notifications\\Notifiable;\nuse Spatie\\Permission\\Traits\\HasRoles;\n", $s); file_put_contents($file, str_replace("use HasFactory, Notifiable;", "use HasFactory, HasRoles, Notifiable;", $s));'
    grep -q 'HasRoles, Notifiable' app/Models/User.php
    permissions=spatie
fi

composer config repositories.generator path "$package_dir"
composer require --dev 'jaylordibe/laravel-resource-generator:*@dev' larastan/larastan --no-interaction --no-progress

# Last, after every require: a later one would resolve the framework back up to its newest release.
if [[ "$framework" == "lowest" ]]; then
    composer update laravel/framework --prefer-lowest --with-all-dependencies --no-interaction --no-progress
fi
composer show laravel/framework | grep -E '^versions'

php artisan make:api-crud Widget

generated=(app/Models/Widget.php database/factories/WidgetFactory.php app/Policies/WidgetPolicy.php
    app/Http/Requests/CreateWidgetRequest.php app/Http/Requests/UpdateWidgetRequest.php app/Http/Requests/WidgetFilterRequest.php
    app/Http/Resources/WidgetResource.php app/Http/Controllers/WidgetController.php app/Services/WidgetService.php
    app/Repositories/WidgetRepository.php tests/Feature/WidgetFeatureTest.php database/migrations/*_create_widgets_table.php)

{
    echo 'includes:'
    echo '    - vendor/larastan/larastan/extension.neon'
    echo 'parameters:'
    echo '    level: max'
    echo '    paths:'
    for path in "${generated[@]}" routes/api.php; do echo "        - $path"; done
} > phpstan-smoke.neon

# Exactly as generated: the state the command's own "next steps" run in.
vendor/bin/pint --test "${generated[@]}" routes/api.php
vendor/bin/phpstan analyse --configuration=phpstan-smoke.neon --no-progress --memory-limit=1G
php artisan test --filter=WidgetFeatureTest

# A developer's first step: one field, added where the README says.
php "$package_dir/.github/smoke/add-name-field.php"
vendor/bin/pint --test "${generated[@]}" routes/api.php
vendor/bin/phpstan analyse --configuration=phpstan-smoke.neon --no-progress --memory-limit=1G

cp "$package_dir/.github/smoke/WidgetContractTest.php" tests/Feature/
SMOKE_GUARD="$guard" SMOKE_PERMISSIONS="$permissions" php artisan test --filter='WidgetFeatureTest|WidgetContractTest'
