<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Reads and writes the rows of a plan's csv file.
 *
 * The file is meant to be opened in a spreadsheet, which runs any cell that
 * starts like a formula - and names and comments come from anonymous
 * visitors. Such text is written with a leading apostrophe, which reading the
 * file takes off again.
 */
class Csv
{
    /**
     * Where a cell may start, followed by what makes it a formula. Besides
     * the start of the value itself that is every semicolon, tab and line
     * break: a spreadsheet in a language that separates cells by semicolon
     * (German, for one) ignores our quoting and splits the value there.
     */
    private const string CELL_START = '(^|[;\t\r\n])';

    private const string FORMULA = '(?=[\'" ]*[=+\-@])';

    /**
     * @param  resource  $file
     * @param  array<array-key, mixed>  $row
     */
    public static function write($file, array $row): void
    {
        // no escape character: PHP's default leaves the quote in \" as it is,
        // where every other reader takes it for the end of the cell
        fputcsv($file, self::replace('/'.self::CELL_START.self::FORMULA.'/', "$1'", $row), escape: '');
    }

    /**
     * @param  resource  $file
     * @return array<array-key, mixed>|false false at the end of the file
     */
    public static function read($file): array|false
    {
        $row = fgetcsv($file, escape: '');

        return $row === false ? false : self::replace('/'.self::CELL_START."'".self::FORMULA.'/', '$1', $row);
    }

    /**
     * @param  array<array-key, mixed>  $row
     * @return array<array-key, mixed>
     */
    private static function replace(string $pattern, string $replacement, array $row): array
    {
        return array_map(
            fn (mixed $value): mixed => is_string($value) ? preg_replace($pattern, $replacement, $value) : $value,
            $row,
        );
    }
}
