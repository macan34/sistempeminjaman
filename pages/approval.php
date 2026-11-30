<?php
                if (!defined('ADMIN_PAGE_RENDER')) {
                    http_response_code(404);
                    exit;
                }
                /** @var \PDO $pdo */
                global $pdo;
                $query = trim((string) ($_GET['q'] ?? ''));
                $sql = "SELECT p.*,u.nama_lengkap,a.nama_alat,a.kode_alat,a.stok FROM peminjaman p JOIN users u ON u.id_user=p.id_user JOIN alat a ON a.id_alat=p.id_alat WHERE p.status='menunggu'";
                $params = [];
                if ($query !== '') {
                    $sql .= ' AND (u.nama_lengkap LIKE :q1 OR a.nama_alat LIKE :q2 OR a.kode_alat LIKE :q3 OR CAST(p.id_peminjaman AS CHAR) LIKE :q4)';
                    $params = array_fill_keys(['q1','q2','q3','q4'], '%' . $query . '%');
                }
                $sql .= ' ORDER BY p.tgl_pengajuan ASC';
                $queue = rows($pdo, $sql, $params);
                ?>
                <div class="page-intro"><div><span class="section-kicker">REVIEW PENGAJUAN</span><h2>Antrean persetujuan <span class="count-pill"><?= h($pendingCount) ?></span></h2><p>Verifikasi ketersediaan alat sebelum menyetujui.</p></div>
                    <form method="get" class="search-form"><input type="hidden" name="page" value="approval"><input name="q" value="<?= h($query) ?>" placeholder="Cari nama, alat, ID"><button class="button secondary" type="submit">Cari</button></form>
                </div>
                <div class="panel table-panel"><div class="table-wrap"><table><thead><tr><th>ID / peminjam</th><th>Alat</th><th>Periode</th><th>Stok saat ini</th><th>Catatan</th><th>Keputusan</th></tr></thead><tbody>
                <?php foreach ($queue as $loan): ?><tr><td><strong>#<?= h($loan['id_peminjaman']) ?> · <?= h($loan['nama_lengkap']) ?></strong><small>Masuk <?= h($loan['tgl_pengajuan']) ?></small></td><td><?= h($loan['nama_alat']) ?><small><?= h($loan['kode_alat']) ?> · minta <?= h($loan['jumlah']) ?> unit</small></td><td><?= h($loan['tgl_pinjam']) ?><small>s/d <?= h($loan['tgl_kembali_rencana']) ?></small></td><td><?= h($loan['stok']) ?> unit</td><td><?= h($loan['catatan'] ?: '—') ?></td><td><div class="actions">
                    <form method="post" class="inline"><?php form_token(); ?><input type="hidden" name="action" value="approve_loan"><input type="hidden" name="return_page" value="approval"><input type="hidden" name="id_peminjaman" value="<?= h($loan['id_peminjaman']) ?>"><button class="button primary small" type="submit">Setujui</button></form>
                    <form method="post" class="inline"><?php form_token(); ?><input type="hidden" name="action" value="reject_loan"><input type="hidden" name="return_page" value="approval"><input type="hidden" name="id_peminjaman" value="<?= h($loan['id_peminjaman']) ?>"><input type="hidden" name="catatan" value="Ditolak admin"><button class="button danger small" type="submit">Tolak</button></form>
                </div></td></tr><?php endforeach; ?>
                <?php if (!$queue): ?><tr><td colspan="6" class="empty">Tidak ada pengajuan yang menunggu persetujuan.</td></tr><?php endif; ?>
                </tbody></table></div></div>

