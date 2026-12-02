<?php

declare(strict_types=1);

namespace Softproidea\PhpHelpers\Tests;

use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PHPUnit\Framework\TestCase;
use Softproidea\PhpHelpers\Excel\SheetReader;
use Softproidea\PhpHelpers\Excel\Text;

final class ExcelTest extends TestCase
{
    public function testClean(): void
    {
        $this->assertSame('a b', Text::clean("  a\u{00A0}b\r\n"));
        $this->assertSame("it's", Text::clean("it\u{2019}s"));
        $this->assertSame('X done', Text::clean("\u{274C} done"));
        $this->assertSame('ab', Text::clean("a\u{FFFD}b"));
        $this->assertSame('', Text::clean(null));
        $this->assertSame('a b c', Text::collapse("a   b\n\tc"));
    }

    public function testTitle(): void
    {
        $this->assertSame('Net profit x', Text::title('net_profit-x'));
        $this->assertSame('Net profit', Text::title('  net_profit '));
        $this->assertSame('Total  [A-B]', Text::title('Total  [A-B]'));
        $this->assertNull(Text::title(null));
        $this->assertSame('A', Text::capitalizeFirst(' a '));
        $this->assertSame('Éclair', Text::capitalizeFirst('éclair'));
        $this->assertSame('  ', Text::capitalizeFirst('  '));
    }

    public function testNumbers(): void
    {
        $this->assertTrue(Text::isNumeric(' 12.5 '));
        $this->assertFalse(Text::isNumeric('1,000'));
        $this->assertFalse(Text::isNumeric(null));
        $this->assertSame(1234.5, Text::toFloat('1,234.50'));
        $this->assertSame(0.0, Text::toFloat('abc'));
        $this->assertSame(0.0, Text::toFloat(null));
        $this->assertSame(0.0, Text::toFloat(true));
        $this->assertSame(1234, Text::parseNumber('1,234'));
        $this->assertSame(1234.5, Text::parseNumber('1,234.5'));
        $this->assertSame('-', Text::parseNumber('-'));
        $this->assertSame('-', Text::parseNumber(''));
        $this->assertSame('n/a', Text::parseNumber('n/a'));

        $this->assertSame('1,234.5', Text::formatAmount('1234.500'));
        $this->assertSame('-1,234,567.89', Text::formatAmount('-1234567.89'));
        $this->assertSame('0', Text::formatAmount('-0.000'));
        $this->assertSame('0.1', Text::formatAmount(0.1));
        $this->assertSame('1,000', Text::formatAmount(1000));
        $this->assertSame('12,345,678,901,234,567,890.123', Text::formatAmount('12345678901234567890.123'));
        $this->assertNull(Text::formatAmount(null));
        $this->assertNull(Text::formatAmount('abc'));

        $this->assertSame('5', Text::numberToString(5.0));
        $this->assertSame('2.34568', Text::numberToString(2.345678));
        $this->assertSame('0', Text::numberToString(-0.0000001));
        $this->assertSame('100000000000000000000', Text::numberToString(1e20));
    }

    public function testTicksPlaceholdersAndSheetNames(): void
    {
        foreach (['√', '✓', '✔', 'v', 'V', 'a', 'Yes', 'y', 'TRUE', ' yes '] as $yes) {
            $this->assertTrue(Text::isTicked($yes), $yes);
        }
        foreach (['no', 'x', '', 'yess', null] as $no) {
            $this->assertFalse(Text::isTicked($no), (string) $no);
        }

        foreach (['As at <DD/MM>', 'Year ended [YEAR]', 'as at', 'AS AT ', 'Balance as at .....', 'month', 'Period M/Y', 'Date ???'] as $bad) {
            $this->assertTrue(Text::hasDatePlaceholder($bad), $bad);
        }
        foreach (['As at 31 December 2025', 'Year ended 2025', '', null] as $good) {
            $this->assertFalse(Text::hasDatePlaceholder($good), (string) $good);
        }

        $this->assertTrue(Text::isAllowedSheetName(' Balance Sheet ', ['balance sheet', 'P&L']));
        $this->assertFalse(Text::isAllowedSheetName('Notes', ['balance sheet']));
        $this->assertFalse(Text::isAllowedSheetName(null, ['x']));
    }

    private function reader(array $options = []): SheetReader
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Data');

