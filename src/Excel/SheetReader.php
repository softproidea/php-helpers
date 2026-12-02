<?php

declare(strict_types=1);

namespace Softproidea\PhpHelpers\Excel;

use DateTimeImmutable;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Search and read helpers for one worksheet. Requires phpoffice/phpspreadsheet.
 *
 * Rows and columns are zero-based in this class (row 0 is Excel row 1, column 0 is column A),
 * and "not found" is always -1 or null.
 */
final class SheetReader
{
    public const EXACT = 'exact';
    public const STARTS_WITH = 'starts_with';
    public const CONTAINS = 'contains';

    private const ERROR_VALUES = ['#NULL!', '#DIV/0!', '#VALUE!', '#REF!', '#NAME?', '#NUM!', '#N/A', '#GETTING_DATA'];

    private string $dateFormat;
    private int $precision;
    private bool $strict;

    /**
     * @param array{dateFormat?:string, precision?:int, strict?:bool} $options
     *   dateFormat  PHP date format for date cells (default "m/d/Y")
     *   precision   decimals kept for numbers (default 5)
     *   strict      throw \RuntimeException on unreadable cells instead of returning "ERROR" (default false)
     */
    public function __construct(private readonly Worksheet $sheet, array $options = [])
    {
        $this->dateFormat = $options['dateFormat'] ?? 'm/d/Y';
        $this->precision = $options['precision'] ?? 5;
        $this->strict = $options['strict'] ?? false;
    }

    public function sheet(): Worksheet
    {
        return $this->sheet;
    }

    // ---------------------------------------------------------------- reading cells

    /**
     * The cell as Excel shows it (number formats applied), with whitespace cleaned up. Empty string if the cell is missing.
     */
    public function text(int $row, int $col): string
    {
        return Text::collapse($this->display($row, $col));
    }

    /**
     * The cell's value as a clean string: dates use the configured format, numbers are rounded and printed
     * without scientific notation, booleans are "true"/"false", formulas are calculated, and Excel errors
     * (#DIV/0!, #N/A, ...) become "ERROR".
     *
     * @throws \RuntimeException in strict mode, when the cell cannot be read
     */
    public function value(int $row, int $col): string
    {
        $cell = $this->cell($row, $col);
        if ($cell === null) {
            return '';
        }

        try {
            if ($cell->getDataType() === DataType::TYPE_ERROR) {
                return 'ERROR';
            }

            $isFormula = $cell->isFormula();
            $value = $isFormula ? $cell->getCalculatedValue() : $cell->getValue();

            while (is_array($value)) {
                $value = reset($value);
            }

            if (is_bool($value)) {
                return $value ? 'true' : 'false';
            }

            if (is_int($value) || is_float($value)) {
                if (!$isFormula && Date::isDateTime($cell)) {
                    return Date::excelToDateTimeObject($value)->format($this->dateFormat);
                }

                return Text::numberToString((float) $value, $this->precision);
            }

            $string = Text::clean($value === null ? '' : (string) $value);

            return in_array(strtoupper($string), self::ERROR_VALUES, true) ? 'ERROR' : $string;
        } catch (\Throwable $e) {
            if ($this->strict) {
                throw new \RuntimeException(sprintf(
                    '%s (row %d, column %d, sheet "%s")',
                    $e->getMessage(),
                    $row + 1,
                    $col + 1,
                    $this->sheet->getTitle()
                ), 0, $e);
            }

            return 'ERROR';
        }
    }

    /**
     * The cell as a date, or null if it is empty or not date-formatted.
     */
    public function date(int $row, int $col): ?DateTimeImmutable
    {
        $cell = $this->cell($row, $col);
        if ($cell === null || !is_numeric($cell->getValue()) || !Date::isDateTime($cell)) {
            return null;
        }

        return DateTimeImmutable::createFromMutable(Date::excelToDateTimeObject((float) $cell->getValue()));
    }

    /**
     * Header text for a column, upper-cased with underscores ("Net Profit" gives "NET_PROFIT"),
     * or "COLUMN_<n>" when the header cell is empty.
     */
    public function columnHeader(int $col, int $headerRow = 0): string
    {
        $header = trim($this->display($headerRow, $col));

        return $header !== '' ? strtoupper(str_replace(' ', '_', $header)) : 'COLUMN_' . $col;
    }

