<?php
declare(strict_types=1);

function database_backup_marker(): string
{
    return '-- PINJAM_ASSET_DATABASE_BACKUP_V1';
}

function database_client_path(string $client): string
{
    $environmentKey = $client === 'mysqldump' ? 'MYSQLDUMP_BINARY' : 'MYSQL_BINARY';
    $override = getenv($environmentKey);
    if ($override !== false && trim($override) !== '') {
        if (!is_file($override)) {
            throw new RuntimeException("Klien database pada {$environmentKey} tidak ditemukan.");
        }
        return $override;
    }

    $suffix = DIRECTORY_SEPARATOR === '\\' ? '.exe' : '';
    $xamppRoot = dirname(dirname(PHP_BINARY));
    $candidate = $xamppRoot . DIRECTORY_SEPARATOR . 'mysql' . DIRECTORY_SEPARATOR . 'bin'
        . DIRECTORY_SEPARATOR . $client . $suffix;
    if (is_file($candidate)) {
        return $candidate;
    }

    if (DIRECTORY_SEPARATOR !== '\\') {
        return $client;
    }

    $pathEnvironment = getenv('PATH') ?: '';
    foreach (explode(PATH_SEPARATOR, $pathEnvironment) as $directory) {
        $pathCandidate = rtrim(trim($directory, " \t\""), '\\/')
            . DIRECTORY_SEPARATOR . $client . $suffix;
        if (is_file($pathCandidate)) {
            return $pathCandidate;
        }
    }

    throw new RuntimeException("Klien {$client} tidak ditemukan. Atur {$environmentKey} atau periksa instalasi XAMPP.");
}

function database_option_value(string $value): string
{
    return '"' . str_replace(
        ["\\", "\"", "\r", "\n"],
        ["\\\\", "\\\"", "\\r", "\\n"],
        $value
    ) . '"';
}

function create_database_client_options(): string
{
    $settings = db_settings();
    $path = tempnam(sys_get_temp_dir(), 'pinjam_mysql_');
    if ($path === false) {
        throw new RuntimeException('File sementara konfigurasi database tidak dapat dibuat.');
    }

    $contents = "[client]\n"
        . 'host=' . database_option_value($settings['host']) . "\n"
        . 'port=' . database_option_value($settings['port']) . "\n"
        . 'user=' . database_option_value($settings['user']) . "\n"
        . 'password=' . database_option_value($settings['password']) . "\n";

    if (file_put_contents($path, $contents, LOCK_EX) === false) {
        unlink($path);
        throw new RuntimeException('Konfigurasi sementara klien database tidak dapat ditulis.');
    }
    if (DIRECTORY_SEPARATOR !== '\\' && !chmod($path, 0600)) {
        unlink($path);
        throw new RuntimeException('Izin aman untuk file konfigurasi database tidak dapat diterapkan.');
    }

    return $path;
}

function run_database_client(
    string $client,
    string $optionsFile,
    array $arguments,
    ?string $inputFile,
    ?string $outputFile
): void {
    $clientPath = database_client_path($client);
    $errorFile = tempnam(sys_get_temp_dir(), 'pinjam_mysql_error_');
    if ($errorFile === false) {
        throw new RuntimeException('File sementara untuk hasil klien database tidak dapat dibuat.');
    }

    $command = array_merge(
        [$clientPath, '--defaults-extra-file=' . $optionsFile],
        $arguments
    );
    $nullDevice = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
    $descriptors = [
        0 => $inputFile !== null ? ['file', $inputFile, 'r'] : ['pipe', 'r'],
        1 => ['file', $outputFile ?? $nullDevice, 'w'],
        2 => ['file', $errorFile, 'w'],
    ];
    $pipes = [];
    $process = @proc_open($command, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($process)) {
        unlink($errorFile);
        throw new RuntimeException("Klien {$client} tidak dapat dijalankan.");
    }

    if (isset($pipes[0]) && is_resource($pipes[0])) {
        fclose($pipes[0]);
    }
    $exitCode = proc_close($process);
    $error = is_file($errorFile) ? trim((string) file_get_contents($errorFile)) : '';
    unlink($errorFile);

    if ($exitCode !== 0) {
        error_log("Database client {$client} exited with status {$exitCode}: " . substr($error, 0, 4000));
        throw new RuntimeException("Operasi database gagal dijalankan oleh klien {$client}. Periksa konfigurasi dan log server.");
    }
}

