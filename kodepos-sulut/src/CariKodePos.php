<?php
declare(strict_types=1);

final class CariKodePos
{
    public function __construct(private array $cfg)
    {
    }

    public function idProvinsi(): ?string
    {
        if (!empty($this->cfg['province_id'])) {
            return (string) $this->cfg['province_id'];
        }

        $data = $this->get('/api/provinces');
        if (!is_array($data)) {
            return null;
        }
        $daftar = $data['provinces'] ?? $data['items'] ?? $data;

        foreach ($daftar as $p) {
            if (!is_array($p)) {
                continue;
            }
            $slug = strtolower((string) ($p['slug'] ?? ''));
            $nama = strtolower((string) ($p['name'] ?? ''));
            if ($slug === $this->cfg['province_slug'] || $nama === strtolower($this->cfg['province_name'])) {
                return (string) ($p['id'] ?? '');
            }
        }
        return null;
    }

    public function semuaKodePos(string $idProvinsi): array
    {
        $halaman1 = $this->halaman($idProvinsi, 1);
        if ($halaman1 === null) {
            return [[], [1], 0];
        }

        $baris = $halaman1['postalCodes'];
        $totalApi = (int) ($halaman1['pagination']['total'] ?? count($baris));
        $total = (int) ($halaman1['pagination']['totalPages'] ?? 1);
        $gagal = [];

        if ($total > 1) {
            foreach (array_chunk(range(2, $total), (int) $this->cfg['paralel']) as $kelompok) {
                $hasil = $this->paralel($kelompok, $idProvinsi);
                foreach ($kelompok as $h) {
                    if (isset($hasil[$h])) {
                        array_push($baris, ...$hasil[$h]);
                    } else {
                        $gagal[] = $h;
                    }
                }
            }

            foreach ($gagal as $i => $h) {
                $ulang = $this->halaman($idProvinsi, $h);
                if ($ulang !== null) {
                    array_push($baris, ...$ulang['postalCodes']);
                    unset($gagal[$i]);
                }
            }
        }

        return [$baris, array_values($gagal), $totalApi];
    }

    public function jumlah(string $idProvinsi): ?int
    {
        $data = $this->get('/api/postal-codes', ['provinceId' => $idProvinsi, 'page' => 1, 'limit' => 1]);
        return is_array($data) && isset($data['pagination']['total']) ? (int) $data['pagination']['total'] : null;
    }

    private function halaman(string $idProvinsi, int $nomor): ?array
    {
        $data = $this->get('/api/postal-codes', [
            'provinceId' => $idProvinsi,
            'page'       => $nomor,
            'limit'      => $this->cfg['per_halaman'],
        ]);
        return (is_array($data) && isset($data['postalCodes']) && is_array($data['postalCodes'])) ? $data : null;
    }

    private function get(string $path, array $query = []): ?array
    {
        $ch = curl_init($this->url($path, $query));
        curl_setopt_array($ch, $this->opsi());
        $isi  = curl_exec($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $this->urai($isi, $http);
    }

    private function paralel(array $nomorHalaman, string $idProvinsi): array
    {
        $mh = curl_multi_init();
        $handle = [];
        foreach ($nomorHalaman as $h) {
            $ch = curl_init($this->url('/api/postal-codes', [
                'provinceId' => $idProvinsi,
                'page'       => $h,
                'limit'      => $this->cfg['per_halaman'],
            ]));
            curl_setopt_array($ch, $this->opsi());
            curl_multi_add_handle($mh, $ch);
            $handle[$h] = $ch;
        }

        do {
            $status = curl_multi_exec($mh, $aktif);
            if ($aktif) {
                curl_multi_select($mh, 1.0);
            }
        } while ($aktif && $status === CURLM_OK);

        $hasil = [];
        foreach ($handle as $h => $ch) {
            $data = $this->urai(curl_multi_getcontent($ch), (int) curl_getinfo($ch, CURLINFO_HTTP_CODE));
            if (is_array($data) && isset($data['postalCodes']) && is_array($data['postalCodes'])) {
                $hasil[$h] = $data['postalCodes'];
            }
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }
        curl_multi_close($mh);
        return $hasil;
    }

    private function url(string $path, array $query): string
    {
        return rtrim($this->cfg['base_url'], '/') . $path . ($query ? '?' . http_build_query($query) : '');
    }

    private function opsi(): array
    {
        return [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT        => (int) $this->cfg['timeout'],
            CURLOPT_ENCODING       => '',
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
            CURLOPT_USERAGENT      => 'dashboard-kodepos-sulut/1.0',
        ];
    }

    private function urai(mixed $isi, int $http): ?array
    {
        if ($http !== 200 || !is_string($isi)) {
            return null;
        }
        $json = json_decode($isi, true);
        if (!is_array($json) || ($json['success'] ?? false) !== true || !isset($json['data'])) {
            return null;
        }
        return is_array($json['data']) ? $json['data'] : null;
    }
}