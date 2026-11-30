<?php
if (!defined('ADMIN_PAGE_RENDER')) {
    http_response_code(404);
    exit;
}
/** @var \PDO $pdo */
global $pdo;

$openLoans = rows(
    $pdo,
    "SELECT p.id_peminjaman, p.jumlah, p.tgl_pinjam, p.tgl_kembali_rencana, u.nama_lengkap, a.nama_alat, a.kode_alat
     FROM peminjaman p
     JOIN users u ON u.id_user = p.id_user
     JOIN alat a ON a.id_alat = p.id_alat
     WHERE p.status = 'disetujui'
     ORDER BY p.tgl_kembali_rencana ASC, p.id_peminjaman ASC"
);

$returnLoan = (int) ($_GET['return_loan'] ?? 0);
$query = trim((string) ($_GET['q'] ?? ''));
$filterCondition = (string) ($_GET['kondisi'] ?? '');

$sql = 'SELECT r.*, p.jumlah, p.tgl_pinjam, p.tgl_kembali_rencana,
               u.nama_lengkap, a.nama_alat, a.kode_alat,
               petugas.nama_lengkap AS nama_petugas
        FROM pengembalian r
        JOIN peminjaman p ON p.id_peminjaman = r.id_peminjaman
        JOIN users u ON u.id_user = p.id_user
        JOIN alat a ON a.id_alat = p.id_alat
        LEFT JOIN users petugas ON petugas.id_user = r.id_petugas
        WHERE 1=1';
$params = [];
if (in_array($filterCondition, ['baik', 'rusak ringan', 'rusak berat'], true)) {
    $sql .= ' AND r.kondisi_kembali = :kondisi';
    $params['kondisi'] = $filterCondition;
}
if ($query !== '') {
    $sql .= ' AND (u.nama_lengkap LIKE :q1 OR a.nama_alat LIKE :q2 OR a.kode_alat LIKE :q3 OR CAST(r.id_peminjaman AS CHAR) LIKE :q4)';
    $params = array_replace($params, array_fill_keys(['q1', 'q2', 'q3', 'q4'], '%' . $query . '%'));
}
$sql .= ' ORDER BY r.id_pengembalian DESC';
$returns = rows($pdo, $sql, $params);
?>
<div class="page-intro">
    <div>
        <span class="section-kicker">PENYELESAIAN TRANSAKSI</span>
        <h2>Pengembalian alat <span class="count-pill"><?= h(count($openLoans)) ?></span></h2>
        <p>Proses pengembalian alat yang sedang dipinjam, hitung keterlambatan &amp; denda, serta lihat riwayat pengembalian.</p>
    </div>
    <button class="button primary" data-open-quick type="button">⌁ Scan Cepat</button>
</div>

<div class="panel form-panel">
    <div class="panel-heading">
        <div>
            <span class="section-kicker">FORM PENGEMBALIAN</span>
            <h2>Catat pengembalian</h2>
        </div>
    </div>
    <?php if (!$openLoans): ?>
        <p class="empty">Belum ada pinjaman aktif yang menunggu dikembalikan.</p>
    <?php else: ?>
        <form method="post" class="form-stack compact-form">
            <?php form_token(); ?>
            <input type="hidden" name="action" value="process_return">
            <input type="hidden" name="return_page" value="pengembalian">
            <label>Peminjaman aktif
                <select name="id_peminjaman" required>
                    <?php foreach ($openLoans as $loan): ?>
                        <option value="<?= h($loan['id_peminjaman']) ?>" <?= $returnLoan === (int) $loan['id_peminjaman'] ? 'selected' : '' ?>>
                            #<?= h($loan['id_peminjaman']) ?> · <?= h($loan['nama_lengkap']) ?> — <?= h($loan['nama_alat']) ?> (<?= h($loan['jumlah']) ?> unit · kembali <?= h($loan['tgl_kembali_rencana']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <div class="field-row">
                <label>Tanggal kembali
                    <input name="tgl_kembali" type="date" value="<?= h(date('Y-m-d')) ?>" required>
                </label>
                <label>Kondisi kembali
                    <select name="kondisi_kembali">
                        <?php foreach (['baik', 'rusak ringan', 'rusak berat'] as $condition): ?>
                            <option value="<?= h($condition) ?>"><?= h(ucfirst($condition)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <label>Catatan <span class="muted">opsional</span>
                <input name="catatan" maxlength="255" placeholder="Catatan kondisi atau keterangan tambahan">
            </label>
            <button class="button primary" type="submit">Simpan pengembalian</button>
        </form>
    <?php endif; ?>
</div>

<div class="panel table-panel">
    <div class="panel-toolbar">
        <div>
            <h2>Riwayat pengembalian</h2>
            <span><?= h(count($returns)) ?> data pengembalian</span>
        </div>
        <form method="get" class="search-form">
            <input type="hidden" name="page" value="pengembalian">
            <input name="q" value="<?= h($query) ?>" placeholder="Cari peminjam, alat, ID">
            <select name="kondisi">
                <option value="">Semua kondisi</option>
                <?php foreach (['baik', 'rusak ringan', 'rusak berat'] as $condition): ?>
                    <option value="<?= h($condition) ?>" <?= $filterCondition === $condition ? 'selected' : '' ?>><?= h(ucfirst($condition)) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="button secondary" type="submit">Filter</button>
        </form>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Transaksi</th>
                    <th>Peralatan</th>
                    <th>Tanggal kembali</th>
                    <th>Kondisi</th>
                    <th>Keterlambatan &amp; Denda</th>
                    <th>Petugas</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($returns as $item): ?>
                    <tr>
                        <td>
                            <strong>#<?= h($item['id_peminjaman']) ?> · <?= h($item['nama_lengkap']) ?></strong>
                            <small>Pinjam <?= h($item['tgl_pinjam']) ?></small>
                        </td>
                        <td>
                            <?= h($item['nama_alat']) ?>
                            <small><?= h($item['jumlah']) ?> unit · <?= h($item['kode_alat']) ?></small>
                        </td>
                        <td>
                            <?= h($item['tgl_kembali']) ?>
                            <small>Rencana <?= h($item['tgl_kembali_rencana']) ?></small>
                        </td>
                        <td>
                            <span class="condition-dot <?= h(str_replace(' ', '-', $item['kondisi_kembali'])) ?>"></span><?= h($item['kondisi_kembali']) ?>
                        </td>
                        <td>
                            <?= (int) $item['hari_terlambat'] > 0 ? h($item['hari_terlambat']) . ' hari' : 'Tepat waktu' ?>
                            <small>Rp <?= h(number_format((float) $item['denda'], 0, ',', '.')) ?></small>
                        </td>
                        <td><?= h($item['nama_petugas'] ?: '—') ?></td>
                        <td class="actions">
                            <a class="button secondary small" href="index.php?page=receipt&id=<?= h($item['id_peminjaman']) ?>">Struk</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$returns): ?>
                    <tr><td colspan="7" class="empty">Belum ada data pengembalian yang cocok.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
