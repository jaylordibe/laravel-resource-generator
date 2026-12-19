<?php

namespace JayLordIbe\LaravelResourceGenerator\Tests\Unit;

use JayLordIbe\LaravelResourceGenerator\Support\PhpSourceEditor;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class PhpSourceEditorTest extends TestCase
{

    #[Test]
    public function testInsertBeforeClosingBracePlacesTheLineInsideTheClass(): void
    {
        $source = <<<'PHP'
        <?php

        class DatabaseTableConstant
        {

            const string USERS = 'users';

        }

        PHP;

        $result = PhpSourceEditor::insertBeforeClosingBrace($source, "    const string POSTS = 'posts';");

        $this->assertStringContainsString("    const string USERS = 'users';\n    const string POSTS = 'posts';\n\n}", $result);
    }

    #[Test]
    public function testInsertBeforeClosingBraceKeepsTheBlankLineBeforeTheBrace(): void
    {
        $source = "<?php\n\nclass Foo\n{\n\n    const string A = 'a';\n\n}\n";

        $result = PhpSourceEditor::insertBeforeClosingBrace($source, "    const string B = 'b';");

        $this->assertStringContainsString("const string B = 'b';\n\n}", $result);
    }

    #[Test]
    public function testInsertBeforeClosingBraceWorksWithoutATrailingBlankLine(): void
    {
        $source = "<?php\n\nclass Foo\n{\n    const string A = 'a';\n}";

        $result = PhpSourceEditor::insertBeforeClosingBrace($source, "    const string B = 'b';");

        $this->assertNotNull($result);
        $this->assertStringContainsString("const string A = 'a';\n    const string B = 'b';", $result);
    }

    #[Test]
    public function testInsertBeforeClosingBraceReturnsNullWhenThereIsNoBrace(): void
    {
        $this->assertNull(PhpSourceEditor::insertBeforeClosingBrace('<?php // nothing here', 'x'));
    }

    #[Test]
    public function testInsertIntoRouteGroupGuardedByTargetsTheOutermostGroup(): void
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
    public function testInsertIntoRouteGroupGuardedByReturnsNullWhenNoGroupExists(): void
    {
        $this->assertNull(PhpSourceEditor::insertIntoRouteGroupGuardedBy('<?php // no routes', 'x', 'auth:api'));
    }

    #[Test]
    public function testInsertIntoRouteGroupGuardedBySkipsGroupsAfterItAndTheGuardInComments(): void
    {
        $source = "<?php\n\nRoute::middleware(['auth:api', 'throttle:api'])->group(function () {\n    Route::get('/a', fn () => \"{\$x}\");\n});\n\n// auth:api is not applied below\nRoute::middleware('throttle:public')->group(function () {\n});\n";

        $result = PhpSourceEditor::insertIntoRouteGroupGuardedBy($source, "    // new\n", 'auth:api');

        $this->assertSame("<?php\n\nRoute::middleware(['auth:api', 'throttle:api'])->group(function () {\n    Route::get('/a', fn () => \"{\$x}\");\n    // new\n});\n\n// auth:api is not applied below\nRoute::middleware('throttle:public')->group(function () {\n});\n", $result);
    }

    #[Test]
    public function testInsertIntoRouteGroupGuardedByIgnoresTheGuardOutsideAGroupCall(): void
    {
        $source = "<?php\n\nRoute::get('/x', fn () => 1)->middleware('auth:api');\nRoute::middleware('throttle:public')->group(function () {\n});\n";

        $this->assertNull(PhpSourceEditor::insertIntoRouteGroupGuardedBy($source, 'x', 'auth:api'));
    }

    #[Test]
    public function testInsertAfterLastEnumCaseIgnoresSwitchCasesInMethods(): void
    {
        $source = "<?php\n\nenum P: string\n{\n\n    case A = 'a';\n\n    public function label(): string\n    {\n        switch (\$this) {\n            case self::A: return 'A';\n        }\n    }\n\n}\n";

        $result = PhpSourceEditor::insertAfterLastEnumCase($source, "    case C = 'c';\n");

        $this->assertStringContainsString("    case A = 'a';\n    case C = 'c';\n\n    public function label()", (string) $result);
    }

    #[Test]
    public function testInsertAfterLastUseStatementAppendsBelowTheExistingImports(): void
    {
        $source = "<?php\n\nuse App\\Http\\Controllers\\AController;\nuse App\\Http\\Controllers\\BController;\n\nRoute::get('/', []);\n";

        $result = PhpSourceEditor::insertAfterLastUseStatement($source, "use App\\Http\\Controllers\\CController;\n");

        $this->assertStringContainsString(
            "use App\\Http\\Controllers\\BController;\nuse App\\Http\\Controllers\\CController;\n",
            $result
        );
    }

    #[Test]
    public function testInsertAfterLastUseStatementLeavesSourceUnchangedWithoutImports(): void
    {
        $source = "<?php\n\nRoute::get('/', []);\n";

        $this->assertSame($source, PhpSourceEditor::insertAfterLastUseStatement($source, "use A;\n"));
    }

    public function testInsertAfterLastUseStatementIgnoresUseInsideWordsCommentsAndClosures(): void
    {
        $source = "<?php\n\nuse A\\B;\n\nRoute::group(function () use (\$x) {\n    // because\n});\n";

        $result = PhpSourceEditor::insertAfterLastUseStatement($source, "use C\\D;\n");

        $this->assertSame("<?php\n\nuse A\\B;\nuse C\\D;\n\nRoute::group(function () use (\$x) {\n    // because\n});\n", $result);
    }

    public function testInsertAfterLastEnumCasePlacesLinesBelowTheLastCase(): void
    {
        $source = "<?php\n\nenum P: string\n{\n\n    case A = 'a';\n    case B = 'b';\n\n    public static function x(): void\n    {\n    }\n\n}\n";

        $result = PhpSourceEditor::insertAfterLastEnumCase($source, "    case C = 'c';\n");

        $this->assertSame("<?php\n\nenum P: string\n{\n\n    case A = 'a';\n    case B = 'b';\n    case C = 'c';\n\n    public static function x(): void\n    {\n    }\n\n}\n", $result);
    }

    public function testInsertAfterLastEnumCaseReturnsNullWithoutACase(): void
    {
        $this->assertNull(PhpSourceEditor::insertAfterLastEnumCase("<?php\n\nenum P\n{\n}\n", "    case C = 'c';\n"));
    }

}
