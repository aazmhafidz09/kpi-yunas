<?php
// Tanda tangan di slip gaji. Dibubuhkan per slip oleh pemiliknya sendiri, dan hanya berlaku
// selama periode Final, konfirmasinya masih ada, dan total slip sama dengan saat ditandatangani.

/** Peran penanda tangan dari akun yang login ('pemilik' / 'manajer'), atau null. */
function peran_ttd(): ?string
{
    foreach (['pemilik', 'manajer'] as $p) if (boleh("konfirmasi_$p")) return $p;
    return null;
}

/** Gambar tanda tangan sebuah akun sebagai data URI, atau null. */
function gambar_ttd(int $penggunaId): ?string
{
    $g = q('SELECT gambar FROM tanda_tangan WHERE pengguna_id = ?', [$penggunaId])->fetchColumn();
    return $g ? 'data:image/png;base64,' . base64_encode($g) : null;
}

/**
 * Rapikan gambar unggahan: latar terang jadi transparan, tepi kosong dipotong, lebar maks. 700 px.
 * Selalu ditulis ulang sebagai PNG, jadi isi berkas asli tidak pernah disajikan. Melempar RuntimeException berisi pesan.
 */
function olah_ttd(string $berkas): string
{
    if (!function_exists('imagecreatefrompng')) throw new RuntimeException('Server belum mendukung pengolahan gambar (GD).');
    $info = @getimagesize($berkas);
    if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) throw new RuntimeException('Berkas harus gambar PNG atau JPG.');
    [$w, $h] = $info;
    if ($w * $h > 16000000) throw new RuntimeException('Gambar terlalu besar. Kecilkan atau potong dulu di sekitar tanda tangan.');
    $asal = $info[2] === IMAGETYPE_PNG ? @imagecreatefrompng($berkas) : @imagecreatefromjpeg($berkas);
    if (!$asal) throw new RuntimeException('Gambar tidak bisa dibaca.');

    // Ratakan di atas putih, sekaligus kecilkan.
    $lw = min($w, 700);
    $lh = max(1, (int)round($h * $lw / $w));
    $rata = imagecreatetruecolor($lw, $lh);
    imagefill($rata, 0, 0, 0xFFFFFF);
    imagecopyresampled($rata, $asal, 0, 0, 0, 0, $lw, $lh, $w, $h);

    $hasil = imagecreatetruecolor($lw, $lh);
    imagealphablending($hasil, false);
    imagesavealpha($hasil, true);
    [$x1, $y1, $x2, $y2] = [$lw, $lh, -1, -1];
    for ($y = 0; $y < $lh; $y++) {
        for ($x = 0; $x < $lw; $x++) {
            $c = imagecolorat($rata, $x, $y);
            $min = min(($c >> 16) & 255, ($c >> 8) & 255, $c & 255);
            $tinta = max(0.0, min(1.0, (215 - $min) / 155)); // terang = kertas, gelap = tinta
            imagesetpixel($hasil, $x, $y, ((int)round(127 * (1 - $tinta)) << 24) | $c & 0xFFFFFF);
            if ($tinta > 0.15) { $x1 = min($x1, $x); $x2 = max($x2, $x); $y1 = min($y1, $y); $y2 = max($y2, $y); }
        }
    }
    if ($x2 - $x1 < 10 || $y2 - $y1 < 5) throw new RuntimeException('Tanda tangan tidak terlihat. Pakai tinta gelap di latar putih.');
    $potong = imagecrop($hasil, ['x' => $x1, 'y' => $y1, 'width' => $x2 - $x1 + 1, 'height' => $y2 - $y1 + 1]);
    imagesavealpha($potong, true);
    ob_start();
    imagepng($potong, null, 9);
    return ob_get_clean();
}

function simpan_ttd(int $penggunaId, string $png): void
{
    q('INSERT INTO tanda_tangan (pengguna_id, gambar) VALUES (?, ?) ON DUPLICATE KEY UPDATE gambar = VALUES(gambar)', [$penggunaId, $png]);
}

/** Bubuhkan tanda tangan akun $penggunaId di slip, sekaligus mencatat konfirmasi perannya. */
function tandatangani_slip(int $periodeId, int $pegawaiId, string $peran, int $penggunaId, int $total): void
{
    $kolom = $peran === 'pemilik' ? 'konfirmasi_pemilik' : 'konfirmasi_manajer';
    $db = db();
    $db->beginTransaction();
    q("INSERT INTO rekap_pegawai (periode_id, pegawai_id, $kolom) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE $kolom = 1", [$periodeId, $pegawaiId]);
    q('REPLACE INTO slip_ttd (periode_id, pegawai_id, peran, pengguna_id, total) VALUES (?, ?, ?, ?, ?)', [$periodeId, $pegawaiId, $peran, $penggunaId, $total]);
    $db->commit();
}

function cabut_ttd_slip(int $periodeId, int $pegawaiId, string $peran): void
{
    q('DELETE FROM slip_ttd WHERE periode_id = ? AND pegawai_id = ? AND peran = ?', [$periodeId, $pegawaiId, $peran]);
}

/** [peran => ['nama', 'gambar', 'pada', 'berlaku']] tanda tangan yang pernah dibubuhkan di slip. */
function ttd_slip(array $periode, int $pegawaiId, int $total, array $status): array
{
    $hasil = [];
    foreach (q('SELECT s.*, u.nama FROM slip_ttd s JOIN pengguna u ON u.id = s.pengguna_id WHERE s.periode_id = ? AND s.pegawai_id = ?',
        [$periode['id'], $pegawaiId])->fetchAll() as $r) {
        $berlaku = $periode['status'] === 'final' && (int)$r['total'] === $total && (int)$status['konfirmasi_' . $r['peran']] === 1;
        $gambar = $berlaku ? gambar_ttd((int)$r['pengguna_id']) : null;
        $hasil[$r['peran']] = ['nama' => $r['nama'], 'gambar' => $gambar, 'pada' => $r['pada'], 'berlaku' => $gambar !== null];
    }
    return $hasil;
}
