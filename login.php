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
<main class="login-card">
    <div class="brand-mark">PA</div>
    <p class="eyebrow">SISTEM PEMINJAMAN ALAT</p>
    <h1>Masuk ke sistem</h1>
    <p class="muted">Akses sesuai peran admin, petugas, atau peminjam.</p>
    <?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif; ?>
    <?php if ($databaseError): ?><div class="alert error"><?= h($databaseError) ?></div><?php endif; ?>
    <form method="post" class="form-stack">
        <input type="hidden" name="csrf" value="<?= h(token()) ?>">
        <label>Username<input name="username" autocomplete="username" required autofocus></label>
        <label>Kata sandi<input type="password" name="password" autocomplete="current-password" required></label>
        <button class="button primary full" type="submit">Masuk</button>
    </form>
</main>
</body>
</html>
