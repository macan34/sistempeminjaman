                <?php
                if (!defined('ADMIN_PAGE_RENDER')) {
                    http_response_code(404);
                    exit;
                }
                /** @var \PDO $pdo */
                global $pdo;
                $logs = rows($pdo, 'SELECT l.*,u.nama_lengkap FROM log_aktivitas l LEFT JOIN users u ON u.id_user=l.id_user ORDER BY l.waktu DESC,l.id_log DESC LIMIT 300');
                ?>
                <div class="page-intro"><div><span class="section-kicker">AUDIT TRAIL</span><h2>Log aktivitas</h2><p>Catatan otomatis perubahan transaksi dan aktivitas pengguna.</p></div><span class="count-pill"><?= h(count($logs)) ?> terbaru</span></div>
                <div class="panel table-panel"><div class="table-wrap"><table><thead><tr><th>Waktu</th><th>Aktor</th><th>Aktivitas</th><th>Detail</th></tr></thead><tbody>
                <?php foreach ($logs as $log): ?><tr><td><?= h($log['waktu']) ?></td><td><?= h($log['nama_lengkap'] ?: 'Pengguna dihapus') ?></td><td><span class="audit-marker"></span><?= h($log['aktivitas']) ?></td><td><?= h($log['keterangan']) ?></td></tr><?php endforeach; ?>
                <?php if (!$logs): ?><tr><td colspan="4" class="empty">Belum ada aktivitas.</td></tr><?php endif; ?>
                </tbody></table></div><p class="table-footnote">Log hanya-baca agar rekam audit tetap utuh. Menampilkan maksimal 300 aktivitas.</p></div>

