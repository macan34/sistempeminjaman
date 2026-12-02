<?php
if (!defined('ADMIN_PAGE_RENDER')) {
    http_response_code(404);
    exit;
}

/** @var \PDO $pdo */
global $pdo;
$userId = (int) $_SESSION['admin_id'];
$activeLoanQuantity = rows(
    $pdo,
    "SELECT COALESCE(SUM(jumlah),0) AS jumlah_aktif
     FROM peminjaman
     WHERE id_user=:user AND status IN ('menunggu','disetujui')",
    ['user' => $userId]
);
$remainingBorrowLimit = max(0, 3 - (int) ($activeLoanQuantity[0]['jumlah_aktif'] ?? 0));
$availableTools = rows(
    $pdo,
    "SELECT a.id_alat,a.nama_alat,a.kode_alat,
            GREATEST(0,LEAST(
                a.stok-COALESCE(pending.total_pending,0),
                COALESCE(free_units.available_units,0)-COALESCE(pending.unassigned_pending,0)
            )) AS jumlah_tersedia
     FROM alat a
     LEFT JOIN (
         SELECT p.id_alat,SUM(p.jumlah) AS total_pending,
                SUM(GREATEST(0,p.jumlah-COALESCE(assigned.unit_count,0))) AS unassigned_pending
         FROM peminjaman p
         LEFT JOIN (
             SELECT id_peminjaman,COUNT(*) AS unit_count
             FROM alat_unit
             WHERE id_peminjaman IS NOT NULL
             GROUP BY id_peminjaman
         ) assigned ON assigned.id_peminjaman=p.id_peminjaman
         WHERE p.status='menunggu'
         GROUP BY p.id_alat
     ) pending ON pending.id_alat=a.id_alat
     LEFT JOIN (
         SELECT id_alat,COUNT(*) AS available_units
         FROM alat_unit
         WHERE status='tersedia' AND id_peminjaman IS NULL
         GROUP BY id_alat
     ) free_units ON free_units.id_alat=a.id_alat
     WHERE a.kondisi <> 'rusak berat'
       AND LEAST(a.stok-COALESCE(pending.total_pending,0),
                 COALESCE(free_units.available_units,0)-COALESCE(pending.unassigned_pending,0)) > 0
     ORDER BY a.nama_alat"
);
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
            <h2>Pilih barang dan jumlah</h2>
            <small class="muted">Maksimal 3 unit dalam satu pengajuan. Barcode akan dipilih petugas saat persetujuan.</small>
        </div>
    </div>
    <?php if (!$availableTools): ?>
        <p class="empty">Belum ada barang yang tersedia untuk diajukan.</p>
    <?php elseif ($remainingBorrowLimit === 0): ?>
        <p class="empty">Anda sudah mencapai batas maksimal 3 unit pada pengajuan yang masih aktif.</p>
    <?php else: ?>
        <form method="post" class="form-stack compact-form" data-borrower-loan-form data-max-total="<?= h($remainingBorrowLimit) ?>">
            <?php form_token(); ?>
            <input type="hidden" name="action" value="submit_loan">
            <input type="hidden" name="return_page" value="pengajuan">
            <div class="multi-loan-heading">
                <strong>Daftar barang</strong>
                <span class="muted"><b data-borrower-total>1</b>/<?= h($remainingBorrowLimit) ?> unit tersisa</span>
            </div>
            <div class="admin-loan-items" data-borrower-items>
                <div class="admin-loan-item" data-borrower-item>
                    <label>Barang
                        <select name="id_alat[0]" data-borrower-tool required>
                            <?php foreach ($availableTools as $tool): ?>
                                <option value="<?= h($tool['id_alat']) ?>" data-available="<?= h($tool['jumlah_tersedia']) ?>">
                                    <?= h($tool['nama_alat']) ?> · <?= h($tool['kode_alat']) ?> · tersedia <?= h($tool['jumlah_tersedia']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Jumlah
                        <input name="jumlah[0]" data-borrower-quantity type="number" min="1" max="<?= h(min($remainingBorrowLimit, (int) $availableTools[0]['jumlah_tersedia'])) ?>" value="1" required>
                    </label>
                    <button type="button" class="icon-button loan-remove" data-remove-borrower-item aria-label="Hapus barang" title="Hapus barang">&times;</button>
                </div>
            </div>
            <button type="button" class="button secondary" data-add-borrower-item>+ Tambah barang</button>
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
