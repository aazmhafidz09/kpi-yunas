<?php
// Ringkasan kategori paket yang dipesan per bulan (JSON, dari aplikasi utama) untuk insight paket di Rekap.
return function (PDO $db): void {
    if (!kolom_ada('periode', 'paket_data')) {
        $db->exec('ALTER TABLE periode ADD COLUMN paket_data MEDIUMTEXT NULL, ADD COLUMN paket_diperbarui DATETIME NULL');
    }
};
