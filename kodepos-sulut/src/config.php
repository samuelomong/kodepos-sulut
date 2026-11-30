<?php
/*
 * API yang dipakai
 *
 * Kode pos (data utama, terbuka tanpa API key)
 *   https://carikodepos.id/api/postal-codes
 *   https://carikodepos.id/api/provinces
 *   dokumentasi: https://carikodepos.id/api/docs
 *   contoh: https://carikodepos.id/api/postal-codes?provinceId=<ID>&page=1&limit=100
 *
 * Overpass API OpenStreetMap (meluruskan titik desa)
 *   https://overpass-api.de/api/interpreter
 *   https://overpass.kumi.systems/api/interpreter
 *   dokumentasi: https://wiki.openstreetmap.org/wiki/Overpass_API
 *
 * Ubin peta
 *   https://tile.openstreetmap.org/{z}/{x}/{y}.png
 */
return [
    'judul'         => 'Kode pos Sulawesi Utara',

    'base_url'      => 'https://carikodepos.id',

    'province_slug' => 'sulawesi-utara',
    'province_name' => 'Sulawesi Utara',
    'province_id'   => null,

    'per_halaman'   => 100,
    'paralel'       => 6,
    'timeout'       => 20,

    'cache_file'        => dirname(__DIR__) . '/cache/kodepos-sulut.json',
    'segar_cek'         => 60,
    'segar_penuh'       => 900,
    'cache_ttl_parsial' => 120,
    'jeda_segarkan'     => 30,

    'overpass' => [
        'https://overpass-api.de/api/interpreter',
        'https://overpass.kumi.systems/api/interpreter',
    ],
    'overpass_timeout'  => 100,
    'osm_cache_file'    => dirname(__DIR__) . '/cache/osm-sulut.json',
    'osm_cache_ttl'     => 30 * 24 * 3600,
    'radius_kec_km'     => 25,

    'bbox' => ['lat' => [-0.5, 6.2], 'lng' => [122.5, 127.5]],
];