<?php
// Tanda tangan Pemilik/Manajer (gambar PNG per akun) dan pembubuhannya di slip gaji:
// siapa yang menandatangani dan berapa totalnya saat itu (lihat lib/tanda_tangan.php).
return function (PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS tanda_tangan (
        pengguna_id INT NOT NULL PRIMARY KEY,
        gambar      MEDIUMBLOB NOT NULL COMMENT 'PNG transparan',
        diubah_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (pengguna_id) REFERENCES pengguna(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS slip_ttd (
        periode_id  INT NOT NULL,
        pegawai_id  INT NOT NULL,
        peran       ENUM('manajer','pemilik') NOT NULL,
        pengguna_id INT NOT NULL,
        total       INT NOT NULL COMMENT 'Total diterima saat ditandatangani',
        pada        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (periode_id, pegawai_id, peran),
        FOREIGN KEY (periode_id) REFERENCES periode(id) ON DELETE CASCADE,
        FOREIGN KEY (pegawai_id) REFERENCES pegawai(id) ON DELETE CASCADE,
        FOREIGN KEY (pengguna_id) REFERENCES pengguna(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
