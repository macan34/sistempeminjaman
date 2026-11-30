<?php
declare(strict_types=1);

/**
 * Native .xlsx generator — pure PHP, no external library.
 * Produces a valid SpreadsheetML (Office Open XML) workbook.
 */
function xlsx_escape(string $v): string
{
    return htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function xlsx_cell_ref(int $col, int $row): string
{
    $letter = '';
    $c = $col;
    while ($c >= 0) {
        $letter = chr(65 + ($c % 26)) . $letter;
        $c = intdiv($c, 26) - 1;
    }
    return $letter . $row;
}

/**
 * Build a single <worksheet> XML string.
 *
 * @param array  $headers   Column header labels
 * @param array  $rows      Array of associative rows; keys must match $headers order or values used positionally
 * @param array  $colWidths Optional column widths (chars). Defaults to 20.
 * @param array  $numCols   Column indices (0-based) that should be formatted as numbers (no quotes)
 * @param array  $dateCols  Column indices formatted as dates
 */
function xlsx_sheet(array $headers, array $dataRows, array $colWidths = [], array $numCols = [], array $dateCols = []): string
{
    $cols = count($headers);
    $totalRows = count($dataRows) + 1; // +1 for header

    $colsXml = '<cols>';
    for ($i = 0; $i < $cols; $i++) {
        $w = $colWidths[$i] ?? 20;
        $colsXml .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $w . '" customWidth="1"/>';
    }
    $colsXml .= '</cols>';

    $rowsXml = '';

    // Header row (style 1 = bold+fill)
    $rowsXml .= '<row r="1">';
    for ($c = 0; $c < $cols; $c++) {
        $ref = xlsx_cell_ref($c, 1);
        $val = xlsx_escape((string) $headers[$c]);
        $rowsXml .= '<c r="' . $ref . '" t="inlineStr" s="1"><is><t>' . $val . '</t></is></c>';
    }
    $rowsXml .= '</row>';

    // Data rows
    foreach ($dataRows as $rIdx => $dataRow) {
        $rNum = $rIdx + 2;
        $rowsXml .= '<row r="' . $rNum . '">';
        $values = array_values($dataRow);
        for ($c = 0; $c < $cols; $c++) {
            $ref = xlsx_cell_ref($c, $rNum);
            $raw = (string) ($values[$c] ?? '');
            if (in_array($c, $numCols, true) && is_numeric($raw) && $raw !== '') {
                $rowsXml .= '<c r="' . $ref . '" s="2"><v>' . xlsx_escape($raw) . '</v></c>';
            } else {
                $rowsXml .= '<c r="' . $ref . '" t="inlineStr"><is><t>' . xlsx_escape($raw) . '</t></is></c>';
            }
        }
        $rowsXml .= '</row>';
    }

    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . $colsXml
        . '<sheetData>' . $rowsXml . '</sheetData>'
        . '<autoFilter ref="A1:' . xlsx_cell_ref($cols - 1, $totalRows) . '"/>'
        . '</worksheet>';
}

/**
 * Build a complete .xlsx binary in memory and return it as a string.
 *
 * @param array $sheets  [ ['name'=>'Sheet1','headers'=>[],'rows'=>[],'widths'=>[],'numCols'=>[]], ... ]
 */
function xlsx_build(array $sheets): string
{
    // Shared styles
    $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="2">'
        . '<font><sz val="10"/><name val="Calibri"/></font>'
        . '<font><sz val="10"/><name val="Calibri"/><b/></font>'
        . '</fonts>'
        . '<fills count="3">'
        . '<fill><patternFill patternType="none"/></fill>'
        . '<fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF2E7D32"/></patternFill></fill>'
        . '</fills>'
        . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="3">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        // style 1 = header: bold font, green fill, white color
        . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
        // style 2 = number
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '</cellXfs>'
        . '</styleSheet>';

    $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
        . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets>';

    $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';

    $sheetFiles = [];
    foreach ($sheets as $i => $sheet) {
        $sheetId = $i + 1;
        $rId = 'rId' . $sheetId;
        $name = xlsx_escape($sheet['name']);
        $workbookXml .= '<sheet name="' . $name . '" sheetId="' . $sheetId . '" r:id="' . $rId . '"/>';
        $wbRels .= '<Relationship Id="' . $rId . '"'
            . ' Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet"'
            . ' Target="worksheets/sheet' . $sheetId . '.xml"/>';
        $sheetXml = xlsx_sheet(
            $sheet['headers'],
            $sheet['rows'],
            $sheet['widths'] ?? [],
            $sheet['numCols'] ?? []
        );
        $sheetFiles['xl/worksheets/sheet' . $sheetId . '.xml'] = $sheetXml;
    }

    $wbRels .= '<Relationship Id="rIdStyles"'
        . ' Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles"'
        . ' Target="styles.xml"/>';
    $wbRels .= '</Relationships>';
    $workbookXml .= '</sheets></workbook>';

    $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
    foreach ($sheets as $i => $sheet) {
        $contentTypes .= '<Override PartName="/xl/worksheets/sheet' . ($i + 1) . '.xml"'
            . ' ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
    }
    $contentTypes .= '</Types>';

    $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1"'
        . ' Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument"'
        . ' Target="xl/workbook.xml"/>'
        . '</Relationships>';

    // Build ZIP in memory
    $tmp = tempnam(sys_get_temp_dir(), 'xlsx_');
    if ($tmp === false) {
        throw new RuntimeException('Tidak dapat membuat file laporan sementara.');
    }

    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Tidak dapat membuka arsip ZIP untuk laporan.');
    }

    $zip->addFromString('[Content_Types].xml', $contentTypes);
    $zip->addFromString('_rels/.rels', $rootRels);
    $zip->addFromString('xl/workbook.xml', $workbookXml);
    $zip->addFromString('xl/styles.xml', $styles);
    $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);
    foreach ($sheetFiles as $path => $xml) {
        $zip->addFromString($path, $xml);
    }
    $zip->close();

    $content = file_get_contents($tmp);
    unlink($tmp);

    if ($content === false) {
        throw new RuntimeException('File laporan tidak dapat dibaca.');
    }
    return $content;
}

function xlsx_send(string $filename, string $content): never
{
    if (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . rawurlencode($filename) . '"');
    header('Content-Length: ' . strlen($content));
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    echo $content;
    exit;
}
