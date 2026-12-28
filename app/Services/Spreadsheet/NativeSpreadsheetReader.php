<?php

namespace App\Services\Spreadsheet;

use RuntimeException;
use XMLReader;
use ZipArchive;

class NativeSpreadsheetReader
{
    public const MAX_COLUMNS = 64;

    public const MAX_ROWS = 5000;

    public const MAX_SHARED_STRINGS = 50000;

    public const MAX_CELL_BYTES = 16384;

    private const MAX_ZIP_ENTRIES = 200;

    private const MAX_ENTRY_BYTES = 10 * 1024 * 1024; // 10 MB

    private const MAX_UNCOMPRESSED_BYTES = 20 * 1024 * 1024; // 20 MB

    private const MAX_COMPRESSION_RATIO = 100;

    /**
     * @return list<list<string>>
     */
    public function readRows(string $filePath, string $extension): array
    {
        $ext = strtolower($extension);

        return match ($ext) {
            'csv' => $this->readCsv($filePath),
            'xlsx' => $this->readXlsx($filePath),
            default => throw new RuntimeException("Unsupported spreadsheet format: {$ext}"),
        };
    }

    /**
     * @return list<list<string>>
     */
    private function readCsv(string $filePath): array
    {
        $handle = fopen($filePath, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Unable to open CSV file.');
        }

        try {
            $rows = [];
            $firstLine = true;

            while (($data = fgetcsv($handle, 65536, ',', '"', '')) !== false) {
                if ($firstLine) {
                    $firstLine = false;
                    if (isset($data[0])) {
                        $data[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $data[0]) ?? (string) $data[0];
                    }
                }

                if (count($data) > self::MAX_COLUMNS) {
                    throw new RuntimeException('CSV file exceeds maximum allowed column count.');
                }

                $stringRow = [];
                foreach ($data as $v) {
                    $cell = trim((string) ($v ?? ''));
                    if (strlen($cell) > self::MAX_CELL_BYTES) {
                        throw new RuntimeException('CSV cell exceeds maximum allowed byte length.');
                    }
                    $stringRow[] = $cell;
                }

                if ($this->isRowEmpty($stringRow)) {
                    continue;
                }

                if (count($rows) >= self::MAX_ROWS + 1) {
                    throw new RuntimeException('CSV file exceeds maximum allowed row count.');
                }

                $rows[] = $stringRow;
            }

            return $rows;
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return list<list<string>>
     */
    private function readXlsx(string $filePath): array
    {
        $zip = new ZipArchive;
        if ($zip->open($filePath) !== true) {
            throw new RuntimeException('Invalid or corrupted XLSX file.');
        }

        try {
            $this->guardAgainstZipBomb($zip);

            $totalBytesRead = 0;
            $sharedStrings = [];
            $sharedStringsXml = $this->readZipEntry($zip, 'xl/sharedStrings.xml', $totalBytesRead);
            if ($sharedStringsXml !== null) {
                $sharedStrings = $this->parseSharedStrings($sharedStringsXml);
            }

            $sheetXml = $this->readZipEntry($zip, 'xl/worksheets/sheet1.xml', $totalBytesRead);
            if ($sheetXml === null) {
                throw new RuntimeException('No readable worksheet found in XLSX file.');
            }

            return $this->parseWorksheet($sheetXml, $sharedStrings);
        } finally {
            $zip->close();
        }
    }

    private function guardAgainstZipBomb(ZipArchive $zip): void
    {
        $numFiles = $zip->numFiles;
        if ($numFiles > self::MAX_ZIP_ENTRIES) {
            throw new RuntimeException('XLSX archive exceeds maximum allowed entry count.');
        }

        $totalSize = 0;
        for ($i = 0; $i < $numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if ($stat === false) {
                throw new RuntimeException('Unable to inspect XLSX archive entry metadata.');
            }

            $uncompressed = (int) ($stat['size'] ?? -1);
            $compressed = (int) ($stat['comp_size'] ?? 0);

            if ($uncompressed < 0 || ($compressed <= 0 && $uncompressed > 0)) {
                throw new RuntimeException('XLSX archive contains invalid entry size metadata.');
            }

            if ($uncompressed > self::MAX_ENTRY_BYTES) {
                throw new RuntimeException('XLSX archive entry exceeds maximum allowed uncompressed size.');
            }

            $totalSize += $uncompressed;
            if ($totalSize > self::MAX_UNCOMPRESSED_BYTES) {
                throw new RuntimeException('XLSX archive exceeds maximum allowed uncompressed size.');
            }

            if ($compressed > 0 && ($uncompressed / $compressed) > self::MAX_COMPRESSION_RATIO) {
                throw new RuntimeException('XLSX archive rejected due to suspicious compression ratio.');
            }
        }
    }

    private function readZipEntry(ZipArchive $zip, string $name, int &$totalBytesRead): ?string
    {
        if ($zip->locateName($name) === false) {
            return null;
        }

        $stream = $zip->getStream($name);
        if ($stream === false) {
            throw new RuntimeException("Unable to read '{$name}' from XLSX archive.");
        }

        try {
            $buffer = '';
            $entryBytes = 0;

            while (! feof($stream)) {
                $chunk = fread($stream, 8192);
                if ($chunk === false) {
                    throw new RuntimeException("Failed while streaming '{$name}' from XLSX archive.");
                }

                $chunkLen = strlen($chunk);
                $entryBytes += $chunkLen;
                $totalBytesRead += $chunkLen;

                if ($entryBytes > self::MAX_ENTRY_BYTES) {
                    throw new RuntimeException("XLSX entry '{$name}' exceeds maximum allowed uncompressed size.");
                }

                if ($totalBytesRead > self::MAX_UNCOMPRESSED_BYTES) {
                    throw new RuntimeException('XLSX archive exceeds maximum allowed uncompressed size.');
                }

                $buffer .= $chunk;
            }

            return $buffer;
        } finally {
            fclose($stream);
        }
    }

    /**
     * @return list<string>
     */
    private function parseSharedStrings(string $xml): array
    {
        $prevInternalErrors = libxml_use_internal_errors(true);
        $reader = $this->createSecureXmlReader($xml);

        try {
            $strings = [];
            $inSi = false;
            $inT = false;
            $current = '';

            while ($reader->read()) {
                if ($reader->nodeType === XMLReader::DOC_TYPE) {
                    throw new RuntimeException('DOCTYPE declarations are not permitted in XLSX files.');
                }

                if ($reader->nodeType === XMLReader::ELEMENT) {
                    if ($reader->localName === 'si') {
                        $inSi = true;
                        $current = '';
                    } elseif ($inSi && $reader->localName === 't') {
                        $inT = true;
                    }
                } elseif ($reader->nodeType === XMLReader::TEXT || $reader->nodeType === XMLReader::CDATA) {
                    if ($inSi && $inT) {
                        if (strlen($current) + strlen($reader->value) > self::MAX_CELL_BYTES) {
                            throw new RuntimeException('Shared string exceeds maximum allowed cell byte length.');
                        }
                        $current .= $reader->value;
                    }
                } elseif ($reader->nodeType === XMLReader::END_ELEMENT) {
                    if ($reader->localName === 't') {
                        $inT = false;
                    } elseif ($reader->localName === 'si') {
                        if (count($strings) >= self::MAX_SHARED_STRINGS) {
                            throw new RuntimeException('XLSX shared strings exceed maximum allowed count.');
                        }
                        $strings[] = trim($current);
                        $inSi = false;
                    }
                }
            }

            return $strings;
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($prevInternalErrors);
        }
    }

    /**
     * @param  list<string>  $sharedStrings
     * @return list<list<string>>
     */
    private function parseWorksheet(string $xml, array $sharedStrings): array
    {
        $prevInternalErrors = libxml_use_internal_errors(true);
        $reader = $this->createSecureXmlReader($xml);

        try {
            $rows = [];
            $currentRow = [];
            $currentColIndex = 0;
            $cellType = '';
            $inCell = false;
            $inValue = false;
            $inInlineStr = false;
            $inText = false;
            $cellValue = '';
            $totalExpandedBytes = 0;

            while ($reader->read()) {
                if ($reader->nodeType === XMLReader::DOC_TYPE) {
                    throw new RuntimeException('DOCTYPE declarations are not permitted in XLSX files.');
                }

                if ($reader->nodeType === XMLReader::ELEMENT) {
                    $name = $reader->localName;
                    if ($name === 'row') {
                        $currentRow = [];
                    } elseif ($name === 'c') {
                        $inCell = true;
                        $cellType = (string) $reader->getAttribute('t');
                        $ref = (string) $reader->getAttribute('r');
                        $currentColIndex = $ref !== ''
                            ? $this->columnIndexFromRef($ref)
                            : count($currentRow);
                        if ($currentColIndex >= self::MAX_COLUMNS) {
                            throw new RuntimeException('XLSX worksheet exceeds maximum allowed column count.');
                        }
                        $cellValue = '';
                    } elseif ($inCell && $name === 'v') {
                        $inValue = true;
                    } elseif ($inCell && $name === 'is') {
                        $inInlineStr = true;
                    } elseif ($inCell && $inInlineStr && $name === 't') {
                        $inText = true;
                    }
                } elseif ($reader->nodeType === XMLReader::TEXT || $reader->nodeType === XMLReader::CDATA) {
                    if ($inValue || $inText) {
                        if (strlen($cellValue) + strlen($reader->value) > self::MAX_CELL_BYTES) {
                            throw new RuntimeException('XLSX cell exceeds maximum allowed byte length.');
                        }
                        $cellValue .= $reader->value;
                    }
                } elseif ($reader->nodeType === XMLReader::END_ELEMENT) {
                    $name = $reader->localName;
                    if ($name === 'v') {
                        $inValue = false;
                    } elseif ($name === 't') {
                        $inText = false;
                    } elseif ($name === 'is') {
                        $inInlineStr = false;
                    } elseif ($name === 'c') {
                        while (count($currentRow) < $currentColIndex) {
                            $currentRow[] = '';
                        }

                        $resolved = $cellValue;
                        if ($cellType === 's') {
                            $idx = (int) $cellValue;
                            $resolved = $sharedStrings[$idx] ?? '';
                        } elseif ($cellType === 'b') {
                            $resolved = $cellValue === '1' ? 'true' : 'false';
                        }

                        $resolved = trim($resolved);
                        $cellBytes = strlen($resolved);
                        if ($cellBytes > self::MAX_CELL_BYTES) {
                            throw new RuntimeException('XLSX cell exceeds maximum allowed byte length.');
                        }

                        $totalExpandedBytes += $cellBytes;
                        if ($totalExpandedBytes > self::MAX_UNCOMPRESSED_BYTES) {
                            throw new RuntimeException('XLSX worksheet expanded cell content exceeds maximum allowed size.');
                        }

                        $currentRow[$currentColIndex] = $resolved;
                        $inCell = false;
                    } elseif ($name === 'row') {
                        if (! $this->isRowEmpty($currentRow)) {
                            if (count($rows) >= self::MAX_ROWS + 1) {
                                throw new RuntimeException('XLSX worksheet exceeds maximum allowed row count.');
                            }
                            $rows[] = array_values($currentRow);
                        }
                    }
                }
            }

            return $rows;
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($prevInternalErrors);
        }
    }

    private function createSecureXmlReader(string $xml): XMLReader
    {
        $reader = new XMLReader;
        $flags = LIBXML_NONET;
        if (! $reader->XML($xml, 'UTF-8', $flags)) {
            throw new RuntimeException('Failed to parse XML content in XLSX file.');
        }

        $reader->setParserProperty(XMLReader::SUBST_ENTITIES, false);

        return $reader;
    }

    private function columnIndexFromRef(string $ref): int
    {
        if (preg_match('/^([A-Za-z]+)/', $ref, $matches) !== 1) {
            return 0;
        }

        $letters = strtoupper($matches[1]);
        $len = strlen($letters);
        if ($len > 3) {
            throw new RuntimeException('XLSX column reference exceeds maximum allowed column count.');
        }

        $index = 0;
        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - 64);
        }

        $computed = max(0, $index - 1);
        if ($computed >= self::MAX_COLUMNS) {
            throw new RuntimeException('XLSX column reference exceeds maximum allowed column count.');
        }

        return $computed;
    }

    /**
     * @param  array<int, string>  $row
     */
    private function isRowEmpty(array $row): bool
    {
        foreach ($row as $cell) {
            if ($cell !== '') {
                return false;
            }
        }

        return true;
    }
}
