<?php
session_start();
$_SESSION['user_id'] = (int)($_GET['id'] ?? 1);
$_SESSION['jenis'] = 'murid';
$_SESSION['level'] = 'user';
$_SESSION['nama'] = 'Debug';
echo session_id();
