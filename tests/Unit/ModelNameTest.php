<?php

declare(strict_types=1);

namespace JayLordIbe\LaravelResourceGenerator\Tests\Unit;

use JayLordIbe\LaravelResourceGenerator\Support\ModelName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ModelNameTest extends TestCase
{
    #[Test]
    public function test_resolve_keeps_a_studly_case_name(): void
    {
        $this->assertSame('AppVersion', ModelName::resolve('AppVersion'));
    }

    #[Test]
    public function test_resolve_normalises_lowercase_input_to_studly_case(): void
    {
        $this->assertSame('Appversion', ModelName::resolve('appversion'));
    }

    #[Test]
    public function test_resolve_trims_surrounding_whitespace(): void
    {
        $this->assertSame('AppVersion', ModelName::resolve('  AppVersion  '));
    }

    #[Test]
    #[DataProvider('unusableModelNameProvider')]
    public function test_resolve_rejects_names_that_cannot_be_a_class_or_path(string $modelName): void
    {
        $this->assertNull(ModelName::resolve($modelName));
    }

    /**
     * Names that must never reach app_path() or a class declaration.
     *
     * @return array<string, array<int, string>>
     */
    public static function unusableModelNameProvider(): array
    {
        return [
            'empty' => [''],
            'whitespace only' => ['   '],
            'path traversal' => ['../../etc/passwd'],
            'directory separator' => ['Models/AppVersion'],
            'leading digit' => ['1AppVersion'],
            'hyphen' => ['App-Version'],
            'underscore' => ['App_Version'],
            'space' => ['App Version'],
            'dot' => ['AppVersion.php'],
            'backslash' => ['App\\Version'],
            'null byte' => ["AppVersion\0"],
            'keyword' => ['List'],
            'keyword in another case' => ['match'],
            'reserved type name' => ['Int'],
            'reserved type name in lowercase' => ['string'],
            'the base controller the controller extends unimported' => ['Controller'],
        ];
    }

    #[Test]
    public function test_tokens_cover_every_name_the_stubs_use(): void
    {
        $this->assertSame([
            '{{modelName}}' => 'AppVersion',
            '{{modelNameCamelCase}}' => 'appVersion',
            '{{modelNameId}}' => 'appVersionId',
            '{{modelNameSpaceCase}}' => 'app version',
            '{{modelNameSpaceCasePlural}}' => 'app versions',
            '{{tableName}}' => 'app_versions',
            '{{routePrefix}}' => 'app-versions',
        ], ModelName::tokens('AppVersion'));
    }

    #[Test]
    public function test_every_stub_token_is_one_the_map_resolves(): void
    {
        $tokens = ModelName::tokens('AppVersion') + ['{{authGuard}}' => 'sanctum'];

        foreach (glob(dirname(__DIR__, 2).'/src/Stubs/*.stub') ?: [] as $stub) {
            $this->assertStringNotContainsString('{{', strtr((string) file_get_contents($stub), $tokens), basename($stub));
        }
    }

    /**
     * The table Eloquent derives for each name, so the generated model needs no $table.
     *
     * @return array<string, array<int, string>>
     */
    public static function eloquentTableNameProvider(): array
    {
        return [
            'compound' => ['AppVersion', 'app_versions'],
            'irregular plural' => ['Person', 'people'],
            'uncountable-style plural' => ['Datum', 'data'],
            'trailing acronym' => ['ProductSKU', 'product_s_k_u_s'],
            'leading acronym' => ['OAuthClient', 'o_auth_clients'],
        ];
    }

    #[Test]
    #[DataProvider('eloquentTableNameProvider')]
    public function test_table_name_is_the_one_eloquent_derives(string $modelName, string $tableName): void
    {
        $this->assertSame($tableName, ModelName::tableName($modelName));
    }

    #[Test]
    public function test_route_prefix_is_kebab_case_plural(): void
    {
        $this->assertSame('app-versions', ModelName::routePrefix('AppVersion'));
    }

    #[Test]
    public function test_ability_is_namespaced_by_the_table(): void
    {
        $this->assertSame('app_versions.create', ModelName::ability('AppVersion', 'create'));
    }
}
