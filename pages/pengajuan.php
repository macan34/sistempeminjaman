<?php
if (!defined('ADMIN_PAGE_RENDER')) {
    http_response_code(404);
    exit;
}

/** @var \PDO $pdo */
global $pdo;
$userId = (int) $_SESSION['admin_id'];
$availableUnits = rows(
    $pdo,
    "SELECT u.id_unit, u.id_alat, u.kode_barcode, a.nama_alat, a.kode_alat,
            a.kondisi, k.nama_kategori
     FROM alat_unit u
     JOIN alat a ON a.id_alat = u.id_alat
     JOIN kategori k ON k.id_kategori = a.id_kategori
     WHERE u.status = 'tersedia' AND u.id_peminjaman IS NULL
       AND a.stok > 0 AND a.kondisi <> 'rusak berat'
       AND NOT EXISTS (
           SELECT 1
           FROM peminjaman active_loan
           WHERE active_loan.id_alat = a.id_alat
             AND active_loan.status IN ('menunggu','disetujui')
             AND (SELECT COUNT(*) FROM alat_unit assigned WHERE assigned.id_peminjaman = active_loan.id_peminjaman) < active_loan.jumlah
       )
     ORDER BY a.nama_alat, u.kode_barcode"
);
$availableTools = [];
foreach ($availableUnits as $unit) {
    $toolId = (int) $unit['id_alat'];
    if (!isset($availableTools[$toolId])) {
        $availableTools[$toolId] = [
            'nama_alat' => $unit['nama_alat'],
            'kode_alat' => $unit['kode_alat'],
            'jumlah_barcode' => 0,
        ];
    }
    $availableTools[$toolId]['jumlah_barcode']++;
}
$loans = rows(
    $pdo,
    "SELECT p.id_peminjaman, p.jumlah, p.tgl_pengajuan, p.tgl_pinjam,
            p.tgl_kembali_rencana, p.status, p.catatan,
            a.nama_alat, a.kode_alat, r.tgl_kembali, r.denda,
            units.kode_barcodes
     FROM peminjaman p
     JOIN alat a ON a.id_alat = p.id_alat
     LEFT JOIN pengembalian r ON r.id_peminjaman = p.id_peminjaman
     LEFT JOIN (
         SELECT id_peminjaman, GROUP_CONCAT(kode_barcode ORDER BY id_unit SEPARATOR ', ') AS kode_barcodes
         FROM alat_unit
         WHERE id_peminjaman IS NOT NULL
         GROUP BY id_peminjaman
     ) units ON units.id_peminjaman = p.id_peminjaman
     WHERE p.id_user = :user
     ORDER BY p.tgl_pengajuan DESC",
    ['user' => $userId]
);
?>
<div class="page-intro">
    <div>
        <span class="section-kicker">LAYANAN PEMINJAM</span>
        <h2>Ajukan peminjaman alat</h2>
        <p>Kirim permohonan dan pantau keputusan petugas dari akun Anda.</p>
    </div>
</div>

<div class="panel form-panel">
    <div class="panel-heading">
        <div>
            <span class="section-kicker">ALAT TERSEDIA</span>
            <h2>Pilih alat dan barcode</h2>
            <small class="muted"><?= h(count($availableTools)) ?> jenis alat · <?= h(count($availableUnits)) ?> barcode tersedia</small>
        </div>
    </div>
    <?php if (!$availableUnits): ?>
        <p class="empty">Belum ada unit alat dengan barcode yang tersedia untuk diajukan.</p>
    <?php else: ?>
        <form method="post" class="form-stack compact-form">
            <?php form_token(); ?>
            <input type="hidden" name="action" value="submit_loan">
            <input type="hidden" name="return_page" value="pengajuan">
            <label>Alat
                <select name="id_alat" data-loan-tool required>
                    <option value="">Pilih alat</option>
                    <?php foreach ($availableTools as $toolId => $tool): ?>
                        <option value="<?= h($toolId) ?>">
                            <?= h($tool['nama_alat']) ?> · <?= h($tool['kode_alat']) ?> (<?= h($tool['jumlah_barcode']) ?> barcode tersedia)
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Scan barcode <span class="muted">opsional · scan lalu tekan Enter</span>
                <input type="text" data-loan-barcode-scan autocomplete="off" placeholder="Fokuskan scanner di sini">
            </label>
            <small class="muted" data-loan-barcode-feedback role="status" aria-live="polite"></small>
            <label>Barcode unit <span class="muted">satu barcode per pengajuan</span>
                <select name="id_unit" data-loan-barcode required disabled>
                    <option value="">Pilih alat terlebih dahulu</option>
                    <?php foreach ($availableTools as $toolId => $tool): ?>
                        <optgroup label="<?= h($tool['nama_alat'] . ' · ' . $tool['kode_alat']) ?>" data-tool-id="<?= h($toolId) ?>" hidden>
                            <?php foreach ($availableUnits as $unit): ?>
                                <?php if ((int) $unit['id_alat'] === (int) $toolId): ?>
                                    <option value="<?= h($unit['id_unit']) ?>"><?= h($unit['kode_barcode']) ?></option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
            </label>
            <div class="field-row">
                <label>Tanggal pinjam
                    <input name="tgl_pinjam" type="date" value="<?= h(date('Y-m-d')) ?>" required>
                </label>
                <label>Rencana kembali
                    <input name="tgl_kembali_rencana" type="date" value="<?= h(date('Y-m-d', strtotime('+1 day'))) ?>" required>
                </label>
            </div>
            <label>Catatan <span class="muted">opsional</span>
                <input name="catatan" maxlength="255" placeholder="Tujuan atau keterangan peminjaman">
            </label>
            <button class="button primary" type="submit">Kirim pengajuan</button>
        </form>
    <?php endif; ?>
</div>

<div class="panel table-panel">
    <div class="panel-toolbar">
        <div><h2>Riwayat pengajuan saya</h2><span><?= h(count($loans)) ?> transaksi</span></div>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr><th>ID / diajukan</th><th>Alat / barcode</th><th>Periode</th><th>Status</th><th>Catatan petugas / denda</th></tr>
            </thead>
            <tbody>
                <?php foreach ($loans as $loan): ?>
                    <tr>
                        <td><strong>#<?= h($loan['id_peminjaman']) ?></strong><small><?= h($loan['tgl_pengajuan']) ?></small></td>
                        <td><?= h($loan['nama_alat']) ?><small><?= h($loan['kode_alat']) ?> · <?= h($loan['jumlah']) ?> unit<?= $loan['kode_barcodes'] ? ' · ' . h($loan['kode_barcodes']) : '' ?></small></td>
                        <td><?= h($loan['tgl_pinjam']) ?><small>Rencana kembali <?= h($loan['tgl_kembali_rencana']) ?><?= $loan['tgl_kembali'] ? ' · kembali ' . h($loan['tgl_kembali']) : '' ?></small></td>
                        <td><span class="badge <?= h($loan['status']) ?>"><?= h(ucfirst($loan['status'])) ?></span></td>
                        <td><?= h($loan['catatan'] ?: '—') ?><?php if ($loan['denda'] !== null): ?><small>Denda Rp <?= h(number_format((float) $loan['denda'], 0, ',', '.')) ?></small><?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$loans): ?>
                    <tr><td colspan="5" class="empty">Anda belum memiliki pengajuan peminjaman.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
