<?php
if (!defined('ADMIN_PAGE_RENDER')) {
    http_response_code(404);
    exit;
}
/** @var \PDO $pdo */
global $pdo;
$borrowers = rows($pdo, "SELECT id_user,nama_lengkap FROM users WHERE role='peminjam' AND status='aktif' ORDER BY nama_lengkap");
$equipment = rows(
    $pdo,
    "SELECT a.id_alat,a.nama_alat,a.kode_alat,
            GREATEST(0,a.stok-COALESCE(pending.jumlah_menunggu,0)) AS stok
     FROM alat a
     LEFT JOIN (
         SELECT id_alat,SUM(jumlah) AS jumlah_menunggu
         FROM peminjaman
         WHERE status='menunggu'
         GROUP BY id_alat
     ) pending ON pending.id_alat=a.id_alat
     WHERE EXISTS (
         SELECT 1 FROM alat_unit available
         WHERE available.id_alat=a.id_alat
           AND available.status='tersedia'
           AND available.id_peminjaman IS NULL
     )
       AND a.kondisi <> 'rusak berat'
       AND GREATEST(0,a.stok-COALESCE(pending.jumlah_menunggu,0)) > 0
     ORDER BY a.nama_alat"
);
$query = trim((string) ($_GET['q'] ?? ''));
$filterStatus = (string) ($_GET['status'] ?? '');
$sql = 'SELECT p.*,u.nama_lengkap,a.nama_alat,a.kode_alat,r.id_pengembalian,r.tgl_kembali,r.kondisi_kembali,r.denda FROM peminjaman p JOIN users u ON u.id_user=p.id_user JOIN alat a ON a.id_alat=p.id_alat LEFT JOIN pengembalian r ON r.id_peminjaman=p.id_peminjaman WHERE 1=1';
$params = [];
if (in_array($filterStatus, ['menunggu','disetujui','ditolak','dikembalikan'], true)) {
    $sql .= ' AND p.status=:status';
    $params['status'] = $filterStatus;
}
if ($query !== '') {
    $sql .= ' AND (u.nama_lengkap LIKE :q1 OR a.nama_alat LIKE :q2 OR a.kode_alat LIKE :q3 OR CAST(p.id_peminjaman AS CHAR) LIKE :q4)';
    $params = array_replace($params, array_fill_keys(['q1','q2','q3','q4'], '%' . $query . '%'));
}
$sql .= ' ORDER BY p.tgl_pengajuan DESC';
$transactions = rows($pdo, $sql, $params);
?>
<div class="page-intro"><div><span class="section-kicker">TRANSAKSI PEMINJAMAN</span><h2>Peminjaman &amp; Struk</h2><p>Buat pengajuan peminjaman baru, pantau status, dan cetak bukti transaksi.</p></div><div class="intro-actions"><a class="button secondary" href="index.php?page=pengembalian">Halaman Pengembalian</a><button class="button primary" data-open-quick type="button">⌁ Scan Cepat</button></div></div>
<div class="panel form-panel"><div class="panel-heading"><div><span class="section-kicker">TRANSAKSI BARU</span><h2>Buat peminjaman</h2></div></div>
    <?php if (!$borrowers || !$equipment): ?><p class="empty">Tambahkan peminjam aktif dan alat sebelum membuat peminjaman.</p><?php else: ?>
    <form method="post" class="form-stack compact-form" data-borrower-loan-form><?php form_token(); ?><input type="hidden" name="action" value="create_loan"><input type="hidden" name="return_page" value="transactions">
        <label>Peminjam<select name="id_user"><?php foreach ($borrowers as $borrower): ?><option value="<?= h($borrower['id_user']) ?>"><?= h($borrower['nama_lengkap']) ?></option><?php endforeach; ?></select></label>
        <div class="multi-loan-heading"><strong>Barang yang dipinjam</strong><span class="muted"><b data-borrower-total>1</b>/3 unit</span></div>
        <div class="admin-loan-items" data-borrower-items>
            <div class="admin-loan-item" data-borrower-item>
                <label>Alat
                    <select name="id_alat[0]" data-borrower-tool required>
                        <?php foreach ($equipment as $tool): ?>
                            <option value="<?= h($tool['id_alat']) ?>" data-available="<?= h($tool['stok']) ?>"><?= h($tool['nama_alat']) ?> · tersedia <?= h($tool['stok']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Jumlah
                    <input name="jumlah[0]" data-borrower-quantity type="number" min="1" max="<?= h(min(3, (int) $equipment[0]['stok'])) ?>" value="1" required>
                </label>
                <button type="button" class="icon-button loan-remove" data-remove-borrower-item aria-label="Hapus barang" title="Hapus barang">&times;</button>
            </div>
        </div>
        <button type="button" class="button secondary" data-add-borrower-item>+ Tambah barang</button>
        <div class="field-row"><label>Tanggal pinjam<input name="tgl_pinjam" type="date" value="<?= h(date('Y-m-d')) ?>" required></label><label>Rencana kembali<input name="tgl_kembali_rencana" type="date" value="<?= h(date('Y-m-d', strtotime('+1 day'))) ?>" required></label></div>
        <label>Catatan<input name="catatan" maxlength="255"></label><button class="button primary" type="submit">Buat pengajuan</button>
    </form><?php endif; ?>
</div>
<div class="panel table-panel"><div class="panel-toolbar"><div><h2>Daftar peminjaman</h2><span><?= h(count($transactions)) ?> transaksi</span></div><form method="get" class="search-form"><input type="hidden" name="page" value="transactions"><input name="q" value="<?= h($query) ?>" placeholder="Cari peminjam, alat, ID"><select name="status"><option value="">Semua status</option><?php foreach (['menunggu','disetujui','ditolak','dikembalikan'] as $status): ?><option value="<?= h($status) ?>" <?= $filterStatus === $status ? 'selected' : '' ?>><?= h(ucfirst($status)) ?></option><?php endforeach; ?></select><button class="button secondary" type="submit">Filter</button></form></div>
    <div class="table-wrap"><table><thead><tr><th>Transaksi</th><th>Peralatan</th><th>Periode</th><th>Status</th><th>Denda</th><th>Aksi</th></tr></thead><tbody>
    <?php foreach ($transactions as $loan): ?><tr><td><strong>#<?= h($loan['id_peminjaman']) ?> · <?= h($loan['nama_lengkap']) ?></strong><small><?= h($loan['tgl_pengajuan']) ?></small></td><td><?= h($loan['nama_alat']) ?><small><?= h($loan['jumlah']) ?> unit · <?= h($loan['kode_alat']) ?></small></td><td><?= h($loan['tgl_pinjam']) ?><small>Rencana <?= h($loan['tgl_kembali_rencana']) ?><?= $loan['tgl_kembali'] ? ' · Aktual ' . h($loan['tgl_kembali']) : '' ?></small></td><td><span class="badge <?= h($loan['status']) ?>"><?= h(ucfirst($loan['status'])) ?></span></td><td><?= $loan['denda'] !== null ? 'Rp ' . h(number_format((float) $loan['denda'], 0, ',', '.')) : '—' ?></td><td class="actions"><?php if ($loan['status'] === 'menunggu'): ?><a class="button secondary small" href="index.php?page=approval">Review</a><?php elseif ($loan['status'] === 'disetujui'): ?><a class="button secondary small" href="index.php?page=pengembalian&return_loan=<?= h($loan['id_peminjaman']) ?>">Kembali</a><?php endif; ?><a class="button secondary small" href="index.php?page=receipt&id=<?= h($loan['id_peminjaman']) ?>">Cetak struk</a></td></tr><?php endforeach; ?>
    <?php if (!$transactions): ?><tr><td colspan="6" class="empty">Tidak ada transaksi yang cocok.</td></tr><?php endif; ?>
    </tbody></table></div>
</div>
