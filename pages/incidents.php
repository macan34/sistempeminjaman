<?php
                if (!defined('ADMIN_PAGE_RENDER')) {
                    http_response_code(404);
                    exit;
                }
                /** @var \PDO $pdo */
                global $pdo;
                $overdue = rows($pdo, "SELECT p.id_peminjaman,p.jumlah,p.tgl_kembali_rencana,DATEDIFF(CURRENT_DATE(),p.tgl_kembali_rencana) AS hari_terlambat,u.nama_lengkap,a.nama_alat,a.kode_alat FROM peminjaman p JOIN users u ON u.id_user=p.id_user JOIN alat a ON a.id_alat=p.id_alat WHERE p.status='disetujui' AND p.tgl_kembali_rencana<CURRENT_DATE() ORDER BY p.tgl_kembali_rencana");
                $damaged = rows($pdo, "SELECT r.*,p.id_peminjaman,u.nama_lengkap,a.nama_alat,a.kode_alat FROM pengembalian r JOIN peminjaman p ON p.id_peminjaman=r.id_peminjaman JOIN users u ON u.id_user=p.id_user JOIN alat a ON a.id_alat=p.id_alat WHERE r.kondisi_kembali<>'baik' ORDER BY r.tgl_kembali DESC");
                ?>
                <div class="metric-grid two-metrics"><article class="metric-card amber"><span>TERLAMBAT AKTIF</span><strong><?= h(count($overdue)) ?></strong><small>Peminjaman melewati tanggal kembali</small></article><article class="metric-card rose"><span>INSIDEN KERUSAKAN</span><strong><?= h(count($damaged)) ?></strong><small>Pengembalian dengan kondisi tidak baik</small></article></div>
                <div class="panel table-panel"><div class="panel-heading"><div><span class="section-kicker">FOLLOW-UP DIPERLUKAN</span><h2>Peminjaman terlambat</h2></div></div><div class="table-wrap"><table><thead><tr><th>Transaksi</th><th>Peminjam</th><th>Alat</th><th>Jatuh tempo</th><th>Terlambat</th><th>Aksi</th></tr></thead><tbody>
                <?php foreach ($overdue as $row): ?><tr><td>#<?= h($row['id_peminjaman']) ?></td><td><?= h($row['nama_lengkap']) ?></td><td><?= h($row['nama_alat']) ?><small><?= h($row['kode_alat']) ?></small></td><td><?= h($row['tgl_kembali_rencana']) ?></td><td><span class="badge ditolak"><?= h($row['hari_terlambat']) ?> hari</span></td><td><a class="button secondary small" href="index.php?page=pengembalian&return_loan=<?= h($row['id_peminjaman']) ?>">Proses kembali</a></td></tr><?php endforeach; ?>
                <?php if (!$overdue): ?><tr><td colspan="6" class="empty">Tidak ada peminjaman terlambat.</td></tr><?php endif; ?>
                </tbody></table></div></div>
                <div class="panel table-panel"><div class="panel-heading"><div><span class="section-kicker">KONDISI BARANG</span><h2>Riwayat insiden alat</h2></div></div><div class="table-wrap"><table><thead><tr><th>Transaksi</th><th>Peminjam</th><th>Alat</th><th>Tanggal kembali</th><th>Kondisi</th><th>Catatan</th></tr></thead><tbody>
                <?php foreach ($damaged as $row): ?><tr><td>#<?= h($row['id_peminjaman']) ?></td><td><?= h($row['nama_lengkap']) ?></td><td><?= h($row['nama_alat']) ?><small><?= h($row['kode_alat']) ?></small></td><td><?= h($row['tgl_kembali']) ?></td><td><span class="badge ditolak"><?= h($row['kondisi_kembali']) ?></span></td><td><?= h($row['catatan'] ?: '—') ?></td></tr><?php endforeach; ?>
                <?php if (!$damaged): ?><tr><td colspan="6" class="empty">Belum ada insiden kerusakan.</td></tr><?php endif; ?>
                </tbody></table></div></div>

