<?php
/** Grafik garis laju omzet harian: omzet terkumpul, laju menuju batas, dan proyeksi akhir bulan. */

/**
 * Angka untuk grafik, atau null bila data harian tidak tersedia (omzet manual, bulan belum mulai, dsb.).
 * - kumulatif : omzet terkumpul tanggal 1 s.d. hari ini (bulan lampau: s.d. akhir bulan)
 * - rata      : proyeksi akhir bulan bila laju rata-rata sejak tanggal 1 berlanjut (mulai tanggal 3)
 * - sepuluh   : proyeksi bila laju 10 hari terakhir berlanjut (mulai tanggal 11)
 */
function data_laju_omzet(array $p, ?string $hariIni = null): ?array
{
    if (($p['omzet_sumber'] ?? 'manual') !== 'otomatis' || $p['omzet'] === null || empty($p['omzet_harian'])) return null;
    $harian = json_decode($p['omzet_harian'], true);
    if (!is_array($harian)) return null;
    $hariIni ??= date('Y-m-d');
    $awal = sprintf('%04d-%02d-01', $p['tahun'], $p['bulan']);
    if ($awal > $hariIni) return null;
    $jumlahHari = (int)date('t', strtotime($awal));
    $berjalan = substr($awal, 0, 7) === substr($hariIni, 0, 7);
    $akhir = $berjalan ? (int)substr($hariIni, 8, 2) : $jumlahHari;

    $kum = [];
    $total = 0.0;
    for ($d = 1; $d <= $jumlahHari; $d++) {
        $total += (float)($harian[$d] ?? 0);
        $kum[min($d, $akhir)] = $total;
    }
    $sisa = $jumlahHari - $akhir;
    return [
        'jumlah_hari' => $jumlahHari,
        'akhir' => $akhir,
        'berjalan' => $berjalan,
        'kumulatif' => $kum,
        'rata' => $sisa > 0 && $akhir >= 3 ? $total / $akhir * $jumlahHari : null,
        'sepuluh' => $sisa > 0 && $akhir > 10 ? $total + ($total - $kum[$akhir - 10]) / 10 * $sisa : null,
    ];
}

/** 13990000 -> "13,99 jt"; $desimal = jumlah angka di belakang koma paling banyak. */
function juta(float $n, int $desimal = 2): string
{
    $t = number_format($n / 1e6, $desimal, ',', '.');
    return ($desimal > 0 ? rtrim(rtrim($t, '0'), ',') : $t) . ' jt';
}

