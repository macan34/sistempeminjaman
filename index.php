<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$pdo = db();

$role = (string) $user['role'];
$pages = $role === 'admin'
    ? ['dashboard', 'approval', 'alat', 'transactions', 'pengembalian', 'incidents', 'users', 'reports', 'audit', 'receipt', 'label', 'backup']
    : ($role === 'petugas'
        ? ['approval', 'transactions', 'pengembalian', 'reports', 'receipt']
        : ['pengajuan']);
$aliases = ['peminjaman' => 'transactions'];
$defaultPage = $role === 'admin' ? 'dashboard' : ($role === 'petugas' ? 'transactions' : 'pengajuan');
$requestedPage = (string) ($_GET['page'] ?? $defaultPage);
$page = $aliases[$requestedPage] ?? $requestedPage;
if (!in_array($page, $pages, true)) {
    $page = $defaultPage;
}

require_once __DIR__ . '/includes/admin_helpers.php';

// Auto-create alat_unit table and seed missing unit barcodes
ensure_alat_unit_schema($pdo);

if ($page === 'reports' && isset($_GET['download'])) {
    require __DIR__ . '/includes/report_export.php';
}

if ($page === 'receipt' && (string) ($_GET['download'] ?? '') === 'pdf') {
    require __DIR__ . '/includes/receipt_pdf.php';
    send_receipt_pdf($pdo, (int) ($_GET['id'] ?? 0));
}

if ($page === 'backup' && isset($_GET['download'])) {
    try {
        require_once __DIR__ . '/includes/database_backup.php';
        send_database_backup();
    } catch (Throwable $exception) {
        error_log((string) $exception);
        message('error', 'Backup database gagal. Pastikan klien MySQL XAMPP tersedia dan konfigurasi database benar.');
        go('index.php?page=backup');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require __DIR__ . '/includes/admin_actions.php';
}

if ($role === 'peminjam') {
    require __DIR__ . '/includes/borrower_layout.php';
} else {
    require __DIR__ . '/includes/admin_layout.php';
}
