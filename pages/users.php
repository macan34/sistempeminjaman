<?php
                if (!defined('ADMIN_PAGE_RENDER')) {
                    http_response_code(404);
                    exit;
                }
                /** @var \PDO $pdo */
                global $pdo;
                $query = trim((string) ($_GET['q'] ?? ''));
                $editId = (int) ($_GET['edit'] ?? 0);
                $editing = $editId ? (rows($pdo, 'SELECT id_user,nama_lengkap,username,role,no_telp,status FROM users WHERE id_user=?', [$editId])[0] ?? null) : null;
                $sql = 'SELECT id_user,nama_lengkap,username,role,no_telp,status,created_at FROM users';
                $params = [];
                if ($query !== '') {
                    $sql .= ' WHERE nama_lengkap LIKE :q1 OR username LIKE :q2 OR no_telp LIKE :q3';
                    $params = array_fill_keys(['q1','q2','q3'], '%' . $query . '%');
                }
                $sql .= ' ORDER BY id_user DESC';
                $users = rows($pdo, $sql, $params);
                $drawerOpen = (bool) ($editing || isset($_GET['new']));
                ?>
                <div class="page-intro"><div><span class="section-kicker">ACCESS CONTROL</span><h2>Pengguna sistem <span class="count-pill"><?= h(count($users)) ?></span></h2><p>Atur akun admin, petugas, dan peminjam.</p></div><button class="button primary" type="button" data-open-drawer="#user-drawer">Tambah pengguna</button></div>
                <div class="panel table-panel"><div class="panel-toolbar"><div><h2>Daftar pengguna</h2><span>Data akun dan status akses</span></div><form method="get" class="search-form"><input type="hidden" name="page" value="users"><input name="q" value="<?= h($query) ?>" placeholder="Cari nama, username, telepon"><button class="button secondary" type="submit">Cari</button></form></div>
                    <div class="table-wrap"><table><thead><tr><th>Nama pengguna</th><th>Username</th><th>Telepon</th><th>Peran</th><th>Status</th><th>Terdaftar</th><th></th></tr></thead><tbody>
                    <?php foreach ($users as $user): ?><tr><td><div class="user-cell"><span class="avatar small-avatar"><?= h(mb_strtoupper(mb_substr($user['nama_lengkap'], 0, 1))) ?></span><strong><?= h($user['nama_lengkap']) ?></strong></div></td><td><?= h($user['username']) ?></td><td><?= h($user['no_telp'] ?: '—') ?></td><td><?= h(ucfirst($user['role'])) ?></td><td><span class="badge <?= h($user['status']) ?>"><?= h(ucfirst($user['status'])) ?></span></td><td><?= h(substr($user['created_at'], 0, 10)) ?></td><td class="actions"><a class="button secondary small" href="index.php?page=users&edit=<?= h($user['id_user']) ?>">Ubah</a><?php if ((int) $user['id_user'] !== (int) $_SESSION['admin_id']) { delete_record_form('delete_user', 'id_user', (int) $user['id_user'], 'users'); } ?></td></tr><?php endforeach; ?>
                    <?php if (!$users): ?><tr><td colspan="7" class="empty">Pengguna tidak ditemukan.</td></tr><?php endif; ?>
                    </tbody></table></div></div>
                <div id="user-drawer" class="drawer-backdrop <?= $drawerOpen ? 'is-open' : '' ?>" aria-hidden="<?= $drawerOpen ? 'false' : 'true' ?>"><aside class="drawer"><div class="drawer-header"><div><span class="section-kicker">USER MANAGEMENT</span><h2><?= $editing ? 'Edit pengguna' : 'Tambah pengguna' ?></h2></div><button type="button" class="icon-button" data-close-drawer>×</button></div>
                    <form method="post" class="form-stack drawer-form"><?php form_token(); ?><input type="hidden" name="action" value="save_user"><input type="hidden" name="return_page" value="users"><input type="hidden" name="id_user" value="<?= h($editing['id_user'] ?? 0) ?>">
                        <label>Nama lengkap<input name="nama_lengkap" maxlength="100" value="<?= h($editing['nama_lengkap'] ?? '') ?>" required></label><label>Username<input name="username" maxlength="50" value="<?= h($editing['username'] ?? '') ?>" required></label>
                        <label>Kata sandi <?= $editing ? '<span class="muted">(kosongkan jika tidak diubah)</span>' : '' ?><input type="password" name="password" minlength="8" <?= $editing ? '' : 'required' ?> autocomplete="new-password"></label>
                        <label>Nomor telepon<input name="no_telp" maxlength="15" value="<?= h($editing['no_telp'] ?? '') ?>"></label>
                        <div class="field-row"><label>Peran<select name="role"><?php foreach (['admin','petugas','peminjam'] as $role): ?><option <?= ($editing['role'] ?? 'peminjam') === $role ? 'selected' : '' ?>><?= h($role) ?></option><?php endforeach; ?></select></label><label>Status<select name="status"><?php foreach (['aktif','nonaktif'] as $status): ?><option <?= ($editing['status'] ?? 'aktif') === $status ? 'selected' : '' ?>><?= h($status) ?></option><?php endforeach; ?></select></label></div>
                        <div class="drawer-actions"><button class="button primary" type="submit"><?= $editing ? 'Simpan perubahan' : 'Tambah pengguna' ?></button><a class="button secondary" href="index.php?page=users">Batal</a></div>
                    </form></aside></div>