/** Nominal omzet yang tercapai hanya ditulis bila $nominal = true (hak lihat_omzet); selain itu persen. */
function grafik_laju_omzet(array $p, bool $nominal): void
{
    $g = data_laju_omzet($p);
    if (!$g || $p['batas_minimum'] <= 0 || $p['batas_target'] <= 0 || $p['batas_stretch'] <= 0) return;
    $hari = $g['jumlah_hari'];
    $akhir = $g['akhir'];
    $kini = $g['kumulatif'][$akhir];

    // Dua garis laju: batas berikutnya yang dikejar. Setelah Target tercapai, Stretch menggantikan Minimum.
    $laju = $kini >= $p['batas_target']
        ? ['stretch' => 'Stretch', 'target' => 'Target'] : ['target' => 'Target', 'minimum' => 'Minimum'];
    $maks = 1.0;
    $ujung = [];
    foreach ($laju as $k => $nama) {
        $n = (float)$p["batas_$k"];
        $ujung[] = ['n' => $n, 'teks' => juta($n, 1), 'kelas' => "l-$k"];
        $maks = max($maks, $n);
    }
    $maks = max($maks, $kini, $g['rata'] ?? 0, $g['sepuluh'] ?? 0) * 1.04;
    if ($g['rata'] !== null) $ujung[] = ['n' => $g['rata'], 'teks' => '≈' . juta($g['rata'], 0), 'kelas' => 'l-aktual putus'];
    if ($g['sepuluh'] !== null) $ujung[] = ['n' => $g['sepuluh'], 'teks' => '≈' . juta($g['sepuluh'], 0), 'kelas' => 'l-sepuluh putus'];

    $x = fn(float $d): float => round(($d - 1) / ($hari - 1) * 100, 2);
    $y = fn(float $n): float => round(100 - $n / $maks * 100, 2);
    $titik = fn(float $d, float $n): string => $x($d) . ',' . $y($n);

    // Label ujung kanan digeser agar tidak bertumpuk (tinggi bidang 170px, jarak antarlabel 13px).
    $jarak = 13 / 170 * 100;
    usort($ujung, fn($a, $b) => $b['n'] <=> $a['n']);
    foreach ($ujung as $i => &$u) $u['y'] = $i ? max($y($u['n']), $ujung[$i - 1]['y'] + $jarak) : $y($u['n']);
    unset($u);
    for ($i = count($ujung) - 1, $batas = 100; $i >= 0; $i--, $batas -= $jarak) $ujung[$i]['y'] = min($ujung[$i]['y'], $batas);

    foreach ([1, 2, 5, 10, 20, 25, 50, 100, 200, 500] as $langkah) if ($maks / 1e6 / $langkah <= 7) break;
    $sumbuX = array_filter([1, 5, 10, 15, 20, 25, $hari], fn($d) => !$g['berjalan'] || abs($d - $akhir) > 1);
    if ($g['berjalan']) $sumbuX[] = $akhir;

    $garis = [];
    foreach ($g['kumulatif'] as $d => $n) $garis[] = $titik($d, $n);
    $keterangan = [];
    foreach ($g['kumulatif'] as $d => $n) {
        $keterangan[] = [$x($d), $y($n), "Tgl $d: " . ($nominal ? 'Rp ' . juta($n) : floor($n / $p['batas_target'] * 100) . '% dari Target')];
    }
    $ringkas = 'Omzet terkumpul s.d. tanggal ' . $akhir . ': ' . ($nominal ? 'Rp ' . juta($kini) : floor($kini / $p['batas_target'] * 100) . '% dari Target')
        . ($g['rata'] !== null ? '. Proyeksi akhir bulan dari laju rata-rata ' . juta($g['rata'], 0) : '')
        . ($g['sepuluh'] !== null ? ', dari laju 10 hari terakhir ' . juta($g['sepuluh'], 0) : '') . '.';
    ?>
    <figure class="laju" role="img" aria-label="<?= h($ringkas) ?>">
      <div class="laju-bidang" data-laju="<?= h(json_encode($keterangan, JSON_UNESCAPED_UNICODE)) ?>">
        <?php for ($n = 0; $n <= $maks / 1e6; $n += $langkah): ?><span class="laju-y" style="top:<?= $y($n * 1e6) ?>%"><b><?= $n ?></b></span><?php endfor; ?>
        <?php foreach ($sumbuX as $d): ?><span class="laju-x <?= $g['berjalan'] && $d === $akhir ? 'kini' : '' ?>" style="left:<?= $x($d) ?>%"><?= $d ?></span><?php endforeach; ?>
        <?php if ($g['berjalan']): ?><span class="laju-kini <?= $x($akhir) > 80 ? 'kiri' : '' ?>" style="left:<?= $x($akhir) ?>%"><b>hari ini</b></span><?php endif; ?>
        <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
          <?php foreach ($laju as $k => $nama): ?><polyline class="l-<?= $k ?>" points="<?= $titik(1, $p["batas_$k"] / $hari) ?> <?= $titik($hari, (float)$p["batas_$k"]) ?>"/><?php endforeach; ?>
          <?php if ($g['sepuluh'] !== null): ?><polyline class="l-sepuluh putus" points="<?= $titik($akhir, $kini) ?> <?= $titik($hari, $g['sepuluh']) ?>"/><?php endif; ?>
          <?php if ($g['rata'] !== null): ?><polyline class="l-aktual putus" points="<?= $titik($akhir, $kini) ?> <?= $titik($hari, $g['rata']) ?>"/><?php endif; ?>
          <polyline class="l-aktual tebal" points="<?= implode(' ', $garis) ?>"/>
        </svg>
        <span class="laju-titik" style="left:<?= $x($akhir) ?>%;top:<?= $y($kini) ?>%"></span>
        <?php if ($nominal): ?><strong class="laju-nilai <?= $x($akhir) > 80 ? 'kiri' : '' ?> <?= $y($kini) > 82 ? 'atas' : '' ?>" style="left:<?= $x($akhir) ?>%;top:<?= $y($kini) ?>%">Rp <?= juta($kini) ?></strong><?php endif; ?>
        <?php foreach ($ujung as $u): ?><span class="laju-ujung" style="top:<?= round($u['y'], 2) ?>%"><i class="<?= $u['kelas'] ?>"></i><?= $u['teks'] ?></span><?php endforeach; ?>
        <span class="laju-info" hidden></span>
      </div>
      <figcaption>
        <span><i class="l-aktual"></i>Omzet terkumpul (juta)</span>
        <?php foreach ($laju as $k => $nama): ?><span><i class="l-<?= $k ?>"></i>Laju <?= $nama ?></span><?php endforeach; ?>
        <?php if ($g['rata'] !== null): ?><span><i class="l-aktual putus"></i>Proyeksi laju rata-rata</span><?php endif; ?>
        <?php if ($g['sepuluh'] !== null): ?><span><i class="l-sepuluh putus"></i>Proyeksi laju 10 hari terakhir</span><?php endif; ?>
      </figcaption>
    </figure>
<?php
}
