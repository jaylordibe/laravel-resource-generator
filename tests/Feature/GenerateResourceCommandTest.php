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
        $this->app->setBasePath($this->basePath);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->basePath);

        parent::tearDown();
    }

    private function writeRoutes(): void
    {
        File::ensureDirectoryExists("{$this->basePath}/routes");
        File::put(
            "{$this->basePath}/routes/api.php",
            "<?php\n\nuse Illuminate\\Support\\Facades\\Route;\n\nRoute::middleware('auth:api')->group(function () {\n});\n"
        );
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
        $this->assertStringContainsString("Route::prefix('app-versions')", File::get("{$this->basePath}/routes/api.php"));
    }

    public function testASecondRunDuplicatesNothing(): void
    {
        $this->writeRoutes();

        $this->artisan('app:generate-resource', ['model' => 'AppVersion'])->assertExitCode(0);
        $this->artisan('app:generate-resource', ['model' => 'AppVersion'])->assertExitCode(0);

        $this->assertCount(1, File::glob("{$this->basePath}/database/migrations/*_create_app_versions_table.php"));
        $this->assertSame(1, substr_count(File::get("{$this->basePath}/app/Constants/DatabaseTableConstant.php"), 'APP_VERSIONS'));
        $this->assertSame(1, substr_count(File::get("{$this->basePath}/routes/api.php"), "Route::prefix('app-versions')"));
    }

    public function testARunAfterAFailedOneAddsTheStepsItMissed(): void
    {
        // routes/api.php is missing: the run fails after the model and migration are written.
        $this->artisan('app:generate-resource', ['model' => 'AppVersion'])->assertExitCode(1);
        $this->assertFileExists("{$this->basePath}/app/Models/AppVersion.php");

        $this->writeRoutes();

        $this->artisan('app:generate-resource', ['model' => 'AppVersion'])->assertExitCode(0);

        $this->assertStringContainsString("Route::prefix('app-versions')", File::get("{$this->basePath}/routes/api.php"));
        $this->assertCount(1, File::glob("{$this->basePath}/database/migrations/*_create_app_versions_table.php"));
    }

}
