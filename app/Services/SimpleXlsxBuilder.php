<?php

namespace App\Services;

class SimpleXlsxBuilder
{
    /**
     * Bangun binary konten file .xlsx (Office Open XML) valid tanpa membutuhkan ext-zip.
     *
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, string|int|float|null>>  $rows
     */
    public function build(array $headers, array $rows, string $sheetName = 'Presensi Mentor'): string
    {
        $safeSheetName = $this->sanitizeSheetName($sheetName);

        $files = [
            '[Content_Types].xml' => $this->contentTypesXml(),
            '_rels/.rels' => $this->rootRelsXml(),
            'xl/workbook.xml' => $this->workbookXml($safeSheetName),
            'xl/_rels/workbook.xml.rels' => $this->workbookRelsXml(),
            'xl/styles.xml' => $this->stylesXml(),
            'xl/worksheets/sheet1.xml' => $this->worksheetXml($headers, $rows),
        ];

        return $this->buildZip($files);
    }

    private function sanitizeSheetName(string $name): string
    {
        // Excel melarang karakter \ / ? * : [ ] dan panjang maksimal 31 karakter
        $clean = preg_replace('/[\\\\\/\?\*\:\[\]]/', ' ', $name) ?? 'Sheet1';
        $clean = trim($clean);

        if ($clean === '') {
            $clean = 'Sheet1';
        }

        return mb_substr($clean, 0, 31);
    }

    private function escapeXml(string $value): string
    {
        // Hapus karakter kontrol XML 1.0 ilegal (kecuali tab, LF, CR)
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value) ?? '';

        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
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

