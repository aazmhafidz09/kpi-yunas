<?php
/**
 * Insight paket di Rekap: kategori paket yang paling banyak dipesan dalam satu bulan.
 *
 * Sumber dan aturannya sama dengan omzet otomatis (lib/omzet.php): transaksi berstatus 'dp' dan 'sudah dibayar'
 * yang DIBUAT di bulan itu, dibaca lewat koneksi baca-saja. Hanya nama kategori, jumlah, dan nilainya yang diambil;
 * data pelanggan tidak dibaca.
 *
 * Pembanding = bulan sebelumnya. Untuk bulan berjalan hanya sampai tanggal yang sama, supaya adil.
 */

/** Jumlah dan nilai pesanan per kategori (produk) dari aplikasi utama, bulan ini dan pembandingnya. */
function hitung_paket_sumber(int $tahun, int $bulan, ?string $hariIni = null): array
{
    $hariIni ??= date('Y-m-d');
    $awal = sprintf('%04d-%02d-01', $tahun, $bulan);
    $akhir = date('Y-m-t', strtotime($awal));
    $awalLalu = date('Y-m-01', strtotime("$awal -1 month"));
    $akhirLalu = date('Y-m-t', strtotime($awalLalu));
    if ($hariIni < $akhir) $akhirLalu = min($akhirLalu, substr($awalLalu, 0, 8) . substr($hariIni, 8, 2));

    $nilai = "CASE WHEN t.status = 'sudah dibayar' THEN t.total_price ELSE COALESCE(t.dp_amount, 0) END";
    $st = db_sumber()->prepare(
        "SELECT pr.name AS nama,
                SUM(DATE(t.created_at) >= ?) AS n,
                SUM(CASE WHEN DATE(t.created_at) >= ? THEN $nilai ELSE 0 END) AS omzet,
                SUM(DATE(t.created_at) < ?) AS n_lalu,
                SUM(CASE WHEN DATE(t.created_at) < ? THEN $nilai ELSE 0 END) AS omzet_lalu
         FROM transaksi t
         LEFT JOIN packets p ON p.id = t.packet_id
         LEFT JOIN products pr ON pr.id = p.product_id
         WHERE t.status IN ('dp', 'sudah dibayar')
           AND (DATE(t.created_at) BETWEEN ? AND ? OR DATE(t.created_at) BETWEEN ? AND ?)
         GROUP BY pr.id, pr.name");
    $st->execute([$awal, $awal, $awal, $awal, $awal, $akhir, $awalLalu, $akhirLalu]);

    $baris = [];
    foreach ($st as $r) {
        $nama = trim(preg_replace('/\s+/u', ' ', (string)$r['nama']));
        $kunci = mb_strtolower($nama); // kategori bernama sama digabung; '' = transaksi tanpa paket/kategori
        $baris[$kunci] ??= ['nama' => $nama, 'n' => 0, 'omzet' => 0, 'n_lalu' => 0, 'omzet_lalu' => 0];
        foreach (['n', 'omzet', 'n_lalu', 'omzet_lalu'] as $k) $baris[$kunci][$k] += (int)round((float)$r[$k]);
    }
    $dijual = db_sumber()->query(
        'SELECT DISTINCT TRIM(pr.name) FROM products pr JOIN packets p ON p.product_id = pr.id WHERE p.is_active = 1 ORDER BY 1'
    )->fetchAll(PDO::FETCH_COLUMN);
    return ['baris' => array_values($baris), 'dijual' => $dijual, 'lalu' => [$awalLalu, $akhirLalu]];
}

/**
 * Data paket satu periode; disimpan di tabel periode dan disegarkan paling sering tiap MENIT_SEGAR_OMZET menit.
 * Periode Final memakai data yang tersimpan. Mengembalikan null bila sumber belum diatur atau bulan belum mulai,
 * dan ['galat' => true] bila belum pernah berhasil dibaca.
 */
function data_paket(array $p, bool $paksa = false): ?array
{
    if (sprintf('%04d-%02d-01', $p['tahun'], $p['bulan']) > date('Y-m-d')) return null;
    $simpan = json_decode((string)($p['paket_data'] ?? ''), true);
    if (!sumber_omzet_aktif()) return $simpan ?: null;
    $baru = !empty($p['paket_diperbarui']) && strtotime($p['paket_diperbarui']) > time() - MENIT_SEGAR_OMZET * 60;
    if ($paksa || (!$baru && ($p['status'] !== 'final' || !$simpan))) {
        try {
            $simpan = hitung_paket_sumber((int)$p['tahun'], (int)$p['bulan']);
            q('UPDATE periode SET paket_data = ?, paket_diperbarui = NOW() WHERE id = ?', [json_encode($simpan, JSON_UNESCAPED_UNICODE), $p['id']]);
        } catch (Throwable $e) {
            error_log('[kpi-yunas] baca paket gagal: ' . $e->getMessage());
            q('UPDATE periode SET paket_diperbarui = NOW() WHERE id = ?', [$p['id']]);
        }
    }
    return $simpan ?: ['galat' => true];
}

/** Olah data paket menjadi peringkat dan kalimat insight. */
function ringkas_paket(array $d): array
{
    $jumlah = ['n' => 0, 'omzet' => 0, 'n_lalu' => 0, 'omzet_lalu' => 0];
    $kategori = [];
    $tanpa = 0;
    foreach ($d['baris'] as $b) {
        foreach ($jumlah as $k => $_) $jumlah[$k] += $b[$k];
        if ($b['nama'] === '') $tanpa += $b['n'];
        else $kategori[] = $b;
    }
    $kategoriLaku = array_values(array_filter($kategori, fn($b) => $b['n'] > 0));
    usort($kategoriLaku, fn($a, $b) => [$b['n'], $b['omzet'], $a['nama']] <=> [$a['n'], $a['omzet'], $b['nama']]);
    $terjual = array_map(fn($k) => mb_strtolower($k['nama']), $kategoriLaku);
    return [
        'jumlah' => $jumlah, 'tanpa' => $tanpa, 'kategori' => $kategoriLaku,
        'semua_kategori' => $kategori,
        'kosong' => array_values(array_filter($d['dijual'], fn($n) => !in_array(mb_strtolower($n), $terjual, true))),
    ];
}

/** Kalimat insight: [judul, isi]. Kosong bila pesanan masih terlalu sedikit untuk disimpulkan. */
function insight_paket(array $r): array
{
    $j = $r['jumlah'];
    if ($j['n'] < 5 || !$r['kategori']) return [];
    $persen = fn($a, $b) => $b > 0 ? round($a / $b * 100) . '%' : '0%';
    $hasil = [];

    $ramai = $r['kategori'][0];
    $kaya = $r['kategori'];
    usort($kaya, fn($a, $b) => $b['omzet'] <=> $a['omzet']);
    $kaya = $kaya[0];
    if ($ramai['nama'] === $kaya['nama']) {
        $hasil[] = ['Andalan bulan ini', "{$ramai['nama']} paling banyak dipesan ({$ramai['n']} dari {$j['n']} pesanan) sekaligus penyumbang omzet terbesar ("
            . $persen($kaya['omzet'], $j['omzet']) . '). Utamakan jadwal dan promosinya.'];
    } else {
        $hasil[] = ['Ramai belum tentu terbesar', "{$ramai['nama']} paling banyak dipesan ({$ramai['n']} pesanan, " . $persen($ramai['omzet'], $j['omzet'])
            . " omzet), tetapi omzet terbesar dari {$kaya['nama']} ({$kaya['n']} pesanan, " . $persen($kaya['omzet'], $j['omzet'])
            . "). Tambahan pesanan {$kaya['nama']} lebih terasa ke target."];
    }

    if ($j['n_lalu'] >= 5) {
        $ubah = $r['semua_kategori'];
        usort($ubah, fn($a, $b) => ($b['n'] - $b['n_lalu']) <=> ($a['n'] - $a['n_lalu']));
        $naik = $ubah[0];
        $turun = $ubah[count($ubah) - 1];
        if ($naik['n'] - $naik['n_lalu'] >= 3) $hasil[] = ['Sedang naik', "{$naik['nama']}: dari {$naik['n_lalu']} menjadi {$naik['n']} pesanan. Momen yang baik untuk menambah promosinya."];
        if ($turun['n_lalu'] - $turun['n'] >= 3) $hasil[] = ['Sedang turun', "{$turun['nama']}: dari {$turun['n_lalu']} menjadi {$turun['n']} pesanan. Cek apakah karena musim, harga, atau kurang promosi."];

        $kini = $j['omzet'] / $j['n'];
        $lalu = $j['omzet_lalu'] / $j['n_lalu'];
        $beda = $lalu > 0 ? ($kini - $lalu) / $lalu * 100 : 0;
        if (abs($beda) >= 5) {
            $hasil[] = ['Nilai per pesanan', 'Rata-rata ' . rupiah(round($kini)) . ', ' . ($beda > 0 ? 'naik ' : 'turun ') . round(abs($beda)) . '% dari ' . rupiah(round($lalu)) . '.'
                . ($beda < 0 ? ' Tawarkan paket di atasnya atau tambahan saat pelanggan memesan.' : '')];
        }
    }
    if ($r['kosong']) $hasil[] = ['Belum ada pesanan', implode(', ', $r['kosong']) . '.'];
    return $hasil;
}

/** Kartu insight paket (berisi nominal omzet: hanya untuk hak lihat_omzet). */
function kartu_insight_paket(array $p): void
{
    $d = data_paket($p);
    if ($d === null) return;
    ?>
<div class="kartu kartu-paket">
  <div class="label">Kategori paket paling banyak dipesan <?= h(nama_periode($p)) ?></div>
  <?php
    if (!empty($d['galat'])) { echo '<div class="sub peringatan-teks">Data paket belum bisa dibaca dari yunas-studio.com. Dicoba lagi otomatis dalam ' . MENIT_SEGAR_OMZET . " menit.</div>\n</div>\n"; return; }
    $r = ringkas_paket($d);
    if (!$r['jumlah']['n']) { echo "<div class=\"sub\">Belum ada pesanan bulan ini.</div>\n</div>\n"; return; }
    [$a, $b] = array_map('strtotime', $d['lalu']);
    $adaLalu = $r['jumlah']['n_lalu'] > 0;
    $rentang = $adaLalu ? date('j', $a) . '–' . date('j', $b) . ' ' . nama_periode(['tahun' => (int)date('Y', $a), 'bulan' => (int)date('n', $a)]) : '';
    ?>
  <div class="sub"><?= $r['jumlah']['n'] ?> pesanan (lunas dan DP)<?= $adaLalu ? ' · tanda ▲▼ dibanding ' . h($rentang) . ' (' . $r['jumlah']['n_lalu'] . ' pesanan)' : '' ?></div>
  <ol class="paket-daftar">
    <?php $maks = $r['kategori'][0]['n'] ?? 1; foreach ($r['kategori'] as $x): $beda = $x['n'] - $x['n_lalu']; ?>
    <li>
      <span class="paket-nama"><?= h($x['nama']) ?></span>
      <span class="paket-n"><strong><?= $x['n'] ?>×</strong><?php if ($adaLalu): ?> <span class="kecil"><?= $beda > 0 ? "▲$beda" : ($beda < 0 ? '▼' . -$beda : '=') ?></span><?php endif; ?></span>
      <span class="paket-batang"><i style="width:<?= round($x['n'] / $maks * 100, 1) ?>%"></i></span>
      <span class="paket-rp"><?= rupiah($x['omzet']) ?></span>
    </li>
    <?php endforeach; ?>
  </ol>
  <?php if ($r['tanpa']): ?><div class="sub"><?= $r['tanpa'] ?> pesanan tidak mencatat kategori paket, jadi tidak masuk peringkat.</div><?php endif; ?>
  <?php if ($ide = insight_paket($r)): ?>
  <ul class="paket-insight">
    <?php foreach ($ide as [$judul, $isi]): ?><li><b><?= h($judul) ?>.</b> <?= h($isi) ?></li><?php endforeach; ?>
  </ul>
  <?php else: ?><div class="sub">Insight muncul setelah ada minimal 5 pesanan.</div><?php endif; ?>
</div>
<?php
}
