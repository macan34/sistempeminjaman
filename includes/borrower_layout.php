<?php
/** @var \PDO $pdo */
global $pdo, $page;
$title = 'Pengajuan Peminjaman';
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($title) ?> · Peminjaman Alat</title>
    <link rel="stylesheet" href="assets/admin.css">
</head>
<body>
<div class="layout">
    <aside class="sidebar">
        <a class="brand" href="index.php"><span class="brand-mark">PA</span><span>PINJAM<span class="brand-light">.ASSET</span><small>AREA PEMINJAM</small></span></a>
        <div class="nav-caption">LAYANAN</div>
        <nav class="main-nav">
            <a class="nav-link active" href="index.php?page=pengajuan"><span class="nav-icon">P</span><span>Pengajuan Saya</span></a>
        </nav>
        <div class="sidebar-footer"><div class="online-dot"></div><span>Akun peminjam aktif</span><small>Ajukan dan pantau peminjaman</small></div>
    </aside>
    <main class="main">
        <header class="topbar">
            <div class="topbar-title"><span class="eyebrow">PEMINJAM / <?= h(strtoupper($title)) ?></span><h1><?= h($title) ?></h1></div>
            <div class="topbar-actions">
                <details class="profile-menu"><summary><span class="avatar"><?= h(mb_strtoupper(mb_substr((string) $_SESSION['admin_name'], 0, 1))) ?></span><span class="profile-name"><?= h($_SESSION['admin_name']) ?><small>Peminjam</small></span><span class="chevron">⌄</span></summary>
                    <div class="profile-dropdown"><a href="logout.php">Keluar akun</a></div>
                </details>
            </div>
        </header>
        <section class="content">
            <?php if ($flash = take_message()): ?><div class="alert <?= h($flash['type']) ?>"><?= h($flash['text']) ?></div><?php endif; ?>
            <?php
            define('ADMIN_PAGE_RENDER', true);
            require __DIR__ . '/../pages/' . $page . '.php';
            ?>
        </section>
    </main>
</div>
<script src="assets/admin.js"></script>
</body>
</html>
