<?php
declare(strict_types=1);

$cfg = require __DIR__ . '/src/config.php';

function aset(string $path): string
{
    $file = __DIR__ . '/' . $path;
    return htmlspecialchars($path . (is_file($file) ? '?v=' . filemtime($file) : ''), ENT_QUOTES);
}

$judul = htmlspecialchars($cfg['judul'], ENT_QUOTES);
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $judul ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Schibsted+Grotesk:wght@400;500;700&display=swap">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.css">
  <link rel="stylesheet" href="<?= aset('assets/css/style.css') ?>">
</head>
<body>

<header>
  <h1><?= $judul ?></h1>
  <div class="info">
    <span class="denyut" id="denyut" aria-hidden="true"></span>
    <span id="status" aria-live="polite">Mengambil data…</span>
    <button type="button" id="segarkan">Perbarui data</button>
  </div>
</header>

<main>
  <section class="kolom filter" aria-label="Pencarian dan filter">
    <div class="isi">
      <div class="field">
        <label for="kata">Cari kelurahan/desa, kecamatan, atau kode pos</label>
        <input type="search" id="kata" placeholder="mis. Bunaken atau 95111" autocomplete="off">
      </div>
      <div class="field">
        <label for="kec">Batasi ke kecamatan</label>
        <select id="kec"><option value="">Semua kecamatan</option></select>
      </div>
      <p class="hitung" id="hitung" aria-live="polite"></p>
      <div class="aksi-filter">
        <button type="button" id="lokasiku">Pakai lokasi saya</button>
      </div>
    </div>
  </section>

  <section class="kolom kiri" aria-label="Ringkasan wilayah">
    <div class="isi">
      <ul class="legenda" id="legenda" aria-label="Asal titik di peta"></ul>
      <div class="rekap" id="rekap"></div>
      <div id="catatan"></div>

      <p class="sumber">
        Kode pos dari <a href="https://carikodepos.id/api/docs" target="_blank" rel="noopener">CariKodePos.ID</a>,
        bersumber dari Pos Indonesia. Posisi titik diselaraskan dengan batas wilayah
        &copy; kontributor <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>.
      </p>
    </div>
  </section>

  <section class="kolom peta-kolom" aria-label="Peta">
    <div id="peta"></div>
  </section>

  <section class="kolom hasil" aria-label="Hasil">
    <div class="area-prangko" id="prangko">
      <p class="kosong">Pilih satu lokasi dari daftar, atau klik peta untuk mencari titik terdekat.</p>
    </div>
    <ul class="daftar" id="daftar"></ul>
  </section>
</main>

<div class="toast" id="toast" role="status" aria-live="polite" hidden></div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.js"></script>
<script src="<?= aset('assets/js/app.js') ?>"></script>
</body>
</html>