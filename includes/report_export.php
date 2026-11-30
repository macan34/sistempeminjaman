<?php
declare(strict_types=1);
/** @var \PDO $pdo */
global $pdo;

if ($page === 'reports' && isset($_GET['download'])) {
    require_once __DIR__ . '/xlsx_writer.php';

    $type = (string) ($_GET['type'] ?? 'peminjaman');

    // ── Sheet 1: Laporan Peminjaman ────────────────────────────────────────
    $loanRows = rows($pdo,
        'SELECT p.id_peminjaman, u.nama_lengkap AS peminjam, a.nama_alat, a.kode_alat,
                k.nama_kategori, p.jumlah, p.tgl_pengajuan, p.tgl_pinjam,
                p.tgl_kembali_rencana, r.tgl_kembali, r.hari_terlambat,
                COALESCE(r.denda, 0) AS denda, r.kondisi_kembali, p.status, p.catatan
         FROM peminjaman p
         JOIN users u ON u.id_user = p.id_user
         JOIN alat a ON a.id_alat = p.id_alat
         JOIN kategori k ON k.id_kategori = a.id_kategori
         LEFT JOIN pengembalian r ON r.id_peminjaman = p.id_peminjaman
         ORDER BY p.id_peminjaman DESC'
    );

    // ── Sheet 2: Inventaris Alat ───────────────────────────────────────────
    $invRows = rows($pdo,
        'SELECT a.kode_alat, a.barcode, a.nama_alat, k.nama_kategori,
                a.stok, a.kondisi, a.keterangan,
                COALESCE(dp.sedang_dipinjam, 0) AS sedang_dipinjam,
                a.stok + COALESCE(dp.sedang_dipinjam, 0) AS total_unit
         FROM alat a
         JOIN kategori k ON k.id_kategori = a.id_kategori
         LEFT JOIN (
             SELECT id_alat, SUM(jumlah) AS sedang_dipinjam
             FROM peminjaman WHERE status = \'disetujui\' GROUP BY id_alat
         ) dp ON dp.id_alat = a.id_alat
         ORDER BY k.nama_kategori, a.nama_alat'
    );

    // ── Sheet 3: Detail Pengembalian ───────────────────────────────────────
    $retRows = rows($pdo,
        'SELECT r.id_pengembalian, p.id_peminjaman, u.nama_lengkap AS peminjam,
                a.nama_alat, a.kode_alat, p.jumlah,
                p.tgl_pinjam, p.tgl_kembali_rencana, r.tgl_kembali,
                r.hari_terlambat, r.denda, r.kondisi_kembali,
                petugas.nama_lengkap AS nama_petugas, r.catatan
         FROM pengembalian r
         JOIN peminjaman p ON p.id_peminjaman = r.id_peminjaman
         JOIN users u ON u.id_user = p.id_user
         JOIN alat a ON a.id_alat = p.id_alat
         LEFT JOIN users petugas ON petugas.id_user = r.id_petugas
         ORDER BY r.id_pengembalian DESC'
    );

    // ── Sheet 4: Barcode Unit Per Alat ────────────────────────────────────
    $unitRows = [];
    $hasUnit = (bool) $pdo->query("SHOW TABLES LIKE 'alat_unit'")->fetchColumn();
    if ($hasUnit) {
        $unitRows = rows($pdo,
            'SELECT u.id_unit, a.kode_alat, a.nama_alat, k.nama_kategori,
                    u.kode_barcode, u.status, u.created_at
             FROM alat_unit u
             JOIN alat a ON a.id_alat = u.id_alat
             JOIN kategori k ON k.id_kategori = a.id_kategori
             ORDER BY a.nama_alat, u.id_unit'
        );
    }

    // ── Flatten rows for xlsx ──────────────────────────────────────────────
    $loanExport = array_map(fn($r) => [
        $r['id_peminjaman'], $r['peminjam'], $r['nama_alat'], $r['kode_alat'],
        $r['nama_kategori'], $r['jumlah'], $r['tgl_pengajuan'],
        $r['tgl_pinjam'], $r['tgl_kembali_rencana'],
        $r['tgl_kembali'] ?? '', $r['hari_terlambat'] ?? 0,
        $r['denda'], $r['kondisi_kembali'] ?? '', $r['status'], $r['catatan'] ?? '',
    ], $loanRows);

    $invExport = array_map(fn($r) => [
        $r['kode_alat'], $r['barcode'], $r['nama_alat'], $r['nama_kategori'],
        $r['stok'], $r['sedang_dipinjam'], $r['total_unit'], $r['kondisi'], $r['keterangan'] ?? '',
    ], $invRows);

    $retExport = array_map(fn($r) => [
        $r['id_pengembalian'], $r['id_peminjaman'], $r['peminjam'],
        $r['nama_alat'], $r['kode_alat'], $r['jumlah'],
        $r['tgl_pinjam'], $r['tgl_kembali_rencana'], $r['tgl_kembali'],
        $r['hari_terlambat'], $r['denda'], $r['kondisi_kembali'],
        $r['nama_petugas'] ?? '', $r['catatan'] ?? '',
    ], $retRows);

    $unitExport = array_map(fn($r) => [
        $r['id_unit'], $r['kode_alat'], $r['nama_alat'], $r['nama_kategori'],
        $r['kode_barcode'], $r['status'], $r['created_at'],
    ], $unitRows);

    $totalDenda = number_format((float) array_sum(array_column($loanRows, 'denda')), 0, ',', '.');
    $today = date('Y-m-d');

    $sheets = [
        [
            'name' => 'Peminjaman',
            'headers' => ['ID', 'Peminjam', 'Alat', 'Kode Alat', 'Kategori', 'Jumlah', 'Tgl Pengajuan', 'Tgl Pinjam', 'Rencana Kembali', 'Tgl Kembali', 'Hari Terlambat', 'Denda (Rp)', 'Kondisi Kembali', 'Status', 'Catatan'],
            'rows' => $loanExport,
            'widths' => [6, 20, 22, 12, 15, 8, 18, 12, 14, 12, 12, 14, 15, 12, 25],
            'numCols' => [0, 5, 10, 11],
        ],
        [
            'name' => 'Inventaris Alat',
            'headers' => ['Kode Alat', 'Barcode', 'Nama Alat', 'Kategori', 'Stok Tersedia', 'Sedang Dipinjam', 'Total Unit', 'Kondisi', 'Keterangan'],
            'rows' => $invExport,
            'widths' => [12, 14, 25, 15, 13, 15, 10, 14, 25],
            'numCols' => [4, 5, 6],
        ],
        [
            'name' => 'Pengembalian',
            'headers' => ['ID Kembali', 'ID Pinjam', 'Peminjam', 'Alat', 'Kode Alat', 'Jumlah', 'Tgl Pinjam', 'Rencana Kembali', 'Tgl Kembali', 'Hari Terlambat', 'Denda (Rp)', 'Kondisi', 'Petugas', 'Catatan'],
            'rows' => $retExport,
            'widths' => [10, 9, 20, 22, 12, 8, 12, 14, 12, 12, 13, 15, 18, 25],
            'numCols' => [0, 1, 5, 9, 10],
        ],
    ];

    if ($hasUnit) {
        $sheets[] = [
            'name' => 'Barcode Per Unit',
            'headers' => ['ID Unit', 'Kode Alat', 'Nama Alat', 'Kategori', 'Kode Barcode (Unik)', 'Status', 'Dibuat'],
            'rows' => $unitExport,
            'widths' => [8, 12, 24, 15, 20, 12, 18],
            'numCols' => [0],
        ];
    }

    $xlsx = xlsx_build($sheets);
    xlsx_send('laporan-peminjaman-alat-' . $today . '.xlsx', $xlsx);
}
