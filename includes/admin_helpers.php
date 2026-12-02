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

function call_stored_procedure(PDO $pdo, string $sql, array $parameters = []): array
{
    $statement = $pdo->prepare($sql);
    $statement->execute($parameters);
    $rows = [];

    do {
        if ($statement->columnCount() > 0) {
            $rows = array_merge($rows, $statement->fetchAll());
        }
    } while ($statement->nextRowset());

    $statement->closeCursor();
    return $rows;
}

function create_loan(PDO $pdo, int $userId, int $toolId, int $quantity, string $loanDate, string $dueDate, ?string $note, ?int $unitId = null, bool $singleBarcodeLock = false, array $unitIds = [], bool $assignAvailableUnits = true): void
{
    if (!valid_date($loanDate) || !valid_date($dueDate) || $dueDate < $loanDate) {
        throw new RuntimeException('Tanggal pinjam atau rencana kembali tidak valid.');
    }

    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) {
        $pdo->beginTransaction();
    }
    try {
        $stmt = $pdo->prepare("SELECT id_user FROM users WHERE id_user=:id AND role='peminjam' AND status='aktif' FOR UPDATE");
        $stmt->execute(['id' => $userId]);
        if (!$stmt->fetchColumn()) {
            throw new RuntimeException('Peminjam tidak ditemukan atau tidak aktif.');
        }

        $activeQuantityStmt = $pdo->prepare(
            "SELECT COALESCE(SUM(jumlah),0) FROM peminjaman
             WHERE id_user=:user AND status IN ('menunggu','disetujui')"
        );
        $activeQuantityStmt->execute(['user' => $userId]);
        $activeQuantity = (int) $activeQuantityStmt->fetchColumn();
        if ($activeQuantity + $quantity > 3) {
            throw new RuntimeException('Peminjam hanya dapat memiliki maksimal 3 unit dalam pengajuan aktif.');
        }

        $stmt = $pdo->prepare('SELECT stok,nama_alat FROM alat WHERE id_alat=:tool FOR UPDATE');
        $stmt->execute(['tool' => $toolId]);
        $tool = $stmt->fetch();
        if (!$tool) {
            throw new RuntimeException('Alat tidak ditemukan.');
        }

        $requestedUnitIds = $unitIds;
        if ($unitId !== null) {
            $requestedUnitIds[] = $unitId;
        }
        $requestedUnitIds = array_values(array_unique(array_map('intval', $requestedUnitIds)));

        if ($requestedUnitIds) {
            if (count($requestedUnitIds) !== $quantity) {
                throw new RuntimeException("Jumlah barcode unit harus sesuai dengan jumlah {$tool['nama_alat']} yang diajukan.");
            }
            foreach ($requestedUnitIds as $requestedUnitId) {
                $unitStmt = $pdo->prepare('SELECT id_unit,kode_barcode,status,id_peminjaman FROM alat_unit WHERE id_unit=:uid AND id_alat=:tool FOR UPDATE');
                $unitStmt->execute(['uid' => $requestedUnitId, 'tool' => $toolId]);
                $unit = $unitStmt->fetch();
                if (!$unit) {
                    throw new RuntimeException('Barcode unit tidak ditemukan.');
                }
                if ($unit['status'] !== 'tersedia' || $unit['id_peminjaman'] !== null) {
                    throw new RuntimeException("Barcode {$unit['kode_barcode']} ({$tool['nama_alat']}) sudah diajukan atau sedang dipinjam dan tidak tersedia.");
                }
            }
        } elseif ($singleBarcodeLock) {
            $stmt = $pdo->prepare("SELECT 1 FROM peminjaman WHERE id_alat=:tool AND status IN ('menunggu','disetujui') LIMIT 1");
            $stmt->execute(['tool' => $toolId]);
            if ($stmt->fetchColumn()) {
                throw new RuntimeException("Barcode untuk {$tool['nama_alat']} sedang dipinjam dan belum dikembalikan, tidak bisa dipinjam lagi dengan barcode yang sama.");
            }
        }

        $pendingStmt = $pdo->prepare("SELECT COALESCE(SUM(jumlah),0) FROM peminjaman WHERE id_alat=:tool AND status='menunggu'");
        $pendingStmt->execute(['tool' => $toolId]);
        $availableStock = (int) $tool['stok'] - (int) $pendingStmt->fetchColumn();
        if ($availableStock < $quantity) {
            throw new RuntimeException("Stok {$tool['nama_alat']} tidak mencukupi (tersedia " . max(0, $availableStock) . ' unit setelah pengajuan menunggu).');
        }

        $procedureRows = call_stored_procedure(
            $pdo,
            'CALL sp_ajukan_peminjaman(?, ?, ?, ?, ?)',
            [$userId, $toolId, $quantity, $loanDate, $dueDate]
        );
        $loanId = 0;
        foreach ($procedureRows as $row) {
            if (isset($row['id_peminjaman_baru'])) {
                $loanId = (int) $row['id_peminjaman_baru'];
                break;
            }
        }
        if ($loanId < 1) {
            throw new RuntimeException('Stored procedure pengajuan tidak mengembalikan ID peminjaman.');
        }

        if ($note !== null) {
            $noteStmt = $pdo->prepare('UPDATE peminjaman SET catatan=:note WHERE id_peminjaman=:id');
            $noteStmt->execute(['note' => $note, 'id' => $loanId]);
        }

        $remainingToAssign = $quantity;
        if ($requestedUnitIds) {
            $assignSpecific = $pdo->prepare(
                "UPDATE alat_unit SET status='dipinjam', id_peminjaman=:loan
                 WHERE id_unit=:uid AND id_alat=:tool AND status='tersedia' AND id_peminjaman IS NULL"
            );
            foreach ($requestedUnitIds as $requestedUnitId) {
                $assignSpecific->execute(['loan' => $loanId, 'uid' => $requestedUnitId, 'tool' => $toolId]);
                if ($assignSpecific->rowCount() !== 1) {
                    throw new RuntimeException('Salah satu barcode unit sudah tidak tersedia. Pilih barcode lain.');
                }
            }
            $remainingToAssign -= count($requestedUnitIds);
        }
        if ($remainingToAssign > 0 && $assignAvailableUnits) {
            $assignMore = $pdo->prepare(
                "UPDATE alat_unit SET status='dipinjam', id_peminjaman=:loan
                 WHERE id_alat=:tool AND status='tersedia'
                 ORDER BY id_unit ASC LIMIT " . (int) $remainingToAssign
            );
            $assignMore->execute(['loan' => $loanId, 'tool' => $toolId]);
            if ($assignMore->rowCount() !== $remainingToAssign) {
                throw new RuntimeException('Barcode unit tersedia tidak mencukupi untuk jumlah peminjaman.');
            }
        }

        if ($ownsTransaction) {
            $pdo->commit();
        }
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
        if ($sqlState === '45000') {
            throw new RuntimeException('Batas maksimal 3 peminjaman aktif telah tercapai. Selesaikan peminjaman aktif sebelum mengajukan lagi.', 0, $exception);
        }
        throw $exception;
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
    $stmt = $pdo->prepare("SELECT tgl_pinjam FROM peminjaman WHERE id_peminjaman=:id AND status='disetujui'");
    $stmt->execute(['id' => $loanId]);
    $loan = $stmt->fetch();
    if (!$loan) {
        throw new RuntimeException('Pengembalian hanya dapat diproses untuk peminjaman yang disetujui.');
    }
    if ($returnDate < $loan['tgl_pinjam']) {
        throw new RuntimeException('Tanggal kembali tidak boleh sebelum tanggal pinjam.');
    }

    try {
        $procedureRows = call_stored_procedure(
            $pdo,
            'CALL sp_proses_pengembalian(?, ?, ?, ?)',
            [$loanId, $staffId, $returnDate, $condition]
        );
    } catch (PDOException $exception) {
        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
        if ($sqlState === '45000') {
            throw new RuntimeException('Pengembalian gagal: peminjaman tidak lagi berstatus disetujui.', 0, $exception);
        }
        throw $exception;
    }

    $result = null;
    foreach ($procedureRows as $row) {
        if (array_key_exists('denda', $row) && array_key_exists('hari_terlambat', $row)) {
            $result = $row;
            break;
        }
    }
    if ($result === null) {
        throw new RuntimeException('Stored procedure pengembalian tidak mengembalikan perhitungan denda.');
    }

    $pdo->beginTransaction();
    try {
        if ($note !== null) {
            $noteStmt = $pdo->prepare('UPDATE pengembalian SET catatan=:note WHERE id_peminjaman=:loan');
            $noteStmt->execute(['note' => $note, 'loan' => $loanId]);
        }

        $releaseUnits = $pdo->prepare("UPDATE alat_unit SET status='tersedia', id_peminjaman=NULL WHERE id_peminjaman=:loan");
        $releaseUnits->execute(['loan' => $loanId]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    return (int) round((float) $result['denda']);
}

function delete_record_form(string $action, string $field, int $id, string $page): void
{
    echo '<form method="post" class="inline" onsubmit="return confirm(\'Yakin ingin menghapus data ini?\')">';
    form_token();
    echo '<input type="hidden" name="action" value="' . h($action) . '"><input type="hidden" name="' . h($field) . '" value="' . $id . '"><input type="hidden" name="return_page" value="' . h($page) . '"><button class="button danger small" type="submit">Hapus</button></form>';
}

function loan_receipt_record(PDO $pdo, int $loanId): ?array
{
    $result = rows(
        $pdo,
        'SELECT p.*, u.nama_lengkap, u.username,
                a.nama_alat, a.kode_alat, k.nama_kategori,
                approval_staff.nama_lengkap AS nama_petugas,
                r.id_pengembalian, r.id_petugas AS id_petugas_kembali,
                r.tgl_kembali, r.kondisi_kembali, r.hari_terlambat, r.denda,
                return_staff.nama_lengkap AS nama_petugas_kembali,
                (SELECT GROUP_CONCAT(au.kode_barcode ORDER BY au.id_unit SEPARATOR \', \')
                 FROM alat_unit au WHERE au.id_peminjaman=p.id_peminjaman) AS kode_barcodes
         FROM peminjaman p
         JOIN users u ON u.id_user=p.id_user
         JOIN alat a ON a.id_alat=p.id_alat
         JOIN kategori k ON k.id_kategori=a.id_kategori
         LEFT JOIN users approval_staff ON approval_staff.id_user=p.id_petugas
         LEFT JOIN pengembalian r ON r.id_peminjaman=p.id_peminjaman
         LEFT JOIN users return_staff ON return_staff.id_user=r.id_petugas
         WHERE p.id_peminjaman=?',
        [$loanId]
    );

    return $result[0] ?? null;
}
