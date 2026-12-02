<?php
if (!defined('ADMIN_PAGE_RENDER')) {
    http_response_code(404);
    exit;
}

/** @var \PDO $pdo */
global $pdo;
$id = (int) ($_GET['id'] ?? 0);
$receipt = rows(
    $pdo,
    'SELECT p.*, u.nama_lengkap, u.username,
            a.nama_alat, a.kode_alat, k.nama_kategori,
            r.id_pengembalian, r.tgl_kembali, r.kondisi_kembali,
            r.hari_terlambat, r.denda
     FROM peminjaman p
     JOIN users u ON u.id_user = p.id_user
     JOIN alat a ON a.id_alat = p.id_alat
     JOIN kategori k ON k.id_kategori = a.id_kategori
     LEFT JOIN pengembalian r ON r.id_peminjaman = p.id_peminjaman
     WHERE p.id_peminjaman = ?',
    [$id]
)[0] ?? null;
?>
<?php if (!$receipt): ?>
    <div class="panel empty">Struk transaksi tidak ditemukan.</div>
<?php else: ?>
    <div class="receipt-page">
        <article class="receipt-paper">
            <div class="receipt-brand">
                <span class="brand-mark">PA</span>
                <div><strong>PINJAM.ASSET</strong><small>BUKTI PEMINJAMAN ALAT</small></div>
            </div>
            <div class="receipt-number">TRANSAKSI #<?= h($receipt['id_peminjaman']) ?></div>
            <dl>
                <dt>Peminjam</dt>
                <dd><?= h($receipt['nama_lengkap']) ?> (<?= h($receipt['username']) ?>)</dd>
                <dt>Alat</dt>
                <dd><?= h($receipt['nama_alat']) ?> · <?= h($receipt['kode_alat']) ?></dd>
                <dt>Kategori</dt>
                <dd><?= h($receipt['nama_kategori']) ?></dd>
                <dt>Jumlah</dt>
                <dd><?= h($receipt['jumlah']) ?> unit</dd>
                <dt>Tanggal pinjam</dt>
                <dd><?= h($receipt['tgl_pinjam']) ?></dd>
                <dt>Rencana kembali</dt>
                <dd><?= h($receipt['tgl_kembali_rencana']) ?></dd>
                <dt>Status</dt>
                <dd><?= h(ucfirst($receipt['status'])) ?></dd>
                <?php if ($receipt['id_pengembalian'] !== null): ?>
                    <dt>Kembali aktual</dt>
                    <dd><?= h($receipt['tgl_kembali']) ?></dd>
                    <dt>Kondisi kembali</dt>
                    <dd><?= h($receipt['kondisi_kembali']) ?></dd>
                    <dt>Hari terlambat</dt>
                    <dd><?= h($receipt['hari_terlambat']) ?> hari</dd>
                    <dt>Denda</dt>
                    <dd>Rp <?= h(number_format((float) $receipt['denda'], 0, ',', '.')) ?></dd>
                <?php endif; ?>
            </dl>
            <p>Simpan bukti ini sebagai konfirmasi transaksi peminjaman alat.</p>
            <div class="receipt-actions">
                <button class="button primary" type="button" onclick="window.print()">Cetak struk</button>
                <a class="button secondary" href="index.php?page=transactions">Kembali ke transaksi</a>
            </div>
        </article>
    </div>
<?php endif; ?>
