<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (!empty($_SESSION['admin_id'])) {
    go('index.php');
}

$error = null;
$databaseError = null;

try {
    $pdo = db();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_token();
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $statement = $pdo->prepare(
            'SELECT id_user, nama_lengkap, username, password, role, status FROM users WHERE username = :username LIMIT 1'
        );
        $statement->execute(['username' => $username]);
        $user = $statement->fetch();
        $valid = false;

        if ($user && in_array($user['role'], ['admin', 'petugas', 'peminjam'], true) && $user['status'] === 'aktif') {
            $stored = (string) $user['password'];
            $valid = password_verify($password, $stored);
            if (!$valid && preg_match('/^[a-f0-9]{64}$/i', $stored)) {
                $valid = hash_equals(strtolower($stored), hash('sha256', $password));
                if ($valid) {
                    $upgrade = $pdo->prepare('UPDATE users SET password = :password WHERE id_user = :id');
                    $upgrade->execute([
                        'password' => password_hash($password, PASSWORD_DEFAULT),
                        'id' => $user['id_user'],
                    ]);
                }
            }
        }

        if ($valid) {
            session_regenerate_id(true);
            $_SESSION['admin_id'] = (int) $user['id_user'];
            $_SESSION['admin_name'] = $user['nama_lengkap'];
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            go('index.php');
        }
        $error = 'Username atau kata sandi salah, atau akun tidak aktif.';
    }
} catch (PDOException $exception) {
    error_log((string) $exception);
    $databaseError = 'Database belum dapat diakses. Pastikan MySQL aktif dan konfigurasi koneksi sudah benar.';
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login Sistem Peminjaman Alat</title>
    <link rel="stylesheet" href="assets/admin.css">
</head>
<body class="login-page">
<main class="login-shell">
    <section class="login-showcase" aria-label="Tentang sistem">
        <div class="showcase-brand">
            <div class="brand-mark">PA</div>
            <div>
                <strong>Sistem Peminjaman</strong>
                <span>Alat &amp; Peralatan</span>
            </div>
        </div>
        <div class="showcase-copy">
            <p class="showcase-kicker">Pengelolaan aset yang lebih mudah</p>
            <h2>Kelola peminjaman alat dengan aman dan efisien.</h2>
            <p>Pantau pengajuan, persetujuan, pengembalian, dan ketersediaan unit dalam satu sistem.</p>
        </div>
        <div class="showcase-art" aria-hidden="true">
            <div class="art-orbit orbit-one"></div>
            <div class="art-orbit orbit-two"></div>
            <div class="art-card art-card-primary">
                <span class="art-icon">
                    <svg viewBox="0 0 24 24" fill="none"><path d="M12 3v18M3 12h18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                </span>
                <div><small>Status unit</small><strong>Tersedia</strong></div>
            </div>
            <div class="art-card art-card-secondary">
                <span class="art-status"></span>
                <div><small>Peminjaman</small><strong>Dalam proses</strong></div>
            </div>
        </div>
    </section>

    <section class="login-card">
        <div class="login-card-head">
            <p class="eyebrow">SELAMAT DATANG</p>
            <h1>Masuk ke sistem</h1>
            <p>Silakan gunakan akun Anda untuk melanjutkan.</p>
        </div>
        <?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif; ?>
        <?php if ($databaseError): ?><div class="alert error"><?= h($databaseError) ?></div><?php endif; ?>
        <form method="post" class="form-stack login-form">
            <input type="hidden" name="csrf" value="<?= h(token()) ?>">
            <label>
                Username
                <span class="input-wrap">
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="8" r="4" stroke="currentColor" stroke-width="1.8"/><path d="M4.5 20c.8-4 3.3-6 7.5-6s6.7 2 7.5 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                    <input name="username" autocomplete="username" placeholder="Masukkan username" required autofocus>
                </span>
            </label>
            <label>
                Kata sandi
                <span class="input-wrap">
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="5" y="10" width="14" height="10" rx="2" stroke="currentColor" stroke-width="1.8"/><path d="M8 10V7a4 4 0 018 0v3" stroke="currentColor" stroke-width="1.8"/><circle cx="12" cy="15" r="1" fill="currentColor"/></svg>
                    <input id="login-password" type="password" name="password" autocomplete="current-password" placeholder="Masukkan kata sandi" required>
                    <button class="password-toggle" type="button" aria-label="Tampilkan kata sandi" aria-pressed="false">
                        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M3 12s3.4-5 9-5 9 5 9 5-3.4 5-9 5-9-5-9-5z" stroke="currentColor" stroke-width="1.7"/><circle cx="12" cy="12" r="2.5" stroke="currentColor" stroke-width="1.7"/></svg>
                    </button>
                </span>
            </label>
            <button class="button primary full login-submit" type="submit">
                <span>Masuk ke sistem</span>
                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M5 12h14m-5-5 5 5-5 5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </button>
        </form>
        <p class="login-footer">Sistem Peminjaman Alat &copy; <?= date('Y') ?></p>
    </section>
</main>
<script>
    const passwordInput = document.getElementById('login-password');
    const passwordToggle = document.querySelector('.password-toggle');
    passwordToggle?.addEventListener('click', () => {
        const showPassword = passwordInput.type === 'password';
        passwordInput.type = showPassword ? 'text' : 'password';
        passwordToggle.setAttribute('aria-pressed', showPassword ? 'true' : 'false');
        passwordToggle.setAttribute('aria-label', showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
    });
</script>
</body>
</html>
