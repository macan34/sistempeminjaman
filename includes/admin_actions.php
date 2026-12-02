<?php
/** @var \PDO $pdo */
global $pdo, $pages, $aliases;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_token();

    $newImage = null;
    $role = (string) ($_SESSION['role'] ?? '');
    $defaultPage = $role === 'peminjam' ? 'pengajuan' : ($role === 'petugas' ? 'transactions' : 'dashboard');
    $page = $defaultPage;

    if (!isset($pages) || !is_array($pages)) {
        $pages = ['dashboard', 'alat', 'users', 'transactions', 'approval', 'pengembalian', 'reports', 'pengajuan'];
    }
    if (!isset($aliases) || !is_array($aliases)) {
        $aliases = [];
    }

    $actorId = (int) ($_SESSION['admin_id'] ?? 0);

    try {
        $action = (string) ($_POST['action'] ?? '');
        $allowedActions = [
            'admin' => null,
            'petugas' => ['create_loan', 'approve_loan', 'reject_loan', 'process_return', 'quick_scan'],
            'peminjam' => ['submit_loan'],
        ];
        if (!array_key_exists($role, $allowedActions) ||
            ($allowedActions[$role] !== null && !in_array($action, $allowedActions[$role], true))) {
            throw new RuntimeException('Anda tidak memiliki hak untuk menjalankan aksi ini.');
        }

        switch ($action) {
            case 'submit_loan':
                $toolId = posted_int('id_alat', 1);
                $unitId = posted_int('id_unit', 1);
                $unit = rows($pdo, 'SELECT id_alat FROM alat_unit WHERE id_unit=:unit LIMIT 1', ['unit' => $unitId]);
                if (!$unit) {
                    throw new RuntimeException('Barcode unit tidak ditemukan. Muat ulang daftar alat yang tersedia.');
                }
                if ((int) $unit[0]['id_alat'] !== $toolId) {
                    throw new RuntimeException('Barcode yang dipilih tidak sesuai dengan alat. Pilih ulang alat dan barcodenya.');
                }
                create_loan(
                    $pdo,
                    $actorId,
                    $toolId,
                    1,
                    posted_string('tgl_pinjam', 10, true),
                    posted_string('tgl_kembali_rencana', 10, true),
                    posted_string('catatan', 255),
                    $unitId
                );
                message('success', 'Pengajuan barcode berhasil dikirim dan menunggu persetujuan admin atau petugas.');
                $page = 'pengajuan';
                break;

            case 'update_unit_barcode':
                $unitId = posted_int('id_unit', 1);
                $barcode = posted_string('kode_barcode', 50, true);
                $units = rows(
                    $pdo,
                    'SELECT id_unit, id_alat, kode_barcode FROM alat_unit WHERE id_unit=:id LIMIT 1',
                    ['id' => $unitId]
                );
                if (!$units) {
                    throw new RuntimeException('Unit alat tidak ditemukan.');
                }
                if ($units[0]['kode_barcode'] !== $barcode) {
                    $duplicateUnit = rows(
                        $pdo,
                        'SELECT 1 FROM alat_unit WHERE kode_barcode=:barcode AND id_unit<>:id LIMIT 1',
                        ['barcode' => $barcode, 'id' => $unitId]
                    );
                    $duplicateTool = rows(
                        $pdo,
                        'SELECT 1 FROM alat WHERE barcode=:barcode LIMIT 1',
                        ['barcode' => $barcode]
                    );
                    if ($duplicateUnit || $duplicateTool) {
                        throw new RuntimeException('Barcode sudah digunakan oleh alat atau unit lain.');
                    }

                    $stmt = $pdo->prepare('UPDATE alat_unit SET kode_barcode=:barcode WHERE id_unit=:id');
                    $stmt->execute(['barcode' => $barcode, 'id' => $unitId]);
                }
                message('success', 'Barcode unit berhasil disimpan.');
                $page = 'alat';
                break;

            case 'save_tool':
                $id = posted_int('id_alat');
                $data = [
                    'category'  => posted_int('id_kategori', 1),
                    'code'      => posted_string('kode_alat', 20, true),
                    'barcode'   => posted_string('barcode', 30),
                    'name'      => posted_string('nama_alat', 100, true),
                    'stock'     => posted_int('stok'),
                    'condition' => posted_string('kondisi', 20, true),
                    'note'      => posted_string('keterangan', 255),
                ];

                if (!in_array($data['condition'], ['baik', 'rusak ringan', 'rusak berat'], true)) {
                    throw new RuntimeException('Kondisi alat tidak valid.');
                }

                $data['barcode'] ??= $data['code'];
                $previous = null;
                if ($id > 0) {
                    $existingRows = rows($pdo, 'SELECT gambar FROM alat WHERE id_alat = ?', [$id]);
                    $previous = $existingRows[0]['gambar'] ?? null;
                }

                $newImage = save_tool_image();
                $data['image'] = $newImage ?? $previous;

                if ($id > 0) {
                    $stmt = $pdo->prepare(
                        'UPDATE alat
                         SET id_kategori = :category,
                             kode_alat = :code,
                             barcode = :barcode,
                             nama_alat = :name,
                             stok = :stock,
                             kondisi = :condition,
                             keterangan = :note,
                             gambar = :image
                         WHERE id_alat = :id'
                    );
                    $stmt->execute($data + ['id' => $id]);
                    sync_tool_units($pdo, $id, $data['barcode'] ?: $data['code'], $data['stock']);
                } else {
                    $stmt = $pdo->prepare(
                        'INSERT INTO alat (id_kategori, kode_alat, barcode, nama_alat, stok, kondisi, keterangan, gambar)
                         VALUES (:category, :code, :barcode, :name, :stock, :condition, :note, :image)'
                    );
                    $stmt->execute($data);
                    $newId = (int) $pdo->lastInsertId();
                    generate_tool_units($pdo, $newId, $data['barcode'] ?: $data['code'], $data['stock']);
                }

                if ($newImage && $previous !== $newImage) {
                    delete_tool_image($previous);
                }
                $newImage = null;

                message('success', 'Data alat berhasil disimpan.');
                $page = 'alat';
                break;

            case 'delete_tool':
                $id = posted_int('id_alat', 1);
                $existingRows = rows($pdo, 'SELECT gambar FROM alat WHERE id_alat = ?', [$id]);
                $image = $existingRows[0]['gambar'] ?? null;

                $stmt = $pdo->prepare('DELETE FROM alat WHERE id_alat = :id');
                $stmt->execute(['id' => $id]);

                delete_tool_image($image);
                message('success', 'Alat berhasil dihapus.');
                $page = 'alat';
                break;

            case 'scan_add_stock':
                $barcode = posted_string('barcode_scan', 30, true);
                $quantity = posted_int('jumlah_tambah', 1);
                $name = increase_tool_stock($pdo, $barcode, $quantity);

                if ($name === null) {
                    $_SESSION['new_tool_barcode'] = $barcode;
                    message('info', 'Barcode belum terdaftar. Formulir alat baru sudah disiapkan.');
                } else {
                    message('success', "Stok {$name} bertambah {$quantity} unit melalui barcode.");
                }
                $page = 'alat';
                break;

            case 'save_user':
                $id = posted_int('id_user');
                $name = posted_string('nama_lengkap', 100, true);
                $username = posted_string('username', 50, true);
                $phone = posted_string('no_telp', 15);
                $role = posted_string('role', 20, true);
                $status = posted_string('status', 20, true);
                $password = (string) ($_POST['password'] ?? '');

                if (!in_array($role, ['admin', 'petugas', 'peminjam'], true) ||
                    !in_array($status, ['aktif', 'nonaktif'], true)) {
                    throw new RuntimeException('Peran atau status pengguna tidak valid.');
                }

                if ($id > 0 && $id === $actorId && ($role !== 'admin' || $status !== 'aktif')) {
                    throw new RuntimeException('Akun admin yang sedang digunakan tidak dapat dinonaktifkan atau diubah perannya.');
                }

                if ($id > 0) {
                    if ($password !== '') {
                        if (mb_strlen($password) < 8) {
                            throw new RuntimeException('Kata sandi minimal 8 karakter.');
                        }
                        $stmt = $pdo->prepare(
                            'UPDATE users
                             SET nama_lengkap = :name,
                                 username = :username,
                                 no_telp = :phone,
                                 role = :role,
                                 status = :status,
                                 password = :password
                             WHERE id_user = :id'
                        );
                        $stmt->execute([
                            'name'     => $name,
                            'username' => $username,
                            'phone'    => $phone,
                            'role'     => $role,
                            'status'   => $status,
                            'password' => password_hash($password, PASSWORD_DEFAULT),
                            'id'       => $id,
                        ]);
                    } else {
                        $stmt = $pdo->prepare(
                            'UPDATE users
                             SET nama_lengkap = :name,
                                 username = :username,
                                 no_telp = :phone,
                                 role = :role,
                                 status = :status
                             WHERE id_user = :id'
                        );
                        $stmt->execute([
                            'name'     => $name,
                            'username' => $username,
                            'phone'    => $phone,
                            'role'     => $role,
                            'status'   => $status,
                            'id'       => $id,
                        ]);
                    }
                } else {
                    if (mb_strlen($password) < 8) {
                        throw new RuntimeException('Kata sandi minimal 8 karakter.');
                    }
                    $stmt = $pdo->prepare(
                        'INSERT INTO users (nama_lengkap, username, password, role, no_telp, status)
                         VALUES (:name, :username, :password, :role, :phone, :status)'
                    );
                    $stmt->execute([
                        'name'     => $name,
                        'username' => $username,
                        'password' => password_hash($password, PASSWORD_DEFAULT),
                        'role'     => $role,
                        'phone'    => $phone,
                        'status'   => $status,
                    ]);
                }

                message('success', 'Data pengguna berhasil disimpan.');
                $page = 'users';
                break;

            case 'delete_user':
                $id = posted_int('id_user', 1);
                if ($id === $actorId) {
                    throw new RuntimeException('Akun admin yang sedang digunakan tidak dapat dihapus.');
                }
                $stmt = $pdo->prepare('DELETE FROM users WHERE id_user = :id');
                $stmt->execute(['id' => $id]);

                message('success', 'Pengguna berhasil dihapus.');
                $page = 'users';
                break;

            case 'create_loan':
                create_loan(
                    $pdo,
                    posted_int('id_user', 1),
                    posted_int('id_alat', 1),
                    posted_int('jumlah', 1),
                    posted_string('tgl_pinjam', 10, true),
                    posted_string('tgl_kembali_rencana', 10, true),
                    posted_string('catatan', 255)
                );
                message('success', 'Peminjaman dibuat dengan status menunggu persetujuan.');
                $page = 'transactions';
                break;

            case 'approve_loan':
                $loanId = posted_int('id_peminjaman', 1);
                $pdo->beginTransaction();

                $stmt = $pdo->prepare('SELECT status, id_alat, jumlah FROM peminjaman WHERE id_peminjaman = :id FOR UPDATE');
                $stmt->execute(['id' => $loanId]);
                $loan = $stmt->fetch();

                if (!$loan || $loan['status'] !== 'menunggu') {
                    throw new RuntimeException('Peminjaman tidak ditemukan atau tidak lagi menunggu.');
                }

                $stmt = $pdo->prepare(
                    "UPDATE peminjaman
                     SET status = 'disetujui', id_petugas = :staff
                     WHERE id_peminjaman = :id"
                );
                $stmt->execute(['staff' => $actorId, 'id' => $loanId]);
                $pdo->commit();

                message('success', 'Peminjaman berhasil disetujui.');
                $page = 'approval';
                break;

            case 'reject_loan':
                $loanId = posted_int('id_peminjaman', 1);
                $note = posted_string('catatan', 255);
                $pdo->beginTransaction();

                $stmt = $pdo->prepare("SELECT id_alat, jumlah FROM peminjaman WHERE id_peminjaman = :id AND status = 'menunggu' FOR UPDATE");
                $stmt->execute(['id' => $loanId]);
                $loan = $stmt->fetch();

                if (!$loan) {
                    throw new RuntimeException('Peminjaman tidak ditemukan atau tidak lagi menunggu.');
                }

                $stmt = $pdo->prepare('UPDATE alat SET stok = stok + :quantity WHERE id_alat = :id');
                $stmt->execute(['quantity' => $loan['jumlah'], 'id' => $loan['id_alat']]);

                $stmt = $pdo->prepare(
                    "UPDATE peminjaman
                     SET status = 'ditolak', id_petugas = :staff, catatan = :note
                     WHERE id_peminjaman = :id AND status = 'menunggu'"
                );
                $stmt->execute([
                    'staff' => $actorId,
                    'note'  => $note,
                    'id'    => $loanId,
                ]);
                $releaseUnits = $pdo->prepare(
                    "UPDATE alat_unit SET status='tersedia', id_peminjaman=NULL WHERE id_peminjaman=:loan"
                );
                $releaseUnits->execute(['loan' => $loanId]);
                $pdo->commit();

                message('success', 'Peminjaman berhasil ditolak dan stok dikembalikan.');
                $page = 'approval';
                break;

            case 'process_return':
                $fine = record_return(
                    $pdo,
                    posted_int('id_peminjaman', 1),
                    $actorId,
                    posted_string('tgl_kembali', 10, true),
                    posted_string('kondisi_kembali', 20, true),
                    posted_string('catatan', 255)
                );
                message('success', 'Pengembalian dicatat. Denda: Rp ' . number_format($fine, 0, ',', '.') . '.');
                $page = 'pengembalian';
                break;

            case 'quick_scan':
                $mode = posted_string('mode', 20, true);
                $scan = posted_string('scan_code', 30, true);

                if ($mode === 'stock') {
                    if ($role !== 'admin') {
                        throw new RuntimeException('Hanya admin yang dapat menambah stok melalui scan.');
                    }
                    $quantity = posted_int('scan_quantity', 1);
                    $name = increase_tool_stock($pdo, $scan, $quantity);
                    if ($name === null) {
                        $_SESSION['new_tool_barcode'] = $scan;
                        message('info', 'Barcode baru disiapkan pada formulir alat.');
                    } else {
                        message('success', "Stok {$name} bertambah {$quantity} unit.");
                    }
                    $page = 'alat';
                } elseif ($mode === 'borrow') {
                    $tool = scan_tool($pdo, $scan);
                    if (!$tool) {
                        throw new RuntimeException('Barcode alat tidak ditemukan. Tambahkan alat terlebih dahulu.');
                    }
                    $quantity = posted_int('scan_quantity', 1);
                    $unitId = ($tool['source'] ?? '') === 'unit' ? (int) $tool['id_unit'] : null;
                    if ($unitId !== null && $quantity !== 1) {
                        throw new RuntimeException('Barcode per unit hanya dapat dipinjam satu unit untuk setiap scan.');
                    }
                    create_loan(
                        $pdo,
                        posted_int('scan_user', 1),
                        (int) $tool['id_alat'],
                        $quantity,
                        posted_string('scan_loan_date', 10, true),
                        posted_string('scan_due_date', 10, true),
                        posted_string('scan_note', 255),
                        $unitId,
                        $unitId === null
                    );
                    message('success', "Pengajuan untuk {$tool['nama_alat']} dibuat dan menunggu persetujuan.");
                    $page = 'transactions';
                } elseif ($mode === 'return') {
                    $tool = scan_tool($pdo, $scan);
                    if (!$tool) {
                        throw new RuntimeException('Barcode alat tidak ditemukan.');
                    }
                    $loans = rows(
                        $pdo,
                        "SELECT id_peminjaman
                         FROM peminjaman
                         WHERE id_alat = :tool AND status = 'disetujui'
                         ORDER BY tgl_kembali_rencana",
                        ['tool' => $tool['id_alat']]
                    );
                    if (count($loans) !== 1) {
                        throw new RuntimeException(
                            count($loans) > 1
                                ? 'Ada beberapa transaksi aktif untuk alat ini. Pilih transaksi secara manual di halaman Pengembalian.'
                                : 'Tidak ada peminjaman aktif untuk barcode alat ini.'
                        );
                    }
                    $fine = record_return(
                        $pdo,
                        (int) $loans[0]['id_peminjaman'],
                        $actorId,
                        posted_string('scan_return_date', 10, true),
                        posted_string('scan_condition', 20, true),
                        posted_string('scan_note', 255)
                    );
                    message('success', "Pengembalian {$tool['nama_alat']} dicatat. Denda: Rp " . number_format($fine, 0, ',', '.') . '.');
                    $page = 'pengembalian';
                } else {
                    throw new RuntimeException('Mode scan tidak dikenali.');
                }
                break;

            default:
                throw new RuntimeException('Aksi tidak dikenali.');
        }
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($newImage) {
            delete_tool_image($newImage);
        }
        if ($exception instanceof PDOException) {
            error_log((string) $exception);
            message('error', 'Operasi database gagal. Periksa duplikasi kode/barcode/username, migrasi gambar, dan relasi data.');
        } else {
            message('error', $exception->getMessage());
        }

        $requested = (string) ($_POST['return_page'] ?? $page);
        $resolved = $aliases[$requested] ?? $requested;
        $page = in_array($resolved, $pages, true) ? $resolved : $defaultPage;
    }

    go('index.php?page=' . rawurlencode($page));
}