    public function isEmptyRow(int $row): bool
    {
        for ($col = 0, $last = $this->lastColumn($row); $col <= $last; $col++) {
            if (trim($this->display($row, $col)) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * First non-empty value in a row from $startCol onwards, or null.
     */
    public function firstValueInRow(int $row, int $startCol = 0): ?string
    {
        for ($col = $startCol, $last = $this->lastColumn($row); $col <= $last; $col++) {
            $value = trim($this->display($row, $col));
            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    // ---------------------------------------------------------------- searching

    /**
     * Column index of the first cell matching $text, scanning rows $fromRow to $toRow left to right. -1 if none.
     * Matching is case-insensitive and ignores surrounding spaces.
     */
    public function findColumn(string $text, int $fromRow = 0, ?int $toRow = null, string $mode = self::CONTAINS): int
    {
        $found = $this->scan($text, $fromRow, $toRow, 0, null, $mode);

        return $found === null ? -1 : $found[1];
    }

    /**
     * Same as findColumn() but only looks at the first rows where headers live (default rows 0 to 5).
     */
    public function findHeaderColumn(string $text, int $headerRows = 5, string $mode = self::CONTAINS): int
    {
        return $this->findColumn($text, 0, $headerRows, $mode);
    }

    /**
     * Row index of the first cell matching $text, scanning from $fromRow. Limit the search to columns
     * 0 to $maxCol with $maxCol. -1 if none.
     */
    public function findRow(string $text, int $fromRow = 0, ?int $maxCol = null, string $mode = self::CONTAINS): int
    {
        $found = $this->scan($text, $fromRow, null, 0, $maxCol, $mode);

        return $found === null ? -1 : $found[0];
    }

    /**
     * Row where a named section starts (the first row with a cell containing the section name). -1 if none.
     */
    public function findSectionStart(string $sectionName, int $maxCol): int
    {
        return $this->findRow($sectionName, 0, $maxCol, self::CONTAINS);
    }

    /**
     * Row of the first cell in column $col (default A) that starts with $prefix, from $startRow.
     * When nothing matches, returns the row after the last row, so it can serve as an exclusive end.
     */
    public function findNextSectionRow(int $startRow, string $prefix, int $col = 0): int
    {
        for ($row = max(0, $startRow), $last = $this->lastRow(); $row <= $last; $row++) {
            if (str_starts_with($this->value($row, $col), $prefix)) {
                return $row;
            }
        }

        return $this->lastRow() + 1;
    }

    /**
     * Find a label cell in column $col (within 10 rows of $startRow) and return the value directly below it.
     */
    public function valueBelowLabel(int $startRow, string $label, int $col): ?string
    {
        $last = min($this->lastRow(), $startRow + 10);

        for ($row = $startRow; $row <= $last; $row++) {
            if ($this->cell($row, $col) === null || trim($this->display($row, $col)) !== $label) {
                continue;
            }

            if ($this->cell($row + 1, $col) !== null) {
                return $this->value($row + 1, $col);
            }
        }

        return null;
    }

    // ---------------------------------------------------------------- sheet bounds

    /**
     * Index of the last row that holds data (0 for an empty sheet).
     */
    public function lastRow(): int
    {
        return max(0, $this->sheet->getHighestDataRow() - 1);
    }

    /**
     * Index of the last column that holds data on a given row (0 for an empty row).
     */
    public function lastColumn(int $row): int
    {
        return Coordinate::columnIndexFromString($this->sheet->getHighestDataColumn($row + 1)) - 1;
    }

    // ---------------------------------------------------------------- internals

    private function cell(int $row, int $col): ?Cell
    {
        if ($row < 0 || $col < 0) {
            return null;
        }

        $coordinate = [$col + 1, $row + 1];

        return $this->sheet->cellExists($coordinate) ? $this->sheet->getCell($coordinate) : null;
    }

    private function display(int $row, int $col): string
    {
        $cell = $this->cell($row, $col);
        if ($cell === null) {
            return '';
        }

        try {
            return (string) $cell->getFormattedValue();
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * @return array{0:int, 1:int}|null [row, col] of the first match
     */
    private function scan(string $needle, int $fromRow, ?int $toRow, int $fromCol, ?int $toCol, string $mode): ?array
    {
        $needle = mb_strtolower(trim($needle));
        $lastRow = min($toRow ?? PHP_INT_MAX, $this->lastRow());

        for ($row = max(0, $fromRow); $row <= $lastRow; $row++) {
            $lastCol = min($toCol ?? PHP_INT_MAX, $this->lastColumn($row));

            for ($col = $fromCol; $col <= $lastCol; $col++) {
                $text = mb_strtolower(trim($this->display($row, $col)));

                if ($text !== '' && self::matches($text, $needle, $mode)) {
                    return [$row, $col];
                }
            }
        }

        return null;
    }

    private static function matches(string $text, string $needle, string $mode): bool
    {
        return match ($mode) {
            self::EXACT => $text === $needle,
            self::STARTS_WITH => str_starts_with($text, $needle),
            self::CONTAINS => str_contains($text, $needle),
            default => throw new \InvalidArgumentException("Unknown match mode: $mode"),
        };
    }
}
