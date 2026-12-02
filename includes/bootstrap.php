<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);
    session_start();
}

function h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function go(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf'];
}

function verify_token(): void
{
    $sent = $_POST['csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(token(), $sent)) {
        http_response_code(419);
        exit('Sesi formulir kedaluwarsa. Muat ulang halaman, lalu coba lagi.');
    }
}

function message(string $type, string $text): void
{
    $_SESSION['message'] = ['type' => $type, 'text' => $text];
}

function take_message(): ?array
{
    $value = $_SESSION['message'] ?? null;
    unset($_SESSION['message']);

    return $value;
}

function require_login(array $allowedRoles = ['admin', 'petugas', 'peminjam']): array
{
    if (empty($_SESSION['admin_id'])) {
        go('login.php');
    }

    $statement = db()->prepare(
        'SELECT id_user, nama_lengkap, role FROM users
         WHERE id_user = :id AND status = \'aktif\' LIMIT 1'
    );
    $statement->execute(['id' => $_SESSION['admin_id']]);
    $user = $statement->fetch();

    if (!$user || !in_array($user['role'], $allowedRoles, true)) {
        unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['role']);
        go('login.php');
    }

    $_SESSION['admin_name'] = $user['nama_lengkap'];
    $_SESSION['role'] = $user['role'];
    return $user;
}

function admin_only(): void
{
    require_login(['admin']);
}

function posted_string(string $key, int $maxLength, bool $required = false): ?string
{
    $raw = $_POST[$key] ?? '';
    if (!is_string($raw)) {
        throw new RuntimeException('Nilai formulir tidak valid.');
    }
    $value = trim($raw);
    if ($required && $value === '') {
        throw new RuntimeException('Lengkapi semua kolom wajib.');
    }
    if (mb_strlen($value) > $maxLength) {
        throw new RuntimeException("Nilai melebihi {$maxLength} karakter.");
    }

    return $value === '' ? null : $value;
}

function posted_int(string $key, int $minimum = 0): int
{
    $value = filter_var($_POST[$key] ?? null, FILTER_VALIDATE_INT);
    if ($value === false || $value < $minimum) {
        throw new RuntimeException('Angka yang dimasukkan tidak valid.');
    }

    return $value;
}

function valid_date(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
}

function save_tool_image(string $key = 'gambar'): ?string
{
    $file = $_FILES[$key] ?? null;
    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 5 * 1024 * 1024) {
        throw new RuntimeException('Gambar gagal diunggah atau ukurannya melebihi 5 MB.');
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $dimensions = getimagesize($file['tmp_name']);
    if (!isset($extensions[$mime]) || $dimensions === false || $dimensions[0] > 6000 || $dimensions[1] > 6000) {
        throw new RuntimeException('Format gambar harus JPG, PNG, atau WebP, maksimal 6000 × 6000 piksel.');
    }

    $directory = __DIR__ . '/../uploads/alat';
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('Folder penyimpanan gambar tidak dapat dibuat.');
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    if (!move_uploaded_file($file['tmp_name'], $directory . DIRECTORY_SEPARATOR . $filename)) {
        throw new RuntimeException('Gambar tidak dapat disimpan ke server.');
    }

    return $filename;
}

function delete_tool_image(?string $filename): void
{
    if (!$filename || basename($filename) !== $filename) {
        return;
    }
    $path = __DIR__ . '/../uploads/alat/' . $filename;
    if (is_file($path) && !unlink($path)) {
        error_log('Unable to remove equipment image: ' . $path);
    }
}

function rows(PDO $pdo, string $sql, array $parameters = []): array
{
    $statement = $pdo->prepare($sql);
    $statement->execute($parameters);
    return $statement->fetchAll();
}
