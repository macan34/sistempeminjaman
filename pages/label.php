<?php
if (!defined('ADMIN_PAGE_RENDER')) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../includes/barcode.php';

/** @var \PDO $pdo */
global $pdo;

$singleId = (int) ($_GET['id'] ?? 0);
$idsRaw   = trim((string) ($_GET['ids'] ?? ''));
$query    = trim((string) ($_GET['q'] ?? ''));
$size     = (string) ($_GET['size'] ?? 'md');
if (!in_array($size, ['sm', 'md', 'lg'], true)) {
    $size = 'md';
}

// Mode: semua unit (per unit barcode) ATAU cetak sejumlah salinan tetap
$mode = (string) ($_GET['mode'] ?? 'unit');
if (!in_array($mode, ['unit', 'copies'], true)) {
    $mode = 'unit';
}
$copiesParam = max(1, min(50, (int) ($_GET['copies'] ?? 1) ?: 1));

$selectedIds = [];
if ($singleId > 0) {
    $selectedIds = [$singleId];
} elseif ($idsRaw !== '') {
    foreach (explode(',', $idsRaw) as $part) {
        $idVal = (int) trim($part);
        if ($idVal > 0) {
            $selectedIds[] = $idVal;
        }
    }
    $selectedIds = array_values(array_unique($selectedIds));
}

// ----- ambil data -----
if ($mode === 'unit') {
    // Mode utama: satu kartu label PER unit fisik, barcode unik dari alat_unit
    $sql = 'SELECT u.id_unit, u.kode_barcode, u.status AS unit_status,
                   a.id_alat, a.nama_alat, a.kode_alat,
                   k.nama_kategori
            FROM alat_unit u
            JOIN alat a ON a.id_alat = u.id_alat
            JOIN kategori k ON k.id_kategori = a.id_kategori';
    $params = [];
    if ($selectedIds) {
        $phs = [];
        foreach ($selectedIds as $idx => $idVal) {
            $key = 'id' . $idx;
            $phs[]        = ':' . $key;
            $params[$key] = $idVal;
        }
        $sql .= ' WHERE a.id_alat IN (' . implode(',', $phs) . ')';
    } elseif ($query !== '') {
        $sql .= ' WHERE (a.nama_alat LIKE :q1 OR a.kode_alat LIKE :q2 OR u.kode_barcode LIKE :q3 OR k.nama_kategori LIKE :q4)';
        $params = array_fill_keys(['q1', 'q2', 'q3', 'q4'], '%' . $query . '%');
    }
    $sql .= ' ORDER BY a.nama_alat ASC, a.kode_alat ASC, u.id_unit ASC';
    $units = rows($pdo, $sql, $params);

    // Hitung alat_unit.kode_barcode tidak ada → berarti tabel belum ada / belum di-seed → tampilkan pesan
    $hasAllatUnit = (bool) $pdo->query("SHOW TABLES LIKE 'alat_unit'")->fetchColumn();
    $totalLabels  = count($units);
    $labelRows    = $units; // tiap row = 1 label
} else {
    // Mode copies: pakai barcode dari kolom alat.barcode, cetak sejumlah $copiesParam
    $sql = 'SELECT a.*, k.nama_kategori FROM alat a JOIN kategori k ON k.id_kategori = a.id_kategori';
    $params = [];
    if ($selectedIds) {
        $phs = [];
        foreach ($selectedIds as $idx => $idVal) {
            $key = 'id' . $idx;
            $phs[]        = ':' . $key;
            $params[$key] = $idVal;
        }
        $sql .= ' WHERE a.id_alat IN (' . implode(',', $phs) . ')';
    } elseif ($query !== '') {
        $sql .= ' WHERE a.nama_alat LIKE :q1 OR a.kode_alat LIKE :q2 OR a.barcode LIKE :q3 OR k.nama_kategori LIKE :q4';
        $params = array_fill_keys(['q1', 'q2', 'q3', 'q4'], '%' . $query . '%');
    }
    $sql .= ' ORDER BY a.nama_alat ASC, a.kode_alat ASC';
    $tools       = rows($pdo, $sql, $params);
    $totalLabels = count($tools) * $copiesParam;
    $units       = [];
    $labelRows   = [];
    foreach ($tools as $tool) {
        for ($c = 0; $c < $copiesParam; $c++) {
            $labelRows[] = [
                'kode_barcode'  => $tool['barcode'] ?: $tool['kode_alat'],
                'nama_alat'     => $tool['nama_alat'],
                'kode_alat'     => $tool['kode_alat'],
                'nama_kategori' => $tool['nama_kategori'],
                'unit_status'   => null,
                'id_unit'       => null,
            ];
        }
    }
    $hasAllatUnit = true;
}

