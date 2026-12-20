<?php

declare(strict_types=1);

namespace JayLordIbe\LaravelResourceGenerator\Support;

/**
 * Small, pure text edits applied to PHP source, each leaving it as Pint's laravel preset lays it out.
 */
final class PhpSourceEditor
{
    /**
     * Insert a top-level use statement at its alphabetical position among the existing imports.
     *
     * The comparison is the one Pint's ordered_imports (alpha) uses: case-insensitive, with the
     * namespace separator read as a space. A file with no import gets it below the opening tag.
     *
     * @param  string  $useStatement  A complete line, e.g. "use App\\Http\\Controllers\\FooController;\n".
     */
    public static function insertUseStatementInOrder(string $source, string $useStatement): string
    {
        if (preg_match('/^use ([^;\n]+);/', $useStatement, $newImport) !== 1) {
            return $source;
        }

        if (preg_match_all('/^use ([^;\n]+);[ \t]*\R/m', $source, $imports, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) < 1) {
            return preg_replace('/^<\?php[ \t]*\R(?:\R*declare\([^)]*\);[ \t]*\R)?/', "\$0\n".$useStatement, $source, 1) ?? $source;
        }

        foreach ($imports as $import) {
            if (strcasecmp(self::importSortKey($import[1][0]), self::importSortKey($newImport[1])) > 0) {
                return substr_replace($source, $useStatement, $import[0][1], 0);
            }
        }

        [$lastLine, $lastOffset] = end($imports)[0];

        return substr_replace($source, $useStatement, $lastOffset + strlen($lastLine), 0);
    }

    /**
     * Sort the top-level import block alphabetically, as Pint's ordered_imports (alpha) does.
     *
     * A stub's imports are written in one order, but a model name substituted into them can sort
     * anywhere among the others, so the rendered file is sorted rather than the stub.
     *
     * @return string The source unchanged when it has no contiguous import block.
     */
    public static function sortUseStatements(string $source): string
    {
        if (preg_match('/^(?:use [^;\n]+;[ \t]*\R)+/m', $source, $block, PREG_OFFSET_CAPTURE) !== 1) {
            return $source;
        }

        [$importBlock, $offset] = $block[0];
        preg_match_all('/^use ([^;\n]+);[ \t]*\R/m', $importBlock, $lines, PREG_SET_ORDER);
        usort($lines, static fn (array $first, array $second): int => strcasecmp(self::importSortKey($first[1]), self::importSortKey($second[1])));

        return substr_replace($source, implode('', array_column($lines, 0)), $offset, strlen($importBlock));
    }

    /**
     * The first short name a file both imports and declares, or imports twice, compared as PHP does: case-insensitively.
     *
     * Either one is a compile error ("name is already in use"), which a model name substituted into a stub can cause.
     */
    public static function shortNameClash(string $source): ?string
    {
        preg_match_all('/^use ([^;\n]+);/m', $source, $imports);
        preg_match_all('/^(?:(?:abstract|final|readonly) )*(?:class|interface|trait|enum) (\w+)/m', $source, $declarations);
        $seen = [];

        foreach ([...$declarations[1], ...self::importedNames($imports[1])] as $name) {
            $shortName = preg_match('/\sas\s+(\w+)$/i', $name, $alias) === 1 ? $alias[1] : substr((string) strrchr('\\'.$name, '\\'), 1);

            if (isset($seen[strtolower($shortName)])) {
                return $shortName;
            }

            $seen[strtolower($shortName)] = true;
        }

        return null;
    }

    /**
     * Each name a list of use statement bodies imports, with comma lists and group imports expanded.
     *
     * @param  list<string>  $statements
     * @return list<string>
     */
    private static function importedNames(array $statements): array
    {
        $names = [];

        foreach ($statements as $statement) {
            if (preg_match('/^(.*)\\\\\{(.*)\}\s*$/s', $statement, $group) === 1) {
                foreach (explode(',', $group[2]) as $member) {
                    $names[] = $group[1].'\\'.trim($member);
                }

                continue;
            }

            array_push($names, ...array_map(trim(...), explode(',', $statement)));
        }

        return $names;
    }

    /**
     * Append a statement at the end of a file, one blank line below the code before it.
     */
    public static function appendStatement(string $source, string $statement): string
    {
        return rtrim($source)."\n\n".rtrim($statement)."\n";
    }

    /**
     * The key Pint's ordered_imports compares an imported name by.
     */
    private static function importSortKey(string $importedName): string
    {
        return str_replace('\\', ' ', $importedName);
    }
}
