<?php
// Gaji dasar, uang makan (per hari hadir), dan uang pulsa.

// Besaran awal untuk pegawai yang belum pernah diatur di halaman Gaji.
const UANG_MAKAN_AWAL = 10000;
const UANG_PULSA_AWAL = 50000;

/** Besaran yang berlaku: baris periode ini, atau baris terakhir sebelum periode ini, atau besaran awal. */
function besaran_gaji(array $periode, int $pegawaiId): array
{
    $r = q('SELECT g.gaji_dasar, g.uang_makan_harian, g.uang_pulsa FROM gaji_pegawai g JOIN periode p ON p.id = g.periode_id
            WHERE g.pegawai_id = ? AND p.tahun * 12 + p.bulan <= ? ORDER BY p.tahun DESC, p.bulan DESC LIMIT 1',
        [$pegawaiId, (int)$periode['tahun'] * 12 + (int)$periode['bulan']])->fetch();
    return $r ?: ['gaji_dasar' => null, 'uang_makan_harian' => UANG_MAKAN_AWAL, 'uang_pulsa' => UANG_PULSA_AWAL];
}

/**
 * Hari hadir = jumlah tanggal dengan ✓ pada butir harian wajib yang namanya diawali "Hadir".
 * null = checklist bulan itu tidak punya butir kehadiran.
 */
function hari_hadir(int $periodeId, int $pegawaiId): ?int
{
    $r = q("SELECT COUNT(DISTINCT b.id) butir, COUNT(DISTINCT CASE WHEN c.nilai = 1 THEN c.tanggal END) hadir
            FROM butir_periode b LEFT JOIN checklist_harian c ON c.butir_periode_id = b.id
            WHERE b.periode_id = ? AND b.pegawai_id = ? AND b.frekuensi = 'harian' AND b.jenis = 'wajib' AND TRIM(b.butir) LIKE 'Hadir%'",
        [$periodeId, $pegawaiId])->fetch();
    return (int)$r['butir'] === 0 ? null : (int)$r['hadir'];
}

function hitung_gaji(array $periode, int $pegawaiId): array
{
    $b = besaran_gaji($periode, $pegawaiId);
    $hadir = hari_hadir((int)$periode['id'], $pegawaiId);
    $makan = (int)$hadir * (int)$b['uang_makan_harian'];
    return $b + [
        'hadir' => $hadir,
        'uang_makan' => $makan,
        'jumlah' => (int)$b['gaji_dasar'] + $makan + (int)$b['uang_pulsa'],
    ];
}

/** Dipanggil saat periode menjadi Final: kunci besaran bulan itu agar tidak ikut berubah bila bulan sebelumnya diedit. */
function bekukan_gaji(array $periode): void
{
    foreach (daftar_pegawai() as $pg) {
        $b = besaran_gaji($periode, (int)$pg['id']);
        q('INSERT IGNORE INTO gaji_pegawai (periode_id, pegawai_id, gaji_dasar, uang_makan_harian, uang_pulsa) VALUES (?, ?, ?, ?, ?)',
            [$periode['id'], $pg['id'], $b['gaji_dasar'], $b['uang_makan_harian'], $b['uang_pulsa']]);
    }
}
