# Laravel Resource Generator

[![tests](https://github.com/jaylordibe/laravel-resource-generator/actions/workflows/tests.yml/badge.svg)](https://github.com/jaylordibe/laravel-resource-generator/actions/workflows/tests.yml)
[![Packagist](https://img.shields.io/packagist/v/jaylordibe/laravel-resource-generator)](https://packagist.org/packages/jaylordibe/laravel-resource-generator)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

One Artisan command that scaffolds a complete CRUD API resource across a layered
architecture: model, migration, factory, form request, data objects, API resource,
controller, service, repository, unit and feature tests, and routes.

> **This is not a general-purpose scaffolder.** The generated code extends base classes and
> conventions from [laravel-api-starter](https://github.com/jaylordibe/laravel-api-starter)
> and will not run in a stock Laravel app. See [Requirements](#requirements).

## Compatibility

| Package | Laravel | PHP  | Branch         | Status |
|---------|---------|------|----------------|--------|
| `^3.0`  | 13.x    | 8.3+ | `laravel-13.x` | Active |
| `^2.0`  | 12.x    | 8.3+ | `laravel-12.x` | Frozen |
| `^1.0`  | 11.x    | 8.3+ | `laravel-11.x` | Frozen |

Each major version targets one Laravel major. Fixes are not backported to frozen lines.

## Requirements

The host application must already provide:

| Kind | Required |
|------|----------|
| Base classes | `App\Models\BaseModel`, `App\Data\BaseData`, `App\Http\Requests\BaseRequest`, `App\Http\Resources\BaseResource` |
| Support types | `App\Http\Requests\GenericRequest` (`getRelations()`, `getAuthUserData()`, `getMetaData()`), `App\Utils\ResponseUtil` (`resource()`, `success()`), `App\Exceptions\BadRequestException` |
| Table constants | `app/Constants/DatabaseTableConstant.php` (class `App\Constants\DatabaseTableConstant`) with a `USERS` constant |
| Config | `custom.numeric_regex`, which constrains the `{id}` route parameters |
| Routes | `routes/api.php` with at least one `use` statement and a route group closure (`});`). The new route group goes before the last `});` in the file. |
| Tests | `Tests\TestCase::loginSystemAdminUser()`, returning a bearer token |

[laravel-api-starter](https://github.com/jaylordibe/laravel-api-starter) provides all of these.

## Installation

```bash
composer require --dev jaylordibe/laravel-resource-generator:"^3.0"
```

Use `^2.0` for Laravel 12 and `^1.0` for Laravel 11. The service provider is auto-discovered
and registers the command in the console only. There is no configuration to publish, and the
stubs are not publishable.

## Usage

```bash
php artisan app:generate-resource AppVersion
```

| Argument | Description |
|----------|-------------|
| `model`  | A letter followed by letters and digits, converted to StudlyCase (`appVersion` becomes `AppVersion`). Anything else, including separators, dots and namespaces, is rejected with exit code `1`. |

The command has no options. It exits `0` on success and `1` on failure.

### Generated files

For `AppVersion`:

| Layer | Path |
|-------|------|
| Model | `app/Models/AppVersion.php` |
| Migration | `database/migrations/{Y_m_d_His}_create_app_versions_table.php` |
| Factory | `database/factories/AppVersionFactory.php` |
| Form request | `app/Http/Requests/AppVersionRequest.php` |
| API resource | `app/Http/Resources/AppVersionResource.php` |
| Data | `app/Data/AppVersionData.php` |
| Filter data | `app/Data/AppVersionFilterData.php` |
| Controller | `app/Http/Controllers/AppVersionController.php` |
| Service | `app/Services/AppVersionService.php` |
| Repository | `app/Repositories/AppVersionRepository.php` |
| Unit test | `tests/Unit/AppVersionUnitTest.php` |
| Feature test | `tests/Feature/AppVersionFeatureTest.php` |

It also edits two existing files:

- `app/Constants/DatabaseTableConstant.php`: adds `const string APP_VERSIONS = 'app_versions';`
- `routes/api.php`: imports the controller and adds this group:

| Method | URI | Controller method |
|--------|-----|-------------------|
| `POST` | `/app-versions` | `create` |
| `GET` | `/app-versions` | `getPaginated` |
| `GET` | `/app-versions/all` | `getAll` |
| `GET` | `/app-versions/{appVersionId}` | `getById` |
| `PUT` | `/app-versions/{appVersionId}` | `update` |
| `DELETE` | `/app-versions/{appVersionId}` | `delete` |

The migration creates `id`, `created_at`, `updated_at` (set on update), a nullable
`deleted_at`, and nullable `created_by`, `updated_by` and `deleted_by` foreign keys to the
users table. Add your own columns before migrating.

### Re-running

Existing files are never overwritten: a file that already exists is skipped.

- **Model exists** (`app/Models/{Model}.php`): the model, migration, table constant and
  routes are not touched. Only missing files from the other layers are created.
- **Model missing**: the migration is skipped if any `*_create_{table}_table.php` already
  exists. The constant and the route group are added only if they are not already present.

If a run fails after the model was written (for example, `routes/api.php` is missing), add
the table constant and the routes by hand. A re-run will not add them, because the model
now exists.

## Development

```bash
composer install
composer test          # PHPUnit
```

Or in Docker (container `laravel-resource-generator`):

```bash
./start.sh             # docker compose up and composer update
docker exec -it laravel-resource-generator vendor/bin/phpunit
./stop.sh
```

CI runs `composer validate --strict` and PHPUnit on PHP 8.3, 8.4 and 8.5 for `main` and
every `laravel-*` branch.

## Contributing

Open pull requests against the branch for the Laravel version you are targeting. New work
goes to the newest line. Keep the `illuminate/*` constraints in `composer.json` aligned
with that branch.

## License

MIT. See [LICENSE](LICENSE).
