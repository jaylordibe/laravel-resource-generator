<?php

declare(strict_types=1);

namespace JayLordIbe\LaravelResourceGenerator\Support;

use Illuminate\Support\Str;

/**
 * Validates the model name given on the command line and derives every name the
 * stubs substitute.
 */
final class ModelName
{
    /**
     * A valid model name: starts with a letter, then letters and digits only.
     *
     * Anything else is rejected — the name becomes both a class name and a file
     * path, so separators and dots must never reach it.
     */
    private const string PATTERN = '/^[A-Za-z][A-Za-z0-9]*$/';

    /**
     * Names PHP reads as plain names but reserves for types, so no class may take them.
     *
     * @var list<string>
     */
    private const array RESERVED_TYPE_NAMES = ['bool', 'false', 'float', 'int', 'iterable', 'mixed', 'never', 'null', 'object', 'parent', 'self', 'static', 'string', 'true', 'void'];

    /**
     * Names the generated files cannot take although PHP allows them: the controller extends its
     * namespace's Controller without importing it.
     *
     * @var list<string>
     */
    private const array UNUSABLE_NAMES = ['controller'];

    /**
     * Normalise and validate a raw model name.
     *
     * @return string|null The StudlyCase name, or null when it is unusable.
     */
    public static function resolve(string $modelName): ?string
    {
        // Whitespace only — deliberately not PHP's default charlist, which also
        // strips null bytes and would silently sanitise poisoned input into a
        // name that passes validation.
        $trimmedModelName = trim($modelName, " \t\n\r\x0B");

        if (preg_match(self::PATTERN, $trimmedModelName) !== 1) {
            return null;
        }

        $modelName = Str::studly($trimmedModelName);

        return self::isReservedWord($modelName) || in_array(strtolower($modelName), self::UNUSABLE_NAMES, true) ? null : $modelName;
    }

    /**
     * Whether PHP forbids a name as a class name: a keyword, or a reserved type name.
     */
    private static function isReservedWord(string $name): bool
    {
        // PHP's own tokenizer knows its keywords: anything not read as a plain name is one.
        $token = token_get_all("<?php {$name}")[1] ?? null;

        return ! is_array($token) || $token[0] !== T_STRING || in_array(strtolower($name), self::RESERVED_TYPE_NAMES, true);
    }

    /**
     * Build the stub token map for a model name.
     *
     * @return array<string, string>
     */
    public static function tokens(string $modelName): array
    {
        $modelNameCamelCase = Str::camel($modelName);

        return [
            '{{modelName}}' => $modelName,
            '{{modelNameCamelCase}}' => $modelNameCamelCase,
            '{{modelNameId}}' => "{$modelNameCamelCase}Id",
            '{{modelNameSpaceCase}}' => Str::replace('_', ' ', Str::snake($modelName)),
            '{{modelNameSpaceCasePlural}}' => Str::replace('_', ' ', Str::snake(Str::plural($modelName))),
            '{{tableName}}' => self::tableName($modelName),
            '{{routePrefix}}' => self::routePrefix($modelName),
        ];
    }

    /**
     * The database table name for a model: the one Eloquent derives for it, so the
     * generated model needs no $table.
     */
    public static function tableName(string $modelName): string
    {
        return Str::snake(Str::pluralStudly($modelName));
    }

    /**
     * The kebab-case URL segment for a model's routes.
     */
    public static function routePrefix(string $modelName): string
    {
        return Str::lower(Str::kebab(Str::plural($modelName)));
    }

    /**
     * The permission ability that gates one write on a model, e.g. app_versions.create.
     */
    public static function ability(string $modelName, string $action): string
    {
        return self::tableName($modelName).".{$action}";
    }
}
