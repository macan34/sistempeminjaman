<?php
                if (!defined('ADMIN_PAGE_RENDER')) {
                    http_response_code(404);
                    exit;
                }
                /** @var \PDO $pdo */
                global $pdo;
                $query = trim((string) ($_GET['q'] ?? ''));
                $editId = (int) ($_GET['edit'] ?? 0);
                $editing = $editId ? (rows($pdo, 'SELECT * FROM alat WHERE id_alat=?', [$editId])[0] ?? null) : null;
                $categories = rows($pdo, 'SELECT id_kategori,nama_kategori FROM kategori ORDER BY nama_kategori');
                $sql = 'SELECT a.*,k.nama_kategori FROM alat a JOIN kategori k ON k.id_kategori=a.id_kategori';
                $params = [];
                if ($query !== '') {
                    $sql .= ' WHERE a.nama_alat LIKE :q1 OR a.kode_alat LIKE :q2 OR a.barcode LIKE :q3 OR k.nama_kategori LIKE :q4';
                    $params = array_fill_keys(['q1','q2','q3','q4'], '%' . $query . '%');
                }
                $sql .= ' ORDER BY a.id_alat DESC';
                $tools = rows($pdo, $sql, $params);
                $scanned = $_SESSION['new_tool_barcode'] ?? null;
                unset($_SESSION['new_tool_barcode']);
                $drawerOpen = (bool) ($editing || $scanned || isset($_GET['new']));

                // Load all units for tools on this page
                $hasUnitTable = (bool) $pdo->query("SHOW TABLES LIKE 'alat_unit'")->fetchColumn();
                $unitsByTool = [];
                if ($hasUnitTable && $tools) {
                    $ids = array_column($tools, 'id_alat');
                    $phs = implode(',', array_fill(0, count($ids), '?'));
                    $stmtU = $pdo->prepare("SELECT id_unit, id_alat, kode_barcode, status FROM alat_unit WHERE id_alat IN ($phs) ORDER BY id_unit ASC");
                    $stmtU->execute($ids);
                    foreach ($stmtU->fetchAll() as $u) {
                        $unitsByTool[(int)$u['id_alat']][] = $u;
                    }
                }
                ?>
                <div class="page-intro"><div><span class="section-kicker">INVENTORY CONTROL</span><h2>Master alat <span class="count-pill"><?= h(count($tools)) ?></span></h2><p>Kelola stok, kondisi, dan barcode unik per unit peralatan.</p></div><div class="intro-actions"><a class="button secondary" href="index.php?page=label<?= $query !== '' ? '&q=' . urlencode($query) : '' ?>">Cetak semua label</a><button class="button secondary is-hidden" type="button" data-print-selected>Cetak terpilih (<span data-selected-count>0</span>)</button><button class="button primary" type="button" data-open-drawer="#tool-drawer">Tambah alat</button></div></div>
                <div class="panel scan-strip"><div class="scan-strip-copy"><span class="scan-orb">⌁</span><div><strong>Scan untuk tambah stok</strong><small>Scan barcode alat yang sudah terdaftar atau barcode baru untuk membuat item.</small></div></div>
                    <form method="post" class="inline-scan-form"><?php form_token(); ?><input type="hidden" name="action" value="scan_add_stock"><input type="hidden" name="return_page" value="alat"><input data-scanner-input name="barcode_scan" placeholder="Klik di sini, lalu scan barcode dan tekan Enter" autocomplete="off" required><input name="jumlah_tambah" type="number" min="1" value="1" aria-label="Jumlah stok"><button class="button primary" type="submit">Tambah stok</button></form>
                </div>
                <div class="panel table-panel"><div class="panel-toolbar"><div><h2>Daftar peralatan</h2><span><?= h(count($tools)) ?> hasil ditampilkan</span></div><form method="get" class="search-form"><input type="hidden" name="page" value="alat"><input name="q" value="<?= h($query) ?>" placeholder="Cari nama, kode, barcode"><button class="button secondary" type="submit">Cari</button></form></div>
                    <div class="table-wrap"><table><thead><tr><th class="col-check"><input type="checkbox" aria-label="Pilih semua produk" data-select-all-labels></th><th>Peralatan</th><th>Kategori</th><th>Kondisi</th><th>Stok</th><th>Barcode per Unit</th><th></th></tr></thead><tbody>
                    <?php foreach ($tools as $tool):
                        $units = $unitsByTool[(int)$tool['id_alat']] ?? [];
                    ?>
                    <tr>
                        <td class="col-check"><input type="checkbox" value="<?= h($tool['id_alat']) ?>" aria-label="Pilih <?= h($tool['nama_alat']) ?>" data-label-select></td>
                        <td><div class="equipment-cell"><?php if ($tool['gambar']): ?><img src="uploads/alat/<?= h($tool['gambar']) ?>" alt="" class="equipment-thumb"><?php else: ?><span class="equipment-thumb image-placeholder">▧</span><?php endif; ?><span><strong><?= h($tool['nama_alat']) ?></strong><small><?= h($tool['kode_alat']) ?></small></span></div></td>
                        <td><?= h($tool['nama_kategori']) ?></td>
                        <td><span class="condition-dot <?= h(str_replace(' ', '-', $tool['kondisi'])) ?>"></span><?= h($tool['kondisi']) ?></td>
                        <td><strong><?= h($tool['stok']) ?></strong> tersedia<?php
                            $dipinjam = count(array_filter($units, fn($u) => $u['status'] === 'dipinjam'));
                            if ($dipinjam > 0) echo ' <span class="badge disetujui" style="font-size:10px">' . h($dipinjam) . ' dipinjam</span>';
                        ?></td>
                        <td class="unit-barcode-cell">
                            <?php if (!$units): ?>
                                <span class="unit-barcode-empty">Belum ada barcode unit</span>
                            <?php else: ?>
                                <?php
                                    $loanedUnits = count(array_filter($units, fn($unit) => $unit['status'] === 'dipinjam'));
                                    $brokenUnits = count(array_filter($units, fn($unit) => $unit['status'] === 'rusak'));
                                ?>
                                <details class="unit-barcode-details">
                                    <summary>
                                        <span class="unit-count"><?= h(count($units)) ?> unit</span>
                                        <span class="unit-summary-copy">Barcode per unit<small>
                                            <?= h(count($units) - $loanedUnits - $brokenUnits) ?> tersedia
                                            <?= $loanedUnits ? ' · ' . h($loanedUnits) . ' dipinjam' : '' ?>
                                            <?= $brokenUnits ? ' · ' . h($brokenUnits) . ' rusak' : '' ?>
                                        </small></span>
                                        <span class="unit-summary-action">Lihat</span>
                                    </summary>
                                    <div class="unit-barcode-list">
                                        <?php foreach ($units as $unit): ?>
                                            <span class="unit-barcode-entry">
                                                <span class="unit-badge <?= $unit['status'] === 'dipinjam' ? 'unit-loaned' : ($unit['status'] === 'rusak' ? 'unit-broken' : '') ?>"
                                                      title="Status: <?= h($unit['status']) ?>">
                                                    <code><?= h($unit['kode_barcode']) ?></code>
                                                    <?php if ($unit['status'] !== 'tersedia'): ?>
                                                        <em><?= h($unit['status']) ?></em>
                                                    <?php endif; ?>
                                                </span>
                                                <button class="button secondary small" type="button"
                                                        data-open-drawer="#unit-barcode-drawer"
                                                        data-edit-unit
                                                        data-unit-id="<?= h($unit['id_unit']) ?>"
                                                        data-unit-barcode="<?= h($unit['kode_barcode']) ?>">Edit</button>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                </details>
                            <?php endif; ?>
                        </td>
                        <td class="actions">
                            <a class="button secondary small" href="index.php?page=label&id=<?= h($tool['id_alat']) ?>">Label</a>
                            <a class="button secondary small" href="index.php?page=alat&edit=<?= h($tool['id_alat']) ?>">Ubah</a>
                            <?php delete_record_form('delete_tool', 'id_alat', (int) $tool['id_alat'], 'alat'); ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (!$tools): ?><tr><td colspan="7" class="empty">Alat tidak ditemukan.</td></tr><?php endif; ?>
                    </tbody></table></div>
                </div>
                <div id="tool-drawer" class="drawer-backdrop <?= $drawerOpen ? 'is-open' : '' ?>" aria-hidden="<?= $drawerOpen ? 'false' : 'true' ?>"><aside class="drawer">
                    <div class="drawer-header"><div><span class="section-kicker">MASTER INVENTARIS</span><h2><?= $editing ? 'Edit peralatan' : 'Tambah peralatan' ?></h2></div><button class="icon-button" type="button" data-close-drawer aria-label="Tutup">×</button></div>
                    <?php if (!$categories): ?><p class="empty">Belum ada kategori pada database. Tambahkan kategori melalui database terlebih dahulu.</p><?php else: ?>
                    <form method="post" enctype="multipart/form-data" class="form-stack drawer-form">
                        <?php form_token(); ?><input type="hidden" name="action" value="save_tool"><input type="hidden" name="return_page" value="alat"><input type="hidden" name="id_alat" value="<?= h($editing['id_alat'] ?? 0) ?>">
                        <label>Nama alat<input name="nama_alat" maxlength="100" value="<?= h($editing['nama_alat'] ?? '') ?>" required></label>
                        <div class="field-row"><label>Kode alat<input name="kode_alat" maxlength="20" value="<?= h($editing['kode_alat'] ?? make_tool_code($pdo)) ?>" required></label><label>Barcode dasar (prefix unit)<input data-scanner-input name="barcode" maxlength="30" value="<?= h($editing['barcode'] ?? $scanned ?? '') ?>" placeholder="Scan atau ketik — dijadikan prefix kode per unit"></label></div>
                        <label>Kategori<select name="id_kategori" required><?php foreach ($categories as $category): ?><option value="<?= h($category['id_kategori']) ?>" <?= (int) ($editing['id_kategori'] ?? 0) === (int) $category['id_kategori'] ? 'selected' : '' ?>><?= h($category['nama_kategori']) ?></option><?php endforeach; ?></select></label>
                        <div class="field-row"><label>Stok (jumlah unit fisik)<input name="stok" type="number" min="0" value="<?= h($editing['stok'] ?? 1) ?>" required><small>Setiap unit akan mendapat barcode unik otomatis</small></label><label>Kondisi<select name="kondisi"><?php foreach (['baik','rusak ringan','rusak berat'] as $condition): ?><option <?= ($editing['kondisi'] ?? 'baik') === $condition ? 'selected' : '' ?>><?= h($condition) ?></option><?php endforeach; ?></select></label></div>
                        <label>Keterangan<input name="keterangan" maxlength="255" value="<?= h($editing['keterangan'] ?? '') ?>"></label>
                        <label>Foto alat <small>JPG, PNG, atau WebP · maksimal 5 MB</small><input type="file" name="gambar" accept="image/jpeg,image/png,image/webp" data-image-input></label>
                        <img data-image-preview class="image-preview <?= empty($editing['gambar']) ? 'is-hidden' : '' ?>" src="<?= !empty($editing['gambar']) ? 'uploads/alat/' . h($editing['gambar']) : '' ?>" alt="Pratinjau gambar">
                        <div class="drawer-actions"><button class="button primary" type="submit"><?= $editing ? 'Simpan perubahan' : 'Simpan alat' ?></button><a class="button secondary" href="index.php?page=alat">Batal</a></div>
                    </form><?php endif; ?>
                </aside></div>
                <div id="unit-barcode-drawer" class="drawer-backdrop" aria-hidden="true"><aside class="drawer">
                    <div class="drawer-header"><div><span class="section-kicker">BARCODE UNIT</span><h2>Edit barcode</h2></div><button class="icon-button" type="button" data-close-drawer aria-label="Tutup">×</button></div>
                    <p class="drawer-hint">Barcode harus unik. Cetak ulang label unit jika barcode fisiknya ikut berubah.</p>
                    <form method="post" class="form-stack drawer-form" data-unit-barcode-form>
                        <?php form_token(); ?>
                        <input type="hidden" name="action" value="update_unit_barcode">
                        <input type="hidden" name="return_page" value="alat">
                        <input type="hidden" name="id_unit" value="">
                        <label>Barcode unit
                            <input name="kode_barcode" maxlength="50" data-scanner-input required>
                        </label>
                        <div class="drawer-actions"><button class="button primary" type="submit">Simpan barcode</button><button class="button secondary" type="button" data-close-drawer>Batal</button></div>
                    </form>
                </aside></div>
