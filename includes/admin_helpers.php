<?php
function form_token(): void
{
    echo '<input type="hidden" name="csrf" value="' . h(token()) . '">';
}

function make_tool_code(PDO $pdo): string
{
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $code = 'ALT-' . strtoupper(bin2hex(random_bytes(3)));
        $stmt = $pdo->prepare('SELECT 1 FROM alat WHERE kode_alat=:code');
        $stmt->execute(['code' => $code]);
        if (!$stmt->fetchColumn()) {
            return $code;
        }
    }
    throw new RuntimeException('Kode alat otomatis tidak dapat dibuat. Muat ulang halaman.');
}

function generate_tool_units(PDO $pdo, int $toolId, string $baseCode, int $count): void
{
    if ($count <= 0) {
        return;
    }
    $cleanBase = trim($baseCode) !== '' ? trim($baseCode) : ('ALT-' . $toolId);
    $cleanBase = substr($cleanBase, 0, 38);

    $stmtCount = $pdo->prepare('SELECT COUNT(*) FROM alat_unit WHERE id_alat=:id');
    $stmtCount->execute(['id' => $toolId]);
    $seq = (int) $stmtCount->fetchColumn() + 1;

    $checkStmt = $pdo->prepare('SELECT 1 FROM alat_unit WHERE kode_barcode=:code LIMIT 1');
    $insertStmt = $pdo->prepare('INSERT INTO alat_unit (id_alat,kode_barcode,status) VALUES (:id,:code,\'tersedia\')');

    for ($i = 0; $i < $count; $i++) {
        do {
            $suffix = '-' . str_pad((string) $seq, 2, '0', STR_PAD_LEFT);
            $candidate = $cleanBase . $suffix;
            $checkStmt->execute(['code' => $candidate]);
            $exists = (bool) $checkStmt->fetchColumn();
            $seq++;
        } while ($exists);

        $insertStmt->execute(['id' => $toolId, 'code' => $candidate]);
    }
}

function sync_tool_units(PDO $pdo, int $toolId, string $baseCode, int $targetAvailableStock): void
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM alat_unit WHERE id_alat=:id AND status='tersedia'");
    $stmt->execute(['id' => $toolId]);
    $currentAvailable = (int) $stmt->fetchColumn();

    if ($targetAvailableStock > $currentAvailable) {
        generate_tool_units($pdo, $toolId, $baseCode, $targetAvailableStock - $currentAvailable);
    } elseif ($targetAvailableStock < $currentAvailable) {
        $toRemove = $currentAvailable - $targetAvailableStock;
        $del = $pdo->prepare("DELETE FROM alat_unit WHERE id_alat=:id AND status='tersedia' ORDER BY id_unit DESC LIMIT " . (int) $toRemove);
        $del->execute(['id' => $toolId]);
    }
}

