<?php
declare(strict_types=1);

/**
 * Minimal .xlsx writer with no dependencies (no ZipArchive needed).
 * One sheet: a title row, an optional subtitle row, a bold header row, then data rows.
 */
function xlsx_download(string $filename, string $sheetName, array $titleLines, array $headers, array $rows, array $widths = []): void
{
    $x = fn($s) => htmlspecialchars((string)$s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $colName = function (int $i): string {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26) . $s;
        }
        return $s;
    };
    $cell = function (int $c, int $r, $v, int $style = 0) use ($x, $colName): string {
        $ref = $colName($c) . $r;
        $s = $style ? " s=\"$style\"" : '';
        if (is_int($v) || is_float($v)) {
            return "<c r=\"$ref\"$s><v>$v</v></c>";
        }
        return "<c r=\"$ref\" t=\"inlineStr\"$s><is><t xml:space=\"preserve\">" . $x($v) . '</t></is></c>';
    };

    $xml = '';
    $r = 0;
    foreach ($titleLines as $i => $line) {
        $r++;
        $xml .= "<row r=\"$r\">" . $cell(0, $r, $line, $i === 0 ? 2 : 0) . '</row>';
    }
    if ($titleLines) {
        $r++;
    }
    $r++;
    $headerRow = $r;
    $xml .= "<row r=\"$r\">";
    foreach ($headers as $c => $h) {
        $xml .= $cell($c, $r, $h, 1);
    }
    $xml .= '</row>';
    foreach ($rows as $row) {
        $r++;
        $xml .= "<row r=\"$r\">";
        foreach (array_values($row) as $c => $v) {
            $xml .= $cell($c, $r, $v ?? '');
        }
        $xml .= '</row>';
    }
    $cols = '';
    foreach ($headers as $c => $h) {
        $w = $widths[$c] ?? max(12, min(45, mb_strlen((string)$h) + 4));
        $n = $c + 1;
        $cols .= "<col min=\"$n\" max=\"$n\" width=\"$w\" customWidth=\"1\"/>";
    }
    $lastCol = $colName(max(0, count($headers) - 1));
    $filter = $rows ? "<autoFilter ref=\"A$headerRow:$lastCol$r\"/>" : '';
    $pane = "<sheetViews><sheetView workbookViewId=\"0\"><pane ySplit=\"$headerRow\" topLeftCell=\"A" . ($headerRow + 1) . "\" activePane=\"bottomLeft\" state=\"frozen\"/></sheetView></sheetViews>";

    $files = [
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . $x(mb_substr(preg_replace('/[\\\\\/?*\[\]:]/', ' ', $sheetName), 0, 31)) . '" sheetId="1" r:id="rId1"/></sheets>'
            . ($filter ? '<definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">\'' . $x(mb_substr($sheetName, 0, 31)) . "'!\$A\$$headerRow:\$$lastCol\$$r</definedName></definedNames>" : '')
            . '</workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
        'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="3"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><b/><sz val="14"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF1F6F43"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
        'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' . $pane . "<cols>$cols</cols><sheetData>$xml</sheetData>$filter</worksheet>",
    ];

    $zip = zip_store($files);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . str_replace('"', '', $filename) . '"');
    header('Content-Length: ' . strlen($zip));
    header('Cache-Control: no-store');
    echo $zip;
}

/** Build a ZIP archive (stored, no compression) from [name => contents]. */
function zip_store(array $files): string
{
    $out = '';
    $central = '';
    $t = getdate();
    $dosTime = ($t['hours'] << 11) | ($t['minutes'] << 5) | intdiv($t['seconds'], 2);
    $dosDate = (($t['year'] - 1980) << 9) | ($t['mon'] << 5) | $t['mday'];
    foreach ($files as $name => $data) {
        $crc = crc32($data);
        $len = strlen($data);
        $offset = strlen($out);
        $out .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, 0, $dosTime, $dosDate, $crc, $len, $len, strlen($name), 0) . $name . $data;
        $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, 0, $dosTime, $dosDate, $crc, $len, $len, strlen($name), 0, 0, 0, 0, 0, $offset) . $name;
    }
    $n = count($files);
    return $out . $central . pack('VvvvvVVv', 0x06054b50, 0, 0, $n, $n, strlen($central), strlen($out), 0);
}