$barHeight = $size === 'sm' ? 36 : ($size === 'lg' ? 60 : 48);
?>
<div class="label-page">
    <div class="panel label-controls">
        <div class="label-controls-head">
            <div>
                <span class="section-kicker">BARCODE LABEL PRINT</span>
                <h2>Cetak Label Scanner <span class="count-pill"><?= h($totalLabels) ?></span></h2>
                <p>Setiap unit fisik memiliki <strong>barcode unik sendiri</strong> (berbeda meskipun alat sejenis), diambil dari tabel <code>alat_unit</code>.</p>
            </div>
            <div class="intro-actions">
                <a class="button secondary" href="index.php?page=alat">Kembali ke Master Alat</a>
                <?php if ($labelRows): ?>
                    <button class="button primary" type="button" onclick="window.print()">Cetak Label</button>
                <?php endif; ?>
            </div>
        </div>

        <form method="get" class="label-filter-form">
            <input type="hidden" name="page" value="label">
            <?php if ($singleId > 0): ?>
                <input type="hidden" name="id" value="<?= h($singleId) ?>">
            <?php elseif ($selectedIds): ?>
                <input type="hidden" name="ids" value="<?= h(implode(',', $selectedIds)) ?>">
            <?php else: ?>
                <label>Cari produk
                    <input name="q" value="<?= h($query) ?>" placeholder="Nama, kode, barcode, kategori">
                </label>
            <?php endif; ?>
            <label>Mode cetak
                <select name="mode">
                    <option value="unit" <?= $mode === 'unit' ? 'selected' : '' ?>>Per unit (barcode unik tiap fisik)</option>
                    <option value="copies" <?= $mode === 'copies' ? 'selected' : '' ?>>Jumlah salinan tetap</option>
                </select>
            </label>
            <?php if ($mode === 'copies'): ?>
                <label>Salinan per produk
                    <select name="copies">
                        <?php foreach ([1, 2, 3, 5, 10] as $opt): ?>
                            <option value="<?= $opt ?>" <?= $copiesParam === $opt ? 'selected' : '' ?>><?= $opt ?> label</option>
                        <?php endforeach; ?>
                    </select>
                </label>
            <?php endif; ?>
            <label>Ukuran label
                <select name="size">
                    <option value="sm" <?= $size === 'sm' ? 'selected' : '' ?>>Kecil (Stiker Ringkas)</option>
                    <option value="md" <?= $size === 'md' ? 'selected' : '' ?>>Sedang (Standar)</option>
                    <option value="lg" <?= $size === 'lg' ? 'selected' : '' ?>>Besar (Mudah Dipindai)</option>
                </select>
            </label>
            <button class="button secondary" type="submit">Terapkan</button>
            <?php if ($selectedIds || $query !== ''): ?>
                <a class="button secondary" href="index.php?page=label">Tampilkan semua</a>
            <?php endif; ?>
        </form>
    </div>

    <?php if (!$hasAllatUnit): ?>
        <div class="panel alert info">
            Tabel barcode per unit (<code>alat_unit</code>) belum dibuat. Silakan muat ulang halaman utama untuk membuatnya secara otomatis.
        </div>
    <?php elseif (!$labelRows): ?>
        <div class="panel empty">Tidak ada unit barcode yang cocok. Pastikan stok alat &gt; 0.</div>
    <?php else: ?>
        <div class="label-grid label-size-<?= h($size) ?>">
            <?php foreach ($labelRows as $row):
                $scanCode = (string) $row['kode_barcode'];
                $svg      = render_code128_svg($scanCode, $barHeight);
                $unitNo   = $row['id_unit'] ?? null;
            ?>
                <article class="label-card">
                    <div class="label-card-top">
                        <span class="label-brand">PINJAM.ASSET</span>
                        <span class="label-category"><?= h($row['nama_kategori']) ?></span>
                    </div>
                    <h3 class="label-name"><?= h($row['nama_alat']) ?></h3>
                    <div class="label-barcode"><?= $svg ?></div>
                    <div class="label-code-row">
                        <code class="label-unique-code"><?= h($scanCode) ?></code>
                        <?php if ($unitNo): ?>
                            <small class="label-subcode">Unit #<?= h($unitNo) ?> · <?= h($row['kode_alat']) ?></small>
                        <?php elseif ($row['kode_alat'] !== $scanCode): ?>
                            <small class="label-subcode">Kode: <?= h($row['kode_alat']) ?></small>
                        <?php endif; ?>
                    </div>
                    <?php if ($mode === 'unit' && isset($row['unit_status']) && $row['unit_status'] === 'dipinjam'): ?>
                        <div class="label-status-badge">🔒 Sedang dipinjam</div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
