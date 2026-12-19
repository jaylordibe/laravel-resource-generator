<?php

namespace JayLordIbe\LaravelResourceGenerator\Tests\Feature;

use Illuminate\Support\Facades\File;
use JayLordIbe\LaravelResourceGenerator\Providers\LaravelResourceGeneratorServiceProvider;
use Orchestra\Testbench\TestCase;

class GenerateResourceCommandTest extends TestCase
{

    private string $basePath;

    protected function getPackageProviders($app): array
    {
        return [LaravelResourceGeneratorServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Generate into a throwaway application tree, never into Testbench's own skeleton.
        $this->basePath = sys_get_temp_dir() . '/lrg-' . bin2hex(random_bytes(6));
        File::ensureDirectoryExists("{$this->basePath}/app/Constants");
        File::put(
            "{$this->basePath}/app/Constants/DatabaseTableConstant.php",
            "<?php\n\nnamespace App\\Constants;\n\nclass DatabaseTableConstant\n{\n\n    const string USERS = 'users';\n\n}\n"
        );
        File::ensureDirectoryExists("{$this->basePath}/app/Enums");
        File::put(
            "{$this->basePath}/app/Enums/UserPermission.php",
            "<?php\n\nnamespace App\\Enums;\n\nenum UserPermission: string\n{\n\n    case CREATE_USER = 'create_user';\n    case READ_ACTIVITY_LOG = 'read_activity_log';\n\n    public static function getApiGuardName(): string\n    {\n        return 'api';\n    }\n\n}\n"
        );
        $this->app->setBasePath($this->basePath);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->basePath);

        parent::tearDown();
    }

    private function writeRoutes(?string $contents = null): void
    {
        File::ensureDirectoryExists("{$this->basePath}/routes");
        // The comment's "because" must never be taken for an import, and the public group
        // after the authenticated one must never receive the routes.
        File::put(
            "{$this->basePath}/routes/api.php",
            $contents ?? "<?php\n\nuse Illuminate\\Support\\Facades\\Route;\n\nRoute::middleware(['auth:api', 'throttle:api'])->group(function () {\n    // Not cached, because tokens rotate.\n    Route::get('/ping', fn () => 'pong');\n});\n\n// Public\nRoute::middleware(['throttle:public'])->group(function () {\n    Route::get('/health', fn () => 'ok');\n});\n"
        );
    }

    private function writePermissions(string $cases): void
    {
        File::put(
            "{$this->basePath}/app/Enums/UserPermission.php",
            "<?php\n\nnamespace App\\Enums;\n\nenum UserPermission: string\n{\n\n{$cases}\n    public static function getApiGuardName(): string\n    {\n        return 'api';\n    }\n\n}\n"
        );
    }

