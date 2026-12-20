<?php

declare(strict_types=1);

namespace JayLordIbe\LaravelResourceGenerator\Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use JayLordIbe\LaravelResourceGenerator\Providers\LaravelResourceGeneratorServiceProvider;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

class MakeApiCrudCommandTest extends TestCase
{
    /**
     * Every file one run generates for AppVersion, relative to the app root (the migration aside).
     *
     * @var list<string>
     */
    private const array GENERATED_FILES = [
        'app/Models/AppVersion.php',
        'database/factories/AppVersionFactory.php',
        'app/Policies/AppVersionPolicy.php',
        'app/Http/Requests/CreateAppVersionRequest.php',
        'app/Http/Requests/UpdateAppVersionRequest.php',
        'app/Http/Requests/AppVersionFilterRequest.php',
        'app/Http/Resources/AppVersionResource.php',
        'app/Http/Controllers/AppVersionController.php',
        'app/Services/AppVersionService.php',
        'app/Repositories/AppVersionRepository.php',
        'tests/Feature/AppVersionFeatureTest.php',
    ];

    private string $basePath;

    protected function getPackageProviders($app): array
    {
        return [LaravelResourceGeneratorServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Generate into a throwaway application tree, never into Testbench's own skeleton.
        $this->basePath = sys_get_temp_dir().'/lrg-'.bin2hex(random_bytes(6));
        File::ensureDirectoryExists($this->basePath);
        $this->app->setBasePath($this->basePath);
        $this->useGuards(['sanctum' => ['driver' => 'sanctum', 'provider' => null]]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->basePath);

        parent::tearDown();
    }

    /**
     * Configure the host's guards: a session guard, as every app has, plus the given ones.
     *
     * @param  array<string, array<string, mixed>>  $guards
     */
    private function useGuards(array $guards): void
    {
        config()->set('auth.guards', ['web' => ['driver' => 'session', 'provider' => 'users'], ...$guards]);
    }

    /**
     * Write routes/api.php: by default the one `php artisan install:api` writes, from the framework's own stub.
     */
    private function writeRoutes(?string $contents = null): void
    {
        File::ensureDirectoryExists("{$this->basePath}/routes");
        File::put(
            "{$this->basePath}/routes/api.php",
            $contents ?? File::get(dirname(__DIR__, 2).'/vendor/laravel/framework/src/Illuminate/Foundation/Console/stubs/api-routes.stub')
        );
    }

    /**
     * Every file in the app tree, relative to its root, sorted.
     *
     * @return list<string>
     */
    private function relativeFiles(): array
    {
        $files = array_map(fn ($file): string => str_replace("{$this->basePath}/", '', $file->getPathname()), File::allFiles($this->basePath));
        sort($files);

        return $files;
    }

    private function routes(): string
    {
        return File::get("{$this->basePath}/routes/api.php");
    }

    private function assertValidPhp(string $path): void
    {
        exec(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($path).' 2>&1', $output, $exitCode);
        $this->assertSame(0, $exitCode, implode("\n", $output));
    }

    /**
     * Assert Pint's laravel preset, plus any extra rules, finds nothing to fix in the given paths.
     *
     * @param  list<string>  $paths
     * @param  array<string, bool>  $rules
     */
    private function assertPintPasses(array $paths, array $rules = []): void
    {
        $config = "{$this->basePath}/pint-".count($rules).'.json';
        File::put($config, (string) json_encode(['preset' => 'laravel', 'rules' => (object) $rules]));
        $command = escapeshellarg(PHP_BINARY).' '.escapeshellarg(dirname(__DIR__, 2).'/vendor/bin/pint')
            .' --test --config='.escapeshellarg($config).' '.implode(' ', array_map('escapeshellarg', $paths)).' 2>&1';

        exec($command, $output, $exitCode);

        $this->assertSame(0, $exitCode, implode("\n", $output));
    }

    public function test_a_run_generates_every_file_the_migration_and_an_authenticated_route_group(): void
    {
        $this->writeRoutes();

        $this->artisan('make:api-crud', ['model' => 'AppVersion'])->assertExitCode(0);

        foreach (self::GENERATED_FILES as $file) {
            $this->assertFileExists("{$this->basePath}/{$file}");
        }
        $migrations = File::glob("{$this->basePath}/database/migrations/*_create_app_versions_table.php");
        $this->assertCount(1, $migrations);
        $this->assertStringContainsString("Schema::create('app_versions'", File::get($migrations[0]));

        $this->assertSame(
            "<?php\n\nuse App\\Http\\Controllers\\AppVersionController;\nuse Illuminate\\Http\\Request;\nuse Illuminate\\Support\\Facades\\Route;\n\n"
            ."Route::get('/user', function (Request \$request) {\n    return \$request->user();\n})->middleware('auth:sanctum');\n\n"
            ."Route::middleware('auth:sanctum')->prefix('app-versions')->group(function () {\n"
            ."    Route::post('/', [AppVersionController::class, 'create']);\n"
            ."    Route::get('/', [AppVersionController::class, 'getPaginated']);\n"
            ."    Route::get('/{appVersionId}', [AppVersionController::class, 'getById'])->whereNumber('appVersionId');\n"
            ."    Route::put('/{appVersionId}', [AppVersionController::class, 'update'])->whereNumber('appVersionId');\n"
            ."    Route::delete('/{appVersionId}', [AppVersionController::class, 'delete'])->whereNumber('appVersionId');\n"
            ."});\n",
            $this->routes()
        );
        $this->assertStringContainsString("actingAs(User::factory()->create(), 'sanctum')", File::get("{$this->basePath}/tests/Feature/AppVersionFeatureTest.php"));
    }

    public function test_a_passport_host_gets_its_own_guard_on_the_routes_and_in_the_test(): void
    {
        $this->useGuards(['api' => ['driver' => 'passport', 'provider' => 'users']]);
        $this->writeRoutes(str_replace('auth:sanctum', 'auth:api', File::get(dirname(__DIR__, 2).'/vendor/laravel/framework/src/Illuminate/Foundation/Console/stubs/api-routes.stub')));

        $this->artisan('make:api-crud', ['model' => 'AppVersion'])->assertExitCode(0);

        $this->assertStringContainsString("Route::middleware('auth:api')->prefix('app-versions')", $this->routes());
        $this->assertStringContainsString("actingAs(User::factory()->create(), 'api')", File::get("{$this->basePath}/tests/Feature/AppVersionFeatureTest.php"));
    }

    public function test_a_host_without_api_routes_gets_nothing(): void
    {
        $this->artisan('make:api-crud', ['model' => 'AppVersion'])
            ->expectsOutputToContain('php artisan install:api')
            ->assertExitCode(1);

        $this->assertSame([], File::allFiles($this->basePath));
    }

    public function test_a_host_without_a_token_guard_gets_nothing_and_never_unauthenticated_routes(): void
    {
        $this->useGuards([]);
        $this->writeRoutes();
        $routesBefore = $this->routes();

        // install:api --passport does not add the guard, so the passport route is named too.
        $this->artisan('make:api-crud', ['model' => 'AppVersion'])
            ->expectsOutputToContain('add an api guard using the passport driver to config/auth.php')
            ->assertExitCode(1);

        $this->assertSame($routesBefore, $this->routes());
        $this->assertSame(['routes/api.php'], $this->relativeFiles());
    }

    /**
     * Model names whose generated files would import or declare one short name twice, a compile error.
     *
     * @return array<string, array<int, string>>
     */
    public static function clashingModelNameProvider(): array
    {
        return [
            'the user model the test imports' => ['User', 'tests/Feature/UserFeatureTest.php'],
            'the response the controller returns' => ['Response', 'app/Http/Controllers/ResponseController.php'],
            'the request the resource takes' => ['Request', 'app/Http/Resources/RequestResource.php'],
            'the gate the requests call' => ['Gate', 'app/Http/Requests/CreateGateRequest.php'],
            'the rule the filter uses' => ['Rule', 'app/Http/Requests/RuleFilterRequest.php'],
            'the builder the repository returns' => ['Builder', 'app/Repositories/BuilderRepository.php'],
            'the model the model extends' => ['Model', 'app/Models/Model.php'],
            'the factory the factory extends' => ['Factory', 'database/factories/FactoryFactory.php'],
        ];
    }

    #[DataProvider('clashingModelNameProvider')]
    public function test_a_model_name_that_would_clash_with_an_import_gets_nothing(string $modelName, string $file): void
    {
        $this->writeRoutes();

        $this->artisan('make:api-crud', ['model' => $modelName])
            ->expectsOutputToContain("would make {$file} use two classes named")
            ->assertExitCode(1);

        $this->assertSame(['routes/api.php'], $this->relativeFiles());
    }

    public function test_a_table_another_migration_creates_is_never_taken_over(): void
    {
        $this->writeRoutes();
        // As the stock skeleton ships them: jobs has its own file, sessions sits inside the users one.
        File::ensureDirectoryExists("{$this->basePath}/database/migrations");
        File::put("{$this->basePath}/database/migrations/0001_01_01_000002_create_jobs_table.php", "<?php\n\nSchema::create('jobs', function (Blueprint \$table) {});\n");
        File::put("{$this->basePath}/database/migrations/0001_01_01_000000_create_users_table.php", "<?php\n\nSchema::create('users', fn () => null);\nSchema::connection('main')->create(\"sessions\", fn () => null);\n");

        $this->artisan('make:api-crud', ['model' => 'Job'])
            ->expectsOutputToContain('The jobs table is already created by database/migrations/0001_01_01_000002_create_jobs_table.php')
            ->assertExitCode(1);
        $this->artisan('make:api-crud', ['model' => 'Session'])
            ->expectsOutputToContain('The sessions table is already created by database/migrations/0001_01_01_000000_create_users_table.php')
            ->assertExitCode(1);

        $this->assertDirectoryDoesNotExist("{$this->basePath}/app");
        $this->assertCount(2, File::files("{$this->basePath}/database/migrations"));
    }

    /**
     * The app's own code of the resource's names, none of which a run may take over.
     *
     * @return array<string, array<int, string>>
     */
    public static function existingHostCodeProvider(): array
    {
        $soft = "<?php\n\nnamespace App\\Models;\n\nclass Invoice extends Model\n{\n    use SoftDeletes;\n}\n";
        $policy = "<?php\n\nnamespace App\\Policies;\n\nclass InvoicePolicy\n{\n    public function create(): bool\n    {\n        return true;\n    }\n}\n";
        $controller = "<?php\n\nnamespace App\\Http\\Controllers;\n\nclass InvoiceController\n{\n}\n";

        return [
            'a model, soft-deleting like a generated one' => ['app/Models/Invoice.php', $soft, 'app/Models/Invoice.php already exists'],
            'a policy without a model' => ['app/Policies/InvoicePolicy.php', $policy, 'app/Policies/InvoicePolicy.php already exists'],
            // Routed elsewhere behind its own middleware: the generated routes would reach it behind sign-in only.
            'a controller routed on another path' => ['app/Http/Controllers/InvoiceController.php', $controller, 'app/Http/Controllers/InvoiceController.php already exists'],
            // App\Policies\InvoicePolicy is guessed for any class named Invoice.
            'a model of the name in another namespace' => ['app/Models/Billing/Invoice.php', $soft, 'a class named Invoice in app/Models/Billing/Invoice.php'],
            'a policy of the name in another namespace' => ['app/Models/Policies/InvoicePolicy.php', $policy, 'a class named InvoicePolicy in app/Models/Policies/InvoicePolicy.php'],
            'a test of the generated name' => ['tests/Feature/InvoiceFeatureTest.php', '<?php', 'tests/Feature/InvoiceFeatureTest.php already exists'],
        ];
    }

    #[DataProvider('existingHostCodeProvider')]
    public function test_the_apps_own_code_is_never_taken_over(string $relativePath, string $contents, string $message): void
    {
        $this->writeRoutes();
        File::ensureDirectoryExists(dirname("{$this->basePath}/{$relativePath}"));
        File::put("{$this->basePath}/{$relativePath}", $contents);

        $this->artisan('make:api-crud', ['model' => 'Invoice'])
            ->expectsOutputToContain($message)
            ->assertExitCode(1);

        $expectedFiles = [$relativePath, 'routes/api.php'];
        sort($expectedFiles);
        $this->assertSame($expectedFiles, $this->relativeFiles());
        $this->assertSame($contents, File::get("{$this->basePath}/{$relativePath}"));
    }

    public function test_a_second_run_changes_nothing(): void
    {
        $this->writeRoutes();
        $this->artisan('make:api-crud', ['model' => 'AppVersion'])->assertExitCode(0);
        File::put("{$this->basePath}/app/Services/AppVersionService.php", '<?php // edited by hand');
        $filesAfterFirstRun = $this->relativeFiles();
        $routesAfterFirstRun = $this->routes();

        $this->artisan('make:api-crud', ['model' => 'AppVersion'])
            ->expectsOutputToContain('already exists; this command only creates a resource the app does not have yet')
            ->assertExitCode(1);

        $this->assertSame('<?php // edited by hand', File::get("{$this->basePath}/app/Services/AppVersionService.php"));
        $this->assertSame($filesAfterFirstRun, $this->relativeFiles());
        $this->assertSame($routesAfterFirstRun, $this->routes());
    }

    public function test_a_model_name_that_would_redeclare_a_stub_variable_gets_nothing(): void
    {
        $this->writeRoutes();

        // The repository's update() takes the model and `array $attributes`.
        $this->artisan('make:api-crud', ['model' => 'Attributes'])
            ->expectsOutputToContain('use two variables named $attributes')
            ->assertExitCode(1);
        $this->artisan('make:api-crud', ['model' => 'This'])
            ->expectsOutputToContain('use two variables named $this')
            ->assertExitCode(1);
        // The feature test's update test holds the payload and the record it changes in one method.
        $this->artisan('make:api-crud', ['model' => 'Payload'])
            ->expectsOutputToContain('use two variables named $payload')
            ->assertExitCode(1);

        $this->assertSame(['routes/api.php'], $this->relativeFiles());
    }

    public function test_a_variable_of_the_name_in_another_method_does_not_stop_a_run(): void
    {
        $this->writeRoutes();

        // $query lives in getPaginated() and $ability in signInWith(), never beside the model's variable.
        $this->artisan('make:api-crud', ['model' => 'Query'])->assertExitCode(0);
        $this->artisan('make:api-crud', ['model' => 'Ability'])->assertExitCode(0);

        $files = [...File::allFiles("{$this->basePath}/app"), ...File::allFiles("{$this->basePath}/tests")];
        $this->assertCount(20, $files);

        foreach ($files as $file) {
            $this->assertValidPhp($file->getPathname());
        }
    }

    public function test_only_routes_the_resource_could_collide_with_stop_a_run(): void
    {
        $this->writeRoutes();
        Route::get('settings/invoices/export', fn () => 'web page');
        Route::get('api/invoices/{invoice}/pdf', fn () => 'nested');

        $this->artisan('make:api-crud', ['model' => 'Invoice'])->assertExitCode(0);
    }

    public function test_a_table_created_from_a_config_key_is_found_without_a_database(): void
    {
        $this->writeRoutes();
        File::ensureDirectoryExists("{$this->basePath}/database/migrations");
        // As spatie/laravel-permission publishes it.
        File::put("{$this->basePath}/database/migrations/2026_01_01_000000_create_permission_tables.php", "<?php\n\nSchema::create(\$tableNames['roles'], static function (Blueprint \$table) {});\n");
        Schema::shouldReceive('hasTable')->andThrow(new RuntimeException('could not connect'));

        $this->artisan('make:api-crud', ['model' => 'Role'])
            ->expectsOutputToContain('The roles table is already created by database/migrations/2026_01_01_000000_create_permission_tables.php')
            ->assertExitCode(1);

        $this->assertDirectoryDoesNotExist("{$this->basePath}/app");
    }

    /**
     * Where an app's tables are created besides a top-level migration, each read without a database.
     *
     * @return array<string, array<int, string>>
     */
    public static function tableSourceProvider(): array
    {
        return [
            'a migration in a subfolder' => ['database/migrations/billing/2026_01_01_000000_create_invoices_table.php', "<?php\n\nSchema::create('invoices', fn () => null);\n"],
            'a pruned schema dump' => ['database/schema/pgsql-schema.sql', "CREATE TABLE public.invoices (\n    id bigint NOT NULL\n);\n"],
            'a MySQL schema dump' => ['database/schema/mysql-schema.sql', "CREATE TABLE `invoices` (\n  `id` bigint unsigned NOT NULL\n);\n"],
        ];
    }

    #[DataProvider('tableSourceProvider')]
    public function test_a_table_created_outside_a_top_level_migration_is_found_without_a_database(string $relativePath, string $contents): void
    {
        $this->writeRoutes();
        File::ensureDirectoryExists(dirname("{$this->basePath}/{$relativePath}"));
        File::put("{$this->basePath}/{$relativePath}", $contents);
        Schema::shouldReceive('hasTable')->andThrow(new RuntimeException('could not connect'));

        $this->artisan('make:api-crud', ['model' => 'Invoice'])
            ->expectsOutputToContain("The invoices table is already created by {$relativePath}.")
            ->assertExitCode(1);

        $this->assertDirectoryDoesNotExist("{$this->basePath}/app");
    }

    public function test_a_migration_path_the_app_registers_is_read(): void
    {
        $this->writeRoutes();
        File::ensureDirectoryExists("{$this->basePath}/modules/billing/migrations");
        File::put("{$this->basePath}/modules/billing/migrations/2026_01_01_000000_create_invoices_table.php", "<?php\n\nSchema::create('invoices', fn () => null);\n");
        $this->app['migrator']->path("{$this->basePath}/modules/billing/migrations");
        Schema::shouldReceive('hasTable')->andThrow(new RuntimeException('could not connect'));

        $this->artisan('make:api-crud', ['model' => 'Invoice'])
            ->expectsOutputToContain('The invoices table is already created by modules/billing/migrations/2026_01_01_000000_create_invoices_table.php.')
            ->assertExitCode(1);
    }

    public function test_a_database_that_cannot_be_reached_is_named_and_does_not_stop_scaffolding(): void
    {
        $this->writeRoutes();
        Schema::shouldReceive('hasTable')->andThrow(new RuntimeException('could not connect'));

        $this->artisan('make:api-crud', ['model' => 'AppVersion'])
            ->expectsOutputToContain('The database could not be reached, so only database/migrations was checked for the app_versions table.')
            ->assertExitCode(0);
    }

    public function test_a_group_import_of_another_class_of_the_controllers_name_gets_nothing(): void
    {
        $this->writeRoutes("<?php\n\nuse App\\Http\\Controllers\\Api\\{ReportController, UserController};\nuse Illuminate\\Support\\Facades\\Route;\n");
        $routesBefore = $this->routes();

        $this->artisan('make:api-crud', ['model' => 'Report'])
            ->expectsOutputToContain('routes/api.php already imports another class named ReportController')
            ->assertExitCode(1);

        $this->assertSame($routesBefore, $this->routes());
    }

    public function test_a_host_route_with_the_generated_controller_name_is_never_replaced(): void
    {
        $this->writeRoutes();
        // The host's own controller may carry the name this command generates.
        Route::middleware(['auth:sanctum', 'can:admin'])->delete('api/invoices/{invoiceId}', 'App\\Http\\Controllers\\InvoiceController@delete');

        $this->artisan('make:api-crud', ['model' => 'Invoice'])
            ->expectsOutputToContain('The app already has a route on /api/invoices/{invoiceId}.')
            ->assertExitCode(1);

        $this->assertSame(['routes/api.php'], $this->relativeFiles());
    }

    public function test_a_host_route_under_another_api_prefix_is_never_replaced(): void
    {
        $this->writeRoutes();
        Route::middleware(['auth:sanctum', 'can:admin'])->get('v1/invoices', fn () => 'admin list');

        $this->artisan('make:api-crud', ['model' => 'Invoice'])
            ->expectsOutputToContain('The app already has a route on /v1/invoices')
            ->assertExitCode(1);

        $this->assertSame(['routes/api.php'], $this->relativeFiles());
    }

    public function test_cached_routes_get_nothing_since_they_hide_what_the_app_registers(): void
    {
        $this->writeRoutes();
        // The framework memoizes this at boot, from the cache file's existence.
        $this->app->instance('routes.cached', true);

        $this->artisan('make:api-crud', ['model' => 'Invoice'])
            ->expectsOutputToContain('php artisan route:clear')
            ->assertExitCode(1);

        $this->assertDirectoryDoesNotExist("{$this->basePath}/app");
    }

    public function test_a_routes_file_importing_another_class_of_the_controllers_name_gets_nothing(): void
    {
        $this->writeRoutes("<?php\n\nuse App\\Http\\Controllers\\Api\\V1\\ReportController;\nuse Illuminate\\Support\\Facades\\Route;\n");
        $routesBefore = $this->routes();

        $this->artisan('make:api-crud', ['model' => 'Report'])
            ->expectsOutputToContain('routes/api.php already imports another class named ReportController')
            ->assertExitCode(1);

        $this->assertSame($routesBefore, $this->routes());
        $this->assertSame(['routes/api.php'], $this->relativeFiles());
    }

    public function test_a_table_the_database_already_has_is_never_taken_over(): void
    {
        $this->writeRoutes();
        // As spatie/laravel-permission creates its tables: from a config array, which no file scan can read.
        Schema::shouldReceive('hasTable')->with('roles')->andReturn(true);

        $this->artisan('make:api-crud', ['model' => 'Role'])
            ->expectsOutputToContain('The database already has a roles table')
            ->assertExitCode(1);

        $this->assertSame(['routes/api.php'], $this->relativeFiles());
    }

    public function test_a_host_route_on_the_resources_uris_is_never_replaced(): void
    {
        $this->writeRoutes();
        $routesBefore = $this->routes();
        // A later route with the same method and URI replaces the earlier one, middleware and all.
        Route::middleware(['auth:sanctum', 'can:admin'])->get('api/invoices', fn () => 'admin list');

        $this->artisan('make:api-crud', ['model' => 'Invoice'])
            ->expectsOutputToContain('The app already has a route on /api/invoices')
            ->assertExitCode(1);

        $this->assertSame($routesBefore, $this->routes());
        $this->assertSame(['routes/api.php'], $this->relativeFiles());
    }

    public function test_the_group_carries_its_own_guard_whatever_groups_the_file_already_has(): void
    {
        // A group that removes authentication, last in the file: the new routes must never join it.
        $this->writeRoutes("<?php\n\nuse Illuminate\\Support\\Facades\\Route;\n\nRoute::withoutMiddleware('auth:sanctum')->group(function () {\n    Route::get('/health', fn () => 'ok');\n});\n");

        $this->artisan('make:api-crud', ['model' => 'AppVersion'])->assertExitCode(0);

        $this->assertStringContainsString(
            "Route::get('/health', fn () => 'ok');\n});\n\nRoute::middleware('auth:sanctum')->prefix('app-versions')->group(function () {\n",
            $this->routes()
        );
    }

    public function test_a_routes_file_without_imports_gets_the_controller_import(): void
    {
        $this->writeRoutes("<?php\n\n\\Illuminate\\Support\\Facades\\Route::get('/up', fn () => 'ok');\n");

        $this->artisan('make:api-crud', ['model' => 'AppVersion'])->assertExitCode(0);

        $this->assertStringStartsWith("<?php\n\nuse App\\Http\\Controllers\\AppVersionController;\n\n", $this->routes());
        $this->assertValidPhp("{$this->basePath}/routes/api.php");
    }

    public function test_an_existing_import_in_a_crlf_routes_file_is_not_added_twice(): void
    {
        $this->writeRoutes("<?php\r\n\r\nuse App\\Http\\Controllers\\AppVersionController;\r\nuse Illuminate\\Support\\Facades\\Route;\r\n");

        $this->artisan('make:api-crud', ['model' => 'AppVersion'])->assertExitCode(0);

        $this->assertSame(1, substr_count($this->routes(), 'use App\\Http\\Controllers\\AppVersionController;'));
        $this->assertValidPhp("{$this->basePath}/routes/api.php");
    }

    public function test_an_invalid_model_name_gets_nothing(): void
    {
        $this->writeRoutes();

        $this->artisan('make:api-crud', ['model' => '../App'])->assertExitCode(1);
        $this->artisan('make:api-crud', ['model' => 'List'])->assertExitCode(1);

        $this->assertSame(['routes/api.php'], $this->relativeFiles());
    }

    public function test_generated_code_uses_the_resource_actions_and_depends_only_on_the_framework(): void
    {
        $this->writeRoutes();

        $this->artisan('make:api-crud', ['model' => 'AppVersion'])->assertExitCode(0);

        $controller = File::get("{$this->basePath}/app/Http/Controllers/AppVersionController.php");
        preg_match_all('/public function (\w+)\(/', $controller, $actions);
        $this->assertSame(['__construct', 'create', 'getPaginated', 'getById', 'update', 'delete'], $actions[1]);

        foreach ([...self::GENERATED_FILES, 'routes/api.php'] as $file) {
            $source = File::get("{$this->basePath}/{$file}");
            preg_match_all('/^use ([^;]+);/m', $source, $imports);

            foreach ($imports[1] as $import) {
                $this->assertMatchesRegularExpression('/^(Illuminate|App|Database\\\\Factories|Tests)\\\\/', $import, "{$file} imports {$import}");
            }
            $this->assertDoesNotMatchRegularExpression("/'(index|store|show|destroy)'|function (index|store|show|destroy)\\(|Store\\w+Request|\\bBase(Model|Request|Resource|Data)\\b|ResponseUtil|BadRequestException|JayLordIbe/", $source, $file);
        }
    }

    public function test_generated_files_are_valid_php_and_pass_pint(): void
    {
        $this->writeRoutes();

        // A name that sorts its imports differently from the stub's own order.
        $this->artisan('make:api-crud', ['model' => 'Apple'])->assertExitCode(0);
        $generated = array_values(array_filter(
            array_map(fn ($file): string => $file->getPathname(), File::allFiles($this->basePath)),
            fn (string $path): bool => ! str_ends_with($path, 'routes/api.php')
        ));

        $this->assertCount(12, $generated);
        foreach ($generated as $path) {
            $this->assertValidPhp($path);
            $this->assertStringStartsWith("<?php\n\ndeclare(strict_types=1);\n", File::get($path), $path);
        }
        $this->assertPintPasses($generated, ['declare_strict_types' => true]);
        // The host's own file is held to its own preset: strict types are not added to it.
        $this->assertPintPasses(["{$this->basePath}/routes/api.php"]);
    }

    public function test_the_abilities_to_grant_are_printed(): void
    {
        $this->writeRoutes();

        $this->artisan('make:api-crud', ['model' => 'AppVersion'])
            ->expectsOutputToContain('app_versions.create, app_versions.update, app_versions.delete')
            ->expectsOutputToContain('until you scope App\\Repositories\\AppVersionRepository::query()')
            ->assertExitCode(0);
    }
}
