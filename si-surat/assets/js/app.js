document.addEventListener('DOMContentLoaded', function () {

  // Tampilkan / sembunyikan kata sandi
  document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var input = document.getElementById(btn.getAttribute('data-toggle-password'));
      if (!input) { return; }
      var tampil = input.type === 'password';
      input.type = tampil ? 'text' : 'password';
      btn.classList.toggle('is-on', tampil);
      btn.setAttribute('aria-label', tampil ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
    });
  });

  // Sidebar pada layar kecil
  var sidebar = document.getElementById('sidebar');
  var overlay = document.getElementById('overlay');
  var menuBtn = document.getElementById('menuBtn');

  function tutupSidebar() {
    if (sidebar) { sidebar.classList.remove('open'); }
    if (overlay) { overlay.classList.remove('show'); }
  }
  if (menuBtn && sidebar) {
    menuBtn.addEventListener('click', function () {
      sidebar.classList.toggle('open');
      if (overlay) { overlay.classList.toggle('show'); }
    });
  }
  if (overlay) { overlay.addEventListener('click', tutupSidebar); }
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape') { tutupSidebar(); }
  });
});