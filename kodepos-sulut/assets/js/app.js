(() => {
  const $ = s => document.querySelector(s);
  const fmt = n => n.toLocaleString('id-ID');
  const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  const UKURAN = 100;
  const JARAK_MAKS = 20000;
  const TEKS_KOSONG = '<p class="kosong">Pilih satu lokasi dari daftar, atau klik peta untuk mencari titik terdekat.</p>';

  const GAYA = {
    osm: { radius: 5, weight: 1, color: '#0b3a4a', fillColor: '#2a8fb0', fillOpacity: .85 },
    api: { radius: 4, weight: 1, color: '#5a6e76', fillColor: '#c3cfd3', fillOpacity: .9 },
    kec: { radius: 5, weight: 1.5, color: '#0b3a4a', fillColor: '#ffffff', fillOpacity: .2, dashArray: '2 2' }
  };
  const GAYA_PILIH = { radius: 9, weight: 2, color: '#14262e', fillColor: '#e3a008', fillOpacity: 1, dashArray: null };
  const KETERANGAN = {
    osm: 'Titik diambil dari batas atau titik desa di OpenStreetMap.',
    api: 'Titik berasal dari API kode pos dan mungkin hanya perkiraan.',
    kec: 'Titik desa belum ditemukan, jadi yang ditampilkan pusat kecamatannya.'
  };

  const INTERVAL_CEK = 30000;

  let semua = [], tampil = [], kab = '', kec = '', terpilih = null, batas = UKURAN;
  let versi = null, sedangCek = false, pewaktu = null, info = null;

  const peta = L.map('peta', { preferCanvas: true }).setView([1.1, 124.8], 8);
  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 18,
    attribution: '&copy; kontributor <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
  }).addTo(peta);
  const lapisTitik = L.layerGroup().addTo(peta);

  const gayaDasar = r => GAYA[r.sumber] || GAYA.api;
  const pulihkan = r => r.m.setStyle(gayaDasar(r)).setRadius(gayaDasar(r).radius);

  function terdekat(latlng, batasMeter) {
    let hasil = null, jarak = Infinity;
    for (const r of tampil) {
      if (!r.m) continue;
      const d = latlng.distanceTo([r.lat, r.lng]);
      if (d < jarak) { jarak = d; hasil = r; }
    }
    return hasil && jarak <= batasMeter ? hasil : null;
  }

  peta.on('click', e => {
    const r = terdekat(e.latlng, JARAK_MAKS);
    if (r) pilih(r, false);
  });

  const kunciBaris = r => `${r.kode}|${r.desa}|${r.kec}`;
  const jam = t => new Date(t * 1000).toLocaleTimeString('id-ID');

  async function ambil(segarkan = false) {
    const res = await fetch('api.php' + (segarkan ? '?segarkan=1' : ''), { headers: { Accept: 'application/json' }, cache: 'no-store' });
    const j = await res.json();
    if (!res.ok || !j.data || !j.data.length) throw new Error(j.pesan || 'Data kosong.');
    return j;
  }

  function bandingkan(lama, baru) {
    const a = new Map(lama.map(r => [kunciBaris(r), `${r.lat},${r.lng}`]));
    const b = new Set();
    let tambah = 0, ubah = 0, hapus = 0;
    baru.forEach(r => {
      const k = kunciBaris(r);
      b.add(k);
      if (!a.has(k)) tambah++; else if (a.get(k) !== `${r.lat},${r.lng}`) ubah++;
    });
    a.forEach((_, k) => { if (!b.has(k)) hapus++; });
    return { tambah, hapus, ubah };
  }

  function denyut(keadaan) { $('#denyut').className = 'denyut ' + keadaan; }

  function tampilkanStatus() {
    if (!info) return;
    const sumber = new URL(info.sumber).host;
    const waktu = new Date(info.diperbarui * 1000).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' });
    $('#status').textContent = info.huluOk
      ? `Langsung dari ${sumber}, dicek ${jam(info.dicek)}, data per ${waktu}`
      : `Sumber data tidak merespons pada ${jam(info.dicek)}, menampilkan data per ${waktu}`;
    denyut(info.huluOk ? 'ok' : 'galat');
  }

  let waktuToast;
  function beri(pesan) {
    const el = $('#toast');
    el.textContent = pesan;
    el.hidden = false;
    clearTimeout(waktuToast);
    waktuToast = setTimeout(() => { el.hidden = true; }, 7000);
  }

  function pasang(j, pertahankan) {
    const lama = semua;
    const kunciPilih = pertahankan && terpilih ? kunciBaris(terpilih) : null;
    const kecLama = pertahankan ? kec : '';
    terpilih = null;

    lapisTitik.clearLayers();
    semua = j.data.map((r, i) => {
      const o = { ...r, id: i, teks: [r.kode, r.desa, r.kec, r.kab].join(' ').toLowerCase() };
      if (r.lat !== null) {
        o.m = L.circleMarker([r.lat, r.lng], { ...gayaDasar(r), bubblingMouseEvents: false });
        o.m.bindTooltip(`${esc(r.desa)} (${esc(r.kode)})`);
        o.m.on('click', () => pilih(o, false));
      }
      return o;
    });
    versi = j.hash;

    const catatan = [];
    if (j.gagal && j.gagal.length) {
      catatan.push(`Halaman ${j.gagal.map(esc).join(', ')} dari API kode pos belum berhasil diambil, jadi datanya mungkin belum lengkap.`);
    }
    if (!j.osm) {
      catatan.push('Data OpenStreetMap belum bisa diambil, jadi titik masih memakai koordinat API yang bisa meleset.');
    }
    $('#catatan').innerHTML = catatan.length
      ? `<p class="peringatan">${catatan.join(' ')} Aplikasi mencoba lagi otomatis.</p>` : '';

    if (!pertahankan) {
      kab = '';
      kec = '';
      $('#kata').value = '';
      $('#prangko').innerHTML = TEKS_KOSONG;
    } else if (kab && !semua.some(r => r.kab === kab)) {
      kab = '';
    }

    buatRekap();
    document.querySelectorAll('#rekap button').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.kab === kab)));
    kec = kecLama;
    terapkan(!pertahankan);

    if (kunciPilih) {
      const r = semua.find(x => kunciBaris(x) === kunciPilih);
      if (r) pilih(r, false); else $('#prangko').innerHTML = TEKS_KOSONG;
    }

    info = { sumber: j.sumber, diperbarui: j.diperbarui, dicek: Math.floor(Date.now() / 1000), huluOk: true };
    tampilkanStatus();
    return pertahankan ? bandingkan(lama, semua) : null;
  }

  async function muat(segarkan = false) {
    const tombol = $('#segarkan');
    tombol.disabled = true;
    denyut('cek');
    $('#status').textContent = 'Mengambil data dan menyelaraskan titik… (pembukaan pertama bisa sampai satu menit)';
    try {
      const j = await ambil(segarkan);
      const selisih = pasang(j, semua.length > 0);
      if (selisih && (selisih.tambah || selisih.hapus || selisih.ubah)) beri(pesanSelisih(selisih));
      mulaiPemeriksaan();
    } catch (err) {
      denyut('galat');
      $('#status').textContent = 'Data belum termuat';
      if (!semua.length) {
        $('#daftar').innerHTML = '';
        $('#hitung').textContent = '';
        $('#legenda').innerHTML = '';
      }
      $('#catatan').innerHTML = `<p class="peringatan">${esc(err.message)} Periksa koneksi keluar server, lalu tekan Perbarui data.</p>`;
    } finally {
      tombol.disabled = false;
    }
  }

  const pesanSelisih = d => {
    const bagian = [];
    if (d.tambah) bagian.push(`${fmt(d.tambah)} ditambah`);
    if (d.hapus) bagian.push(`${fmt(d.hapus)} dihapus`);
    if (d.ubah) bagian.push(`${fmt(d.ubah)} berubah titiknya`);
    return 'Data diperbarui: ' + bagian.join(', ') + '.';
  };

  async function cek() {
    if (sedangCek || document.hidden || versi === null) return;
    sedangCek = true;
    denyut('cek');
    try {
      const res = await fetch('api.php?cek=1', { headers: { Accept: 'application/json' }, cache: 'no-store' });
      const m = await res.json();
      if (!res.ok) throw new Error(m.pesan || 'Pemeriksaan gagal.');

      if (m.hash && m.hash !== versi) {
        const j = await ambil();
        const selisih = pasang(j, true);
        beri(selisih && (selisih.tambah || selisih.hapus || selisih.ubah) ? pesanSelisih(selisih) : 'Data diperbarui.');
      }
      info = { sumber: info.sumber, diperbarui: m.diperbarui, dicek: m.dicek, huluOk: m.hulu_ok !== false };
      tampilkanStatus();
    } catch (err) {
      denyut('galat');
      $('#status').textContent = 'Pemeriksaan pembaruan gagal, mencoba lagi sebentar lagi';
    } finally {
      sedangCek = false;
    }
  }

  function mulaiPemeriksaan() {
    if (pewaktu) return;
    pewaktu = setInterval(cek, INTERVAL_CEK);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) cek(); });
  }

  function buatRekap() {
    const hitung = new Map();
    semua.forEach(r => hitung.set(r.kab, (hitung.get(r.kab) || 0) + 1));
    const urut = [...hitung].sort((a, b) => b[1] - a[1]);
    const maks = urut[0][1];

    const baris = urut.map(([nama, n]) => `
      <button type="button" data-kab="${esc(nama)}" aria-pressed="false">
        <span class="baris"><span>${esc(nama)}</span><span>${fmt(n)}</span></span>
        <span class="bar"><i style="width:${(n / maks * 100).toFixed(1)}%"></i></span>
      </button>`).join('');

    $('#rekap').innerHTML = `<h2>Jumlah kelurahan/desa per wilayah</h2>
      <button type="button" data-kab="" aria-pressed="true"><span class="baris"><span>Semua wilayah</span><span>${fmt(semua.length)}</span></span></button>${baris}`;
  }

  function isiKecamatan(daftar) {
    const hitung = new Map();
    daftar.forEach(r => hitung.set(r.kec, (hitung.get(r.kec) || 0) + 1));
    if (kec && !hitung.has(kec)) kec = '';
    const opsi = [...hitung].sort((a, b) => a[0].localeCompare(b[0], 'id'));
    $('#kec').innerHTML = `<option value="">Semua kecamatan (${fmt(daftar.length)})</option>`
      + opsi.map(([k, n]) => `<option value="${esc(k)}"${k === kec ? ' selected' : ''}>${esc(k)} (${fmt(n)})</option>`).join('');
  }

  function gambarLegenda() {
    const n = { osm: 0, api: 0, kec: 0, tanpa: 0 };
    tampil.forEach(r => { n[r.sumber || 'tanpa']++; });
    const baris = [
      ['osm', 'Titik desa dari OpenStreetMap', n.osm],
      ['api', 'Perkiraan dari API kode pos', n.api],
      ['kec', 'Pusat kecamatan', n.kec]
    ].filter(x => x[2] > 0);

    $('#legenda').innerHTML = baris.map(([k, teks, jml]) =>
      `<li><i class="sw sw-${k}"></i><span>${teks}</span><span>${fmt(jml)}</span></li>`).join('')
      + (n.tanpa ? `<li><i class="sw sw-tanpa"></i><span>Tanpa titik di peta</span><span>${fmt(n.tanpa)}</span></li>` : '');
  }

  function terapkan(sesuaikanPeta) {
    const q = $('#kata').value.trim().toLowerCase();
    const dasar = semua.filter(r => (!kab || r.kab === kab) && (!q || r.teks.includes(q)));
    isiKecamatan(dasar);

    tampil = (kec ? dasar.filter(r => r.kec === kec) : dasar)
      .sort((a, b) => a.desa.localeCompare(b.desa, 'id'));
    batas = UKURAN;

    lapisTitik.clearLayers();
    const koordinat = [];
    tampil.forEach(r => { if (r.m) { lapisTitik.addLayer(r.m); koordinat.push([r.lat, r.lng]); } });
    if (terpilih && terpilih.m && tampil.includes(terpilih)) terpilih.m.bringToFront();

    if (sesuaikanPeta && koordinat.length) peta.fitBounds(L.latLngBounds(koordinat).pad(.1), { maxZoom: 14 });

    const kodeUnik = new Set(tampil.map(r => r.kode)).size;
    if (tampil.length) {
      $('#hitung').textContent = `${fmt(tampil.length)} dari ${fmt(semua.length)} kelurahan/desa, ${fmt(kodeUnik)} kode pos`;
    } else {
      const aktif = [q && `kata "${q}"`, kab].filter(Boolean).join(' di ');
      $('#hitung').innerHTML = `Tidak ada yang cocok${aktif ? ' dengan ' + esc(aktif) : ''}. <button type="button" class="tautan" data-reset>Hapus filter</button>`;
    }
    gambarLegenda();
    gambarDaftar();
  }

  function gambarDaftar() {
    let html = tampil.slice(0, batas).map(r => `
      <li data-id="${r.id}"${terpilih && terpilih.id === r.id ? ' class="aktif"' : ''}>
        <button type="button" data-id="${r.id}">
          <span class="k">${esc(r.kode)}</span>
          <span class="d">${esc(r.desa)}<span class="w">Kec. ${esc(r.kec)}, ${esc(r.kab)}</span></span>
        </button>
      </li>`).join('');
    if (tampil.length > batas) {
      html += `<li class="lagi"><button type="button" data-lagi>Tampilkan ${Math.min(UKURAN, tampil.length - batas)} lagi</button></li>`;
    }
    $('#daftar').innerHTML = html;
  }

  function pilih(r, geser = true) {
    if (terpilih && terpilih.m) pulihkan(terpilih);
    terpilih = r;
    if (r.m) {
      r.m.setStyle(GAYA_PILIH).setRadius(GAYA_PILIH.radius).bringToFront();
      if (geser) peta.flyTo([r.lat, r.lng], Math.max(peta.getZoom(), 14), { duration: .6 });
    }

    const idx = tampil.indexOf(r);
    if (idx >= batas) batas = Math.ceil((idx + 1) / UKURAN) * UKURAN;
    gambarDaftar();
    const aktif = document.querySelector('#daftar li.aktif');
    if (aktif && !geser) aktif.scrollIntoView({ block: 'nearest' });

    const catatan = r.m ? (KETERANGAN[r.sumber] || '') : 'Koordinat lokasi ini belum tersedia.';
    const osm = r.m ? `https://www.openstreetmap.org/?mlat=${r.lat}&mlon=${r.lng}#map=16/${r.lat}/${r.lng}` : '';
    $('#prangko').innerHTML = `
      <div class="prangko"><div class="dalam">
        <div class="kode">${esc(r.kode)}</div>
        <p class="nama">${esc(r.desa)}</p>
        <p class="wilayah">Kec. ${esc(r.kec)}, ${esc(r.kab)}</p>
        <dl>
          <dt>Koordinat</dt><dd>${r.m ? `${r.lat.toFixed(5)}, ${r.lng.toFixed(5)}` : 'tidak tersedia'}</dd>
        </dl>
        ${catatan ? `<p class="catatan">${catatan}</p>` : ''}
        <div class="aksi">
          <button type="button" id="salin">Salin kode pos</button>
          ${osm ? `<a href="${osm}" target="_blank" rel="noopener">Buka di OpenStreetMap</a>` : ''}
        </div>
      </div></div>`;
  }

  let tunda;
  $('#kata').addEventListener('input', () => { clearTimeout(tunda); tunda = setTimeout(() => terapkan(true), 180); });
  $('#kec').addEventListener('change', () => { kec = $('#kec').value; terapkan(true); });

  $('#hitung').addEventListener('click', e => {
    if (!e.target.closest('[data-reset]')) return;
    kab = '';
    kec = '';
    $('#kata').value = '';
    document.querySelectorAll('#rekap button').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.kab === '')));
    terapkan(true);
  });

  $('#rekap').addEventListener('click', e => {
    const tombol = e.target.closest('button[data-kab]');
    if (!tombol) return;
    kab = tombol.dataset.kab;
    document.querySelectorAll('#rekap button').forEach(b => b.setAttribute('aria-pressed', String(b === tombol)));
    kec = '';
    terapkan(true);
  });

  $('#daftar').addEventListener('click', e => {
    if (e.target.closest('[data-lagi]')) { batas += UKURAN; gambarDaftar(); return; }
    const tombol = e.target.closest('button[data-id]');
    if (tombol) pilih(semua[Number(tombol.dataset.id)]);
  });

  $('#prangko').addEventListener('click', async e => {
    if (e.target.id !== 'salin' || !terpilih) return;
    try { await navigator.clipboard.writeText(terpilih.kode); e.target.textContent = 'Tersalin'; }
    catch { e.target.textContent = 'Gagal menyalin'; }
    setTimeout(() => { e.target.textContent = 'Salin kode pos'; }, 1500);
  });

  $('#lokasiku').addEventListener('click', e => {
    const tombol = e.currentTarget;
    if (!navigator.geolocation) { tombol.textContent = 'Peramban tidak mendukung lokasi'; return; }
    tombol.textContent = 'Mencari lokasi…';
    navigator.geolocation.getCurrentPosition(pos => {
      const titik = L.latLng(pos.coords.latitude, pos.coords.longitude);
      const r = terdekat(titik, 50000);
      tombol.textContent = r ? 'Pakai lokasi saya' : 'Di luar Sulawesi Utara';
      if (r) pilih(r);
    }, () => { tombol.textContent = 'Izin lokasi ditolak'; });
  });

  $('#segarkan').addEventListener('click', () => muat(true));

  muat();
})();