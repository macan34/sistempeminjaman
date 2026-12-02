<?php
declare(strict_types=1);

function receipt_pdf_rgb(array $color, string $operator = 'rg'): string
{
    $channels = array_map(
        static fn(int $channel): string => number_format($channel / 255, 3, '.', ''),
        $color
    );
    return implode(' ', $channels) . ' ' . $operator;
}

function receipt_pdf_rect(
    int $x,
    int $top,
    int $width,
    int $height,
    array $fill,
    ?array $stroke = null
): string {
    $y = 842 - $top - $height;
    if ($stroke === null) {
        return receipt_pdf_rgb($fill) . "\n{$x} {$y} {$width} {$height} re f\n";
    }

    return receipt_pdf_rgb($fill) . "\n"
        . receipt_pdf_rgb($stroke, 'RG') . "\n"
        . "0.7 w\n{$x} {$y} {$width} {$height} re B\n";
}

function receipt_pdf_line(int $x1, int $top1, int $x2, int $top2, array $color, float $width = 1): string
{
    $y1 = 842 - $top1;
    $y2 = 842 - $top2;
    return receipt_pdf_rgb($color, 'RG') . "\n"
        . number_format($width, 2, '.', '') . " w\n"
        . "{$x1} {$y1} m {$x2} {$y2} l S\n";
}

function receipt_pdf_text(
    int $x,
    int $top,
    string $text,
    int $size = 9,
    array $color = [35, 54, 44],
    string $font = 'F1'
): string {
    $encoded = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
    if ($encoded === false) {
        $encoded = preg_replace('/[^\x20-\x7E]/', '?', $text) ?? '';
    }
    $baseline = 842 - $top - $size;

    return receipt_pdf_rgb($color) . "\n"
        . "BT /{$font} {$size} Tf 1 0 0 1 {$x} {$baseline} Tm <"
        . strtoupper(bin2hex($encoded))
        . "> Tj ET\n";
}

function receipt_pdf_wrap(string $text, int $width): array
{
    $text = trim(preg_replace('/\s+/', ' ', $text) ?? '');
    if ($text === '') {
        return [];
    }

    return explode("\n", wordwrap($text, $width, "\n", true));
}

function receipt_pdf_date(?string $value, bool $includeTime = false): string
{
    if ($value === null || trim($value) === '') {
        return '-';
    }

    $timestamp = strtotime($value);
    if ($timestamp === false) {
        return $value;
    }

    return date($includeTime ? 'd/m/Y H:i' : 'd/m/Y', $timestamp);
}

function receipt_pdf_object_stream(array $pageStreams): string
{
    $objects = [];
    $pageIds = [];
    $nextId = 3;
    foreach ($pageStreams as $stream) {
        $pageIds[] = $nextId;
        $contentId = $nextId + 1;
        $objects[$nextId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] '
            . '/Resources << /Font << /F1 5 0 R /F2 6 0 R >> >> '
            . '/Contents ' . $contentId . ' 0 R >>';
        $objects[$contentId] = '<< /Length ' . strlen($stream) . " >>\nstream\n"
            . $stream . "\nendstream";
        $nextId += 2;
    }

    $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
    $objects[2] = '<< /Type /Pages /Kids ['
        . implode(' ', array_map(static fn(int $id): string => $id . ' 0 R', $pageIds))
        . '] /Count ' . count($pageIds) . ' >>';
    $objects[5] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
    $objects[6] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
    ksort($objects);

    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objects as $id => $object) {
        $offsets[$id] = strlen($pdf);
        $pdf .= $id . " 0 obj\n" . $object . "\nendobj\n";
    }

    $xrefOffset = strlen($pdf);
    $objectCount = max(array_keys($objects));
    $pdf .= "xref\n0 " . ($objectCount + 1) . "\n";
    $pdf .= "0000000000 65535 f \n";
    for ($id = 1; $id <= $objectCount; $id++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$id] ?? 0);
    }
    $pdf .= "trailer\n<< /Size " . ($objectCount + 1) . " /Root 1 0 R >>\n"
        . "startxref\n{$xrefOffset}\n%%EOF";

    return $pdf;
}

