<?php
// Uji mandiri tanpa PHPUnit: php tests/uji.php
require __DIR__.'/../src/Katalog.php';

use Pluto\Katalog\Katalog;

$k = new Katalog();
$gagal = 0;
$cek = function (bool $ok, string $pesan) use (&$gagal) {
    echo ($ok ? 'OK    ' : 'GAGAL ').$pesan.PHP_EOL;
    $gagal += $ok ? 0 : 1;
};

// Total JP mapel wajib per tahun harus sama dengan tabel resmi (intrakurikuler, kokurikuler).
$resmi = [
    ['SD', 1, null, 864, 216], ['SD', 2, null, 936, 216], ['SD', 3, null, 1116, 252], ['SD', 4, null, 1116, 252], ['SD', 5, null, 1116, 252], ['SD', 6, null, 992, 224],
    ['SMP', 7, null, 1044, 360], ['SMP', 8, null, 1044, 360], ['SMP', 9, null, 928, 320],
    ['SMA', 10, null, 1188, 396], ['SMA', 11, null, 684, 144], ['SMA', 12, null, 608, 128],
    ['SMK', 10, null, 1476, 180], ['SMK', 11, null, 1512, 144], ['SMK', 12, 3, 1440, 32], ['SMK', 12, 4, 1512, 144], ['SMK', 13, 4, 1472, 0],
];
foreach ($resmi as [$j, $g, $prog, $intra, $ko]) {
    $rows = $k->penawaran($j, $g, $prog, 'wajib');
    $i = array_sum(array_column($rows, 'jp_intrakurikuler'));
    $c = array_sum(array_column($rows, 'jp_kokurikuler'));
    $cek($i === $intra && $c === $ko, "$j kelas $g".($prog ? " ($prog thn)" : '')." total JP wajib $i/$c = $intra/$ko");
}

$cek(! $k->ditawarkan('BING', 'SD', 2), 'Bahasa Inggris tidak ada di SD kelas II');
$cek($k->ditawarkan('BING', 'SD', 3), 'Bahasa Inggris wajib mulai SD kelas III');
$cek($k->ditawarkan('KKA', 'SD', 5) && ! $k->ditawarkan('KKA', 'SD', 4), 'KKA pilihan mulai SD kelas V');
$cek($k->kodeBaku('pai') === 'AGAMA' && $k->mapelKode('PKK')['kode'] === 'KIK', 'Alias kode lama dikenali');
$cek($k->fase(11) === 'F' && $k->fase(3) === 'B', 'Fase kelas benar');
$cek(count($k->penawaran('SMA', 11, null, 'pilihan')) === 20, 'SMA kelas XI punya 20 mapel pilihan');
$cek(! $k->ditawarkan('KK', 'SMK', 13, 4) && $k->ditawarkan('PKL', 'SMK', 13, 4), 'SMK kelas XIII hanya MAT, BING, PKL');

echo $gagal ? "\n$gagal uji gagal\n" : "\nSemua uji lulus\n";
exit($gagal ? 1 : 0);
