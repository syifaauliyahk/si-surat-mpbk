(function () {
  'use strict';
  var dlg = document.getElementById('dlgBatal');
  if (!dlg || typeof dlg.showModal !== 'function') { return; }

  var idEl = dlg.querySelector('input[name="id"]');
  var nomorEl = dlg.querySelector('.dlg-nomor');
  var alasan = dlg.querySelector('textarea[name="alasan"]');

  document.querySelectorAll('[data-batal]').forEach(function (tombol) {
    tombol.addEventListener('click', function () {
      idEl.value = tombol.getAttribute('data-batal');
      nomorEl.textContent = tombol.getAttribute('data-nomor');
      alasan.value = '';
      dlg.showModal();
      alasan.focus();
    });
  });
  dlg.querySelector('[data-tutup]').addEventListener('click', function () { dlg.close(); });
  // Klik di luar kotak dialog = tutup
  dlg.addEventListener('click', function (ev) { if (ev.target === dlg) { dlg.close(); } });
})();