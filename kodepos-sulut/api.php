<?php
declare(strict_types=1);

// api.php             data lengkap dari cache
// api.php?cek=1       cek versi data, sekaligus memicu pembaruan
// api.php?segarkan=1  tarik ulang paksa
// api.php?cari=kata   lihat baris data yang cocok

const VERSI_CACHE = 5;

$cfg = require __DIR__ . '/src/config.php';
require __DIR__ . '/src/helper.php';
require __DIR__ . '/src/CariKodePos.php';
require __DIR__ . '/src/Penyelaras.php';

@set_time_limit(300);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function keluarkan(array $isi, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($isi, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function baca_json(string $berkas): ?array
{
    if (!is_file($berkas)) {
        return null;
    }
    $isi = json_decode((string) file_get_contents($berkas), true);
    return is_array($isi) ? $isi : null;
}

function tulis_json(string $berkas, array $isi): void
{
    $dir = dirname($berkas);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $sementara = $berkas . '.' . getmypid() . '.tmp';
    if (@file_put_contents($sementara, json_encode($isi, JSON_UNESCAPED_UNICODE), LOCK_EX) !== false) {
        @rename($sementara, $berkas);
    }
}

function baca_cache(string $berkas): ?array
{
    $isi = baca_json($berkas);

    return $isi !== null && !empty($isi['data']) && ($isi['versi'] ?? 0) === VERSI_CACHE ? $isi : null;
}

function ambil_kunci(string $dir, bool $tunggu): mixed
{
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $f = @fopen($dir . '/.kunci', 'c');
    if ($f === false) {
        return true;
    }
    return flock($f, $tunggu ? LOCK_EX : (LOCK_EX | LOCK_NB)) ? $f : false;
}

function lepas_kunci(mixed $kunci): void
{
    if (is_resource($kunci)) {
        flock($kunci, LOCK_UN);
        fclose($kunci);
    }
}

function bangun(array $cfg, CariKodePos $klien, ?array $cache): ?array
{
    $idProvinsi = $cache['provinsiId'] ?? $klien->idProvinsi();
    if (!$idProvinsi) {
        return null;
    }

    [$mentah, $gagal, $total] = $klien->semuaKodePos($idProvinsi);

    $data = [];
    foreach ($mentah as $item) {
        $baris = normalisasi_baris($item, $cfg['bbox']);
        if ($baris !== null) {
            $data[] = $baris;
        }
    }
    if (!$data) {
        return null;
    }

    $penyelaras = new Penyelaras($cfg);
    $osm  = $penyelaras->petaOsm();
    $data = $penyelaras->selaraskan($data, $osm);

    usort($data, fn(array $a, array $b) => [$a['kab'], $a['kec'], $a['desa']] <=> [$b['kab'], $b['kec'], $b['desa']]);

    $paket = [
        'versi'      => VERSI_CACHE,
        'diperbarui' => time(),
        'sumber'     => $cfg['base_url'],
        'provinsiId' => $idProvinsi,
        'total'      => $total,
        'osm'        => $osm !== null,
        'gagal'      => $gagal,
        'hash'       => md5((string) json_encode($data)),
        'data'       => $data,
    ];
    tulis_json($cfg['cache_file'], $paket);
    return $paket;
}

$dir    = dirname($cfg['cache_file']);
$berkasStatus = $dir . '/status.json';
$cache  = baca_cache($cfg['cache_file']);
$status = baca_json($berkasStatus) ?? [];

if (!function_exists('curl_init')) {
    keluarkan(['pesan' => 'Ekstensi cURL belum aktif di PHP server ini.'], 500);
}
$klien = new CariKodePos($cfg);

if (!$cache) {
    $kunci = ambil_kunci($dir, true);
    $cache = baca_cache($cfg['cache_file']) ?? bangun($cfg, $klien, null);
    lepas_kunci($kunci);
    if (!$cache) {
        keluarkan(['pesan' => 'Tidak ada data yang berhasil diambil dari ' . $cfg['base_url'] . '. Periksa koneksi keluar server.'], 502);
    }
}

if (isset($_GET['segarkan'])) {
    if (time() - (int) $cache['diperbarui'] >= $cfg['jeda_segarkan']) {
        $kunci = ambil_kunci($dir, true);
        $baru = bangun($cfg, $klien, $cache);
        lepas_kunci($kunci);
        $cache = $baru ?? $cache;
    }
    keluarkan($cache);
}

if (isset($_GET['cek'])) {
    $sekarang = time();
    $umur     = $sekarang - (int) $cache['diperbarui'];
    $parsial  = !empty($cache['gagal']) || empty($cache['osm']);

    if ($sekarang - (int) ($status['dicek'] ?? 0) >= $cfg['segar_cek']) {
        $kunci = ambil_kunci($dir, false);
        if ($kunci !== false) {
            $status = baca_json($berkasStatus) ?? [];
            if ($sekarang - (int) ($status['dicek'] ?? 0) >= $cfg['segar_cek']) {
                $status['dicek'] = $sekarang;
                $totalHulu = $klien->jumlah((string) $cache['provinsiId']);
                $status['hulu_ok'] = $totalHulu !== null;
                tulis_json($berkasStatus, $status);

                $berubah = $totalHulu !== null && $totalHulu !== ($cache['total'] ?? null);
                $basi    = $umur >= $cfg['segar_penuh'];
                $ulang   = $parsial && $umur >= $cfg['cache_ttl_parsial'];
                if ($berubah || $basi || $ulang) {
                    $baru = bangun($cfg, $klien, $cache);
                    $cache = $baru ?? $cache;
                }
            }
            lepas_kunci($kunci);
        }
    }

    keluarkan([
        'hash'       => $cache['hash'] ?? '',
        'diperbarui' => $cache['diperbarui'],
        'total'      => $cache['total'] ?? null,
        'osm'        => $cache['osm'] ?? false,
        'gagal'      => $cache['gagal'] ?? [],
        'dicek'      => $status['dicek'] ?? time(),
        'hulu_ok'    => $status['hulu_ok'] ?? true,
    ]);
}

if (isset($_GET['cari'])) {
    $kata  = mb_strtolower(trim((string) $_GET['cari']));
    $hasil = $kata === '' ? [] : array_values(array_filter(
        $cache['data'],
        fn(array $r) => str_contains(mb_strtolower($r['desa'] . ' ' . $r['kec']), $kata)
    ));
    keluarkan(['kata' => $kata, 'jumlah' => count($hasil), 'hasil' => array_slice($hasil, 0, 100)]);
}

keluarkan($cache);