    private function assertValidPhp(string $path): void
    {
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($path) . ' 2>&1', $output, $exitCode);
        $this->assertSame(0, $exitCode, implode("\n", $output));
    }

    public function testARunGeneratesEveryLayerTheConstantAndTheRoutes(): void
    {
        $this->writeRoutes();

        $this->artisan('app:generate-resource', ['model' => 'AppVersion'])->assertExitCode(0);

        $this->assertFileExists("{$this->basePath}/app/Models/AppVersion.php");
        $this->assertFileExists("{$this->basePath}/tests/Feature/AppVersionFeatureTest.php");
        $this->assertCount(1, File::glob("{$this->basePath}/database/migrations/*_create_app_versions_table.php"));
        $this->assertStringContainsString(
            "const string APP_VERSIONS = 'app_versions';",
            File::get("{$this->basePath}/app/Constants/DatabaseTableConstant.php")
        );
        $routes = File::get("{$this->basePath}/routes/api.php");
        $this->assertStringContainsString("Route::prefix('app-versions')", $routes);
        $this->assertStringContainsString("use Illuminate\\Support\\Facades\\Route;\nuse App\\Http\\Controllers\\AppVersionController;\n", $routes);
        $this->assertStringNotContainsString("'/all'", $routes);
        $this->assertValidPhp("{$this->basePath}/routes/api.php");

        // The routes land inside the authenticated group, never in the public one after it.
        $authenticatedGroupEnd = strpos($routes, "});\n\n// Public");
        $this->assertNotFalse($authenticatedGroupEnd);
        $this->assertLessThan($authenticatedGroupEnd, strpos($routes, "Route::prefix('app-versions')"));
    }

    public function testRoutesAreNeverAddedOutsideAnAuthenticatedGroup(): void
    {
        $this->writeRoutes("<?php\n\nuse Illuminate\\Support\\Facades\\Route;\n\n// auth:api is not applied here\nRoute::middleware(['throttle:public'])->group(function () {\n});\n");

        $this->artisan('app:generate-resource', ['model' => 'AppVersion'])
            ->expectsOutputToContain('Could not locate a route group with the auth:api middleware')
            ->assertExitCode(1);

        $this->assertStringNotContainsString('app-versions', File::get("{$this->basePath}/routes/api.php"));
    }

    public function testAHostMissingAFileItEditsGetsNothingGenerated(): void
    {
        $this->writeRoutes();
        File::delete("{$this->basePath}/app/Enums/UserPermission.php");

        $this->artisan('app:generate-resource', ['model' => 'AppVersion'])
            ->expectsOutputToContain('app/Enums/UserPermission.php')
            ->assertExitCode(1);

        $this->assertDirectoryDoesNotExist("{$this->basePath}/app/Models");
    }

    public function testAnExistingImportInACrlfRoutesFileIsNotAddedTwice(): void
    {
        $this->writeRoutes("<?php\r\n\r\nuse App\\Http\\Controllers\\AppVersionController;\r\nuse Illuminate\\Support\\Facades\\Route;\r\n\r\nRoute::middleware('auth:api')->group(function () {\r\n});\r\n");

        $this->artisan('app:generate-resource', ['model' => 'AppVersion'])->assertExitCode(0);

        $this->assertSame(1, substr_count(File::get("{$this->basePath}/routes/api.php"), 'use App\\Http\\Controllers\\AppVersionController;'));
        $this->assertValidPhp("{$this->basePath}/routes/api.php");
    }

    public function testOnlyTheMissingPermissionCasesAreAdded(): void
    {
        $this->writeRoutes();
        $this->writePermissions("    case CREATE_APP_VERSION = 'create_app_version';\n");

        $this->artisan('app:generate-resource', ['model' => 'AppVersion'])->assertExitCode(0);

        $permissions = File::get("{$this->basePath}/app/Enums/UserPermission.php");
        foreach (['CREATE', 'UPDATE', 'DELETE'] as $action) {
            $this->assertSame(1, substr_count($permissions, "case {$action}_APP_VERSION ="));
        }
        $this->assertValidPhp("{$this->basePath}/app/Enums/UserPermission.php");
    }

    public function testAPermissionEnumWithoutACaseFailsWithInstructions(): void
    {
        $this->writeRoutes();
        $this->writePermissions('');

        $this->artisan('app:generate-resource', ['model' => 'AppVersion'])
            ->expectsOutputToContain('Add the AppVersion permissions manually')
            ->assertExitCode(1);
    }

    public function testTheSeedingReminderAppearsOnlyWhenPermissionsWereAdded(): void
    {
        $this->writeRoutes();

        $this->artisan('app:generate-resource', ['model' => 'AppVersion'])
            ->expectsOutputToContain('PermissionsSeeder')
            ->assertExitCode(0);
        $this->artisan('app:generate-resource', ['model' => 'AppVersion'])
            ->doesntExpectOutputToContain('PermissionsSeeder')
            ->assertExitCode(0);
    }

    public function testEachGeneratedWriteChecksItsPermissionBeforeWriting(): void
    {
        $this->writeRoutes();

        $this->artisan('app:generate-resource', ['model' => 'AppVersion'])->assertExitCode(0);

        $controller = File::get("{$this->basePath}/app/Http/Controllers/AppVersionController.php");
        foreach (['create' => 'CREATE', 'update' => 'UPDATE', 'delete' => 'DELETE'] as $method => $action) {
            $gate = strpos($controller, "Gate::authorize(UserPermission::{$action}_APP_VERSION);");
            $write = strpos($controller, "\$this->appVersionService->{$method}(");
            $this->assertNotFalse($gate);
            $this->assertNotFalse($write);
            $this->assertLessThan($write, $gate, "{$method} must check its permission before it writes.");
        }
    }

    public function testWritesAreGatedByNewPermissionCases(): void
    {
        $this->writeRoutes();

        $this->artisan('app:generate-resource', ['model' => 'AppVersion'])->assertExitCode(0);

        $permissions = File::get("{$this->basePath}/app/Enums/UserPermission.php");
        $this->assertStringContainsString(
            "    case READ_ACTIVITY_LOG = 'read_activity_log';\n"
            . "    case CREATE_APP_VERSION = 'create_app_version';\n"
            . "    case UPDATE_APP_VERSION = 'update_app_version';\n"
            . "    case DELETE_APP_VERSION = 'delete_app_version';\n",
            $permissions
        );
        $this->assertValidPhp("{$this->basePath}/app/Enums/UserPermission.php");

        $controller = File::get("{$this->basePath}/app/Http/Controllers/AppVersionController.php");
        foreach (['CREATE', 'UPDATE', 'DELETE'] as $action) {
            $this->assertStringContainsString("Gate::authorize(UserPermission::{$action}_APP_VERSION);", $controller);
        }
    }

    public function testEveryGeneratedFileIsValidPhp(): void
    {
        $this->writeRoutes();

        $this->artisan('app:generate-resource', ['model' => 'AppVersion'])->assertExitCode(0);

        foreach (File::allFiles($this->basePath) as $file) {
            $this->assertValidPhp($file->getPathname());
        }
    }

    public function testASecondRunDuplicatesNothing(): void
    {
        $this->writeRoutes();

        $this->artisan('app:generate-resource', ['model' => 'AppVersion'])->assertExitCode(0);
        $this->artisan('app:generate-resource', ['model' => 'AppVersion'])->assertExitCode(0);

        $this->assertCount(1, File::glob("{$this->basePath}/database/migrations/*_create_app_versions_table.php"));
        $this->assertSame(1, substr_count(File::get("{$this->basePath}/app/Constants/DatabaseTableConstant.php"), 'APP_VERSIONS'));
        $this->assertSame(1, substr_count(File::get("{$this->basePath}/routes/api.php"), "Route::prefix('app-versions')"));
        $this->assertSame(1, substr_count(File::get("{$this->basePath}/app/Enums/UserPermission.php"), 'CREATE_APP_VERSION'));
    }

    public function testARunAfterAFailedOneAddsTheStepsItMissed(): void
    {
        // routes/api.php has no authenticated group: the run fails after the model and migration are written.
        $this->writeRoutes("<?php\n\nuse Illuminate\\Support\\Facades\\Route;\n");
        $this->artisan('app:generate-resource', ['model' => 'AppVersion'])->assertExitCode(1);
        $this->assertFileExists("{$this->basePath}/app/Models/AppVersion.php");

        $this->writeRoutes();

        $this->artisan('app:generate-resource', ['model' => 'AppVersion'])->assertExitCode(0);

        $this->assertStringContainsString("Route::prefix('app-versions')", File::get("{$this->basePath}/routes/api.php"));
        $this->assertCount(1, File::glob("{$this->basePath}/database/migrations/*_create_app_versions_table.php"));
    }

}