function ensure_alat_unit_schema(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    $exists = (bool) $pdo->query("SHOW TABLES LIKE 'alat_unit'")->fetchColumn();
    if (!$exists) {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS `alat_unit` (
              `id_unit` int(11) NOT NULL AUTO_INCREMENT,
              `id_alat` int(11) NOT NULL,
              `kode_barcode` varchar(50) NOT NULL,
              `status` enum('tersedia','dipinjam','rusak') NOT NULL DEFAULT 'tersedia',
              `id_peminjaman` int(11) DEFAULT NULL,
              `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
              PRIMARY KEY (`id_unit`),
              UNIQUE KEY `uq_alat_unit_barcode` (`kode_barcode`),
              KEY `fk_alat_unit_alat` (`id_alat`),
              KEY `fk_alat_unit_peminjaman` (`id_peminjaman`),
              CONSTRAINT `fk_alat_unit_alat` FOREIGN KEY (`id_alat`) REFERENCES `alat` (`id_alat`) ON DELETE CASCADE ON UPDATE CASCADE,
              CONSTRAINT `fk_alat_unit_peminjaman` FOREIGN KEY (`id_peminjaman`) REFERENCES `peminjaman` (`id_peminjaman`) ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    $missing = $pdo->query(
        "SELECT a.id_alat, a.kode_alat, a.barcode, a.stok
         FROM alat a
         LEFT JOIN alat_unit u ON u.id_alat = a.id_alat
         WHERE a.stok > 0
         GROUP BY a.id_alat
         HAVING COUNT(u.id_unit) = 0"
    )->fetchAll();

    foreach ($missing as $tool) {
        $base = trim((string) ($tool['barcode'] ?: $tool['kode_alat']));
        generate_tool_units($pdo, (int) $tool['id_alat'], $base, (int) $tool['stok']);
    }
}

function scan_tool_or_unit(PDO $pdo, string $value): ?array
{
    $stmt = $pdo->prepare(
        'SELECT u.id_unit, u.kode_barcode, u.status AS unit_status, u.id_peminjaman AS unit_loan_id,
                a.id_alat, a.nama_alat, a.stok, a.kode_alat, a.barcode
         FROM alat_unit u
         JOIN alat a ON a.id_alat = u.id_alat
         WHERE u.kode_barcode = :code
         LIMIT 1'
    );
    $stmt->execute(['code' => $value]);
    $unit = $stmt->fetch();
    if ($unit) {
        $unit['source'] = 'unit';
        return $unit;
    }

    $stmt = $pdo->prepare('SELECT id_alat,nama_alat,stok,kode_alat,barcode FROM alat WHERE barcode=:barcode OR kode_alat=:code LIMIT 1');
    $stmt->execute(['barcode' => $value, 'code' => $value]);
    $tool = $stmt->fetch();
    if ($tool) {
        $tool['source'] = 'tool';
        return $tool;
    }
    return null;
}

function scan_tool(PDO $pdo, string $value): ?array
{
    return scan_tool_or_unit($pdo, $value);
}

function increase_tool_stock(PDO $pdo, string $barcode, int $quantity): ?string
{
    $pdo->beginTransaction();
    $found = scan_tool_or_unit($pdo, $barcode);
    if (!$found) {
        $pdo->rollBack();
        return null;
    }

    $stmt = $pdo->prepare('SELECT id_alat,nama_alat,kode_alat,barcode FROM alat WHERE id_alat=:id FOR UPDATE');
    $stmt->execute(['id' => $found['id_alat']]);
    $tool = $stmt->fetch();
    if (!$tool) {
        $pdo->rollBack();
        return null;
    }

    $stmt = $pdo->prepare('UPDATE alat SET stok=stok+:quantity WHERE id_alat=:id');
    $stmt->execute(['quantity' => $quantity, 'id' => $tool['id_alat']]);

    $base = trim((string) ($tool['barcode'] ?: $tool['kode_alat']));
    generate_tool_units($pdo, (int) $tool['id_alat'], $base, $quantity);

    $pdo->commit();
    return $tool['nama_alat'];
}

function create_loan(PDO $pdo, int $userId, int $toolId, int $quantity, string $loanDate, string $dueDate, ?string $note, ?int $unitId = null, bool $singleBarcodeLock = false): void
{
    if (!valid_date($loanDate) || !valid_date($dueDate) || $dueDate < $loanDate) {
        throw new RuntimeException('Tanggal pinjam atau rencana kembali tidak valid.');
    }
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM peminjaman WHERE id_user=:id AND status IN ('menunggu','disetujui')");
    $stmt->execute(['id' => $userId]);
    if ((int) $stmt->fetchColumn() >= 3) {
        throw new RuntimeException('Peminjam sudah mencapai batas 3 peminjaman aktif.');
    }
    $stmt = $pdo->prepare("SELECT 1 FROM users WHERE id_user=:id AND role='peminjam' AND status='aktif'");
    $stmt->execute(['id' => $userId]);
    if (!$stmt->fetchColumn()) {
        throw new RuntimeException('Peminjam tidak ditemukan atau tidak aktif.');
    }
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT stok,nama_alat FROM alat WHERE id_alat=:tool FOR UPDATE');
        $stmt->execute(['tool' => $toolId]);
        $tool = $stmt->fetch();
        if (!$tool) {
            throw new RuntimeException('Alat tidak ditemukan.');
        }

        if ($unitId !== null) {
            $unitStmt = $pdo->prepare('SELECT id_unit,kode_barcode,status,id_peminjaman FROM alat_unit WHERE id_unit=:uid AND id_alat=:tool FOR UPDATE');
            $unitStmt->execute(['uid' => $unitId, 'tool' => $toolId]);
            $unit = $unitStmt->fetch();
            if (!$unit) {
                throw new RuntimeException('Barcode unit tidak ditemukan.');
            }
            if ($unit['status'] !== 'tersedia' || $unit['id_peminjaman'] !== null) {
                throw new RuntimeException("Barcode {$unit['kode_barcode']} ({$tool['nama_alat']}) sudah diajukan atau sedang dipinjam dan tidak tersedia.");
            }
        } elseif ($singleBarcodeLock) {
            $stmt = $pdo->prepare("SELECT 1 FROM peminjaman WHERE id_alat=:tool AND status IN ('menunggu','disetujui') LIMIT 1");
            $stmt->execute(['tool' => $toolId]);
            if ($stmt->fetchColumn()) {
                throw new RuntimeException("Barcode untuk {$tool['nama_alat']} sedang dipinjam dan belum dikembalikan, tidak bisa dipinjam lagi dengan barcode yang sama.");
            }
        }

        if ((int) $tool['stok'] < $quantity) {
            throw new RuntimeException("Stok {$tool['nama_alat']} tidak mencukupi (tersedia {$tool['stok']} unit).");
        }

        $stmt = $pdo->prepare('UPDATE alat SET stok=stok-:quantity WHERE id_alat=:tool');
        $stmt->execute(['quantity' => $quantity, 'tool' => $toolId]);

        $stmt = $pdo->prepare(
            'INSERT INTO peminjaman (id_user,id_alat,jumlah,tgl_pinjam,tgl_kembali_rencana,catatan)
             VALUES (:user,:tool,:quantity,:loan_date,:due_date,:note)'
        );
        $stmt->execute([
            'user' => $userId, 'tool' => $toolId, 'quantity' => $quantity,
            'loan_date' => $loanDate, 'due_date' => $dueDate, 'note' => $note,
        ]);
        $loanId = (int) $pdo->lastInsertId();

        $remainingToAssign = $quantity;
        if ($unitId !== null) {
            $assignSpecific = $pdo->prepare(
                "UPDATE alat_unit SET status='dipinjam', id_peminjaman=:loan
                 WHERE id_unit=:uid AND status='tersedia' AND id_peminjaman IS NULL"
            );
            $assignSpecific->execute(['loan' => $loanId, 'uid' => $unitId]);
            if ($assignSpecific->rowCount() !== 1) {
                throw new RuntimeException('Barcode tersebut sudah tidak tersedia. Pilih barcode lain.');
            }
            $remainingToAssign--;
        }
        if ($remainingToAssign > 0) {
            $assignMore = $pdo->prepare(
                "UPDATE alat_unit SET status='dipinjam', id_peminjaman=:loan
                 WHERE id_alat=:tool AND status='tersedia'
                 ORDER BY id_unit ASC LIMIT " . (int) $remainingToAssign
            );
            $assignMore->execute(['loan' => $loanId, 'tool' => $toolId]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function record_return(PDO $pdo, int $loanId, int $staffId, string $returnDate, string $condition, ?string $note): int
{
    if (!valid_date($returnDate) || !in_array($condition, ['baik', 'rusak ringan', 'rusak berat'], true)) {
        throw new RuntimeException('Tanggal atau kondisi pengembalian tidak valid.');
    }
    $pdo->beginTransaction();
    $stmt = $pdo->prepare(
        "SELECT tgl_pinjam,tgl_kembali_rencana,jumlah,
         GREATEST(0,DATEDIFF(:return_date,tgl_kembali_rencana)) AS late_days
         FROM peminjaman WHERE id_peminjaman=:id AND status='disetujui' FOR UPDATE"
    );
    $stmt->execute(['return_date' => $returnDate, 'id' => $loanId]);
    $loan = $stmt->fetch();
    if (!$loan) {
        throw new RuntimeException('Pengembalian hanya dapat diproses untuk peminjaman yang disetujui.');
    }
    if ($returnDate < $loan['tgl_pinjam']) {
        throw new RuntimeException('Tanggal kembali tidak boleh sebelum tanggal pinjam.');
    }

    $lateDays = (int) $loan['late_days'];
    $fine = $lateDays * (int) $loan['jumlah'] * 2000;
    $stmt = $pdo->prepare(
        'INSERT INTO pengembalian (id_peminjaman,id_petugas,tgl_kembali,kondisi_kembali,hari_terlambat,denda,catatan)
         VALUES (:loan,:staff,:date,:condition,:late,:fine,:note)'
    );
    $stmt->execute([
        'loan' => $loanId, 'staff' => $staffId, 'date' => $returnDate, 'condition' => $condition,
        'late' => $lateDays, 'fine' => $fine, 'note' => $note,
    ]);

    $releaseUnits = $pdo->prepare("UPDATE alat_unit SET status='tersedia', id_peminjaman=NULL WHERE id_peminjaman=:loan");
    $releaseUnits->execute(['loan' => $loanId]);

    $pdo->commit();
    return $fine;
}

function delete_record_form(string $action, string $field, int $id, string $page): void
{
    echo '<form method="post" class="inline" onsubmit="return confirm(\'Yakin ingin menghapus data ini?\')">';
    form_token();
    echo '<input type="hidden" name="action" value="' . h($action) . '"><input type="hidden" name="' . h($field) . '" value="' . $id . '"><input type="hidden" name="return_page" value="' . h($page) . '"><button class="button danger small" type="submit">Hapus</button></form>';
}
