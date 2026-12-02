<?php
/** @var \PDO $pdo */
global $pdo;

$titles = [
    'dashboard' => 'Overview',
    'approval' => 'Antrean Persetujuan',
    'alat' => 'Master Alat & Scan Tambah',
    'transactions' => 'Peminjaman & Struk',
    'pengembalian' => 'Pengembalian Alat',
    'incidents' => 'Insiden & Terlambat',
    'users' => 'Manajemen Pengguna',
    'reports' => 'Laporan Excel',
    'audit' => 'Log Aktivitas',
    'receipt' => 'Struk Peminjaman',
    'label' => 'Cetak Label Scanner',
    'backup' => 'Backup & Restore',
];
$role = (string) ($_SESSION['role'] ?? 'admin');
$roleLabel = $role === 'petugas' ? 'Petugas' : 'Administrator';
$pendingCount = (int) $pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status='menunggu'")->fetchColumn();
$navigation = $role === 'petugas'
    ? [
        'approval' => ['Antrean Persetujuan', 'index.php?page=approval', $pendingCount],
        'transactions' => ['Peminjaman', 'index.php?page=transactions', null],
        'pengembalian' => ['Pengembalian Alat', 'index.php?page=pengembalian', null],
        'reports' => ['Laporan & Cetak', 'index.php?page=reports', null],
    ]
    : [
        'dashboard' => ['Ringkasan', 'index.php?page=dashboard', null],
        'approval' => ['Antrean Persetujuan', 'index.php?page=approval', $pendingCount],
        'alat' => ['Master Alat & Scan', 'index.php?page=alat', null],
        'transactions' => ['Peminjaman & Struk', 'index.php?page=transactions', null],
        'pengembalian' => ['Pengembalian Alat', 'index.php?page=pengembalian', null],
        'incidents' => ['Insiden & Terlambat', 'index.php?page=incidents', null],
        'users' => ['Manajemen Pengguna', 'index.php?page=users', null],
        'reports' => ['Laporan Excel', 'index.php?page=reports', null],
        'audit' => ['Log Aktivitas', 'index.php?page=audit', null],
        'backup' => ['Backup & Restore', 'index.php?page=backup', null],
    ];
$quickBorrowers = rows($pdo, "SELECT id_user,nama_lengkap FROM users WHERE role='peminjam' AND status='aktif' ORDER BY nama_lengkap");

