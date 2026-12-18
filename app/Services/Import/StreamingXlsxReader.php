<?php

namespace App\Services\Import;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use SimpleXMLElement;
use XMLReader;
use ZipArchive;

/**
 * Pembaca XLSX berbasis streaming (ZipArchive + XMLReader) agar buku kerja berkapasitas besar
 * (puluhan ribu baris dan banyak sheet) tetap hemat memori (< 20 MB) tanpa membangun objek sel PhpSpreadsheet.
 */
final class StreamingXlsxReader
{
    private const MAIN_NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const REL_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const PKG_REL_NS = 'http://schemas.openxmlformats.org/package/2006/relationships';

    public function isValidXlsx(string $path): bool
    {
        if (! class_exists(ZipArchive::class) || ! is_file($path)) {
            return false;
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            return false;
        }

        $hasWorkbook = $zip->locateName('xl/workbook.xml') !== false;
        $zip->close();

        return $hasWorkbook;
    }

    /**
     * Mengembalikan peta nama sheet => jalur entri XML di dalam arsip XLSX sesuai urutan workbook.
     *
     * @return array<string, string>
     */
    public function listSheetEntries(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('Berkas Excel tidak dapat dibuka atau rusak.');
        }

        try {
            $workbookXml = $zip->getFromName('xl/workbook.xml');
            $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');

            if (! is_string($workbookXml) || ! is_string($relsXml)) {
                throw new \RuntimeException('Struktur berkas Excel tidak valid (workbook tidak ditemukan).');
            }

            $relsElement = new SimpleXMLElement($relsXml, LIBXML_NONET);
            $relTargets = [];
            $relNs = in_array(self::PKG_REL_NS, $relsElement->getDocNamespaces(true), true)
                ? self::PKG_REL_NS
                : null;

            foreach ($this->nsChildren($relsElement, $relNs) as $rel) {
                if ($rel->getName() !== 'Relationship') {
                    continue;
                }
                $id = $this->attr($rel, 'Id');
                $target = $this->attr($rel, 'Target');
                if ($id !== '' && $target !== '') {
                    $relTargets[$id] = $this->normalizeZipEntryPath($target);
                }
            }

            $wbElement = new SimpleXMLElement($workbookXml, LIBXML_NONET);
            $wbNs = $this->detectMainNamespace($wbElement);
            $wbMain = $this->nsChildren($wbElement, $wbNs);
            $sheets = [];
            if (isset($wbMain->sheets)) {
                foreach ($this->nsChildren($wbMain->sheets, $wbNs)->sheet as $sheet) {
                    $name = $this->attr($sheet, 'name');
                    $rAttrs = $sheet->attributes(self::REL_NS);
                    $relId = (string) ($rAttrs['id'] ?? $this->attr($sheet, 'id'));
                    if ($name !== '' && $relId !== '' && isset($relTargets[$relId])) {
                        $sheets[$name] = $relTargets[$relId];
                    }
                }
            }

            return $sheets;
        } finally {
            $zip->close();
        }
    }

    /**
     * Mengalirkan setiap baris tidak kosong dari satu worksheet ke callback `fn (int $rowNumber, array $rawCells): void`.
     *
     * @param  callable(int, array<int, mixed>): void  $onRow
     */
    public function streamRows(string $path, string $entryPath, callable $onRow): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('Berkas Excel tidak dapat dibuka atau rusak.');
        }

        $tmpStrings = null;
        $tmpSheet = null;

        try {
            if ($zip->locateName($entryPath) === false) {
                throw new \RuntimeException('Worksheet target tidak ditemukan di dalam berkas Excel.');
            }

            $sharedStrings = [];
            if ($zip->locateName('xl/sharedStrings.xml') !== false) {
                $tmpStrings = $this->extractEntryToTemp($zip, 'xl/sharedStrings.xml', 'xlsx_ss_');
                $sharedStrings = $this->readSharedStrings($tmpStrings);
                @unlink($tmpStrings);
                $tmpStrings = null;
            }

            $tmpSheet = $this->extractEntryToTemp($zip, $entryPath, 'xlsx_sh_');
        } finally {
            $zip->close();
            if ($tmpStrings !== null) {
                @unlink($tmpStrings);
            }
        }

        $reader = new XMLReader;
        if (! $reader->open($tmpSheet, null, LIBXML_NONET | LIBXML_COMPACT)) {
            @unlink($tmpSheet);
            throw new \RuntimeException('Gagal membaca data worksheet dari berkas Excel.');
        }

        try {
            $fallbackRow = 0;

            while ($reader->read()) {
                if ($reader->nodeType !== XMLReader::ELEMENT || $reader->localName !== 'row') {
                    continue;
                }

                $fallbackRow++;
                $rAttr = $reader->getAttribute('r');
                $rowNumber = ($rAttr !== null && is_numeric($rAttr)) ? (int) $rAttr : $fallbackRow;
                $fallbackRow = $rowNumber;

                $rowXml = $reader->readOuterXML();
                if ($rowXml === '') {
                    continue;
                }

                $rowElement = new SimpleXMLElement($rowXml, LIBXML_NONET);
                $rowNs = $this->detectMainNamespace($rowElement);
                $rawCells = [];
                $hasAnyValue = false;
                $nextColIndex = 1;

                foreach ($this->nsChildren($rowElement, $rowNs)->c as $cell) {
                    $ref = $this->attr($cell, 'r');
                    if ($ref !== '' && preg_match('/^([A-Z]+)/i', $ref, $colMatch) === 1) {
                        $colIndex = Coordinate::columnIndexFromString(strtoupper($colMatch[1]));
                    } else {
                        $colIndex = $nextColIndex;
                    }
                    $nextColIndex = $colIndex + 1;

                    $value = $this->decodeCellElement($cell, $sharedStrings, $rowNs);
                    $rawCells[$colIndex] = $value;

                    if (is_bool($value) || (is_scalar($value) && trim((string) $value) !== '')) {
                        $hasAnyValue = true;
                    }
                }

                if (! $hasAnyValue) {
                    continue;
                }

                $onRow($rowNumber, $rawCells);
            }
        } finally {
            $reader->close();
            @unlink($tmpSheet);
        }
    }

    /**
     * @return list<string>
     */
    private function readSharedStrings(string $xmlPath): array
    {
        $strings = [];
        $reader = new XMLReader;
        if (! $reader->open($xmlPath, null, LIBXML_NONET | LIBXML_COMPACT)) {
            return $strings;
        }

        try {
            while ($reader->read()) {
                if ($reader->nodeType !== XMLReader::ELEMENT || $reader->localName !== 'si') {
                    continue;
                }

                $siXml = $reader->readOuterXML();
                if ($siXml === '') {
                    $strings[] = '';

                    continue;
                }

                $si = new SimpleXMLElement($siXml, LIBXML_NONET);
                $siNs = $this->detectMainNamespace($si);
                $siMain = $this->nsChildren($si, $siNs);
                $text = '';
                if (isset($siMain->t)) {
                    $text = (string) $siMain->t;
                } elseif (isset($siMain->r)) {
                    foreach ($siMain->r as $run) {
                        $text .= (string) ($this->nsChildren($run, $siNs)->t ?? '');
                    }
                }

                $strings[] = $text;
            }
        } finally {
            $reader->close();
        }

        return $strings;
    }

    /**
     * @param  list<string>  $sharedStrings
     */
    private function decodeCellElement(SimpleXMLElement $cell, array $sharedStrings, ?string $mainNs = null): mixed
    {
        $type = $this->attr($cell, 't');
        $cellMain = $this->nsChildren($cell, $mainNs);
        $rawValue = isset($cellMain->v) ? (string) $cellMain->v : null;

        if ($type === 's') {
            return $rawValue !== null ? ($sharedStrings[(int) $rawValue] ?? '') : '';
        }

        if ($type === 'inlineStr') {
            if (! isset($cellMain->is)) {
                return '';
            }
            $isMain = $this->nsChildren($cellMain->is, $mainNs);
            if (isset($isMain->t)) {
                return (string) $isMain->t;
            }
            $text = '';
            if (isset($isMain->r)) {
                foreach ($isMain->r as $run) {
                    $text .= (string) ($this->nsChildren($run, $mainNs)->t ?? '');
                }
            }

            return $text;
        }

        if ($type === 'str' || $type === 'e') {
            return $rawValue ?? '';
        }

        if ($type === 'b') {
            return $rawValue === '1';
        }

        if ($rawValue === null || $rawValue === '') {
            return null;
        }

        if (preg_match('/^-?\d+$/', $rawValue) === 1) {
            $intVal = (int) $rawValue;
            if ((string) $intVal === $rawValue) {
                return $intVal;
            }
        }

        if (is_numeric($rawValue)) {
            return (float) $rawValue;
        }

        return $rawValue;
    }

    private function attr(SimpleXMLElement $element, string $name): string
    {
        $attrs = $element->attributes();

        return (string) ($attrs[$name] ?? '');
    }

    private function detectMainNamespace(SimpleXMLElement $element): ?string
    {
        $namespaces = $element->getDocNamespaces(true);

        return in_array(self::MAIN_NS, $namespaces, true) ? self::MAIN_NS : null;
    }

    private function nsChildren(SimpleXMLElement $element, ?string $namespace): SimpleXMLElement
    {
        return $namespace !== null ? $element->children($namespace) : $element->children();
    }

    private function extractEntryToTemp(ZipArchive $zip, string $entryPath, string $prefix): string
    {
        $stream = $zip->getStream($entryPath);
        if (! is_resource($stream)) {
            throw new \RuntimeException("Gagal membuka entri {$entryPath} pada berkas Excel.");
        }

        $tmp = tempnam(sys_get_temp_dir(), $prefix);
        if ($tmp === false) {
            fclose($stream);
            throw new \RuntimeException('Gagal membuat berkas sementara untuk pembacaan Excel.');
        }

        $out = fopen($tmp, 'wb');
        if (! is_resource($out)) {
            fclose($stream);
            @unlink($tmp);
            throw new \RuntimeException('Gagal menulis berkas sementara untuk pembacaan Excel.');
        }

        try {
            stream_copy_to_stream($stream, $out);
        } finally {
            fclose($out);
            fclose($stream);
        }

        return $tmp;
    }

    private function normalizeZipEntryPath(string $target): string
    {
        $clean = str_replace('\\', '/', trim($target));
        $clean = ltrim($clean, '/');

        while (str_starts_with($clean, '../')) {
            $clean = substr($clean, 3);
        }

        if (! str_starts_with($clean, 'xl/')) {
            $clean = 'xl/'.ltrim($clean, '/');
        }

        return $clean;
    }
}
