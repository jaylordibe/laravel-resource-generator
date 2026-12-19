# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

A Composer library (`jaylordibe/laravel-resource-generator`) that adds one Artisan command to a host Laravel app. It is **not** a Laravel app itself — there is no `app/` or `routes/` here. Everything under `src/Stubs/` is a template for code that will live in a *consumer* project.

## Commands

Development runs inside Docker (image `jaylordibe/nginx-php`, container `laravel-resource-generator`):

```bash
./start.sh                      # docker compose down + up + composer update
./stop.sh                       # docker compose down
docker exec -it laravel-resource-generator bash -c "composer validate"
docker exec -it laravel-resource-generator bash -c "composer dump-autoload"
```

Tests: `composer test` (PHPUnit). `tests/Unit` covers `src/Support`; `tests/Feature` runs the command through Orchestra Testbench against a throwaway app tree in the system temp directory. CI (`.github/workflows/tests.yml`) runs `composer validate --strict` and PHPUnit on PHP 8.3, 8.4 and 8.5. A defect fix comes with a test that fails without it.

## Branching

Branches track Laravel major versions: `laravel-13.x` (current, `^3.0`), `laravel-12.x` (`^2.0`) and `laravel-11.x` (`^1.0`), both frozen. `main` is the default branch and carries the current line. Changes to stubs/command usually need porting across the version branches; keep `composer.json` `illuminate/*` constraints aligned with the branch name.

## Architecture

- `src/Providers/LaravelResourceGeneratorServiceProvider.php` — auto-discovered via `extra.laravel.providers`; registers the command only when `runningInConsole()`.
- `src/Commands/LaravelResourceGeneratorCommand.php` — the generator.
- `src/Support/ModelName.php` — validates and StudlyCases the argument, and derives every name (tokens, table, constant, route prefix).
- `src/Support/PhpSourceEditor.php` — the string edits on host files.
- `src/Stubs/*.stub` — 12 templates.

### Generation flow (`handle()`)

The command creates the model, the migration (plus the constant in `app/Constants/DatabaseTableConstant.php`) and the routes in `routes/api.php`, then each layer in `RESOURCE_LAYERS`. Every step skips what already exists, so a re-run completes whatever an earlier run left out:

| Stub | Destination |
|---|---|
| `Model` / `Migration` | `app/Models/`, `database/migrations/` (skipped when any `*_create_{table}_table.php` exists) |
| `Factory` | `database/factories/{Model}Factory.php` |
| `Request` | `app/Http/Requests/{Model}Request.php` |
| `Resource` | `app/Http/Resources/{Model}Resource.php` |
| `Data`, `FilterData` | `app/Data/{Model}Data.php`, `{Model}FilterData.php` |
| `UnitTest`, `FeatureTest` | `tests/Unit/`, `tests/Feature/` |
| `Controller` / `Service` / `Repository` | `app/Http/Controllers/`, `app/Services/`, `app/Repositories/` |

Every writer is idempotent: an existing file is skipped, the constant is matched by name and the route group by its prefix. Nothing is ever overwritten.

### Token substitution (`ModelName::tokens()`)

Stubs use `{{modelName}}`-style placeholders, resolved from the keyed map in `ModelName::tokens()`; add a new placeholder there. Available tokens: `modelName`, `modelNamePlural`, `modelNameCamelCase(Plural)`, `modelNameKebabCase(Plural)`, `modelNameUpperKebabCasePlural`, `modelNameSnakeCase(Plural)`, `modelNameUpperSnakeCasePlural`, `modelNameSpaceCase(Plural)`, `modelNameUpperWordSpaceCase`, `modelNameUpperFirstSpaceCase`, `modelNameId`.

### Host-file mutation (fragile by design)

`PhpSourceEditor` edits files in the consumer project by string position rather than parsing:

- `addRoutes()` — inserts `use App\Http\Controllers\{Model}Controller;` after the *last* `use ` line (skipped silently when the file has none), then the route group before the **last** `});` in `routes/api.php`. It fails when the file is missing or has no `});`.
- `addDatabaseTableConstant()` — inserts `const string X = '...';` before the last `}` in `app/Constants/DatabaseTableConstant.php`; it fails when the file is missing.

`tests/Unit/PhpSourceEditorTest.php` pins these positions; extend it when you change them.

### Conventions the stubs impose on the consumer app

The generated code will not compile unless the host project already provides these. Treat them as the package's implicit contract:

- Base classes: `App\Models\BaseModel`, `App\Data\BaseData`, `App\Http\Requests\BaseRequest`, `App\Http\Resources\BaseResource`.
- Support types: `App\Http\Requests\GenericRequest` (with `getRelations()`, `getAuthUserData()`, `getMetaData()`), `App\Utils\ResponseUtil` (`resource()`, `success()`), `App\Exceptions\BadRequestException`, `App\Constants\DatabaseTableConstant` (including a `USERS` constant).
- Config key `custom.numeric_regex`, used as the route `where()` constraint on `{modelId}` params.
- Layering: Controller → Service (throws `BadRequestException` on empty results) → Repository (all Eloquent access, filters applied via `applyFilters()` reading `$filterData->meta->{relations,columns,sortField,sortDirection,perPage}`).
- Migrations use a fixed audit shape: `id`, `created_at`/`updated_at`/`deleted_at`, and `created_by`/`updated_by`/`deleted_by` FKs to `DatabaseTableConstant::USERS`.
- Feature tests assume `Tests\TestCase::loginSystemAdminUser()` returning a bearer token, and REST routes at `/api/{kebab-plural}`.

### Adding a new generated artifact

1. Add `src/Stubs/{Name}.stub` using existing tokens.
2. Add it to `RESOURCE_LAYERS` with its destination path; `createFileFromStub()` does the rest.
3. Extend `tests/Feature/GenerateResourceCommandTest.php`.

## Style

`.editorconfig` is authoritative: 4-space indent, LF, final newline. PHP files follow the JetBrains rules encoded there — one blank line after the class header and before the closing brace, one blank line before `return`, blank lines around `@param` blocks in docblocks. Every method carries a full docblock with `@param`/`@return`; match that.
