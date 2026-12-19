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
| `^3.0`  | 13.x    | 8.3+ | `main`         | Active |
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
| Permissions | `app/Enums/UserPermission.php` (enum `App\Enums\UserPermission`, with at least one backed `case`), synced to the database by `PermissionsSeeder` |
| Route ids | `App\Http\Requests\BaseRequest::routeId()`, which reads the `{id}` route parameter as an int; the routes constrain it with `whereNumber()` |
| Code style | Laravel Pint with `declare_strict_types`: every generated file declares `strict_types` and already passes `pint --test` |
| Routes | `routes/api.php` with at least one top-level `use` import and a `->group(function () { … })` whose middleware includes `'auth:api'`. The new routes go at the end of the last such group; without one the command stops rather than place them elsewhere. |
| Tests | `Tests\TestCase::actingAsSystemAdmin()`; `App\Models\User` with a factory; Laravel Passport |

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

It also edits three existing files:

- `app/Constants/DatabaseTableConstant.php`: adds `const string APP_VERSIONS = 'app_versions';`
- `app/Enums/UserPermission.php`: adds `CREATE_APP_VERSION`, `UPDATE_APP_VERSION` and `DELETE_APP_VERSION`
- `routes/api.php`: imports the controller and adds this group inside your `auth:api` group:

| Method | URI | Controller method |
|--------|-----|-------------------|
| `POST` | `/app-versions` | `create` |
| `GET` | `/app-versions` | `getPaginated` |
| `GET` | `/app-versions/{appVersionId}` | `getById` |
| `PUT` | `/app-versions/{appVersionId}` | `update` |
| `DELETE` | `/app-versions/{appVersionId}` | `delete` |

### Authorization

`create`, `update` and `delete` call `Gate::authorize()` with the new permission cases, and
the generated feature test asserts that a signed-in user without them gets `403` and changes nothing. Keep its `validPayload()` valid as you add rules: requests are validated before the check runs. Reads are
open to any signed-in user, as the routes sit in your authenticated group. Admin roles get
the new cases through `UserPermission::fromUserRole()`; grant them to other roles there.

Until the permissions reach the database every write answers `403`, admins included, so run
`php artisan db:seed --class=PermissionsSeeder` locally (your deploy already runs it).

The generator cannot know who owns a record. If a resource belongs to a user or an
organisation, scope its repository queries to the caller before you ship it.

The migration creates `id`, `created_at`, `updated_at` (set on update), a nullable
`deleted_at`, and nullable `created_by`, `updated_by` and `deleted_by` foreign keys to the
users table. Add your own columns before migrating.

### Re-running

The command checks every file it edits before writing anything. Safe to re-run. Existing files are never overwritten, a create-table migration is not added
when one for the table already exists, and the table constant, permission cases and route
group are added only when they are missing. A re-run after a failed one completes whatever it left out.

## Development

```bash
composer install
composer test          # PHPUnit
composer format        # Pint
composer lint          # pint --test + Larastan
```

Or in Docker (container `laravel-resource-generator`):

```bash
./start.sh             # docker compose up and composer update
docker exec -it laravel-resource-generator vendor/bin/phpunit
./stop.sh
```

CI runs `composer validate --strict`, `composer audit` and PHPUnit on PHP 8.3, 8.4 and 8.5,
against both the lowest and the newest dependencies `composer.json` allows, for `main` and
every `laravel-*` branch.

## Contributing

Open pull requests against `main`, which carries the current line. The `laravel-*`
branches are frozen. Keep the `illuminate/*` constraints in `composer.json` aligned
with that branch.

## License

MIT. See [LICENSE](LICENSE).
