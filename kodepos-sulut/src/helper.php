<?php
declare(strict_types=1);

const ANGKA_ROMAWI = '/\b(Ii|Iii|Iv|Vi|Vii|Viii|Ix|Xi|Xii|Xiii|Xiv|Xv)\b/u';
const KOTA_SULUT   = ['manado', 'bitung', 'tomohon', 'kotamobagu'];

function judul_nama(string $teks): string
{
    $teks = trim((string) preg_replace('/\s+/u', ' ', $teks));
    if ($teks === '') {
        return '';
    }

    if ($teks !== mb_strtoupper($teks)) {
        return $teks;
    }
    $judul = mb_convert_case(mb_strtolower($teks), MB_CASE_TITLE, 'UTF-8');
    return (string) preg_replace_callback(ANGKA_ROMAWI, fn(array $m) => strtoupper($m[0]), $judul);
}

function label_wilayah(string $nama): string
{
    $nama = trim($nama);
    $inti = (string) preg_replace('/^(KABUPATEN|KAB\.?|KOTA ADMINISTRASI|KOTA ADM\.?|KOTA)\s+/iu', '', $nama);
    $kota = preg_match('/^KOTA\b/iu', $nama) === 1 || in_array(mb_strtolower($inti), KOTA_SULUT, true);
    return ($kota ? 'Kota ' : 'Kab. ') . judul_nama($inti);
}

function normal_nama(string $teks): string
{
    $teks = mb_strtolower(trim($teks));
    $teks = (string) preg_replace('/^(kelurahan|kel\.|desa|kecamatan|kec\.)\s+/u', '', $teks);
    $teks = (string) preg_replace('/[^\p{L}\p{N}\s]/u', '', $teks);
    return trim((string) preg_replace('/\s+/u', ' ', $teks));
}

function jarak_km(array $a, array $b): float
{
    $r = 6371.0;
    $dLat = deg2rad($b[0] - $a[0]);
    $dLng = deg2rad($b[1] - $a[1]);
    $h = sin($dLat / 2) ** 2 + cos(deg2rad($a[0])) * cos(deg2rad($b[0])) * sin($dLng / 2) ** 2;
    return 2 * $r * asin(min(1.0, sqrt($h)));
}

function angka_atau_null(mixed $nilai): ?float
{
    return (is_int($nilai) || is_float($nilai) || (is_string($nilai) && is_numeric($nilai))) ? (float) $nilai : null;
}

function normalisasi_baris(array $r, array $bbox): ?array
{
    $kode = str_pad((string) ($r['code'] ?? ''), 5, '0', STR_PAD_LEFT);
    $desa = judul_nama((string) ($r['village']['name'] ?? ''));
    if ($kode === '00000' || $desa === '') {
        return null;
    }

    $lat = angka_atau_null($r['latitude'] ?? null);
    $lng = angka_atau_null($r['longitude'] ?? null);
    $valid = $lat !== null && $lng !== null
        && $lat >= $bbox['lat'][0] && $lat <= $bbox['lat'][1]
        && $lng >= $bbox['lng'][0] && $lng <= $bbox['lng'][1];

    return [
        'kode'   => $kode,
        'desa'   => $desa,
        'kec'    => judul_nama((string) ($r['district']['name'] ?? '')),
        'kab'    => label_wilayah((string) ($r['city']['name'] ?? '')),
        'lat'    => $valid ? round($lat, 6) : null,
        'lng'    => $valid ? round($lng, 6) : null,
        'sumber' => $valid ? 'api' : null,
    ];
}