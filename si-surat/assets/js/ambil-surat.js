(function () {
  'use strict';

  var BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli',
               'Agustus', 'September', 'Oktober', 'November', 'Desember'];

  /* ------------------------ Tombol salin hasil ------------------------ */
  var tombolSalin = document.querySelectorAll('[data-salin]');
  tombolSalin.forEach(function (tombol) {
    tombol.addEventListener('click', function () {
      var baris = document.querySelectorAll('#tabelHasil tbody tr');
      var teks = Array.prototype.map.call(baris, function (tr) {
        var nomor = tr.querySelector('.hasil-nomor').textContent.trim();
        var ket = tr.querySelector('.hasil-ket').textContent.trim();
        return tombol.getAttribute('data-salin') === 'nomor' ? nomor : nomor + '\t' + ket;
      }).join('\n');

      var selesai = function () {
        var label = tombol.querySelector('span');
        var lama = label.textContent;
        tombol.classList.add('ok');
        label.textContent = 'Tersalin';
        setTimeout(function () { tombol.classList.remove('ok'); label.textContent = lama; }, 1600);
      };
      var cadangan = function () {
        var ta = document.createElement('textarea');
        ta.value = teks; document.body.appendChild(ta); ta.select();
        try { document.execCommand('copy'); selesai(); } catch (e) { /* abaikan */ }
        document.body.removeChild(ta);
      };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(teks).then(selesai, cadangan);
      } else {
        cadangan();
      }
    });
  });

  /* ------------------------ Formulir ------------------------ */
  var dataEl = document.getElementById('data-ambil');
  var f = document.getElementById('formAmbil');
  if (!dataEl || !f) { return; }
  var D = JSON.parse(dataEl.textContent);

  var elTanggal = f.elements['tanggal'];
  var elBagian = f.elements['bagian'];
  var elInduk = f.elements['induk'];
  var elDaftar = f.elements['daftar'];
  var blokTerkait = document.getElementById('blokTerkait');
  var blokSatu = document.getElementById('blokSatu');
  var blokBanyak = document.getElementById('blokBanyak');
  var elInfo = document.getElementById('infoTanggal');
  var elPratinjau = document.getElementById('pratinjau');
  var elCatatan = document.getElementById('pratinjauCatatan');
  var elHitung = document.getElementById('hitungBaris');
  var radioBaru = f.querySelector('input[name="mode"][value="baru"]');
  var radioTerkait = f.querySelector('input[name="mode"][value="terkait"]');

  function nilai(nama) {
    var r = f.querySelector('input[name="' + nama + '"]:checked');
    return r ? r.value : '';
  }
  function tglIndo(iso) {
    var p = iso.split('-');
    return parseInt(p[2], 10) + ' ' + BULAN[parseInt(p[1], 10) - 1] + ' ' + p[0];
  }
  function hari(iso) {
    var p = iso.split('-');
    return Date.UTC(+p[0], +p[1] - 1, +p[2]) / 86400000;
  }
  function kode() {
    var b = D.bagian[elBagian.value];
    return b ? b.kode : '';
  }
  function susun(urut, sfx, kd) {
    return urut + (sfx ? '.' + sfx : '') + '/TU/MPBK' + (kd ? '/' + kd : '') + '/' + D.tahun;
  }
  function jumlah() {
    if (nilai('jenis') === 'satu') { return 1; }
    return elDaftar.value.split(/\r?\n/).filter(function (b) { return b.trim() !== ''; }).length;
  }
  function suffixBerikut(terpakai, gaya, n) {
    var hasil = [], i;
    terpakai = terpakai.map(String);
    if (gaya === 'angka') {
      for (i = 1; i <= 99 && hasil.length < n; i++) {
        if (terpakai.indexOf(String(i)) === -1) { hasil.push(String(i)); }
      }
    } else {
      'abcdefghijklmnopqrstuvwxyz'.split('').forEach(function (h) {
        if (hasil.length < n && terpakai.indexOf(h) === -1) { hasil.push(h); }
      });
    }
    return hasil;
  }
  function cariInduk(id) {
    return D.induk.filter(function (x) { return String(x.id) === String(id); })[0];
  }

  // Daftar nomor induk: yang tanggalnya paling dekat dengan tanggal surat di atas
  function isiInduk() {
    var pilih = elInduk.value;
    var t = elTanggal.value ? hari(elTanggal.value) : hari(D.hariIni);
    var urut = D.induk.slice().sort(function (a, b) {
      var da = Math.abs(hari(a.tanggal) - t), db = Math.abs(hari(b.tanggal) - t);
      return da !== db ? da - db : b.urut - a.urut;
    }).slice(0, 40);
    if (pilih && !urut.some(function (x) { return String(x.id) === pilih; })) {
      var tambah = cariInduk(pilih);
      if (tambah) { urut.push(tambah); }
    }
    elInduk.innerHTML = '';
    var kosong = document.createElement('option');
    kosong.value = ''; kosong.textContent = 'Pilih nomor induk';
    elInduk.appendChild(kosong);
    urut.forEach(function (x) {
      var op = document.createElement('option');
      op.value = x.id;
      op.textContent = x.nomor + ' · ' + tglIndo(x.tanggal) +
        (x.tanggal === elTanggal.value ? ' (tanggal sama)' : '') +
        (x.ket ? ' · ' + x.ket : '');
      if (String(x.id) === pilih) { op.selected = true; }
      elInduk.appendChild(op);
    });
  }

  function perbarui() {
    var jenis = nilai('jenis');
    blokSatu.hidden = jenis !== 'satu';
    blokBanyak.hidden = jenis !== 'banyak';

    // Nomor baru tidak boleh "mundur" dari tanggal nomor terakhir
    var mundur = !!(D.akhir && elTanggal.value && elTanggal.value < D.akhir.tanggal);
    radioBaru.disabled = mundur;
    if (mundur && radioBaru.checked) { radioTerkait.checked = true; }
    elInfo.hidden = !mundur;
    if (mundur) {
      elInfo.querySelector('span').textContent =
        'Tanggal ' + tglIndo(elTanggal.value) + ' lebih awal dari nomor terakhir (' +
        D.akhir.urut + ', ' + tglIndo(D.akhir.tanggal) + '). Untuk tanggal ini gunakan ' +
        '"Surat terkait": pilih nomor induk lalu suffix huruf atau angka.';
    }

    var mode = nilai('mode');
    blokTerkait.hidden = mode !== 'terkait';

    var n = jumlah();
    elHitung.textContent = n + ' baris = ' + n + ' nomor' +
      (n > D.maks ? ' (melebihi batas ' + D.maks + ')' : '');
    elHitung.className = 'field-hint' + (n > D.maks ? ' warn' : '');

    var teks = '-', cat = '';
    if (n < 1) {
      cat = 'Isi daftar keterangan untuk melihat nomor yang akan terbit.';
    } else if (n > D.maks) {
      cat = 'Maksimal ' + D.maks + ' nomor dalam satu kali pengambilan.';
    } else if (mode === 'baru') {
      var awal = D.noTerakhir + 1;
      var akhir = D.noTerakhir + n;
      teks = n === 1 ? susun(awal, '', kode()) : susun(awal, '', kode()) + '  s.d.  ' + susun(akhir, '', kode());
      cat = n === 1 ? 'Nomor urut berikutnya.' : n + ' nomor berurutan.';
    } else {
      var ind = elInduk.value ? cariInduk(elInduk.value) : null;
      if (!ind) {
        cat = 'Pilih nomor induk terlebih dahulu.';
      } else {
        var sf = suffixBerikut(ind.sfx, nilai('gaya'), n);
        if (sf.length < n) {
          cat = 'Suffix pada nomor induk ini tidak cukup. Pilih gaya lain atau nomor induk lain.';
        } else {
          teks = n === 1 ? susun(ind.urut, sf[0], kode())
                         : susun(ind.urut, sf[0], kode()) + '  s.d.  ' + susun(ind.urut, sf[n - 1], kode());
          cat = n === 1 ? 'Suffix berikutnya yang kosong pada nomor ' + ind.urut + '.'
                        : n + ' nomor berurutan pada nomor induk ' + ind.urut + '.';
        }
      }
    }
    elPratinjau.textContent = teks;
    elCatatan.textContent = cat + ' Nomor final ditetapkan sistem saat disimpan.';
  }

  elTanggal.addEventListener('change', function () { isiInduk(); perbarui(); });
  elBagian.addEventListener('change', perbarui);
  elInduk.addEventListener('change', perbarui);
  elDaftar.addEventListener('input', perbarui);
  f.querySelectorAll('input[type="radio"]').forEach(function (r) { r.addEventListener('change', perbarui); });

  isiInduk();
  perbarui();
})();