<?php
                if (!defined('ADMIN_PAGE_RENDER')) {
                    http_response_code(404);
                    exit;
                }
                /** @var \PDO $pdo */
                global $pdo;

                $report    = rows($pdo, 'SELECT * FROM v_laporan_peminjaman ORDER BY id_peminjaman DESC');
                $inventory = rows($pdo, 'SELECT * FROM v_inventaris_alat ORDER BY nama_alat');
                $totalDenda = array_sum(array_map(static fn($r) => (float) $r['denda'], $report));
                $returned = count(array_filter($report, fn($r) => $r['status'] === 'dikembalikan'));
                $active   = count(array_filter($report, fn($r) => $r['status'] === 'disetujui'));
                $pending  = count(array_filter($report, fn($r) => $r['status'] === 'menunggu'));
                ?>
                <div class="page-intro">
                    <div>
                        <span class="section-kicker">DATA &amp; ANALITIK</span>
                        <h2>Laporan operasional</h2>
                        <p>Unduh laporan lengkap dalam format <strong>Microsoft Excel (.xlsx)</strong> — siap dibuka, difilter, dan dianalisis langsung di Excel.</p>
                    </div>
                    <div class="intro-actions">
                        <a class="button primary" href="index.php?page=reports&download=1">
                            ↓ Unduh Excel (.xlsx) — Semua Sheet
                        </a>
                    </div>
                </div>

                <!-- Kartu ringkasan -->
                <div class="metric-grid" style="grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:12px;margin-bottom:18px">
                    <article class="metric-card mint">
                        <span>TOTAL TRANSAKSI</span>
                        <strong><?= h(count($report)) ?></strong>
                        <small>seluruh status peminjaman</small>
                    </article>
                    <article class="metric-card blue">
                        <span>SEDANG DIPINJAM</span>
                        <strong><?= h($active) ?></strong>
                        <small>peminjaman aktif disetujui</small>
                    </article>
                    <article class="metric-card amber">
                        <span>MENUNGGU</span>
                        <strong><?= h($pending) ?></strong>
                        <small>menunggu persetujuan</small>
                    </article>
                    <article class="metric-card mint">
                        <span>DIKEMBALIKAN</span>
                        <strong><?= h($returned) ?></strong>
                        <small>transaksi selesai</small>
                    </article>
                    <article class="metric-card amber">
                        <span>TOTAL DENDA</span>
                        <strong>Rp <?= h(number_format($totalDenda, 0, ',', '.')) ?></strong>
                        <small>akumulasi seluruh pengembalian</small>
                    </article>
                    <article class="metric-card blue">
                        <span>JENIS ALAT</span>
                        <strong><?= h(count($inventory)) ?></strong>
                        <small>produk tercatat di inventaris</small>
                    </article>
                </div>

                <!-- Panel unduhan -->
                <div class="panel" style="padding:20px 24px;margin-bottom:18px">
                    <div class="panel-heading" style="margin-bottom:14px">
                        <div><span class="section-kicker">EKSPOR DATA</span><h2>Unduh Laporan Excel</h2></div>
                    </div>
                    <p style="color:var(--muted);font-size:12px;margin:0 0 16px">File Excel berisi beberapa <em>sheet</em> terpisah — buka di Microsoft Excel dan gunakan fitur Filter otomatis pada setiap kolom.</p>
                    <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center">
                        <a class="button primary" href="index.php?page=reports&download=1" style="display:inline-flex;align-items:center;gap:8px">
                            <span style="font-size:16px">📊</span>
                            Unduh Laporan Lengkap (.xlsx)
                        </a>
                        <div style="font-size:11px;color:var(--muted);max-width:380px">
                            Berisi <strong>4 sheet</strong>:
                            <strong>Peminjaman</strong> (semua transaksi) ·
                            <strong>Inventaris Alat</strong> ·
                            <strong>Pengembalian</strong> (dengan denda) ·
                            <strong>Barcode Per Unit</strong> (kode unik tiap fisik)
                        </div>
                    </div>
                </div>

                <!-- Tabel preview peminjaman -->
                <div class="panel table-panel">
                    <div class="panel-toolbar">
                        <div>
                            <h2>Preview — Rekap Peminjaman</h2>
                            <span>Menampilkan <?= h(min(50, count($report))) ?> dari <?= h(count($report)) ?> transaksi</span>
                        </div>
                        <a class="text-link" href="index.php?page=reports&download=1">Unduh semua (.xlsx) ↗</a>
                    </div>
                    <div class="table-wrap"><table>
                        <thead><tr>
                            <th>ID</th><th>Peminjam</th><th>Alat</th><th>Kategori</th><th>Jumlah</th><th>Tgl Pinjam</th><th>Rencana Kembali</th><th>Tgl Kembali</th><th>Denda</th><th>Status</th>
                        </tr></thead>
                        <tbody>
                        <?php foreach (array_slice($report, 0, 50) as $row): ?>
                            <tr>
                                <td>#<?= h($row['id_peminjaman']) ?></td>
                                <td><?= h($row['peminjam']) ?></td>
                                <td><?= h($row['nama_alat']) ?></td>
                                <td><?= h($row['nama_kategori']) ?></td>
                                <td><?= h($row['jumlah']) ?></td>
                                <td><?= h($row['tgl_pinjam']) ?></td>
                                <td><?= h($row['tgl_kembali_rencana']) ?></td>
                                <td><?= h($row['tgl_kembali'] ?? '—') ?></td>
                                <td>Rp <?= h(number_format((float) $row['denda'], 0, ',', '.')) ?></td>
                                <td><span class="badge <?= h($row['status']) ?>"><?= h(ucfirst($row['status'])) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$report): ?>
                            <tr><td colspan="10" class="empty">Belum ada data laporan.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table></div>
                    <?php if (count($report) > 50): ?>
                        <p class="table-footnote">Menampilkan 50 baris terbaru. <a href="index.php?page=reports&download=1">Unduh file Excel</a> untuk melihat seluruh <?= h(count($report)) ?> transaksi.</p>
                    <?php endif; ?>
                </div>

                <!-- Tabel preview inventaris -->
                <div class="panel table-panel">
                    <div class="panel-heading">
                        <div><span class="section-kicker">INVENTARIS</span><h2>Daftar alat &amp; stok</h2></div>
                    </div>
                    <div class="table-wrap"><table>
                        <thead><tr>
                            <th>Kode Alat</th><th>Nama Alat</th><th>Kategori</th><th>Stok Tersedia</th><th>Sedang Dipinjam</th><th>Total Aset</th><th>Kondisi</th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($inventory as $item): ?>
                            <tr>
                                <td><code><?= h($item['kode_alat']) ?></code></td>
                                <td><?= h($item['nama_alat']) ?></td>
                                <td><?= h($item['nama_kategori']) ?></td>
                                <td><strong><?= h($item['stok_tersedia']) ?></strong></td>
                                <td><?= h($item['sedang_dipinjam']) ?></td>
                                <td><?= h($item['total_aset']) ?></td>
                                <td><span class="condition-dot <?= h(str_replace(' ', '-', $item['kondisi'])) ?>"></span><?= h($item['kondisi']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$inventory): ?>
                            <tr><td colspan="7" class="empty">Belum ada data inventaris.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table></div>
                </div>
