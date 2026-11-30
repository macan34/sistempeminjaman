CREATE TABLE IF NOT EXISTS `alat_unit` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
