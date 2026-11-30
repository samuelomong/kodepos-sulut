<?php
declare(strict_types=1);

final class Penyelaras
{
    public function __construct(private array $cfg)
    {
    }

    public function petaOsm(): ?array
    {
        $berkas = $this->cfg['osm_cache_file'];
        $ada    = is_file($berkas);

        if ($ada && time() - (int) filemtime($berkas) < $this->cfg['osm_cache_ttl']) {
            $isi = $this->bacaCache($berkas);
            if ($isi !== null) {
                return $isi;
            }
        }

        $elemen = $this->tarikOverpass();
        if ($elemen === null) {
            return $ada ? $this->bacaCache($berkas) : null;
        }

        $indeks = $this->susun($elemen);
        $dir = dirname($berkas);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $sementara = $berkas . '.' . getmypid() . '.tmp';
        if (@file_put_contents($sementara, json_encode($indeks), LOCK_EX) !== false) {
            @rename($sementara, $berkas);
        }
        return $indeks;
    }

    public function selaraskan(array $baris, ?array $osm): array
    {
        if ($osm === null) {
            return $baris;
        }

        $radius = (float) $this->cfg['radius_kec_km'];

        $kembar = [];
        foreach ($baris as $r) {
            $n = normal_nama($r['desa']);
            $kembar[$n] = ($kembar[$n] ?? 0) + 1;
        }

        // pusat kecamatan = median titik desa-desanya yang namanya unik
        $kumpul = [];
        foreach ($baris as $r) {
            $n = normal_nama($r['desa']);
            $cand = $osm['desa'][$n] ?? [];
            if ($kembar[$n] !== 1 || count($cand) !== 1) {
                continue;
            }
            $k = self::kunciKec($r);
            $kumpul[$k]['lat'][] = $cand[0][0];
            $kumpul[$k]['lng'][] = $cand[0][1];
        }
        $pusat = [];
        foreach ($kumpul as $k => $v) {
            $pusat[$k] = [self::mediana($v['lat']), self::mediana($v['lng'])];
        }

        foreach ($baris as $r) {
            $k = self::kunciKec($r);
            if (!isset($pusat[$k])) {
                $titikApi = $r['lat'] !== null ? [$r['lat'], $r['lng']] : null;
                $c = $this->terdekat($osm['kec'][normal_nama($r['kec'])] ?? [], $titikApi);
                if ($c !== null) {
                    $pusat[$k] = $c;
                }
            }
        }

        foreach ($baris as &$r) {
            $k        = self::kunciKec($r);
            $nama     = normal_nama($r['desa']);
            $pk       = $pusat[$k] ?? null;
            $titikApi = $r['lat'] !== null ? [$r['lat'], $r['lng']] : null;

            $pilih = $this->pilihDesa(
                $osm['desa'][$nama] ?? [],
                normal_nama($r['kec']), $k, $pk, $titikApi, $pusat, $radius, $kembar[$nama] > 1
            );

            $apiMasuk = $titikApi !== null && (
                $pk === null
                || (jarak_km($titikApi, $pk) <= $radius && $this->milikKecamatan($titikApi, $k, $pusat, 1.2))
            );

            if ($pilih !== null) {
                $r['lat'] = $pilih[0];
                $r['lng'] = $pilih[1];
                $r['sumber'] = 'osm';
            } elseif ($apiMasuk) {
                $r['sumber'] = 'api';
            } elseif ($pk !== null) {
                $r['lat'] = round($pk[0], 6);
                $r['lng'] = round($pk[1], 6);
                $r['sumber'] = 'kec';
            } else {
                $r['lat'] = $r['lng'] = null;
                $r['sumber'] = null;
            }
        }
        unset($r);

        return $baris;
    }

    private static function kunciKec(array $r): string
    {
        return normal_nama($r['kab']) . '|' . normal_nama($r['kec']);
    }

    private static function mediana(array $nilai): float
    {
        sort($nilai);
        $n = count($nilai);
        $t = intdiv($n, 2);
        return $n % 2 === 1 ? (float) $nilai[$t] : ($nilai[$t - 1] + $nilai[$t]) / 2;
    }

