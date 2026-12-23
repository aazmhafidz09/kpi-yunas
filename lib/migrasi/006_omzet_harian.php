<?php
// Omzet per hari (JSON {"tanggal": rupiah}) untuk grafik laju omzet; diisi bersamaan dengan omzet otomatis.
return function (PDO $db): void {
    if (!kolom_ada('periode', 'omzet_harian')) {
        $db->exec('ALTER TABLE periode ADD COLUMN omzet_harian TEXT NULL AFTER omzet_galat');
        // Ambil ulang di pemuatan berikutnya supaya grafik langsung terisi.
        $db->exec("UPDATE periode SET omzet_diperbarui = NULL WHERE status = 'berjalan' AND omzet_sumber = 'otomatis'");
    }
};
