<?php

namespace App\Services\Spreadsheet;

use RuntimeException;
use XMLWriter;
use ZipArchive;

class NativeSpreadsheetWriter
{
    /**
     * @param  list<string>  $headers
     * @param  list<list<scalar|null>>  $rows
     */
    public function writeXlsx(array $headers, array $rows, string $sheetName = 'Categories'): string
    {
        $xlsxPath = $this->createTempFile('sparta_xlsx_');

        try {
            $zip = new ZipArchive;
            if ($zip->open($xlsxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Unable to open ZipArchive for XLSX export.');
            }

            try {
                $safeSheetName = preg_replace('/[\\\\\/\?\*\[\]:]/', '', $sheetName) ?: 'Sheet1';
                $safeSheetName = mb_substr($safeSheetName, 0, 31);

                $zip->addFromString('[Content_Types].xml', $this->contentTypesXml());
                $zip->addFromString('_rels/.rels', $this->rootRelsXml());
                $zip->addFromString('xl/workbook.xml', $this->workbookXml($safeSheetName));
                $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelsXml());
                $zip->addFromString('xl/styles.xml', $this->stylesXml());
                $zip->addFromString('xl/worksheets/sheet1.xml', $this->worksheetXml($headers, $rows));
            } finally {
                $zip->close();
            }

            return $xlsxPath;
        } catch (\Throwable $e) {
            if (is_file($xlsxPath)) {
                @unlink($xlsxPath);
            }
            throw $e;
        }
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<scalar|null>>  $rows
     */
    public function writeCsv(array $headers, array $rows): string
    {
        $csvPath = $this->createTempFile('sparta_csv_');

        try {
            $handle = fopen($csvPath, 'wb');
            if ($handle === false) {
                throw new RuntimeException('Unable to open temporary CSV file for writing.');
            }

            try {
                // UTF-8 BOM for Excel compatibility
                fwrite($handle, "\xEF\xBB\xBF");

                fputcsv($handle, array_map(fn (string $h): string => $this->neutralizeFormula($h), $headers), ',', '"', '');

                foreach ($rows as $row) {
                    $safeRow = array_map(function (mixed $cell): string {
                        if ($cell === null) {
                            return '';
                        }
                        if (is_bool($cell)) {
                            return $cell ? 'Yes' : 'No';
                        }

                        return $this->neutralizeFormula((string) $cell);
                    }, $row);

                    fputcsv($handle, $safeRow, ',', '"', '');
                }
            } finally {
                fclose($handle);
            }

            return $csvPath;
        } catch (\Throwable $e) {
            if (is_file($csvPath)) {
                @unlink($csvPath);
            }
            throw $e;
        }
    }

    private function createTempFile(string $prefix): string
    {
        $dir = storage_path('app/private/tmp');
        if (! is_dir($dir) && ! mkdir($dir, 0750, true) && ! is_dir($dir)) {
            throw new RuntimeException('Unable to create temporary export directory.');
        }

        $tempPath = tempnam($dir, $prefix);
        if ($tempPath === false) {
            throw new RuntimeException('Unable to create temporary file for export.');
        }

        return $tempPath;
    }

    private function neutralizeFormula(string $value): string
    {
        if ($value === '') {
            return '';
        }

        $firstChar = mb_substr($value, 0, 1, 'UTF-8');
        if (in_array($firstChar, ['=', '+', '-', '@', "\t", "\r", "\n", '＝', '＋', '－', '＠'], true)) {
            return "'".$value;
        }

        $trimmed = ltrim($value);
        if ($trimmed !== '') {
            $trimmedFirst = mb_substr($trimmed, 0, 1, 'UTF-8');
            if (in_array($trimmedFirst, ['=', '+', '-', '@', '＝', '＋', '－', '＠'], true)) {
                return "'".$value;
            }
        }

        return $value;
    }

    private function contentTypesXml(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
    <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
    <Default Extension="xml" ContentType="application/xml"/>
    <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
    <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
    <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
</Types>
XML;
    }

    private function rootRelsXml(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
    <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>
XML;
    }

    private function workbookXml(string $sheetName): string
    {
        $escaped = htmlspecialchars($sheetName, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        return <<<XML
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
    <sheets>
        <sheet name="{$escaped}" sheetId="1" r:id="rId1"/>
    </sheets>
</workbook>
XML;
    }

    private function workbookRelsXml(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
    <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
    <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
</Relationships>
XML;
    }

    private function stylesXml(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
    <fonts count="2">
        <font><sz val="11"/><name val="Calibri"/></font>
        <font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>
    </fonts>
    <fills count="3">
        <fill><patternFill patternType="none"/></fill>
        <fill><patternFill patternType="gray125"/></fill>
        <fill><patternFill patternType="solid"><fgColor rgb="FF1D4ED8"/></patternFill></fill>
    </fills>
    <borders count="1">
        <border><left/><right/><top/><bottom/><diagonal/></border>
    </borders>
    <cellStyleXfs count="1">
        <xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>
    </cellStyleXfs>
    <cellXfs count="2">
        <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
        <xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>
    </cellXfs>
</styleSheet>
XML;
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<scalar|null>>  $rows
     */
    private function worksheetXml(array $headers, array $rows): string
    {
        $writer = new XMLWriter;
        $writer->openMemory();
        $writer->startDocument('1.0', 'UTF-8', 'yes');
        $writer->startElement('worksheet');
        $writer->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $writer->startElement('sheetData');

        // Header row
        $this->writeRow($writer, 1, $headers, true);

        $rowNum = 2;
        foreach ($rows as $row) {
            $this->writeRow($writer, $rowNum, $row, false);
            $rowNum++;
        }

        $writer->endElement(); // sheetData
        $writer->endElement(); // worksheet
        $writer->endDocument();

        return $writer->outputMemory();
    }

    /**
     * @param  list<scalar|null>  $cells
     */
    private function writeRow(XMLWriter $writer, int $rowNum, array $cells, bool $isHeader): void
    {
        $writer->startElement('row');
        $writer->writeAttribute('r', (string) $rowNum);

        $colIndex = 0;
        foreach ($cells as $cell) {
            $colRef = $this->columnLetter($colIndex).$rowNum;
            $writer->startElement('c');
            $writer->writeAttribute('r', $colRef);
            if ($isHeader) {
                $writer->writeAttribute('s', '1');
            }

            if (is_int($cell) || is_float($cell)) {
                $writer->writeAttribute('t', 'n');
                $writer->writeElement('v', (string) $cell);
            } else {
                $strValue = is_bool($cell) ? ($cell ? 'Yes' : 'No') : (string) ($cell ?? '');
                $safeValue = $this->neutralizeFormula($strValue);
                $writer->writeAttribute('t', 'inlineStr');
                $writer->startElement('is');
                $writer->writeElement('t', $this->sanitizeXmlString($safeValue));
                $writer->endElement();
            }

            $writer->endElement(); // c
            $colIndex++;
        }

        $writer->endElement(); // row
    }

    private function columnLetter(int $index): string
    {
        $letter = '';
        $num = $index + 1;
        while ($num > 0) {
            $mod = ($num - 1) % 26;
            $letter = chr(65 + $mod).$letter;
            $num = intdiv($num - 1, 26);
        }

        return $letter;
    }

    private function sanitizeXmlString(string $value): string
    {
        // Strip invalid XML 1.0 control chars
        return preg_replace('/[^\x{0009}\x{000A}\x{000D}\x{0020}-\x{D7FF}\x{E000}-\x{FFFD}]+/u', '', $value) ?? '';
    }
}
