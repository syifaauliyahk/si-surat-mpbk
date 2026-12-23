<?php
require __DIR__ . '/includes/auth.php';

// Keluar hanya lewat POST + token CSRF (tombol "Keluar" di sidebar)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_valid()) {
    $_SESSION = [];
    session_regenerate_id(true);
    flash('sukses', 'Anda telah keluar dari sistem.');
}
redirect('login.php');