<?php
// Slip gaji satu pegawai untuk satu bulan (gaji, uang makan, uang pulsa, bonus): siap dicetak / disimpan sebagai PDF.
// Hanya menampilkan hasil hitung_gaji(), hitung_pegawai() & hitung_bonus_a(); tidak ada rumus di sini.
// Nominal omzet sengaja tidak ditulis karena slip diberikan ke pegawai (hak lihat_omzet).
require __DIR__ . '/lib/bootstrap.php';

[$periode, $pegawai] = konteks(); // peran pegawai selalu mendapat dirinya sendiri
$gid = (int)$pegawai['id'];
$a = hitung_bonus_a($periode);
$r = hitung_pegawai($periode, $gid);
$g = hitung_gaji($periode, $gid);
$total = $g['jumlah'] + $a['bonus'] + $r['bonus_b'];
$gugur = (int)$r['status']['gugur_bonus_b'] === 1;
$peranSaya = peran_ttd();
$url = 'slip.php?periode=' . (int)$periode['id'] . '&pegawai=' . $gid;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$peranSaya) wajib_boleh('konfirmasi_pemilik');
    if (post('aksi') === 'cabut_ttd') {
        cabut_ttd_slip((int)$periode['id'], $gid, $peranSaya);
        flash('Tanda tangan Anda dicabut dari slip ini.');
    } elseif (post('aksi') === 'ttd') {
        if ($periode['status'] !== 'final' || $g['gaji_dasar'] === null || $periode['laba_kas_ok'] === null) {
            flash('Slip belum bisa ditandatangani: isi gaji dasar dan laba kas, lalu tandai periode Final.', 'galat');
        } elseif ((int)post('total') !== $total) {
            flash('Angka slip baru saja berubah menjadi ' . rupiah($total) . '. Periksa lagi sebelum menandatangani.', 'galat');
        } elseif (!gambar_ttd((int)pengguna()['id'])) {
            flash('Simpan gambar tanda tangan Anda dulu di halaman Akun saya.', 'galat');
        } else {
            tandatangani_slip((int)$periode['id'], $gid, $peranSaya, (int)pengguna()['id'], $total);
            flash('Slip ' . $pegawai['nama'] . ' ditandatangani.');
        }
    }
    redirect($url);
}
$ttd = ttd_slip($periode, $gid, $total, $r['status']);
[$awal, $akhir] = rentang_periode($periode);
$apresiasi = q('SELECT tanggal, kegiatan, poin, penyetuju FROM apresiasi
                WHERE pegawai_id = ? AND disetujui = 1 AND tanggal BETWEEN ? AND ? ORDER BY tanggal, id', [$gid, $awal, $akhir])->fetchAll();

// Yang membuat slip belum boleh dianggap angka akhir.
$kurang = [];
if ($periode['status'] !== 'final') $kurang[] = 'periode belum ditandai Final';
if ($g['gaji_dasar'] === null) $kurang[] = 'gaji dasar belum diisi';
if ($periode['laba_kas_ok'] === null) $kurang[] = 'laba kas belum diisi';
if (!$r['status']['konfirmasi_manajer']) $kurang[] = 'belum dikonfirmasi Manajer';
if (!$r['status']['konfirmasi_pemilik']) $kurang[] = 'belum dikonfirmasi Pemilik';

tampil_header('Slip Gaji ' . $pegawai['nama'] . ' ' . nama_periode($periode), 'slip');
?>
<div class="tanpa-cetak">
  <?php pemilih($periode, $pegawai); ?>
  <p class="slip-aksi"><button type="button" class="tombol" onclick="window.print()">Cetak / simpan PDF</button>
    <a class="tombol sekunder" href="index.php?periode=<?= (int)$periode['id'] ?>">Kembali ke Rekap</a><?php if (boleh('kelola_gaji')): ?>
    <a class="tombol sekunder" href="gaji.php?periode=<?= (int)$periode['id'] ?>">Ubah besaran gaji</a><?php endif; ?></p>
  <?php if ($peranSaya): $punyaSaya = $ttd[$peranSaya] ?? null;
      $siap = $periode['status'] === 'final' && $g['gaji_dasar'] !== null && $periode['laba_kas_ok'] !== null; ?>
  <form method="post" class="slip-aksi">
    <?php if ($punyaSaya && $punyaSaya['berlaku']): ?>
      <input type="hidden" name="aksi" value="cabut_ttd"><button class="tombol sekunder">Cabut tanda tangan saya</button>
    <?php elseif ($siap): ?>
      <input type="hidden" name="aksi" value="ttd"><input type="hidden" name="total" value="<?= $total ?>"><button class="tombol">Tanda tangani (<?= rupiah($total) ?>)</button>
      <?php if ($punyaSaya): ?><span class="kecil peringatan-teks">Tanda tangan Anda sebelumnya tidak berlaku lagi karena angka, konfirmasi, atau gambarnya berubah.</span><?php endif; ?>
    <?php else: ?>
      <span class="kecil">Tanda tangan bisa dibubuhkan setelah gaji dasar dan laba kas diisi dan periode ditandai Final.</span>
    <?php endif; ?>
  </form>
  <?php endif; ?>
</div>

<article class="slip">
  <header class="slip-kepala">
    <img src="assets/yunas_dark.png" alt="Yunas Studio" width="133" height="45">
    <div><h1>Slip Gaji</h1><span><?= h(nama_periode($periode)) ?></span></div>
  </header>

  <?php if ($kurang): ?>
    <p class="slip-sementara"><strong>SEMENTARA</strong> — angka masih bisa berubah: <?= h(implode(', ', $kurang)) ?>.</p>
  <?php endif; ?>

  <div class="slip-identitas">
    <div><span>Nama</span><strong><?= h($pegawai['nama']) ?></strong></div>
    <div><span>Jabatan</span><strong><?= h($pegawai['jabatan']) ?></strong></div>
    <div><span>Hari dinilai</span><strong><?= $r['hari_dinilai'] ?> hari</strong></div>
  </div>

  <table class="slip-tabel">
    <tbody>
      <tr><th colspan="2">Gaji dan tunjangan</th></tr>
      <tr><td>Gaji dasar</td><td><?= $g['gaji_dasar'] === null ? 'Belum diisi' : rupiah($g['gaji_dasar']) ?></td></tr>
      <tr><td>Uang makan<small><?= $g['hadir'] === null ? 'Checklist bulan ini tidak punya butir "Hadir…"' : $g['hadir'] . ' hari hadir × ' . rupiah($g['uang_makan_harian']) ?></small></td><td><?= rupiah($g['uang_makan']) ?></td></tr>
      <tr><td>Uang pulsa</td><td><?= rupiah($g['uang_pulsa']) ?></td></tr>
      <tr class="slip-jumlah"><td>Jumlah gaji dan tunjangan</td><td><?= rupiah($g['jumlah']) ?></td></tr>

      <tr><th colspan="2">Bonus A — omzet studio</th></tr>
      <tr><td>Tingkat omzet</td><td><?= h($a['tingkat']) ?></td></tr>
      <tr><td>Laba kas</td><td><?= $periode['laba_kas_ok'] === null ? 'Belum diisi' : ((int)$periode['laba_kas_ok'] === 1 ? 'Tidak negatif' : 'Negatif') ?></td></tr>
      <tr class="slip-jumlah"><td>Bonus A<?php if ($a['catatan']): ?><small><?= h($a['catatan']) ?></small><?php endif; ?></td><td><?= rupiah($a['bonus']) ?></td></tr>

      <tr><th colspan="2">Bonus B — kinerja pegawai</th></tr>
      <tr><td>Skor dasar<?php if ($r['additional'] > 0): ?><small>Butir wajib <?= angka($r['skor_wajib'], 2) ?> + additional <?= angka($r['skor_dasar'] - $r['skor_wajib'], 2) ?></small><?php endif; ?></td><td><?= angka($r['skor_dasar'], 2) ?></td></tr>
      <tr><td>Poin apresiasi dihitung<?php if ($r['apresiasi_catatan']): ?><small>Disetujui <?= angka($r['apresiasi_disetujui'], 0) ?> poin. <?= h($r['apresiasi_catatan']) ?></small><?php endif; ?></td><td><?= angka($r['apresiasi_dihitung'], 0) ?></td></tr>
      <tr><td>Skor total</td><td><?= angka($r['skor_total'], 2) ?></td></tr>
      <tr><td>Tingkat kinerja</td><td><?= h($r['tingkat']) ?></td></tr>
      <tr class="slip-jumlah"><td>Bonus B<?php if ($gugur): ?><small>Gugur (Pasal 5 ayat 6)<?= $r['status']['alasan_gugur'] ? ': ' . h($r['status']['alasan_gugur']) : '' ?></small><?php endif; ?></td><td><?= rupiah($r['bonus_b']) ?></td></tr>
    </tbody>
    <tfoot><tr><td>Total diterima</td><td><?= rupiah($total) ?></td></tr></tfoot>
  </table>

  <?php if ($r['komponen'] && $r['skor_dasar'] !== null): ?>
  <h2>Rincian skor dasar</h2>
  <table class="slip-tabel">
    <tbody>
      <?php foreach ($r['komponen'] as $nama => $k): ?>
      <tr><td><?= h($nama) ?></td><td><?= angka($k['diperoleh'], 2) ?> / <?= angka($k['maks'], 0) ?></td></tr>
      <?php endforeach; ?>
      <?php if ($r['additional'] > 0): ?><tr><td>Ditutup butir additional</td><td>+<?= angka($r['skor_dasar'] - $r['skor_wajib'], 2) ?></td></tr><?php endif; ?>
      <tr class="slip-jumlah"><td>Skor dasar</td><td><?= angka($r['skor_dasar'], 2) ?></td></tr>
    </tbody>
  </table>
  <?php endif; ?>

  <?php if ($apresiasi): ?>
  <h2>Apresiasi yang disetujui</h2>
  <table class="slip-tabel slip-apresiasi">
    <tbody>
      <?php foreach ($apresiasi as $x): ?>
      <tr><td><?= h($x['kegiatan']) ?><small><?= h(date('j', strtotime($x['tanggal'])) . ' ' . nama_periode($periode)) ?><?= $x['penyetuju'] ? ' · disetujui ' . h($x['penyetuju']) : '' ?></small></td><td><?= angka($x['poin'], 0) ?> poin</td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <div class="slip-ttd">
    <div>Pegawai<i></i><?= h($pegawai['nama']) ?></div>
    <?php foreach (['manajer' => 'Manajer', 'pemilik' => 'Pemilik'] as $k => $label): $t = $ttd[$k] ?? null; $sah = $t && $t['berlaku']; ?>
    <div><?= $label ?><i><?php if ($sah): ?><img src="<?= $t['gambar'] ?>" alt="Tanda tangan <?= h($t['nama']) ?>"><?php endif; ?></i><?= h($sah ? $t['nama'] : (pengaturan()["nama_$k"] ?? '')) ?>
      <?php if ($sah): ?><small>Ditandatangani di aplikasi <?= h(date('d/m/Y H:i', strtotime($t['pada']))) ?></small>
      <?php elseif ($r['status']["konfirmasi_$k"]): ?><small>Dikonfirmasi di aplikasi ✓</small><?php endif; ?></div>
    <?php endforeach; ?>
  </div>
  <p class="slip-kaki">Mengacu pada SK Kebijakan Bonus Pegawai Yunas Studio. Keberatan disampaikan ke Pemilik paling lambat 3 hari kerja setelah hasil bulanan diumumkan. Dibuat <?= date('j') . ' ' . NAMA_BULAN[(int)date('n')] . ' ' . date('Y H:i') ?>.</p>
</article>
<?php tampil_footer();