    private function pilihDesa(
        array $kandidat, string $namaKec, string $kunciKec, ?array $pusatKec,
        ?array $titikApi, array $pusat, float $radius, bool $namaKembar
    ): ?array {
        if (!$kandidat) {
            return null;
        }
        $acuan = $pusatKec ?? $titikApi;
        if ($acuan === null) {
            return count($kandidat) === 1 ? [$kandidat[0][0], $kandidat[0][1]] : null;
        }

        $terbaik = null;
        $skorMin = INF;
        foreach ($kandidat as $c) {
            $titik  = [$c[0], $c[1]];
            $kecTag = (string) ($c[3] ?? '');
            $jarak  = jarak_km($titik, $acuan);

            if ($kecTag !== '') {
                if ($kecTag !== $namaKec) {
                    continue;
                }
            } else {
                if ($jarak > $radius) {
                    continue;
                }
                if ($pusatKec !== null) {
                    if (!$this->milikKecamatan($titik, $kunciKec, $pusat, 1.0)) {
                        continue;
                    }
                } elseif ($namaKembar) {
                    continue;
                }
            }

            $skor = $jarak + ($c[2] === 1 ? 0.0 : 5.0);
            if ($skor < $skorMin) {
                $skorMin = $skor;
                $terbaik = $titik;
            }
        }
        return $terbaik;
    }

    // nama desa kembar hanya boleh dipakai kecamatan yang pusatnya paling dekat dengan titiknya
    private function milikKecamatan(array $titik, string $kunciKec, array $pusat, float $toleransi): bool
    {
        if (!isset($pusat[$kunciKec])) {
            return true;
        }
        $sendiri = jarak_km($titik, $pusat[$kunciKec]);
        foreach ($pusat as $k => $p) {
            if ($k !== $kunciKec && jarak_km($titik, $p) * $toleransi < $sendiri) {
                return false;
            }
        }
        return true;
    }

    private function terdekat(array $daftar, ?array $acuan): ?array
    {
        if (!$daftar) {
            return null;
        }
        if ($acuan === null) {
            return count($daftar) === 1 ? $daftar[0] : null;
        }
        $terbaik = null;
        $jarakMin = INF;
        foreach ($daftar as $t) {
            $j = jarak_km($t, $acuan);
            if ($j < $jarakMin) {
                $jarakMin = $j;
                $terbaik = $t;
            }
        }
        return $terbaik;
    }

    private function bacaCache(string $berkas): ?array
    {
        $isi = json_decode((string) file_get_contents($berkas), true);
        return is_array($isi) && ($isi['v'] ?? 0) === 2 && isset($isi['desa'], $isi['kec']) ? $isi : null;
    }

    private function tarikOverpass(): ?array
    {
        $nama = addcslashes($this->cfg['province_name'], '"\\');
        $kueri = '[out:json][timeout:120];'
            . 'area["boundary"="administrative"]["admin_level"="4"]["name"="' . $nama . '"]->.a;'
            . '('
            . 'relation(area.a)["boundary"="administrative"]["admin_level"~"^(6|7)$"];'
            . 'node(area.a)["place"~"^(village|suburb|neighbourhood|hamlet|town|city|quarter)$"]["name"];'
            . ');'
            . 'out center;';

        foreach ($this->cfg['overpass'] as $url) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => http_build_query(['data' => $kueri]),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT        => (int) $this->cfg['overpass_timeout'],
                CURLOPT_ENCODING       => '',
                CURLOPT_USERAGENT      => 'dashboard-kodepos-sulut/1.1 (kode pos dan peta Sulawesi Utara)',
            ]);
            $isi  = curl_exec($ch);
            $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($http !== 200 || !is_string($isi)) {
                continue;
            }
            $json = json_decode($isi, true);
            if (is_array($json) && !empty($json['elements']) && is_array($json['elements'])) {
                return $json['elements'];
            }
        }
        return null;
    }

    private function susun(array $elemen): array
    {
        $desa = [];
        $kec  = [];

        foreach ($elemen as $e) {
            $tag  = $e['tags'] ?? [];
            $nama = (string) ($tag['name'] ?? '');
            $lat  = $e['lat'] ?? ($e['center']['lat'] ?? null);
            $lng  = $e['lon'] ?? ($e['center']['lon'] ?? null);
            if ($nama === '' || $lat === null || $lng === null) {
                continue;
            }

            $kunci = normal_nama($nama);
            $lat = round((float) $lat, 6);
            $lng = round((float) $lng, 6);

            $kecTag = normal_nama((string) ($tag['KEC_name'] ?? ($tag['addr:subdistrict'] ?? ($tag['is_in:subdistrict'] ?? ''))));

            if (($e['type'] ?? '') === 'relation') {
                if (($tag['admin_level'] ?? '') === '6') {
                    $kec[$kunci][] = [$lat, $lng];
                } else {
                    $desa[$kunci][] = [$lat, $lng, 1, $kecTag];
                }
            } else {
                $desa[$kunci][] = [$lat, $lng, 0, $kecTag];
            }
        }

        return ['v' => 2, 'desa' => $desa, 'kec' => $kec];
    }
}