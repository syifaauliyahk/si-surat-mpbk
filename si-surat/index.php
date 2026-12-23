<?php
require __DIR__ . '/includes/auth.php';
redirect(user_login() ? 'beranda.php' : 'login.php');