function nav_link(string $active, string $key, array $item): void
{
    [$label, $href, $badge] = $item;
    echo '<a class="nav-link ' . ($active === $key ? 'active' : '') . '" href="' . h($href) . '"><span class="nav-icon">' . h(mb_substr($label, 0, 1)) . '</span><span>' . h($label) . '</span>';
    if ($badge) {
        echo '<span class="nav-badge">' . h($badge) . '</span>';
    }
    echo '</a>';
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($titles[$page]) ?> · Admin Peminjaman Alat</title>
    <link rel="stylesheet" href="assets/admin.css">
</head>
<body>
<div class="layout">
    <aside class="sidebar">
        <a class="brand" href="index.php"><span class="brand-mark">PA</span><span>PINJAM<span class="brand-light">.ASSET</span><small>CONTROL CENTER</small></span></a>
        <div class="nav-caption">WORKSPACE</div>
        <nav class="main-nav"><?php foreach ($navigation as $key => $item) { nav_link($page, $key, $item); } ?></nav>
        <div class="sidebar-footer"><div class="online-dot"></div><span>Database terhubung</span><small>MySQL · Sistem Alat</small></div>
    </aside>
    <main class="main">
        <header class="topbar">
            <div class="topbar-title"><span class="eyebrow">ADMIN / <?= h(strtoupper($titles[$page])) ?></span><h1><?= h($titles[$page]) ?></h1></div>
            <div class="topbar-actions">
                <div class="scanner-pill"><span class="scanner-dot"></span><span data-scanner-status>Scanner Ready</span></div>
                <button class="button primary quick-open" type="button" data-open-quick><span class="scan-glyph">⌁</span>Scan Cepat</button>
                <details class="profile-menu"><summary><span class="avatar"><?= h(mb_strtoupper(mb_substr((string) $_SESSION['admin_name'], 0, 1))) ?></span><span class="profile-name"><?= h($_SESSION['admin_name']) ?><small><?= h($roleLabel) ?></small></span><span class="chevron">⌄</span></summary>
                    <div class="profile-dropdown"><?php if ($role === 'admin'): ?><a href="index.php?page=users&edit=<?= h($_SESSION['admin_id']) ?>">Ubah profil</a><?php endif; ?><a href="logout.php">Keluar akun</a></div>
                </details>
            </div>
        </header>
        <section class="content <?= $page === 'reports' ? 'printable-report' : '' ?>">
            <?php if ($flash = take_message()): ?><div class="alert <?= h($flash['type']) ?>"><?= h($flash['text']) ?></div><?php endif; ?>

<?php
define('ADMIN_PAGE_RENDER', true);
require __DIR__ . '/../pages/' . $page . '.php';
?>
</section>
    </main>
</div>

<div class="drawer-backdrop quick-backdrop" data-quick-drawer aria-hidden="true"><aside class="drawer quick-drawer">
    <div class="drawer-header"><div><span class="section-kicker">BARCODE WORKFLOW</span><h2>Scan Cepat</h2></div><button class="icon-button" type="button" data-close-drawer aria-label="Tutup">×</button></div>
    <p class="drawer-hint">Pilih alur, lalu scan barcode menggunakan scanner USB.</p>
    <form method="post" class="form-stack drawer-form quick-form"><?php form_token(); ?><input type="hidden" name="action" value="quick_scan"><input type="hidden" name="return_page" value="transactions">
        <label>Jenis transaksi<select name="mode" data-quick-mode><option value="borrow">Pinjam alat</option><option value="return">Kembalikan alat</option><?php if ($role === 'admin'): ?><option value="stock">Tambah stok alat</option><?php endif; ?></select></label>
        <label>Scan barcode alat<input name="scan_code" data-scanner-input autocomplete="off" placeholder="Fokuskan scanner di sini" required></label>
        <div class="quick-fields" data-quick-fields="borrow">
            <label>Peminjam<select name="scan_user" disabled required><?php foreach ($quickBorrowers as $borrower): ?><option value="<?= h($borrower['id_user']) ?>"><?= h($borrower['nama_lengkap']) ?></option><?php endforeach; ?></select></label>
            <div class="field-row"><label>Jumlah<input name="scan_quantity" type="number" min="1" value="1" disabled required></label><label>Tanggal pinjam<input name="scan_loan_date" type="date" value="<?= h(date('Y-m-d')) ?>" disabled required></label></div>
            <label>Rencana kembali<input name="scan_due_date" type="date" value="<?= h(date('Y-m-d', strtotime('+1 day'))) ?>" disabled required></label>
        </div>
        <div class="quick-fields is-hidden" data-quick-fields="return">
            <div class="field-row"><label>Tanggal kembali<input name="scan_return_date" type="date" value="<?= h(date('Y-m-d')) ?>" disabled required></label><label>Kondisi<select name="scan_condition" disabled><?php foreach (['baik','rusak ringan','rusak berat'] as $condition): ?><option><?= h($condition) ?></option><?php endforeach; ?></select></label></div>
        </div>
        <?php if ($role === 'admin'): ?><div class="quick-fields is-hidden" data-quick-fields="stock"><label>Jumlah stok ditambahkan<input name="scan_quantity" type="number" min="1" value="1" disabled required></label></div><?php endif; ?>
        <label>Catatan <span class="muted">opsional</span><input name="scan_note" maxlength="255"></label>
        <button class="button primary full-width" type="submit">Proses scan</button>
    </form>
</aside></div>
<script src="assets/admin.js"></script>
</body>
</html>