    private function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
    }

    private function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private function workbookXml(string $sheetName): string
    {
        $escapedName = $this->escapeXml($sheetName);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'
            .'<sheet name="'.$escapedName.'" sheetId="1" r:id="rId1"/>'
            .'</sheets>'
            .'</workbook>';
    }

    private function workbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    private function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2">'
            .'<font><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="3">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFE2E8F0"/><bgColor indexed="64"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border>'
            .'<left style="thin"><color rgb="FFCBD5E1"/></left>'
            .'<right style="thin"><color rgb="FFCBD5E1"/></right>'
            .'<top style="thin"><color rgb="FFCBD5E1"/></top>'
            .'<bottom style="thin"><color rgb="FFCBD5E1"/></bottom>'
            .'<diagonal/>'
            .'</border>'
            .'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="2">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';
    }

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, string|int|float|null>>  $rows
     */
    private function worksheetXml(array $headers, array $rows): string
    {
        $colCount = count($headers);
        $maxLengths = [];

        foreach ($headers as $colIndex => $header) {
            $maxLengths[$colIndex] = mb_strlen((string) $header);
        }

        foreach ($rows as $row) {
            foreach (array_values($row) as $colIndex => $cellValue) {
                $len = mb_strlen((string) ($cellValue ?? ''));
                if (! isset($maxLengths[$colIndex]) || $len > $maxLengths[$colIndex]) {
                    $maxLengths[$colIndex] = $len;
                }
            }
        }

        $colsXml = '';
        if ($colCount > 0) {
            $colsXml .= '<cols>';
            for ($i = 0; $i < $colCount; $i++) {
                $width = min(max(($maxLengths[$i] ?? 10) + 4, 8), 55);
                $colNum = $i + 1;
                $colsXml .= '<col min="'.$colNum.'" max="'.$colNum.'" width="'.$width.'" customWidth="1"/>';
            }
            $colsXml .= '</cols>';
        }

        $sheetData = '<sheetData>';

        // Baris 1: Header (style s="1" = bold + background abu-abu muda + border)
        $sheetData .= '<row r="1">';
        foreach ($headers as $colIndex => $header) {
            $cellRef = $this->columnLetter($colIndex).'1';
            $sheetData .= '<c r="'.$cellRef.'" t="inlineStr" s="1"><is><t xml:space="preserve">'.$this->escapeXml((string) $header).'</t></is></c>';
        }
        $sheetData .= '</row>';

        // Baris 2 dst.: Data (style s="0" = normal + border)
        $rowNum = 2;
        foreach ($rows as $row) {
            $sheetData .= '<row r="'.$rowNum.'">';
            foreach (array_values($row) as $colIndex => $value) {
                $cellRef = $this->columnLetter($colIndex).$rowNum;
                if (is_int($value) || is_float($value)) {
                    $sheetData .= '<c r="'.$cellRef.'" s="0"><v>'.$value.'</v></c>';
                } else {
                    $text = $this->escapeXml((string) ($value ?? ''));
                    $sheetData .= '<c r="'.$cellRef.'" t="inlineStr" s="0"><is><t xml:space="preserve">'.$text.'</t></is></c>';
                }
            }
            $sheetData .= '</row>';
            $rowNum++;
        }

        $sheetData .= '</sheetData>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .$colsXml
            .$sheetData
            .'</worksheet>';
    }

    /**
     * Buat arsip ZIP standar (PKZIP 2.0) dengan kompresi DEFLATE via zlib (tanpa ext-zip).
     *
     * @param  array<string, string>  $files
     */
    private function buildZip(array $files): string
    {
        $localData = '';
        $centralDirectory = '';
        $offset = 0;
        $entryCount = 0;

        $useDeflate = function_exists('gzdeflate');

        foreach ($files as $fileName => $content) {
            $fileNameLength = strlen($fileName);
            $uncompressedLength = strlen($content);
            $crc = crc32($content) & 0xFFFFFFFF;

            if ($useDeflate) {
                $compressed = gzdeflate($content, 6);
                $compressionMethod = 8; // DEFLATE
            } else {
                $compressed = $content;
                $compressionMethod = 0; // STORE
            }

            $compressedLength = strlen($compressed);

            // Local file header (30 bytes + filename)
            $localHeader = pack(
                'VvvvvvVVVvv',
                0x04034B50,          // Local file header signature (PK\x03\x04)
                20,                  // Version needed to extract (2.0)
                0x0800,              // General purpose bit flag (UTF-8 filename)
                $compressionMethod,  // Compression method
                0,                   // File last modification time
                0,                   // File last modification date
                $crc,                // CRC-32
                $compressedLength,   // Compressed size
                $uncompressedLength, // Uncompressed size
                $fileNameLength,     // File name length
                0                    // Extra field length
            );

            $localData .= $localHeader.$fileName.$compressed;

            // Central directory file header (46 bytes + filename)
            $centralDirectory .= pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014B50,          // Central file header signature (PK\x01\x02)
                20,                  // Version made by
                20,                  // Version needed to extract
                0x0800,              // General purpose bit flag (UTF-8)
                $compressionMethod,  // Compression method
                0,                   // File last modification time
                0,                   // File last modification date
                $crc,                // CRC-32
                $compressedLength,   // Compressed size
                $uncompressedLength, // Uncompressed size
                $fileNameLength,     // File name length
                0,                   // Extra field length
                0,                   // File comment length
                0,                   // Disk number start
                0,                   // Internal file attributes
                0,                   // External file attributes
                $offset              // Relative offset of local header
            ).$fileName;

            $offset = strlen($localData);
            $entryCount++;
        }

        $centralDirLength = strlen($centralDirectory);

        // End of central directory record (22 bytes)
        $eocd = pack(
            'VvvvvVVv',
            0x06054B50,        // End of central dir signature (PK\x05\x06)
            0,                 // Number of this disk
            0,                 // Disk where central directory starts
            $entryCount,       // Total entries on this disk
            $entryCount,       // Total entries
            $centralDirLength, // Size of central directory
            $offset,           // Offset of start of central directory
            0                  // Comment length
        );

        return $localData.$centralDirectory.$eocd;
    }
}
