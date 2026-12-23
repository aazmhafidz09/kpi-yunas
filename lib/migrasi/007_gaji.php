<?php
// Gaji dasar, uang makan per hari hadir, dan uang pulsa per pegawai. Satu baris berlaku mulai periode itu
// sampai ada baris di periode berikutnya (lihat lib/gaji.php), jadi slip bulan lama tidak ikut berubah.
return function (PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS gaji_pegawai (
        periode_id        INT NOT NULL,
        pegawai_id        INT NOT NULL,
        gaji_dasar        INT UNSIGNED NULL COMMENT 'NULL = belum diisi',
        uang_makan_harian INT UNSIGNED NOT NULL,
        uang_pulsa        INT UNSIGNED NOT NULL,
        diubah_oleh       VARCHAR(100) NULL,
        diubah_pada       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (periode_id, pegawai_id),
        FOREIGN KEY (periode_id) REFERENCES periode(id) ON DELETE CASCADE,
        FOREIGN KEY (pegawai_id) REFERENCES pegawai(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