        $sheet->setCellValue('A1', 'Company Report');
        $sheet->setCellValue('A3', 'Item');
        $sheet->setCellValue('B3', 'Net Profit');
        $sheet->setCellValue('C3', 'Notes');
        $sheet->setCellValue('A4', 'Revenue');
        $sheet->setCellValue('B4', 1234.5);
        $sheet->setCellValue('A5', 'Rate');
        $sheet->setCellValue('B5', 0.1 + 0.2);
        $sheet->setCellValue('A6', 'Total');
        $sheet->setCellValue('B6', '=B4*2');
        $sheet->setCellValue('A7', 'Broken');
        $sheet->setCellValue('B7', '=1/0');
        $sheet->setCellValue('A8', 'Date');
        $sheet->setCellValue('B8', Date::PHPToExcel(new \DateTime('2026-12-02')));
        $sheet->getStyle('B8')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_DATE_YYYYMMDD);
        $sheet->setCellValue('A9', 'Flag');
        $sheet->setCellValue('B9', true);
        $sheet->setCellValue('A11', 'Section: Assets');
        $sheet->setCellValue('A12', 'Cash');
        $sheet->setCellValue('B12', 99);
        $sheet->setCellValue('A14', 'Section: Liabilities');
        $sheet->setCellValue('E15', 'Label (x)');
        $sheet->setCellValue('E16', 'Below');
        $sheet->setCellValue('A20', '  padded   text ');

        return new SheetReader($sheet, $options);
    }

    public function testReaderValues(): void
    {
        $r = $this->reader();

        $this->assertSame('Company Report', $r->value(0, 0));
        $this->assertSame('1234.5', $r->value(3, 1));
        $this->assertSame('0.3', $r->value(4, 1));
        $this->assertSame('2469', $r->value(5, 1));
        $this->assertSame('ERROR', $r->value(6, 1));
        $this->assertSame('12/02/2026', $r->value(7, 1));
        $this->assertSame('true', $r->value(8, 1));
        $this->assertSame('', $r->value(100, 100));
        $this->assertSame('', $r->value(-1, 0));
        $this->assertSame('padded text', $r->text(19, 0));
        $this->assertSame('', $r->text(50, 50));

        $date = $r->date(7, 1);
        $this->assertSame('2026-12-02', $date?->format('Y-m-d'));
        $this->assertNull($r->date(3, 1));
        $this->assertNull($r->date(100, 100));
    }

    public function testReaderOptions(): void
    {
        $r = $this->reader(['dateFormat' => 'Y-m-d', 'precision' => 1]);
        $this->assertSame('2026-12-02', $r->value(7, 1));
        $this->assertSame('1234.5', $r->value(3, 1));

        $strict = $this->reader(['strict' => true]);
        $this->assertSame('ERROR', $strict->value(6, 1));
    }

    public function testReaderSearching(): void
    {
        $r = $this->reader();

        $this->assertSame(1, $r->findHeaderColumn('net profit'));
        $this->assertSame(1, $r->findColumn('NET'));
        $this->assertSame(-1, $r->findColumn('net', 0, 1));
        $this->assertSame(-1, $r->findHeaderColumn('Cash'));
        $this->assertSame(0, $r->findColumn('item', 0, null, SheetReader::EXACT));
        $this->assertSame(-1, $r->findColumn('ite', 0, null, SheetReader::EXACT));
        $this->assertSame(0, $r->findColumn('Item', 0, null, SheetReader::STARTS_WITH));

        $this->assertSame(10, $r->findRow('assets'));
        $this->assertSame(13, $r->findRow('Liabilities', 11));
        $this->assertSame(-1, $r->findRow('nothing here'));
        $this->assertSame(-1, $r->findRow('Label', 0, 2));
        $this->assertSame(14, $r->findRow('Label'));

        $this->assertSame(10, $r->findSectionStart('Section: Assets', 3));
        $this->assertSame(13, $r->findNextSectionRow(11, 'Section'));
        $this->assertSame($r->lastRow() + 1, $r->findNextSectionRow(14, 'Section'));

        $this->assertSame('Below', $r->valueBelowLabel(10, 'Label (x)', 4));
        $this->assertNull($r->valueBelowLabel(10, 'Missing', 4));
        $this->assertNull($r->valueBelowLabel(15, 'Label (x)', 4), 'label is above the start row');
    }

    public function testRegexSpecialCharactersAreSafe(): void
    {
        $r = $this->reader();

        $this->assertSame(14, $r->findRow('Label (x)'));
        $this->assertSame(-1, $r->findRow('[unclosed'));
        $this->assertSame(-1, $r->findColumn('a(b'));
    }

    public function testRowsAndHeaders(): void
    {
        $r = $this->reader();

        $this->assertTrue($r->isEmptyRow(1));
        $this->assertTrue($r->isEmptyRow(500));
        $this->assertFalse($r->isEmptyRow(3));
        $this->assertSame('Revenue', $r->firstValueInRow(3));
        $this->assertSame('1234.5', $r->firstValueInRow(3, 1));
        $this->assertNull($r->firstValueInRow(1));
        $this->assertSame('NET_PROFIT', $r->columnHeader(1, 2));
        $this->assertSame('COLUMN_5', $r->columnHeader(5, 2));
        $this->assertSame(19, $r->lastRow());
        $this->assertSame(2, $r->lastColumn(2));
    }

    public function testUnknownModeThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->reader()->findColumn('Item', 0, null, 'fuzzy');
    }
}
