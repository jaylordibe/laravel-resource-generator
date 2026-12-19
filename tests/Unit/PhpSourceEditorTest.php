<?php

declare(strict_types=1);

namespace JayLordIbe\LaravelResourceGenerator\Tests\Unit;

use JayLordIbe\LaravelResourceGenerator\Support\PhpSourceEditor;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class PhpSourceEditorTest extends TestCase
{
    #[Test]
    public function test_insert_before_closing_brace_places_the_line_inside_the_class(): void
    {
        $source = <<<'PHP'
        <?php

        class DatabaseTableConstant
        {

            const string USERS = 'users';

        }

        PHP;

        $result = PhpSourceEditor::insertBeforeClosingBrace($source, "    const string POSTS = 'posts';");

        $this->assertStringContainsString("    const string USERS = 'users';\n\n    const string POSTS = 'posts';\n}", $result);
    }

    #[Test]
    public function test_insert_before_closing_brace_lays_the_class_out_as_pint_does(): void
    {
        $source = "<?php\n\nclass Foo\n{\n    const string A = 'a';\n}\n";

        $result = PhpSourceEditor::insertBeforeClosingBrace($source, "    const string B = 'b';");

        $this->assertSame("<?php\n\nclass Foo\n{\n    const string A = 'a';\n\n    const string B = 'b';\n}\n", $result);
    }

    #[Test]
    public function test_insert_before_closing_brace_drops_a_blank_line_left_before_the_brace(): void
    {
        $source = "<?php\n\nclass Foo\n{\n    const string A = 'a';\n\n}";

        $result = PhpSourceEditor::insertBeforeClosingBrace($source, "    const string B = 'b';");

        $this->assertSame("<?php\n\nclass Foo\n{\n    const string A = 'a';\n\n    const string B = 'b';\n}", $result);
    }

    #[Test]
    public function test_insert_before_closing_brace_returns_null_when_there_is_no_brace(): void
    {
        $this->assertNull(PhpSourceEditor::insertBeforeClosingBrace('<?php // nothing here', 'x'));
    }

    #[Test]
    public function test_insert_into_route_group_guarded_by_targets_the_outermost_group(): void
    {
        $source = <<<'PHP'
        <?php

        Route::middleware('auth:api')->group(function () {
            Route::prefix('users')->group(function () {
                Route::get('/', [UserController::class, 'getPaginated']);
            });
        });

        PHP;

        $result = PhpSourceEditor::insertIntoRouteGroupGuardedBy($source, "\n    // new\n", 'auth:api');

        $this->assertNotNull($result);
        // The insert must land after the inner group closes, not inside it.
        $this->assertStringContainsString("    });\n\n    // new\n});", $result);
    }

    #[Test]
    public function test_insert_into_route_group_guarded_by_returns_null_when_no_group_exists(): void
    {
        $this->assertNull(PhpSourceEditor::insertIntoRouteGroupGuardedBy('<?php // no routes', 'x', 'auth:api'));
    }

    #[Test]
    public function test_insert_into_route_group_guarded_by_skips_groups_after_it_and_the_guard_in_comments(): void
    {
        $source = "<?php\n\nRoute::middleware(['auth:api', 'throttle:api'])->group(function () {\n    Route::get('/a', fn () => \"{\$x}\");\n});\n\n// auth:api is not applied below\nRoute::middleware('throttle:public')->group(function () {\n});\n";

        $result = PhpSourceEditor::insertIntoRouteGroupGuardedBy($source, "    // new\n", 'auth:api');

        $this->assertSame("<?php\n\nRoute::middleware(['auth:api', 'throttle:api'])->group(function () {\n    Route::get('/a', fn () => \"{\$x}\");\n    // new\n});\n\n// auth:api is not applied below\nRoute::middleware('throttle:public')->group(function () {\n});\n", $result);
    }

    #[Test]
    public function test_insert_into_route_group_guarded_by_ignores_the_guard_outside_a_group_call(): void
    {
        $source = "<?php\n\nRoute::get('/x', fn () => 1)->middleware('auth:api');\nRoute::middleware('throttle:public')->group(function () {\n});\n";

        $this->assertNull(PhpSourceEditor::insertIntoRouteGroupGuardedBy($source, 'x', 'auth:api'));
    }

    #[Test]
    public function test_insert_after_last_enum_case_ignores_switch_cases_in_methods(): void
    {
        $source = "<?php\n\nenum P: string\n{\n\n    case A = 'a';\n\n    public function label(): string\n    {\n        switch (\$this) {\n            case self::A: return 'A';\n        }\n    }\n\n}\n";

        $result = PhpSourceEditor::insertAfterLastEnumCase($source, "    case C = 'c';\n");

        $this->assertStringContainsString("    case A = 'a';\n    case C = 'c';\n\n    public function label()", (string) $result);
    }

    #[Test]
    public function test_insert_use_statement_in_order_appends_below_the_existing_imports(): void
    {
        $source = "<?php\n\nuse App\\Http\\Controllers\\AController;\nuse App\\Http\\Controllers\\BController;\n\nRoute::get('/', []);\n";

        $result = PhpSourceEditor::insertUseStatementInOrder($source, "use App\\Http\\Controllers\\CController;\n");

        $this->assertStringContainsString(
            "use App\\Http\\Controllers\\BController;\nuse App\\Http\\Controllers\\CController;\n",
            $result
        );
    }

    #[Test]
    public function test_insert_use_statement_in_order_places_the_import_at_its_sorted_position(): void
    {
        $source = "<?php\n\nuse App\\Http\\Controllers\\UserController;\nuse App\\Http\\Middleware\\RejectMcpToken;\nuse Illuminate\\Support\\Facades\\Route;\n\nRoute::get('/', []);\n";

        $result = PhpSourceEditor::insertUseStatementInOrder($source, "use App\\Http\\Controllers\\WidgetController;\n");

        $this->assertSame(
            "<?php\n\nuse App\\Http\\Controllers\\UserController;\nuse App\\Http\\Controllers\\WidgetController;\nuse App\\Http\\Middleware\\RejectMcpToken;\nuse Illuminate\\Support\\Facades\\Route;\n\nRoute::get('/', []);\n",
            $result
        );
    }

    #[Test]
    public function test_insert_use_statement_in_order_leaves_source_unchanged_without_imports(): void
    {
        $source = "<?php\n\nRoute::get('/', []);\n";

        $this->assertSame($source, PhpSourceEditor::insertUseStatementInOrder($source, "use A;\n"));
    }

    public function test_insert_use_statement_in_order_ignores_use_inside_words_comments_and_closures(): void
    {
        $source = "<?php\n\nuse A\\B;\n\nRoute::group(function () use (\$x) {\n    // because\n});\n";

        $result = PhpSourceEditor::insertUseStatementInOrder($source, "use C\\D;\n");

        $this->assertSame("<?php\n\nuse A\\B;\nuse C\\D;\n\nRoute::group(function () use (\$x) {\n    // because\n});\n", $result);
    }

    public function test_insert_after_last_enum_case_places_lines_below_the_last_case(): void
    {
        $source = "<?php\n\nenum P: string\n{\n\n    case A = 'a';\n    case B = 'b';\n\n    public static function x(): void\n    {\n    }\n\n}\n";

        $result = PhpSourceEditor::insertAfterLastEnumCase($source, "    case C = 'c';\n");

        $this->assertSame("<?php\n\nenum P: string\n{\n\n    case A = 'a';\n    case B = 'b';\n    case C = 'c';\n\n    public static function x(): void\n    {\n    }\n\n}\n", $result);
    }

    public function test_insert_after_last_enum_case_returns_null_without_a_case(): void
    {
        $this->assertNull(PhpSourceEditor::insertAfterLastEnumCase("<?php\n\nenum P\n{\n}\n", "    case C = 'c';\n"));
    }
}