function build_receipt_pdf(array $receipt): string
{
    $dark = [23, 63, 45];
    $green = [37, 127, 83];
    $ink = [35, 54, 44];
    $muted = [103, 119, 109];
    $line = [220, 230, 223];
    $soft = [247, 250, 248];
    $white = [255, 255, 255];
    $statusColors = [
        'menunggu' => [[255, 242, 211], [139, 94, 15]],
        'disetujui' => [[222, 243, 230], [35, 112, 69]],
        'ditolak' => [[255, 230, 228], [154, 57, 51]],
        'dikembalikan' => [[224, 239, 249], [47, 98, 128]],
    ];

    $status = (string) $receipt['status'];
[$statusFill, $statusInk] = $statusColors[$status] ?? [[235, 239, 236], $muted];    $statusLabel = strtoupper(str_replace('_', ' ', $status));

    $content = receipt_pdf_rect(0, 0, 595, 842, $white);
    $content .= receipt_pdf_rect(0, 0, 595, 180, $dark);
    $content .= receipt_pdf_rect(44, 36, 44, 44, [46, 139, 94]);
    $content .= receipt_pdf_text(53, 48, 'PA', 16, $white, 'F2');
    $content .= receipt_pdf_text(101, 42, 'PINJAM.ASSET', 16, $white, 'F2');
    $content .= receipt_pdf_text(101, 65, 'SISTEM PEMINJAMAN PERALATAN', 7, [206, 225, 214]);
    $content .= receipt_pdf_rect(424, 36, 127, 54, [39, 84, 62]);
    $content .= receipt_pdf_text(437, 47, 'ID TRANSAKSI', 7, [206, 225, 214], 'F2');
    $content .= receipt_pdf_text(437, 65, '#' . (string) $receipt['id_peminjaman'], 14, $white, 'F2');
    $content .= receipt_pdf_text(44, 111, 'BUKTI TRANSAKSI PEMINJAMAN', 17, $white, 'F2');
    $content .= receipt_pdf_text(44, 139, 'Ringkasan peminjaman, unit barang, dan informasi pengembalian.', 8, [206, 225, 214]);
    $content .= receipt_pdf_rect(424, 112, 127, 25, $statusFill);
    $content .= receipt_pdf_text(434, 120, $statusLabel, 8, $statusInk, 'F2');

    $content .= receipt_pdf_text(44, 197, 'DIBUAT PADA', 7, $muted, 'F2');
    $content .= receipt_pdf_text(44, 210, receipt_pdf_date((string) $receipt['tgl_pengajuan'], true), 9, $ink, 'F2');
    $content .= receipt_pdf_text(315, 197, 'DIPROSES OLEH', 7, $muted, 'F2');
    $content .= receipt_pdf_text(315, 210, (string) ($receipt['nama_petugas'] ?: 'Belum ditetapkan'), 9, $ink, 'F2');

    $content .= receipt_pdf_rect(44, 232, 247, 124, $soft, $line);
    $content .= receipt_pdf_rect(304, 232, 247, 124, $soft, $line);
    $content .= receipt_pdf_text(60, 248, 'PEMINJAM', 7, $green, 'F2');
    $borrowerLines = receipt_pdf_wrap((string) $receipt['nama_lengkap'], 38);
    foreach (array_slice($borrowerLines, 0, 2) as $index => $lineText) {
        $content .= receipt_pdf_text(60, 267 + ($index * 14), $lineText, 11, $ink, 'F2');
    }
    $content .= receipt_pdf_text(60, 300, 'Akun: ' . (string) $receipt['username'], 8, $muted);
    $content .= receipt_pdf_text(60, 319, 'ID peminjam: ' . (string) $receipt['id_user'], 8, $muted);

    $content .= receipt_pdf_text(320, 248, 'PERALATAN', 7, $green, 'F2');
    $toolLines = receipt_pdf_wrap((string) $receipt['nama_alat'], 38);
    foreach (array_slice($toolLines, 0, 2) as $index => $lineText) {
        $content .= receipt_pdf_text(320, 267 + ($index * 14), $lineText, 11, $ink, 'F2');
    }
    $content .= receipt_pdf_text(320, 300, 'Kode: ' . (string) $receipt['kode_alat'] . '  |  ' . (string) $receipt['nama_kategori'], 8, $muted);
    $content .= receipt_pdf_text(320, 319, 'Jumlah: ' . (string) $receipt['jumlah'] . ' unit', 8, $muted);

    $content .= receipt_pdf_text(44, 379, 'JADWAL TRANSAKSI', 8, $green, 'F2');
    $content .= receipt_pdf_line(58, 406, 537, 406, $line, 1.2);
    $timeline = [
        ['Pengajuan', receipt_pdf_date((string) $receipt['tgl_pengajuan'])],
        ['Tanggal pinjam', receipt_pdf_date((string) $receipt['tgl_pinjam'])],
        ['Batas kembali', receipt_pdf_date((string) $receipt['tgl_kembali_rencana'])],
        ['Kembali aktual', receipt_pdf_date($receipt['tgl_kembali'] !== null ? (string) $receipt['tgl_kembali'] : null)],
    ];
    $timelineXs = [44, 176, 308, 440];
    foreach ($timeline as $index => [$label, $date]) {
        $x = $timelineXs[$index];
        $content .= receipt_pdf_rect($x + 10, 401, 10, 10, $index < 3 || $receipt['tgl_kembali'] !== null ? $green : $line);
        $content .= receipt_pdf_text($x, 421, $label, 7, $muted);
        $content .= receipt_pdf_text($x, 435, $date, 8, $ink, 'F2');
    }

    $barcodes = trim((string) ($receipt['kode_barcodes'] ?? ''));
    $barcodeText = $barcodes !== '' ? $barcodes : 'Tidak ada barcode unit yang terhubung.';
    $barcodeLines = receipt_pdf_wrap($barcodeText, 96);
    $barcodeTop = 466;
    $barcodeHeight = 35 + (max(1, count($barcodeLines)) * 11);
    $content .= receipt_pdf_rect(44, $barcodeTop, 507, $barcodeHeight, $soft, $line);
    $content .= receipt_pdf_text(60, $barcodeTop + 12, 'BARCODE UNIT', 7, $green, 'F2');
    foreach ($barcodeLines as $index => $lineText) {
        $content .= receipt_pdf_text(60, $barcodeTop + 25 + ($index * 11), $lineText, 7, $ink);
    }

    $returnTop = $barcodeTop + $barcodeHeight + 15;
    $content .= receipt_pdf_rect(44, $returnTop, 507, 87, $white, $line);
    $content .= receipt_pdf_text(60, $returnTop + 15, 'INFORMASI PENGEMBALIAN', 7, $green, 'F2');
    $returnFields = [
        ['Tanggal', receipt_pdf_date($receipt['tgl_kembali'] !== null ? (string) $receipt['tgl_kembali'] : null)],
        ['Kondisi', (string) ($receipt['kondisi_kembali'] ?: '-')],
        ['Terlambat', $receipt['hari_terlambat'] !== null ? (string) $receipt['hari_terlambat'] . ' hari' : '-'],
        ['Denda', $receipt['denda'] !== null ? 'Rp ' . number_format((float) $receipt['denda'], 0, ',', '.') : '-'],
    ];
    foreach ($returnFields as $index => [$label, $value]) {
        $x = 60 + ($index * 122);
        $content .= receipt_pdf_text($x, $returnTop + 38, $label, 7, $muted);
        $content .= receipt_pdf_text($x, $returnTop + 56, $value, 9, $index === 3 && $receipt['denda'] !== null ? $green : $ink, 'F2');
    }

    $notes = trim((string) ($receipt['catatan'] ?? ''));
    if ($notes !== '') {
        $noteTop = $returnTop + 103;
        $noteLines = receipt_pdf_wrap($notes, 96);
        $noteHeight = 28 + (count($noteLines) * 11);
        $content .= receipt_pdf_rect(44, $noteTop, 507, $noteHeight, [250, 251, 250], $line);
        $content .= receipt_pdf_text(60, $noteTop + 11, 'CATATAN TRANSAKSI', 7, $green, 'F2');
        foreach ($noteLines as $index => $lineText) {
            $content .= receipt_pdf_text(60, $noteTop + 23 + ($index * 11), $lineText, 7, $ink);
        }
        $signatureTop = max(730, $noteTop + $noteHeight + 12);
    } else {
        $signatureTop = max(730, $returnTop + 103);
    }

    $signatureTop = min($signatureTop, 755);
    $content .= receipt_pdf_rect(44, $signatureTop, 247, 64, $soft, $line);
    $content .= receipt_pdf_rect(304, $signatureTop, 247, 64, $soft, $line);
    $content .= receipt_pdf_text(60, $signatureTop + 13, 'PEMINJAM', 7, $muted, 'F2');
    $content .= receipt_pdf_text(320, $signatureTop + 13, 'PETUGAS', 7, $muted, 'F2');
    $content .= receipt_pdf_line(60, $signatureTop + 39, 275, $signatureTop + 39, $line);
    $content .= receipt_pdf_line(320, $signatureTop + 39, 535, $signatureTop + 39, $line);
    $content .= receipt_pdf_text(60, $signatureTop + 45, (string) $receipt['nama_lengkap'], 7, $ink);
    $staffName = $receipt['nama_petugas_kembali'] ?: $receipt['nama_petugas'] ?: 'Belum ditetapkan';
    $content .= receipt_pdf_text(320, $signatureTop + 45, (string) $staffName, 7, $ink);
    $content .= receipt_pdf_text(44, 832, 'PINJAM.ASSET  |  Dokumen dibuat otomatis dari sistem peminjaman alat.', 7, $muted);

    return receipt_pdf_object_stream([$content]);
}

function send_receipt_pdf(PDO $pdo, int $loanId): never
{
    $receipt = loan_receipt_record($pdo, $loanId);
    if (!$receipt) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Struk transaksi tidak ditemukan.');
    }

    $pdf = build_receipt_pdf($receipt);
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="pinjam_asset_transaksi_' . $loanId . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo $pdf;
    exit;
}