function create_database_backup_file(): array
{
    $rawDump = tempnam(sys_get_temp_dir(), 'pinjam_dump_');
    $backupFile = tempnam(sys_get_temp_dir(), 'pinjam_backup_');
    if ($rawDump === false || $backupFile === false) {
        if ($rawDump !== false) {
            unlink($rawDump);
        }
        if ($backupFile !== false) {
            unlink($backupFile);
        }
        throw new RuntimeException('File sementara untuk backup tidak dapat dibuat.');
    }

    $optionsFile = null;
    try {
        $optionsFile = create_database_client_options();
        $settings = db_settings();
        run_database_client(
            'mysqldump',
            $optionsFile,
            [
                '--single-transaction',
                '--routines',
                '--triggers',
                '--events',
                '--hex-blob',
                '--default-character-set=utf8mb4',
                $settings['name'],
            ],
            null,
            $rawDump
        );

        $destination = fopen($backupFile, 'wb');
        $source = fopen($rawDump, 'rb');
        if ($destination === false || $source === false) {
            if (is_resource($destination)) {
                fclose($destination);
            }
            if (is_resource($source)) {
                fclose($source);
            }
            throw new RuntimeException('File hasil backup tidak dapat dibaca atau ditulis.');
        }
        $written = fwrite($destination, database_backup_marker() . "\n");
        $copied = stream_copy_to_stream($source, $destination);
        fclose($source);
        fclose($destination);
        if ($written === false || $copied === false) {
            throw new RuntimeException('Isi backup database tidak dapat disiapkan untuk diunduh.');
        }

        return [
            'path' => $backupFile,
            'filename' => 'pinjam_asset_backup_' . date('Ymd_His') . '.sql',
        ];
    } catch (Throwable $exception) {
        unlink($backupFile);
        throw $exception;
    } finally {
        if (is_file($rawDump)) {
            unlink($rawDump);
        }
        if ($optionsFile !== null && is_file($optionsFile)) {
            unlink($optionsFile);
        }
    }
}

function send_database_backup(): never
{
    $backup = create_database_backup_file();
    try {
        if (!is_readable($backup['path'])) {
            throw new RuntimeException('File backup tidak dapat dibaca.');
        }

        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $backup['filename'] . '"');
        header('Content-Length: ' . (string) filesize($backup['path']));
        header('Cache-Control: no-store, no-cache, must-revalidate');
        readfile($backup['path']);
    } finally {
        if (is_file($backup['path'])) {
            unlink($backup['path']);
        }
    }
    exit;
}

