# Laravel Resource Generator

[![tests](https://github.com/jaylordibe/laravel-resource-generator/actions/workflows/tests.yml/badge.svg)](https://github.com/jaylordibe/laravel-resource-generator/actions/workflows/tests.yml)
[![Packagist](https://img.shields.io/packagist/v/jaylordibe/laravel-resource-generator)](https://packagist.org/packages/jaylordibe/laravel-resource-generator)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

One Artisan command that scaffolds an authenticated, tested API CRUD resource in a stock
Laravel app, in a controller → service → repository shape: model, migration, factory,
policy, form requests, API resource, controller, service, repository, feature test and routes.

The generated code depends only on the framework, follows Laravel's own error contract, and
passes Pint and Larastan at level max as written. Removing the package leaves it working.

## Compatibility

| Package | Laravel | PHP  | Host app | Branch | Status |
|---------|---------|------|----------|--------|--------|
| `^4.0`  | 13.x    | 8.3+ | Any Laravel 13 app with `install:api` | `main` | Active |
| `^3.0`  | 13.x    | 8.3+ | [laravel-api-starter](https://github.com/jaylordibe/laravel-api-starter) projects created before its Laravel 13 rebuild ([#43](https://github.com/jaylordibe/laravel-api-starter/pull/43)) only | `3.x` | Frozen |
| `^2.0`  | 12.x    | 8.3+ | laravel-api-starter (Laravel 12) | `laravel-12.x` | Frozen |
| `^1.0`  | 11.x    | 8.3+ | laravel-api-starter (Laravel 11) | `laravel-11.x` | Frozen |

Frozen lines take no backports. 3.x generates code against base classes and helpers that
laravel-api-starter no longer has, so it fits no project created from the starter since #43.
Current starter projects use the starter's own `php artisan app:generate-resource`.

## Requirements

- Laravel 13 with API routes and a token guard. For Sanctum, run `php artisan install:api`.
  For Passport, run `php artisan install:api --passport` and add the guard Passport's
  installation asks for to `config/auth.php`:
  `'api' => ['driver' => 'passport', 'provider' => 'users']`. Without both, the command
  generates nothing.
- `App\Models\User` with a factory, as every new Laravel app has.

[spatie/laravel-permission](https://spatie.be/docs/laravel-permission) is optional; see
[Authorization](#authorization).

## Installation

```bash
composer require --dev jaylordibe/laravel-resource-generator:"^4.0"
```

The service provider is auto-discovered and registers the command in the console only. There
is no configuration and nothing to publish.

## Usage

```bash
php artisan make:api-crud AppVersion
php artisan migrate
php artisan test --filter=AppVersionFeatureTest
```

`model` is a letter followed by letters and digits, converted to StudlyCase (`appVersion`
becomes `AppVersion`). Anything else is rejected. The command has no options and exits `0` on
success and `1` on failure.

### Generated files

For `AppVersion`:

| Layer | Path |
|-------|------|
| Model | `app/Models/AppVersion.php` |
| Migration | `database/migrations/{Y_m_d_His}_create_app_versions_table.php` |
| Factory | `database/factories/AppVersionFactory.php` |
| Policy | `app/Policies/AppVersionPolicy.php` |
| Requests | `app/Http/Requests/CreateAppVersionRequest.php`, `UpdateAppVersionRequest.php`, `AppVersionFilterRequest.php` |
| API resource | `app/Http/Resources/AppVersionResource.php` |
| Controller | `app/Http/Controllers/AppVersionController.php` |
| Service | `app/Services/AppVersionService.php` |
| Repository | `app/Repositories/AppVersionRepository.php` |
| Feature test | `tests/Feature/AppVersionFeatureTest.php` |

The table is the one Eloquent derives from the model name, so the model sets no `$table`.

It appends one group to `routes/api.php`, with its own authentication (`auth:sanctum`, or
your Passport guard), and imports the controller:

| Method | URI | Action | Success |
|--------|-----|--------|---------|
| `POST` | `/api/app-versions` | `create` | `201` |
| `GET` | `/api/app-versions` | `getPaginated` | `200`, paginated |
| `GET` | `/api/app-versions/{appVersionId}` | `getById` | `200` |
| `PUT` | `/api/app-versions/{appVersionId}` | `update` | `200` |
| `DELETE` | `/api/app-versions/{appVersionId}` | `delete` | `204` |

Ids are constrained with `whereNumber()`.

### The API contract

Responses are Laravel's own, in snake_case. Clients send `Accept: application/json`, as
Laravel's API authentication expects: without it, an unauthenticated request is redirected to a
`login` route a stock API app does not have, and fails with a `500` instead of a `401`.

- A record is `{"data": {...}}`. A list is `{"data": [...], "links": {...}, "meta": {...}}`.
- `422` `{"message", "errors"}` for invalid input, `404` for a missing record, `401` without
  a token, `403` without the ability.
- Lists accept `sort` (`id`, `created_at` or `updated_at`; extend `SORTABLE_FIELDS`),
  `direction` (`asc` or `desc`), `per_page` (1 to 100, default 15) and `page`. The default
  order is newest id first, ties are broken by id, and `links` keep the query string. On a
  large table, index a column, with `id`, before clients sort by it.
- `DELETE` soft-deletes: the record then answers `404` and stays restorable. `forceDelete()`
  removes it for good. A unique index and `Rule::unique()` both count deleted rows. If a value
  must be reusable after a delete, add `->withoutTrashed()` to the rule and make the index
  cover only live rows: a partial index `WHERE deleted_at IS NULL` on PostgreSQL and SQLite,
  or on MySQL and MariaDB a unique index over a generated column that holds the value only
  while `deleted_at` is null. A composite with `deleted_at` never collides, since nulls differ.

Laravel's `404` message names the model class and id. To return a generic message, add this
to `withExceptions()` in `bootstrap/app.php`:

```php
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

$exceptions->render(function (NotFoundHttpException $e, Request $request) {
    if ($request->is('api/*') && $e->getPrevious() instanceof ModelNotFoundException) {
        return response()->json(['message' => 'Record not found.'], 404);
    }
});
```

### Adding fields

Add each field to the migration, the model's `#[Fillable]`, the create and update rules, the
resource's `toArray()`, the factory and the test's `validPayload()`. Only validated
attributes reach the model, and only listed fields reach the response, so a column is never
written or exposed by accident. The generated tests fail until the places agree.

### Authorization

Every route requires a signed-in user. Reading is open to any of them; `create`, `update` and
`delete` answer `403`, before validation and before anything is written, until the user holds
the matching ability, which the command prints:

```text
app_versions.create, app_versions.update, app_versions.delete
```

- **With spatie/laravel-permission**, create permissions with those names and grant them; its
  `Gate::before` lets the policy's `$user->can()` see them. Avoid permissions named plainly
  `create`, `update` or `delete`: they would grant those actions on every generated resource.
- **Without it**, define them with `Gate::define()` in a service provider, or change the
  policy's methods.

The generator cannot know who owns a record. If a resource belongs to a user or a team,
scope `AppVersionRepository::query()`: every read, update and delete starts from it, so a
record out of reach answers `404`. Set the owner on create from `$request->user()`, never from
a validated field, since `create()` does not start from that query.

Rate limiting is the host's choice: `->throttleApi()` in `bootstrap/app.php` limits every API route.

### New resources only

The command creates a resource the app does not have yet, and never touches one it does: telling
an earlier run apart from the app's own code would be a guess, and a wrong guess would hand that
code to the generated routes and policy. Before writing anything, it checks everything below and
generates nothing if any of it exists:

- a file it would write, so a second run changes nothing;
- a class of the model's or policy's name anywhere in `app/`, since Laravel would give the
  generated `App\Policies\{Model}Policy` to any model of that name;
- a migration or a database table for the table. Without a reachable database, only
  `database/migrations` is checked, and the command says so;
- a route the app registers on the resource's path, under any prefix: a later route with the
  same URI replaces the earlier one, middleware and all. Clear cached routes first
  (`php artisan route:clear`), since the command cannot see past them;
- a name that would give a generated file or `routes/api.php` two classes or variables of one
  name (`User`, `Request`, `Attributes`, ...).

To regenerate a resource, delete its files, its migration and its route group first.

## Upgrading from 3.x

4.0 targets stock Laravel, not laravel-api-starter. The command is now `make:api-crud`, it
generates a policy and three form requests instead of a request and data objects, writes no
unit test, and edits only `routes/api.php`. Projects that need 3.x's output stay on `^3.0`.

## Development

```bash
composer install
composer test          # PHPUnit
composer format        # Pint
composer lint          # pint --test + Larastan
```

CI runs `composer validate --strict`, `composer audit`, Pint, Larastan and PHPUnit on PHP 8.3,
8.4 and 8.5 against the lowest and newest dependencies, then generates a resource in a fresh
`laravel/laravel` app (Sanctum, Passport, spatie/laravel-permission, and the lowest Laravel 13)
and requires Pint, Larastan at level max, the generated tests and an independent contract test
to pass there. Run that locally with `.github/scripts/stock-app-smoke.sh sanctum stable`.

## Contributing

Open pull requests against `main`, which carries 4.x. `3.x` and the `laravel-*` branches
are frozen.

## License

MIT. See [LICENSE](LICENSE).
