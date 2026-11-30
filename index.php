<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
admin_only();
$pdo = db();

$pages = ['dashboard', 'approval', 'alat', 'transactions', 'pengembalian', 'incidents', 'users', 'reports', 'audit', 'receipt', 'label'];
$aliases = ['peminjaman' => 'transactions'];
$requestedPage = (string) ($_GET['page'] ?? 'dashboard');
$page = $aliases[$requestedPage] ?? $requestedPage;
if (!in_array($page, $pages, true)) {
    $page = 'dashboard';
}

require_once __DIR__ . '/includes/admin_helpers.php';

// Auto-create alat_unit table and seed missing unit barcodes
ensure_alat_unit_schema($pdo);

if ($page === 'reports' && isset($_GET['download'])) {
    require __DIR__ . '/includes/report_export.php';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require __DIR__ . '/includes/admin_actions.php';
}

require __DIR__ . '/includes/admin_layout.php';
