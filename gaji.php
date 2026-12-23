<?php
// Atur gaji dasar, uang makan per hari hadir, dan uang pulsa tiap pegawai (Pemilik & Manajer).
require __DIR__ . '/lib/bootstrap.php';
wajib_boleh('kelola_gaji');

[$periode] = konteks(false);
$pid = (int)$periode['id'];
$terkunci = $periode['status'] === 'final';
$pegawai = daftar_pegawai();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $kembali = "gaji.php?periode=$pid";
    if ($terkunci) {
        flash('Periode ' . nama_periode($periode) . ' sudah Final; besaran gaji tidak bisa diubah.', 'galat');
        redirect($kembali);
    }
    $baris = [];
    foreach ($pegawai as $pg) {
        $r = $_POST['g'][$pg['id']] ?? null;
        if (!is_array($r)) continue;
        $nilai = [];
        foreach (['gaji_dasar', 'uang_makan_harian', 'uang_pulsa'] as $kolom) {
            $teks = is_string($r[$kolom] ?? null) ? trim($r[$kolom]) : '';
            $n = parse_rupiah($teks);
            // Hanya gaji dasar yang boleh kosong (= belum diisi); uang makan & pulsa diisi 0 bila tidak ada.
            if (($n === null && $kolom !== 'gaji_dasar') || ($n !== null && ($n < 0 || $n > 1000000000 || !preg_match('/\d/', $teks)))) {
                flash('Periksa angka ' . $pg['nama'] . ': isi nominal rupiah, atau 0 bila tidak ada. Belum ada yang disimpan.', 'galat');
                redirect($kembali);
            }
            $nilai[$kolom] = $n;
        }
        // Simpan hanya yang benar-benar berubah, supaya bulan ini tetap mengikuti bulan sebelumnya bila tidak diubah.
        $lama = besaran_gaji($periode, (int)$pg['id']);
        foreach ($nilai as $kolom => $n) {
            if ($n !== ($lama[$kolom] === null ? null : (int)$lama[$kolom])) { $baris[(int)$pg['id']] = $nilai; break; }
        }
    }
    $db = db();
    $db->beginTransaction();
    foreach ($baris as $gid => $n) {
        q('INSERT INTO gaji_pegawai (periode_id, pegawai_id, gaji_dasar, uang_makan_harian, uang_pulsa, diubah_oleh) VALUES (?, ?, ?, ?, ?, ?)
           ON DUPLICATE KEY UPDATE gaji_dasar = VALUES(gaji_dasar), uang_makan_harian = VALUES(uang_makan_harian),
             uang_pulsa = VALUES(uang_pulsa), diubah_oleh = VALUES(diubah_oleh)',
            [$pid, $gid, $n['gaji_dasar'], $n['uang_makan_harian'], $n['uang_pulsa'], pengguna()['nama']]);
    }
    $db->commit();
    flash($baris ? 'Besaran gaji tersimpan, berlaku mulai ' . nama_periode($periode) . '.' : 'Tidak ada yang berubah.');
    redirect($kembali);
}

$rp = fn($v) => $v === null ? '' : number_format((float)$v, 0, ',', '.');
tampil_header('Gaji', 'gaji');
?>
<h1>Gaji <span class="redup"><?= h(nama_periode($periode)) ?></span></h1>
<?php pemilih($periode, null, false); ?>
<?php if ($terkunci): ?>
<p class="petunjuk">Periode ini sudah Final, jadi besarannya dikunci.</p>
<?php else: ?>
<p class="petunjuk">Besaran berlaku mulai <?= h(nama_periode($periode)) ?> dan terus dipakai di bulan berikutnya sampai diubah lagi. Bulan sebelumnya tidak ikut berubah. Uang makan = besaran per hari × hari yang butir "Hadir…" di checklist bertanda ✓.</p>
<?php endif; ?>

<form method="post">
<div class="gulir wadah-tabel">
<table class="tabel tabel-hp form-tabel tabel-gaji">
  <thead><tr><th>Pegawai</th><th>Gaji dasar (Rp)</th><th>Uang makan per hari (Rp)</th><th>Uang pulsa (Rp)</th><th class="angka">Hari hadir</th><th class="angka">Uang makan bulan ini</th><th class="angka">Jumlah tanpa bonus</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($pegawai as $pg): $gid = (int)$pg['id']; siapkan_butir_periode($pid, $gid); $g = hitung_gaji($periode, $gid);
      $kolom = fn($nama, $label, $ph = '') => '<input type="text" inputmode="numeric" name="g[' . $gid . '][' . $nama . ']" value="' . $rp($g[$nama]) . '" aria-label="' . h("$label {$pg['nama']}") . '" placeholder="' . $ph . '"' . ($terkunci ? ' disabled' : '') . '>'; ?>
    <tr>
      <td><strong><?= h($pg['nama']) ?></strong><div class="kecil"><?= h($pg['jabatan']) ?></div></td>
      <td data-label="Gaji dasar (Rp)"><?= $kolom('gaji_dasar', 'Gaji dasar', 'belum diisi') ?></td>
      <td data-label="Uang makan per hari (Rp)"><?= $kolom('uang_makan_harian', 'Uang makan per hari') ?></td>
      <td data-label="Uang pulsa (Rp)"><?= $kolom('uang_pulsa', 'Uang pulsa') ?></td>
      <td data-label="Hari hadir" class="angka"><?php if ($g['hadir'] === null): ?><span class="peringatan-teks">tidak ada butir "Hadir…"</span><?php else: ?><?= $g['hadir'] ?><?php endif; ?></td>
      <td data-label="Uang makan bulan ini" class="angka"><?= rupiah($g['uang_makan']) ?></td>
      <td data-label="Jumlah tanpa bonus" class="angka"><strong><?= rupiah($g['jumlah']) ?></strong></td>
      <td class="aksi"><a class="tombol kecil sekunder" href="slip.php?periode=<?= $pid ?>&pegawai=<?= $gid ?>">Slip</a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php if (!$terkunci): ?><p><button class="tombol">Simpan</button></p><?php endif; ?>
</form>
<?php tampil_footer();
