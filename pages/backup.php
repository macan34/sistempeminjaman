<?php
if (!defined('ADMIN_PAGE_RENDER') || (string) ($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(404);
    exit;
}
?>
<div class="page-intro">
    <div>
        <span class="section-kicker">PERLINDUNGAN DATA</span>
        <h2>Backup &amp; Restore Database</h2>
        <p>Simpan salinan database lengkap atau pulihkan database dari backup PINJAM.ASSET.</p>
    </div>
</div>

<div class="panel form-panel">
    <div class="panel-heading">
        <div>
            <span class="section-kicker">BUAT BACKUP</span>
            <h2>Unduh salinan database</h2>
        </div>
    </div>
    <div class="form-stack">
        <p>Backup mencakup struktur tabel, data, view, trigger, event, fungsi, dan stored procedure.</p>
        <a class="button primary" href="index.php?page=backup&amp;download=1">Unduh backup database (.sql)</a>
        <p class="muted">File backup berisi seluruh data sistem, termasuk data akun. Simpan di tempat yang aman dan terbatas aksesnya.</p>
    </div>
</div>

<div class="panel form-panel">
    <div class="panel-heading">
        <div>
            <span class="section-kicker">PEMULIHAN DATABASE</span>
            <h2>Restore dari backup</h2>
        </div>
    </div>
    <form method="post" enctype="multipart/form-data" class="form-stack">
        <?php form_token(); ?>
        <input type="hidden" name="action" value="restore_backup">
        <input type="hidden" name="return_page" value="backup">
        <label>File backup SQL
            <input type="file" name="database_backup" accept=".sql,application/sql,text/plain" required>
            <span class="muted">Gunakan file .sql yang dibuat melalui fitur Backup &amp; Restore ini. Batas fitur 128 MB; konfigurasi unggah PHP dapat menetapkan batas yang lebih rendah.</span>
        </label>
        <div class="alert error">Restore akan mengganti data dan struktur database saat ini. Buat backup kondisi saat ini terlebih dahulu sebelum melanjutkan.</div>
        <label>
            <span><input type="checkbox" name="confirm_restore" value="yes" required style="width:auto;min-height:auto"> Saya memahami bahwa restore dapat mengganti data database saat ini.</span>
        </label>
        <button class="button danger" type="submit">Pulihkan database</button>
    </form>
</div>

<div class="panel form-panel danger-zone">
    <div class="panel-heading">
        <div>
            <span class="section-kicker">TINDAKAN PERMANEN</span>
            <h2>Hapus seluruh data sistem</h2>
        </div>
    </div>
    <form method="post" class="form-stack">
        <?php form_token(); ?>
        <input type="hidden" name="action" value="truncate_non_user_data">
        <input type="hidden" name="return_page" value="backup">
        <div class="alert error">
            Tindakan ini mengosongkan seluruh tabel selain <code>users</code> menggunakan TRUNCATE, termasuk alat, kategori, unit barcode, peminjaman, pengembalian, dan log aktivitas. Akun pengguna tetap tersimpan. Struktur database tidak dihapus, tetapi data yang dihapus tidak dapat dipulihkan kecuali dari backup.
        </div>
        <p class="muted">Buat dan unduh backup terlebih dahulu. TRUNCATE mereset nomor otomatis dan tidak dapat dibatalkan.</p>
        <label>Ketik <strong>HAPUS SEMUA DATA</strong> untuk melanjutkan
            <input type="text" name="confirm_purge" maxlength="30" autocomplete="off" placeholder="HAPUS SEMUA DATA" required>
        </label>
        <button class="button danger" type="submit">Hapus semua data selain akun</button>
    </form>
</div>
