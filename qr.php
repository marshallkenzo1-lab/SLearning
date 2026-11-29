<?php
// SLearning - QR undangan kelas, dibuat lokal dari kode kelas yang benar-benar ada.
require_once __DIR__ . '/config/helpers.php';
require_once __DIR__ . '/config/koneksi.php';
require_once __DIR__ . '/config/qr.php';

$kode = strtoupper(trim((string)($_GET['kode'] ?? '')));
if (!preg_match('/^[A-Z0-9-]{1,30}$/', $kode)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Kode undangan tidak valid.');
}

$stmt = mysqli_prepare($koneksi, 'SELECT id FROM kelas WHERE kode_gabung=? LIMIT 1');
mysqli_stmt_bind_param($stmt, 's', $kode);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$kelas = $result ? mysqli_fetch_assoc($result) : null;
mysqli_stmt_close($stmt);

if (!$kelas) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Kelas untuk kode ini tidak ditemukan.');
}

try {
    $svg = sl_qr_svg(sl_qr_matrix(sl_join_url($kode)));
} catch (Throwable $error) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('QR tidak dapat dibuat.');
}

header('Content-Type: image/svg+xml; charset=UTF-8');
header('Cache-Control: public, max-age=3600');
echo $svg;
