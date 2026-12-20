<?php

declare(strict_types=1);

namespace JayLordIbe\LaravelResourceGenerator\Tests\Unit;

use JayLordIbe\LaravelResourceGenerator\Support\PhpSourceEditor;
use PHPUnit\Framework\TestCase;

class PhpSourceEditorTest extends TestCase
{
    public function test_insert_use_statement_in_order_appends_below_the_existing_imports(): void
    {
        $source = "<?php\n\nuse App\\Http\\Controllers\\AController;\nuse App\\Http\\Controllers\\BController;\n\nRoute::get('/', []);\n";

        $result = PhpSourceEditor::insertUseStatementInOrder($source, "use App\\Http\\Controllers\\CController;\n");

        $this->assertStringContainsString("use App\\Http\\Controllers\\BController;\nuse App\\Http\\Controllers\\CController;\n", $result);
    }

    public function test_insert_use_statement_in_order_places_the_import_at_its_sorted_position(): void
    {
        $source = "<?php\n\nuse Illuminate\\Http\\Request;\nuse Illuminate\\Support\\Facades\\Route;\n\nRoute::get('/', []);\n";

        $result = PhpSourceEditor::insertUseStatementInOrder($source, "use App\\Http\\Controllers\\WidgetController;\n");

        $this->assertSame("<?php\n\nuse App\\Http\\Controllers\\WidgetController;\nuse Illuminate\\Http\\Request;\nuse Illuminate\\Support\\Facades\\Route;\n\nRoute::get('/', []);\n", $result);
    }

    public function test_insert_use_statement_in_order_adds_the_first_import_below_the_opening_tag(): void
    {
        $this->assertSame(
            "<?php\n\nuse A;\n\nRoute::get('/', []);\n",
            PhpSourceEditor::insertUseStatementInOrder("<?php\n\nRoute::get('/', []);\n", "use A;\n")
        );
        $this->assertSame(
            "<?php\n\ndeclare(strict_types=1);\n\nuse A;\n\nRoute::get('/', []);\n",
            PhpSourceEditor::insertUseStatementInOrder("<?php\n\ndeclare(strict_types=1);\n\nRoute::get('/', []);\n", "use A;\n")
        );
    }

    public function test_insert_use_statement_in_order_ignores_use_inside_words_comments_and_closures(): void
    {
        $source = "<?php\n\nuse A\\B;\n\nRoute::group(function () use (\$x) {\n    // because\n});\n";

        $result = PhpSourceEditor::insertUseStatementInOrder($source, "use C\\D;\n");

        $this->assertSame("<?php\n\nuse A\\B;\nuse C\\D;\n\nRoute::group(function () use (\$x) {\n    // because\n});\n", $result);
    }

    public function test_sort_use_statements_orders_the_import_block_as_pint_does(): void
    {
        $source = "<?php\n\nnamespace App;\n\nuse App\\Http\\Requests\\CreateAppleRequest;\nuse App\\Http\\Requests\\UpdateAppleRequest;\nuse App\\Http\\Requests\\AppleFilterRequest;\nuse Illuminate\\Http\\Response;\n\nclass X\n{\n}\n";

        $this->assertSame(
            "<?php\n\nnamespace App;\n\nuse App\\Http\\Requests\\AppleFilterRequest;\nuse App\\Http\\Requests\\CreateAppleRequest;\nuse App\\Http\\Requests\\UpdateAppleRequest;\nuse Illuminate\\Http\\Response;\n\nclass X\n{\n}\n",
            PhpSourceEditor::sortUseStatements($source)
        );
    }

    public function test_short_name_clash_finds_a_name_imported_and_declared_or_imported_twice(): void
    {
        $this->assertSame('Response', PhpSourceEditor::shortNameClash("<?php\n\nuse App\\Models\\Response;\nuse Illuminate\\Http\\Response;\n\nclass ResponseController\n{\n}\n"));
        $this->assertSame('Model', PhpSourceEditor::shortNameClash("<?php\n\nuse Illuminate\\Database\\Eloquent\\Model;\n\nclass Model extends Model\n{\n}\n"));
        $this->assertSame('user', PhpSourceEditor::shortNameClash("<?php\n\nuse App\\Models\\User;\nuse App\\Models\\user;\n"));
        $this->assertSame('ReportController', PhpSourceEditor::shortNameClash("<?php\n\nuse App\\Http\\Controllers\\Api\\{ReportController, UserController};\nuse App\\Http\\Controllers\\ReportController;\n"));
        $this->assertSame('Route', PhpSourceEditor::shortNameClash("<?php\n\nuse App\\Route, Illuminate\\Support\\Facades\\Route;\n"));
        $this->assertNull(PhpSourceEditor::shortNameClash("<?php\n\nuse App\\Http\\Controllers\\Api\\{ReportController as ApiReportController};\nuse App\\Http\\Controllers\\ReportController;\n"));
        $this->assertNull(PhpSourceEditor::shortNameClash("<?php\n\nuse App\\Models\\User;\nuse Other\\User as OtherUser;\n\nfinal class UserTest\n{\n}\n"));
    }

    public function test_append_statement_leaves_one_blank_line_and_a_final_newline(): void
    {
        $this->assertSame("<?php\n\nfoo();\n\nbar();\n", PhpSourceEditor::appendStatement("<?php\n\nfoo();\n\n\n", "bar();\n"));
    }
}
