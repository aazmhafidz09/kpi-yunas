<?php
// Jenis butir: "wajib" (menentukan skor, total 100 poin) atau "additional" (menutup poin wajib yang hilang).
return function (PDO $db): void {
    foreach (['template_butir', 'butir_periode'] as $tabel) {
        if (!kolom_ada($tabel, 'jenis')) {
            $db->exec("ALTER TABLE $tabel ADD COLUMN jenis ENUM('wajib','additional') NOT NULL DEFAULT 'wajib' AFTER frekuensi");
        }
    }
};
