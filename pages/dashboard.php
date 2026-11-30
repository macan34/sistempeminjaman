<?php
                if (!defined('ADMIN_PAGE_RENDER')) {
                    http_response_code(404);
                    exit;
                }
                /** @var \PDO $pdo */
                global $pdo;
                $lateCount = (int) $pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status='disetujui' AND tgl_kembali_rencana<CURRENT_DATE()")->fetchColumn();
                $damagedCount = (int) $pdo->query("SELECT COUNT(*) FROM pengembalian WHERE kondisi_kembali<>'baik'")->fetchColumn();
                $metrics = [
                    ['TOTAL ALAT', (int) $pdo->query('SELECT COUNT(*) FROM alat')->fetchColumn(), 'unit inventaris', 'mint'],
                    ['SEDANG DIPINJAM', (int) $pdo->query("SELECT COALESCE(SUM(jumlah),0) FROM peminjaman WHERE status='disetujui'")->fetchColumn(), 'unit sedang dipinjam', 'blue'],
                    ['MENUNGGU APPROVAL', $pendingCount, 'pengajuan perlu ditinjau', 'amber'],
                    ['TERLAMBAT / RUSAK', $lateCount + $damagedCount, "{$lateCount} terlambat · {$damagedCount} rusak", 'rose'],
                ];
                $latest = rows($pdo, 'SELECT p.id_peminjaman,p.jumlah,p.tgl_pinjam,p.tgl_kembali_rencana,p.status,u.nama_lengkap,a.nama_alat FROM peminjaman p JOIN users u ON u.id_user=p.id_user JOIN alat a ON a.id_alat=p.id_alat ORDER BY p.tgl_pengajuan DESC LIMIT 7');
                ?>
                <div class="metric-grid"><?php foreach ($metrics as [$label, $value, $caption, $tone]): ?><article class="metric-card <?= h($tone) ?>"><div class="metric-icon"><?= h(mb_substr($label, 0, 1)) ?></div><span><?= h($label) ?></span><strong><?= h($value) ?></strong><small><?= h($caption) ?></small></article><?php endforeach; ?></div>
                <div class="workspace-grid">
                    <div class="panel table-panel"><div class="panel-heading"><div><span class="section-kicker">RINGKASAN OPERASIONAL</span><h2>Aktivitas peminjaman terbaru</h2></div><a class="text-link" href="index.php?page=transactions">Buka transaksi <span>↗</span></a></div>
                        <div class="table-wrap"><table><thead><tr><th>Peminjam</th><th>Peralatan</th><th>Periode</th><th>Status</th><th></th></tr></thead><tbody>
                        <?php foreach ($latest as $row): ?><tr><td><strong><?= h($row['nama_lengkap']) ?></strong><small>ID #<?= h($row['id_peminjaman']) ?></small></td><td><?= h($row['nama_alat']) ?><small><?= h($row['jumlah']) ?> unit</small></td><td><?= h($row['tgl_pinjam']) ?><small>s/d <?= h($row['tgl_kembali_rencana']) ?></small></td><td><span class="badge <?= h($row['status']) ?>"><?= h(ucfirst($row['status'])) ?></span></td><td><a class="table-link" href="index.php?page=receipt&id=<?= h($row['id_peminjaman']) ?>">Detail →</a></td></tr><?php endforeach; ?>
                        <?php if (!$latest): ?><tr><td colspan="5" class="empty">Belum ada transaksi.</td></tr><?php endif; ?>
                        </tbody></table></div>
                    </div>
                    <aside class="panel side-summary"><div class="panel-heading"><div><span class="section-kicker">PERLU TINDAKAN</span><h2>Perhatian hari ini</h2></div></div>
                        <a class="attention-item" href="index.php?page=approval"><span class="attention-icon amber">!</span><span><strong>Antrean approval</strong><small><?= h($pendingCount) ?> pengajuan menunggu</small></span><b>→</b></a>
                        <a class="attention-item" href="index.php?page=incidents"><span class="attention-icon rose">↗</span><span><strong>Terlambat</strong><small><?= h($lateCount) ?> transaksi lewat jatuh tempo</small></span><b>→</b></a>
                        <a class="attention-item" href="index.php?page=incidents"><span class="attention-icon blue">◇</span><span><strong>Insiden kondisi alat</strong><small><?= h($damagedCount) ?> pengembalian tidak normal</small></span><b>→</b></a>
                        <div class="quick-note"><strong>Tips scanner</strong><p>Scanner USB bekerja seperti keyboard. Fokuskan kursor ke kolom scan, lalu tekan Enter setelah barcode terbaca.</p></div>
                    </aside>
                </div>