function restore_database_backup(array $upload): void
{
    if (!isset($upload['error']) || (int) $upload['error'] !== UPLOAD_ERR_OK) {
        $uploadError = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
        if (in_array($uploadError, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new RuntimeException('Ukuran file backup melewati batas unggahan server.');
        }
        if ($uploadError === UPLOAD_ERR_NO_FILE) {
            throw new RuntimeException('Pilih file backup terlebih dahulu.');
        }
        throw new RuntimeException('Unggahan backup gagal. Coba pilih file kembali.');
    }

    $temporaryPath = (string) ($upload['tmp_name'] ?? '');
    $filename = (string) ($upload['name'] ?? '');
    $size = (int) ($upload['size'] ?? 0);
    if (!is_uploaded_file($temporaryPath) || strtolower(pathinfo($filename, PATHINFO_EXTENSION)) !== 'sql') {
        throw new RuntimeException('File restore harus berupa unggahan SQL yang valid.');
    }
    if ($size < 1 || $size > 134217728) {
        throw new RuntimeException('Ukuran file backup harus lebih dari 0 dan tidak melebihi 128 MB.');
    }

    $handle = @fopen($temporaryPath, 'rb');
    if ($handle === false) {
        throw new RuntimeException('File backup tidak dapat dibaca.');
    }
    $header = fgets($handle, 256);
    fclose($handle);
    if (!is_string($header) || trim($header) !== database_backup_marker()) {
        throw new RuntimeException('File bukan backup PINJAM.ASSET yang valid.');
    }

    $optionsFile = create_database_client_options();
    try {
        $settings = db_settings();
        run_database_client(
            'mysql',
            $optionsFile,
            [
                '--default-character-set=utf8mb4',
                '--database=' . $settings['name'],
            ],
            $temporaryPath,
            null
        );
    } finally {
        if (is_file($optionsFile)) {
            unlink($optionsFile);
        }
    }
}

function truncate_non_user_tables(PDO $pdo): int
    {
        $schema = $pdo->query('SELECT DATABASE()')->fetchColumn();
        if (!is_string($schema) || $schema === '') {
            throw new RuntimeException('Database aktif tidak dapat ditentukan.');
        }

        $usersTableStmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM information_schema.TABLES
             WHERE TABLE_SCHEMA=:schema AND TABLE_NAME='users' AND TABLE_TYPE='BASE TABLE'"
        );
        $usersTableStmt->execute(['schema' => $schema]);
        if ((int) $usersTableStmt->fetchColumn() !== 1) {
            throw new RuntimeException('Pengosongan dibatalkan: tabel users tidak ditemukan sebagai tabel database.');
        }

        $tablesStmt = $pdo->prepare(
            "SELECT TABLE_NAME
             FROM information_schema.TABLES
             WHERE TABLE_SCHEMA=:schema AND TABLE_TYPE='BASE TABLE' AND TABLE_NAME<>'users'
             ORDER BY TABLE_NAME"
        );
        $tablesStmt->execute(['schema' => $schema]);
        $remaining = [];
        foreach ($tablesStmt->fetchAll(PDO::FETCH_COLUMN) as $tableName) {
            $remaining[(string) $tableName] = true;
        }

        if (!$remaining) {
            return 0;
        }

        $accountRelationsStmt = $pdo->prepare(
            "SELECT TABLE_NAME, REFERENCED_TABLE_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE CONSTRAINT_SCHEMA=:constraint_schema
               AND TABLE_NAME='users'
               AND REFERENCED_TABLE_SCHEMA=:referenced_schema
               AND REFERENCED_TABLE_NAME IS NOT NULL
               AND REFERENCED_TABLE_NAME<>'users'"
        );
        $accountRelationsStmt->execute([
            'constraint_schema' => $schema,
            'referenced_schema' => $schema,
        ]);
        if ($accountRelationsStmt->fetch()) {
            throw new RuntimeException('Pengosongan dibatalkan: tabel users memiliki relasi ke tabel lain dan data akun tidak boleh diubah.');
        }

        $relationsStmt = $pdo->prepare(
            "SELECT TABLE_NAME, REFERENCED_TABLE_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE CONSTRAINT_SCHEMA=:constraint_schema
               AND REFERENCED_TABLE_SCHEMA=:referenced_schema
               AND TABLE_NAME<>'users'
               AND REFERENCED_TABLE_NAME IS NOT NULL"
        );
        $relationsStmt->execute([
            'constraint_schema' => $schema,
            'referenced_schema' => $schema,
        ]);
        $childrenByParent = [];
        foreach ($relationsStmt->fetchAll(PDO::FETCH_ASSOC) as $relation) {
            $child = (string) $relation['TABLE_NAME'];
            $parent = (string) $relation['REFERENCED_TABLE_NAME'];
            if ($child !== $parent && isset($remaining[$child], $remaining[$parent])) {
                $childrenByParent[$parent][$child] = true;
            }
        }

        $tablesToTruncate = $remaining;
        $truncateOrder = [];
        while ($remaining) {
            $ready = [];
            foreach ($remaining as $tableName => $_) {
                $hasRemainingChild = false;
                foreach ($childrenByParent[$tableName] ?? [] as $child => $_child) {
                    if (isset($remaining[$child])) {
                        $hasRemainingChild = true;
                        break;
                    }
                }
                if (!$hasRemainingChild) {
                    $ready[] = $tableName;
                }
            }

            if (!$ready) {
                throw new RuntimeException('Pengosongan dibatalkan: relasi antar tabel membentuk siklus, urutan TRUNCATE aman tidak dapat ditentukan.');
            }

            foreach ($ready as $tableName) {
                $truncateOrder[] = $tableName;
                unset($remaining[$tableName]);
            }
        }

        $foreignKeysStmt = $pdo->prepare(
            "SELECT k.TABLE_NAME, k.CONSTRAINT_NAME, k.COLUMN_NAME,
                    k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME,
                    k.ORDINAL_POSITION, r.UPDATE_RULE, r.DELETE_RULE
             FROM information_schema.KEY_COLUMN_USAGE k
             JOIN information_schema.REFERENTIAL_CONSTRAINTS r
               ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA
              AND r.TABLE_NAME=k.TABLE_NAME
              AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME
             WHERE k.CONSTRAINT_SCHEMA=:constraint_schema
               AND k.REFERENCED_TABLE_SCHEMA=:referenced_schema
               AND k.TABLE_NAME<>'users'
               AND k.REFERENCED_TABLE_NAME<>'users'
             ORDER BY k.TABLE_NAME, k.CONSTRAINT_NAME, k.ORDINAL_POSITION"
        );
        $foreignKeysStmt->execute([
            'constraint_schema' => $schema,
            'referenced_schema' => $schema,
        ]);
        $foreignKeys = [];
        foreach ($foreignKeysStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $tableName = (string) $row['TABLE_NAME'];
            $constraintName = (string) $row['CONSTRAINT_NAME'];
            $key = $tableName . "\0" . $constraintName;
            if (!isset($foreignKeys[$key])) {
                $foreignKeys[$key] = [
                    'table' => $tableName,
                    'name' => $constraintName,
                    'parent' => (string) $row['REFERENCED_TABLE_NAME'],
                    'update_rule' => strtoupper((string) $row['UPDATE_RULE']),
                    'delete_rule' => strtoupper((string) $row['DELETE_RULE']),
                    'columns' => [],
                    'referenced_columns' => [],
                ];
            }
            $foreignKeys[$key]['columns'][] = (string) $row['COLUMN_NAME'];
            $foreignKeys[$key]['referenced_columns'][] = (string) $row['REFERENCED_COLUMN_NAME'];
        }

        $quoteIdentifier = static function (string $identifier): string {
            return '`' . str_replace('`', '``', $identifier) . '`';
        };
        $allowedRules = ['CASCADE', 'SET NULL', 'RESTRICT', 'NO ACTION', 'SET DEFAULT'];
        foreach ($foreignKeys as $foreignKey) {
            if (!isset($tablesToTruncate[$foreignKey['table']]) || !isset($tablesToTruncate[$foreignKey['parent']]) ||
                !in_array($foreignKey['update_rule'], $allowedRules, true) ||
                !in_array($foreignKey['delete_rule'], $allowedRules, true)) {
                throw new RuntimeException('Pengosongan dibatalkan: definisi foreign key tidak dapat diproses dengan aman.');
            }
        }

        $droppedForeignKeys = [];
        $operationError = null;
        try {
            foreach ($foreignKeys as $foreignKey) {
                $pdo->exec(
                    'ALTER TABLE ' . $quoteIdentifier($foreignKey['table'])
                    . ' DROP FOREIGN KEY ' . $quoteIdentifier($foreignKey['name'])
                );
                $droppedForeignKeys[] = $foreignKey;
            }

            foreach ($truncateOrder as $tableName) {
                $pdo->exec('TRUNCATE TABLE ' . $quoteIdentifier($tableName));
            }
        } catch (Throwable $exception) {
            $operationError = $exception;
        }

        $restoreErrors = [];
        foreach ($droppedForeignKeys as $foreignKey) {
            $columns = implode(', ', array_map($quoteIdentifier, $foreignKey['columns']));
            $referencedColumns = implode(', ', array_map($quoteIdentifier, $foreignKey['referenced_columns']));
            $restoreSql = 'ALTER TABLE ' . $quoteIdentifier($foreignKey['table'])
                . ' ADD CONSTRAINT ' . $quoteIdentifier($foreignKey['name'])
                . ' FOREIGN KEY (' . $columns . ') REFERENCES '
                . $quoteIdentifier($foreignKey['parent']) . ' (' . $referencedColumns . ')'
                . ' ON DELETE ' . $foreignKey['delete_rule']
                . ' ON UPDATE ' . $foreignKey['update_rule'];

            try {
                $pdo->exec($restoreSql);
            } catch (Throwable $exception) {
                $restoreErrors[] = $exception;
            }
        }

        if ($restoreErrors) {
            foreach ($restoreErrors as $exception) {
                error_log('Failed to restore a foreign key after data purge: ' . (string) $exception);
            }
            throw new RuntimeException(
                'Pengosongan gagal dan sebagian relasi foreign key tidak dapat dipulihkan. Hentikan perubahan data dan pulihkan backup database.',
                0,
                $restoreErrors[0]
            );
        }
        if ($operationError !== null) {
            throw $operationError;
        }

        return count($truncateOrder);
}
