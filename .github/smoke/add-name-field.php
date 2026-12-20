<?php

declare(strict_types=1);

/**
 * Adds a required `name` field to the generated Widget the way the README's "Adding fields"
 * tells a developer to, so the smoke exercises validation, mass assignment and the update write.
 *
 * Run from the app root. Every edit must apply exactly once, or the script fails.
 */
$edits = [
    glob('database/migrations/*_create_widgets_table.php')[0] ?? 'missing migration' => [
        "\$table->id();\n" => "\$table->id();\n            \$table->string('name');\n",
    ],
    'app/Models/Widget.php' => ['#[Fillable([])]' => "#[Fillable(['name'])]"],
    'app/Http/Requests/CreateWidgetRequest.php' => ["            //\n" => "            'name' => ['required', 'string', 'max:255'],\n"],
    'app/Http/Requests/UpdateWidgetRequest.php' => ["            //\n" => "            'name' => ['required', 'string', 'max:255'],\n"],
    'app/Http/Resources/WidgetResource.php' => ["'id' => \$this->id,\n" => "'id' => \$this->id,\n            'name' => \$this->name,\n"],
    'database/factories/WidgetFactory.php' => ["            //\n" => "            'name' => fake()->words(2, true),\n"],
    'tests/Feature/WidgetFeatureTest.php' => ["    private function validPayload(): array\n    {\n        return [];" => "    private function validPayload(): array\n    {\n        return ['name' => 'Blue widget'];"],
];

foreach ($edits as $file => $replacements) {
    $source = (string) file_get_contents($file);

    foreach ($replacements as $search => $replace) {
        if (substr_count($source, $search) !== 1) {
            fwrite(STDERR, "{$file}: expected exactly one match for ".json_encode($search)."\n");
            exit(1);
        }

        $source = str_replace($search, $replace, $source);
    }

    file_put_contents($file, $source);
}
