<?php

declare(strict_types=1);

namespace JayLordIbe\LaravelResourceGenerator\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use JayLordIbe\LaravelResourceGenerator\Support\HostCapabilities;
use JayLordIbe\LaravelResourceGenerator\Support\ModelName;
use JayLordIbe\LaravelResourceGenerator\Support\PhpSourceEditor;
use Throwable;

class MakeApiCrudCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'make:api-crud {model : The StudlyCase model name, e.g. AppVersion}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create an authenticated API CRUD resource: model, migration, factory, policy, requests, resource, controller, service, repository, feature test and routes';

    /**
     * Files generated on every run, as stub name => path relative to the app root.
     *
     * "{{modelName}}" is substituted before the path is resolved.
     *
     * @var array<string, string>
     */
    private const array RESOURCE_FILES = [
        'Policy' => 'app/Policies/{{modelName}}Policy.php',
        'Model' => 'app/Models/{{modelName}}.php',
        'Factory' => 'database/factories/{{modelName}}Factory.php',
        'CreateRequest' => 'app/Http/Requests/Create{{modelName}}Request.php',
        'UpdateRequest' => 'app/Http/Requests/Update{{modelName}}Request.php',
        'FilterRequest' => 'app/Http/Requests/{{modelName}}FilterRequest.php',
        'Resource' => 'app/Http/Resources/{{modelName}}Resource.php',
        'Controller' => 'app/Http/Controllers/{{modelName}}Controller.php',
        'Service' => 'app/Services/{{modelName}}Service.php',
        'Repository' => 'app/Repositories/{{modelName}}Repository.php',
        'FeatureTest' => 'tests/Feature/{{modelName}}FeatureTest.php',
    ];

    /**
     * The writes the generated policy denies until the ability is granted.
     *
     * @var list<string>
     */
    private const array GATED_WRITES = ['create', 'update', 'delete'];

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $modelName = ModelName::resolve((string) $this->argument('model'));

        if ($modelName === null) {
            $this->error('Model name must be letters and digits, start with a letter and not be a PHP reserved word, e.g. "AppVersion".');

            return self::FAILURE;
        }

        $host = HostCapabilities::detect((array) config('auth.guards', []), File::exists(base_path('routes/api.php')));

        // Checked before anything is written: the routes are never registered without
        // authentication, so a host that cannot provide it gets nothing at all.
        if (! $host->hasApiRoutes) {
            $this->error('The generated routes need routes/api.php. Run `php artisan install:api` (Sanctum) or `php artisan install:api --passport` first. Nothing was generated.');

            return self::FAILURE;
        }

        if ($host->authGuard === null) {
            $this->error("The generated routes need a token guard, and config('auth.guards') has none with the sanctum or passport driver. Run `php artisan install:api` for Sanctum; with Passport, add an api guard using the passport driver to config/auth.php. Nothing was generated.");

            return self::FAILURE;
        }

        $tokens = ModelName::tokens($modelName) + ['{{authGuard}}' => $host->authGuard];
        $conflict = $this->findConflict($modelName, $tokens);

        if ($conflict !== null) {
            $this->error("{$conflict} Nothing was generated.");

            return self::FAILURE;
        }

        $this->components->info("Generating the {$modelName} API resource, authenticated with auth:{$host->authGuard}.");

        // findConflict() proved none of these exists, so every write creates something new.
        foreach (self::RESOURCE_FILES as $stubName => $relativePath) {
            if (! $this->createFileFromStub($stubName, str_replace('{{modelName}}', $modelName, $relativePath), $tokens)) {
                return self::FAILURE;
            }
        }

        if (! ($this->createMigrationFile($modelName, $tokens) && $this->addRoutes($modelName, $host->authGuard))) {
            return self::FAILURE;
        }

        $abilities = array_map(static fn (string $action): string => ModelName::ability($modelName, $action), self::GATED_WRITES);
        $this->components->warn('Creating, updating and deleting answer 403 until the user is granted '.implode(', ', $abilities).': as permissions (spatie/laravel-permission) or as Gate::define() abilities, or change App\\Policies\\'.$modelName.'Policy.');
        $this->components->warn("Any signed-in user can read every record until you scope App\\Repositories\\{$modelName}Repository::query().");
        $this->components->info('Done. Run `php artisan migrate`, then `php artisan test --filter='.$modelName.'FeatureTest`.');

        return self::SUCCESS;
    }

    /**
     * Find anything in the host the resource would clash with, before anything is written.
     *
     * All or nothing: the command only ever creates a resource the app does not have. Telling an
     * earlier run apart from the app's own code would be a guess, and a wrong guess hands the app's
     * controller, model or table to the generated routes and policy. So whatever already exists
     * (a file it writes, a class of the model's or policy's name, a table, a route on the
     * resource's path) is a refusal, and a re-run is one too.
     *
     * @param  array<string, string>  $tokens
     */
    private function findConflict(string $modelName, array $tokens): ?string
    {
        foreach (self::RESOURCE_FILES as $stubName => $relativePath) {
            $relativePath = str_replace('{{modelName}}', $modelName, $relativePath);

            if (File::exists(base_path($relativePath))) {
                return "{$relativePath} already exists; this command only creates a resource the app does not have yet.";
            }

            $stub = $this->readFile(__DIR__."/../Stubs/{$stubName}.stub");

            if ($stub === null) {
                return "The {$stubName} stub is missing.";
            }

            $classClash = PhpSourceEditor::shortNameClash(strtr($stub, $tokens));
            $clash = $classClash === null ? $this->variableClash($stub, $tokens) : "classes named {$classClash}";

            if ($clash !== null) {
                return "\"{$modelName}\" would make {$relativePath} use two {$clash}; choose another model name.";
            }
        }

        // The policy is found by its short name, so any class of the model's name would get it.
        foreach (File::isDirectory(app_path()) ? File::allFiles(app_path()) : [] as $file) {
            if (in_array(strtolower($file->getFilename()), [strtolower("{$modelName}.php"), strtolower("{$modelName}Policy.php")], true)) {
                return "The app already has a class named {$file->getFilenameWithoutExtension()} in app/{$file->getRelativePathname()}; the generated policy would apply to it. Choose another model name.";
            }
        }

        if (app()->routesAreCached()) {
            return 'The routes are cached, so the routes the app registers now cannot be checked. Run `php artisan route:clear` first.';
        }

        // A later route with the same method and URI replaces the earlier one, middleware and all.
        $hostRoute = $this->hostRouteOn(ModelName::routePrefix($modelName));

        if ($hostRoute !== null) {
            return "The app already has a route on /{$hostRoute}.";
        }

        $routesSource = $this->readFile(base_path('routes/api.php'));

        if ($routesSource === null) {
            return 'routes/api.php could not be read.';
        }
        $clash = PhpSourceEditor::shortNameClash($this->withControllerImport($routesSource, "{$modelName}Controller"));

        if ($clash !== null) {
            return "routes/api.php already imports another class named {$clash}; choose another model name.";
        }

        $tableName = ModelName::tableName($modelName);
        $migration = $this->migrationCreating($tableName);

        if ($migration !== null) {
            return "The {$tableName} table is already created by {$migration}.";
        }

        return $this->databaseHasTable($tableName) ? "The database already has a {$tableName} table." : null;
    }

    /**
     * The variables a stub's model-named variable would collide with, such as `$attributes` for "Attributes".
     *
     * Compared within each function, where PHP's variables live, and derived from the stub itself, so
     * a variable added to a stub is covered without a list to keep.
     *
     * @param  array<string, string>  $tokens
     */
    private function variableClash(string $stub, array $tokens): ?string
    {
        // Doc comments name variables too, so they are dropped before the code is split by function.
        $code = (string) preg_replace('#/\*.*?\*/|//[^\n]*#s', '', $stub);

        foreach (preg_split('/\bfunction\b/', $code) ?: [] as $function) {
            preg_match_all('/\$(\w+)/', $function, $literal);
            preg_match_all('/\$((?:\w|\{\{\w+\}\})*\{\{\w+\}\}(?:\w|\{\{\w+\}\})*)/', $function, $tokenised);
            $literalNames = array_map(strtolower(...), $literal[1]);

            foreach ($tokenised[1] as $variable) {
                $name = strtr($variable, $tokens);

                if (in_array(strtolower($name), $literalNames, true)) {
                    return "variables named \${$name}";
                }
            }
        }

        return null;
    }

    /**
     * Whether the app's database has the table. A database that cannot be reached answers no, with a
     * warning, and the migration scan stands alone: scaffolding must not need a running database.
     */
    private function databaseHasTable(string $tableName): bool
    {
        try {
            return Schema::hasTable($tableName);
        } catch (Throwable) {
            $this->components->warn("The database could not be reached, so only database/migrations was checked for the {$tableName} table.");

            return false;
        }
    }

    /**
     * The URI of a registered route the resource's routes could collide with, if any: the resource's
     * path, alone or with one parameter, at the end of a URI under any prefix.
     */
    private function hostRouteOn(string $routePrefix): ?string
    {
        $pattern = '#(^|/)'.preg_quote($routePrefix, '#').'(/\{[^/]+\})?$#';

        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            if (preg_match($pattern, $route->uri()) === 1) {
                return $route->uri();
            }
        }

        return null;
    }

    /**
     * The file that creates a table, if any does: a migration in any path the app registers, its
     * subfolders included, or a schema dump that `schema:dump --prune` left in place of migrations.
     */
    private function migrationCreating(string $tableName): ?string
    {
        // Schema::create(), Schema::connection(...)->create() and $this->schema->create() alike, with the
        // name as a literal or as a config key, as spatie/laravel-permission's $tableNames['roles'].
        $table = preg_quote($tableName, '/');
        $migrationPattern = '/(?:::|->)create\(\s*(?:[\'"]'.$table.'[\'"]|\$\w+\[\s*[\'"]'.$table.'[\'"]\s*\])/';
        $dumpPattern = '/create\s+table\s+(?:if\s+not\s+exists\s+)?(?:[`"]?\w+[`"]?\.)?[`"]?'.$table.'[`"]?\s*\(/i';
        $migrationPaths = array_unique([database_path('migrations'), ...(app()->bound('migrator') ? app('migrator')->paths() : [])]);

        $candidates = [];

        foreach ($migrationPaths as $path) {
            foreach (File::isDirectory($path) ? File::allFiles($path) : [] as $file) {
                if ($file->getExtension() === 'php') {
                    $candidates[$file->getPathname()] = $migrationPattern;
                }
            }
        }

        foreach (File::glob(database_path('schema/*')) ?: [] as $dump) {
            $candidates[$dump] = $dumpPattern;
        }

        foreach ($candidates as $path => $pattern) {
            if (preg_match($pattern, File::get($path)) === 1) {
                return str_replace(base_path().DIRECTORY_SEPARATOR, '', $path);
            }
        }

        return null;
    }

    /**
     * Create the migration file.
     *
     * @param  array<string, string>  $tokens
     */
    private function createMigrationFile(string $modelName, array $tokens): bool
    {
        $tableName = ModelName::tableName($modelName);

        return $this->createFileFromStub('Migration', 'database/migrations/'.date('Y_m_d_His')."_create_{$tableName}_table.php", $tokens);
    }

    /**
     * The routes source with the controller imported, unless it already is.
     */
    private function withControllerImport(string $source, string $controller): string
    {
        $useStatement = "use App\\Http\\Controllers\\{$controller};\n";

        // Matched per line, so an existing import is found in a CRLF file too.
        if (preg_match('/^'.preg_quote(rtrim($useStatement), '/').'[ \t]*\R/m', $source) === 1) {
            return $source;
        }

        return PhpSourceEditor::insertUseStatementInOrder($source, $useStatement);
    }

    /**
     * Append the resource's own authenticated route group to routes/api.php.
     */
    private function addRoutes(string $modelName, string $authGuard): bool
    {
        $path = base_path('routes/api.php');
        $source = $this->readFile($path);

        if ($source === null) {
            return false;
        }

        $routePrefix = ModelName::routePrefix($modelName);
        $controller = "{$modelName}Controller";
        $source = $this->withControllerImport($source, $controller);

        // The group carries its own authentication, so where it lands in the file can
        // never place it inside someone else's group or outside authentication.
        $id = ModelName::tokens($modelName)['{{modelNameId}}'];
        $routes = <<<ROUTES
            Route::middleware('auth:{$authGuard}')->prefix('{$routePrefix}')->group(function () {
                Route::post('/', [{$controller}::class, 'create']);
                Route::get('/', [{$controller}::class, 'getPaginated']);
                Route::get('/{{$id}}', [{$controller}::class, 'getById'])->whereNumber('{$id}');
                Route::put('/{{$id}}', [{$controller}::class, 'update'])->whereNumber('{$id}');
                Route::delete('/{{$id}}', [{$controller}::class, 'delete'])->whereNumber('{$id}');
            });
            ROUTES;

        return $this->writeFile($path, PhpSourceEditor::appendStatement($source, $routes), 'updated');
    }

    /**
     * Render a stub and write it to its destination.
     *
     * @param  array<string, string>  $tokens
     */
    private function createFileFromStub(string $stubName, string $relativePath, array $tokens): bool
    {
        $path = base_path($relativePath);
        $stub = $this->readFile(__DIR__."/../Stubs/{$stubName}.stub");

        if ($stub === null) {
            return false;
        }

        File::ensureDirectoryExists(dirname($path));

        return $this->writeFile($path, PhpSourceEditor::sortUseStatements(strtr($stub, $tokens)), 'created');
    }

    /**
     * Read a file, reporting a usable error when it is missing or unreadable.
     */
    private function readFile(string $path): ?string
    {
        $contents = File::exists($path) ? file_get_contents($path) : false;

        if ($contents === false) {
            $this->error("{$path} could not be read.");

            return null;
        }

        return $contents;
    }

    /**
     * Write a file, reporting success only when the write actually happened.
     */
    private function writeFile(string $path, string $contents, string $action): bool
    {
        if (file_put_contents($path, $contents) === false) {
            $this->error("{$path} could not be written.");

            return false;
        }

        $this->components->twoColumnDetail(str_replace(base_path().DIRECTORY_SEPARATOR, '', $path), $action);

        return true;
    }
}
