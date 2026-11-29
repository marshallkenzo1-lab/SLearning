<?php
/**
 * SLearning - Dashboard Waka / Superadmin
 * Fitur: Broadcast Pengumuman, Pantau Report, Statistik, Grafik Tugas, Filter Murid, Profil, Notifikasi Report Baru
 * UI: Tema Hijau Sage & Soft Yellow (Konsisten dengan guru.php & murid.php)
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* =========================
   KONEKSI DATABASE
   ========================= */
$kandidatKoneksi = [
    __DIR__ . '/koneksi.php',
    __DIR__ . '/config/koneksi.php',
    __DIR__ . '/config.php',
    __DIR__ . '/includes/koneksi.php',
    __DIR__ . '/db/koneksi.php'
];
foreach ($kandidatKoneksi as $fileKoneksi) {
    if (is_file($fileKoneksi)) {
        require_once $fileKoneksi;
        if (isset($koneksi) && $koneksi instanceof mysqli) {
            break;
        }
    }
}
if (!isset($koneksi) || !($koneksi instanceof mysqli)) {
    http_response_code(500);
    die('Koneksi database tidak ditemukan.');
}
mysqli_set_charset($koneksi, 'utf8mb4');

if (is_file(__DIR__ . '/config/helpers.php')) {
    require_once __DIR__ . '/config/helpers.php';
}

/* =========================
   MEMASTIKAN TABEL PENGUMUMAN ADA (AUTO-CREATE JIKA BELUM ADA)
   ========================= */
mysqli_query($koneksi, "
CREATE TABLE IF NOT EXISTS pengumuman (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    judul VARCHAR(255) NOT NULL,
    isi TEXT NOT NULL,
    target ENUM('semua','guru','murid') DEFAULT 'semua',
    waktu TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");

/* =========================
   FUNGSI HELPER
   ========================= */
if (!function_exists('e')) {
    function e($value): string {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}
function flash_waka(string $pesan, string $tipe = 'success'): void {
    $_SESSION['flash_waka'] = ['pesan' => $pesan, 'tipe' => $tipe];
}
if (!function_exists('tanggal_id')) {
    function tanggal_id($tanggal): string {
        if (!$tanggal) return '-';
        $waktu = strtotime($tanggal);
        $bulan = [1=>'Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
        return date('j', $waktu).' '.$bulan[(int)date('n', $waktu)].' '.date('Y', $waktu);
    }
}
function bulan_singkat($tanggal): string {
    $bulan = [1=>'Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
    return $bulan[(int)date('n', strtotime($tanggal))] ?? '';
}
function tanggal_sekarang(): string {
    $bulan = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    return date('j').' '.$bulan[(int)date('n')].' '.date('Y');
}
if (!function_exists('inisial_nama')) {
    function inisial_nama($nama): string {
        $parts = preg_split('/\s+/', trim((string)$nama));
        $inisial = '';
        foreach ($parts as $p) {
            if ($p !== '') {
                $inisial .= strtoupper($p[0]);
                if (strlen($inisial) >= 2) break;
            }
        }
        return $inisial ?: 'WK';
    }
}

// Helper judul_ui() dipakai untuk kapitalisasi tampilan. Dimuat setelah helper lokal
// agar e() dan tanggal_id() versi waka.php tetap dipakai.
if (is_file(__DIR__ . '/config/helpers.php')) {
    require_once __DIR__ . '/config/helpers.php';
}

/* =========================
   AUTENTIKASI
   ========================= */
if (empty($_SESSION['user_id'])) {
    header('Location: login.php'); exit;
}
if (($_SESSION['jenis'] ?? '') === 'murid') { header('Location: murid.php'); exit; }
if (($_SESSION['jenis'] ?? '') === 'guru') { header('Location: guru.php'); exit; }

$waka_id = (int)$_SESSION['user_id'];
$nama_waka = $_SESSION['nama'] ?? 'Wakasek';

// Ambil Data Profil Waka saat ini
$q_waka = mysqli_query($koneksi, "SELECT id, nama, username, email FROM login WHERE id = $waka_id LIMIT 1");
$data_waka = $q_waka ? mysqli_fetch_assoc($q_waka) : ['nama' => 'Wakasek', 'email' => ''];
if (!empty($data_waka['nama'])) {
    $nama_waka = $data_waka['nama'];
}

/* =========================
   PROSES FORM (POST)
   ========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // 1. BUAT PENGUMUMAN BARU
    if (isset($_POST['buat_pengumuman'])) {
        $judul = trim($_POST['judul'] ?? '');
        $isi = trim($_POST['isi'] ?? '');
        $target = $_POST['target'] ?? 'semua';
        
        if (empty($judul) || empty($isi)) {
            flash_waka('Judul dan isi pengumuman tidak boleh kosong!', 'error');
        } else {
            $stmt = mysqli_prepare($koneksi, "INSERT INTO pengumuman (judul, isi, target) VALUES (?, ?, ?)");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, "sss", $judul, $isi, $target);
                if (mysqli_stmt_execute($stmt)) {
                    flash_waka('Pengumuman resmi berhasil disiarkan ke '.$target.'.', 'success');
                } else {
                    flash_waka('Terjadi kesalahan saat menyimpan pengumuman.', 'error');
                }
                mysqli_stmt_close($stmt);
            } else {
                flash_waka('Gagal menyiapkan query database.', 'error');
            }
        }
        header("Location: waka.php?page=pengumuman"); exit;
    }
    
    // 2. HAPUS PENGUMUMAN
    if (isset($_POST['hapus_pengumuman'])) {
        $id_pengumuman = (int)$_POST['id_pengumuman'];
        mysqli_query($koneksi, "DELETE FROM pengumuman WHERE id = $id_pengumuman");
        flash_waka('Pengumuman berhasil ditarik/dihapus.', 'success');
        header("Location: waka.php?page=pengumuman"); exit;
    }
    
    // 3. TANDAI REPORT SELESAI
    if (isset($_POST['selesaikan_report'])) {
        $id_report = (int)$_POST['id_report'];
        $sumber_laporan = ($_POST['sumber_laporan'] ?? '') === 'laporan' ? 'laporan' : 'guru';
        if ($sumber_laporan === 'laporan') {
            mysqli_query($koneksi, "UPDATE laporan_pengguna SET status = 'selesai' WHERE id = $id_report");
        } else {
            mysqli_query($koneksi, "DELETE FROM report_murid WHERE id = $id_report");
        }
        flash_waka('Laporan masalah telah diselesaikan dan dihapus dari daftar.', 'success');
        header("Location: waka.php?page=report"); exit;
    }

    // 4. UPDATE PROFIL WAKA
    if (isset($_POST['update_profil'])) {
        $nama_baru = trim($_POST['nama'] ?? '');
        $email_baru = trim($_POST['email'] ?? '');
        $pass_lama = $_POST['password_lama'] ?? '';
        $pass_baru = $_POST['password_baru'] ?? '';

        if ($nama_baru !== '') {
            $q_cek = mysqli_query($koneksi, "SELECT password FROM login WHERE id = $waka_id LIMIT 1");
            $res_cek = $q_cek ? mysqli_fetch_assoc($q_cek) : null;
            $update_pass_sql = "";
            $params = [$nama_baru, $email_baru];
            $types = "ss";

            if (!empty($pass_baru)) {
                if ($res_cek && password_verify($pass_lama, $res_cek['password'])) {
                    $hashed_pass = password_hash($pass_baru, PASSWORD_DEFAULT);
                    $update_pass_sql = ", password = ?";
                    $params[] = $hashed_pass;
                    $types .= "s";
                } else {
                    flash_waka('Password lama salah! Gagal memperbarui sandi.', 'error');
                    header("Location: waka.php?page=profil"); exit;
                }
            }
            $params[] = $waka_id;
            $types .= "i";

            $upd = mysqli_prepare($koneksi, "UPDATE login SET nama = ?, email = ? ".$update_pass_sql." WHERE id = ?");
            mysqli_stmt_bind_param($upd, $types, ...$params);
            if (mysqli_stmt_execute($upd)) {
                $_SESSION['nama'] = $nama_baru;
                flash_waka('Profil berhasil diperbarui.', 'success');
            } else {
                flash_waka('Gagal memperbarui profil.', 'error');
            }
            mysqli_stmt_close($upd);
        } else {
            flash_waka('Nama tidak boleh kosong.', 'error');
        }
        header("Location: waka.php?page=profil"); exit;
    }
}

/* =========================
   PENGAMBILAN DATA (GET)
   ========================= */
$page = $_GET['page'] ?? 'beranda';
$flash = $_SESSION['flash_waka'] ?? null;
unset($_SESSION['flash_waka']);

// Hitung Laporan Baru (report_murid + laporan_pengguna yang belum selesai)
$q_cek_report = mysqli_query($koneksi, "SHOW TABLES LIKE 'report_murid'");
$total_laporan_baru = 0;
if ($q_cek_report && mysqli_num_rows($q_cek_report) > 0) {
    $res_report = mysqli_query($koneksi, "SELECT COUNT(*) c FROM report_murid");
    if ($res_report) {
        $total_laporan_baru = (int)(mysqli_fetch_assoc($res_report)['c'] ?? 0);
    }
}
if (@mysqli_query($koneksi, "SELECT 1 FROM laporan_pengguna LIMIT 1")) {
    $res_laporan = mysqli_query($koneksi, "SELECT COUNT(*) c FROM laporan_pengguna WHERE status <> 'selesai'");
    if ($res_laporan) {
        $total_laporan_baru += (int)(mysqli_fetch_assoc($res_laporan)['c'] ?? 0);
    }
}

// Statistik Singkat
$stat = [
    'guru' => @mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) c FROM login WHERE jenis='guru'"))['c'] ?? 0,
    'murid' => @mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) c FROM login WHERE jenis='murid'"))['c'] ?? 0,
    'kelas' => @mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) c FROM kelas"))['c'] ?? 0,
    'report' => $total_laporan_baru
];

// Data Grafik Pengerjaan Tugas
$stats_tugas = [
    'minggu' => ['tepat' => 0, 'telat' => 0, 'dinilai' => 0],
    'bulan'  => ['tepat' => 0, 'telat' => 0, 'dinilai' => 0],
    'semester' => ['tepat' => 0, 'telat' => 0, 'dinilai' => 0]
];

if ($page === 'pengguna') {
    function getTaskStats($koneksi, $interval) {
        $q_cek = mysqli_query($koneksi, "SHOW TABLES LIKE 'pengumpulan_tugas'");
        if ($q_cek && mysqli_num_rows($q_cek) > 0) {
            $q = "SELECT 
                    SUM(CASE WHEN t.deadline IS NULL OR pt.dikumpulkan_at <= t.deadline THEN 1 ELSE 0 END) as tepat,
                    SUM(CASE WHEN t.deadline IS NOT NULL AND pt.dikumpulkan_at > t.deadline THEN 1 ELSE 0 END) as telat,
                    SUM(CASE WHEN pt.nilai IS NOT NULL AND pt.nilai != '' AND pt.nilai > 0 THEN 1 ELSE 0 END) as dinilai
                  FROM pengumpulan_tugas pt
                  JOIN tugas t ON pt.tugas_id = t.id
                  WHERE pt.dikumpulkan_at >= DATE_SUB(CURDATE(), INTERVAL $interval)";
            $res = @mysqli_query($koneksi, $q);
            if ($res) {
                $row = mysqli_fetch_assoc($res);
                return ['tepat' => (int)$row['tepat'], 'telat' => (int)$row['telat'], 'dinilai' => (int)$row['dinilai']];
            }
        }
        return ['tepat' => 0, 'telat' => 0, 'dinilai' => 0];
    }
    
    $stats_tugas['minggu'] = getTaskStats($koneksi, '1 WEEK');
    $stats_tugas['bulan'] = getTaskStats($koneksi, '1 MONTH');
    $stats_tugas['semester'] = getTaskStats($koneksi, '6 MONTH');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dashboard Waka — Slearning</title>
<link rel="icon" type="image/png" href="assets/img/logo-slearning.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<style>
:root {
    --nav-yellow: #FFF8D6; --nav-yellow-dark: #F2E7B5;
    --sage-body: #F4F7F5; --sage-50: #E8F0E8; --sage-100: #D1E0D1;
    --sage-300: #9FBA9F; --sage-500: #6D8C6D; --sage-600: #577357;
    --sage-800: #2F402F; --sage-900: #1D261D; --bg-card: #FFFFFF;
    --amber: #F2E7B5; --amber-dark: #577357;
    --red-bg: #fff0f0; --red-tx: #b42318; --red-bd: #f5c2c0;
    --green-bg: #E8F0E8; --green-tx: #2F402F; --green-bd: #D1E0D1;
    --blue-bg: #FFF8D6; --blue-tx: #2F402F; --blue-bd: #F2E7B5;
    --shadow-sm: 0 4px 12px rgba(109, 140, 109, 0.05);
    --shadow-md: 0 8px 24px rgba(109, 140, 109, 0.08);
    --shadow-lg: 0 16px 40px rgba(109, 140, 109, 0.12);
    --radius-sm: 12px; --radius-md: 16px; --radius-lg: 24px;
    --space-1: 8px; --space-2: 12px; --space-3: 16px; --space-4: 24px; --space-5: 32px;
}
* { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Plus Jakarta Sans', 'Segoe UI', system-ui, Arial, sans-serif; }
body { background-color: var(--sage-body); color: var(--sage-900); min-height: 100vh; padding-bottom: 60px; position: relative; overflow-x: hidden; -webkit-font-smoothing: antialiased; }
body::before { content: ''; position: fixed; top: -10%; left: -5%; width: 50vw; height: 50vw; background: radial-gradient(circle, rgba(255, 248, 214, 0.8) 0%, rgba(255, 248, 214, 0) 70%); border-radius: 50%; pointer-events: none; z-index: -1; }
body::after { content: ''; position: fixed; bottom: -10%; right: -5%; width: 60vw; height: 60vw; background: radial-gradient(circle, rgba(109, 140, 109, 0.15) 0%, rgba(109, 140, 109, 0) 70%); border-radius: 50%; pointer-events: none; z-index: -1; }
a { color: inherit; text-decoration: none; }
:focus-visible { outline: 3px solid var(--sage-500); outline-offset: 2px; }

/* ================= HEADER (Identik dengan guru.php & murid.php) ================= */
.header { background: linear-gradient(180deg, var(--nav-yellow) 0%, #FFF8D6 100%); position: relative; z-index: 10; padding-top: 16px; border-bottom: 1px solid var(--nav-yellow-dark); box-shadow: var(--shadow-sm); }
.header-top { display: flex; justify-content: space-between; align-items: center; max-width: 1200px; margin: 0 auto; padding: 0 32px 16px; }
.logo-container { display: flex; align-items: center; gap: 16px; }

.waka-avatar-link { display: flex; align-items: center; justify-content: center; text-decoration: none; transition: transform 0.2s ease; }
.waka-avatar-link:hover { transform: scale(1.05); }
.waka-avatar-placeholder { width: 42px; height: 42px; border-radius: 12px; background-color: var(--sage-100); color: var(--sage-800); display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 16px; border: 2px solid var(--sage-300); }

.logo { display: flex; align-items: center; gap: 10px; text-decoration: none; font-size: 22px; font-weight: 800; color: var(--sage-800); letter-spacing: -0.5px; }
.logo .logo-mark { display: flex; align-items: center; flex-shrink: 0; }
.logo .logo-mark img { width: 34px; height: 34px; object-fit: contain; }
.role-chip { font-size: 12px; background: var(--sage-100); padding: 4px 10px; border-radius: 20px; color: var(--sage-800); font-weight: 700; margin-left: 2px; }

.header-icons { display: flex; align-items: center; gap: 20px; }
.header-icons > a, .dropdown > a { color: var(--sage-600); transition: all 0.3s ease; position: relative; display: flex; align-items: center; text-decoration: none; background: #FFFFFF; padding: 10px; border-radius: 50%; border: 1px solid var(--sage-50); box-shadow: var(--shadow-sm); }
.header-icons > a:hover, .dropdown > a:hover { color: var(--sage-900); background: var(--sage-50); transform: translateY(-2px); border-color: var(--sage-100); }
.header-icons svg { width: 20px; height: 20px; }
.notif-dot { position: absolute; top: -2px; right: -2px; width: 10px; height: 10px; background: var(--red-tx); border-radius: 50%; border: 2px solid #FFFFFF; }

.dropdown { position: relative; }
.dropdown-content { display: none; position: absolute; right: 0; top: 55px; background-color: #FFFFFF; min-width: 200px; box-shadow: var(--shadow-md); border-radius: var(--radius-sm); border: 1px solid var(--sage-100); z-index: 100; overflow: hidden; }
.dropdown-content a { color: var(--sage-800); padding: 14px 18px; text-decoration: none; display: flex; align-items: center; justify-content: space-between; font-size: 13px; font-weight: 700; border-bottom: 1px solid var(--sage-50); background: transparent; border-radius: 0; box-shadow: none; }
.dropdown-content a:last-child { border-bottom: none; }
.dropdown-content a:hover { background-color: var(--sage-50); transform: none; }
.dropdown-content .badge-notif { background: var(--red-tx); color: white; padding: 2px 7px; border-radius: 20px; font-size: 10.5px; font-weight: 800; }
.show-dropdown { display: block; }

.nav-tabs { display: flex; justify-content: flex-start; gap: 8px; max-width: 1200px; margin: 0 auto; padding: 0 32px; overflow-x: auto; white-space: nowrap; -webkit-overflow-scrolling: touch; }
.nav-tabs::-webkit-scrollbar { display: none; }
.nav-tab { display: inline-flex; align-items: center; gap: 8px; padding: 14px 20px; text-decoration: none; color: var(--sage-600); font-size: 14px; font-weight: 700; transition: all 0.3s ease; position: relative; border-radius: var(--radius-sm) var(--radius-sm) 0 0; }
.nav-tab:hover { color: var(--sage-800); background: rgba(255, 255, 255, 0.6); }
.nav-tab.active { color: var(--sage-900); background: #FFFFFF; }
.nav-tab.active::after { content: ''; position: absolute; bottom: 0; left: 15%; width: 70%; height: 3px; background: var(--sage-500); border-radius: 4px 4px 0 0; }
.nav-tab.tab-warning { color: var(--red-tx); }
.nav-tab.tab-warning.active { color: var(--red-tx); }
.nav-tab.tab-warning.active::after { background: var(--red-tx); }
.tab-count { background: var(--red-tx); color: #fff; border-radius: 20px; padding: 2px 8px; font-size: 10.5px; font-weight: 800; }

/* ================= MODAL BUKU PANDUAN ================= */
.modal-overlay { display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(29, 38, 29, 0.6); align-items: center; justify-content: center; backdrop-filter: blur(4px); }
.modal-content { background-color: #fff; padding: 30px; border-radius: var(--radius-md); max-width: 500px; width: 90%; box-shadow: var(--shadow-lg); animation: modalFadeIn 0.3s ease-out; }
@keyframes modalFadeIn { from { transform: translateY(-20px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
.modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; border-bottom: 2px dashed var(--sage-100); padding-bottom: 16px; }
.modal-header h3 { color: var(--sage-900); font-size: 18px; font-weight: 800; display: flex; align-items: center; gap: 8px; margin: 0; }
.close-btn { background: var(--sage-50); border: none; width: 32px; height: 32px; border-radius: 50%; font-size: 20px; cursor: pointer; color: var(--sage-800); display: flex; align-items: center; justify-content: center; transition: 0.2s; }
.close-btn:hover { background: var(--red-tx); color: #fff; }
.modal-body ul { list-style: none; padding-left: 0; margin: 0; }
.modal-body li { margin-bottom: 14px; font-size: 13.5px; color: var(--sage-600); line-height: 1.6; padding-left: 28px; position: relative; }
.modal-body li::before { content: ''; position: absolute; left: 0; top: 2px; width: 16px; height: 16px; background: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23577357' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Ccircle cx='12' cy='12' r='9'/%3E%3Cpath d='m8.5 12.5 2.5 2.5 5-5.5'/%3E%3C/svg%3E") center / contain no-repeat; }
.modal-body li strong { color: var(--sage-900); font-weight: 800; }

/* ================= LAYOUT & KARTU ================= */
.container { max-width: 1100px; margin: 0 auto; padding: 36px 28px 20px; position: relative; z-index: 1; }
.alert { display: flex; align-items: center; gap: 12px; padding: 16px 24px; border-radius: var(--radius-sm); margin-bottom: 24px; font-weight: 600; font-size: 14px; animation: slideIn .35s ease; }
@keyframes slideIn { from { opacity: 0; transform: translateY(-8px); } to { opacity: 1; transform: translateY(0); } }
.alert svg { flex-shrink: 0; }
.alert.success { background: var(--sage-50); color: var(--sage-800); border-left: 4px solid var(--sage-500); }
.alert.error { background: var(--red-bg); color: var(--red-tx); border-left: 4px solid var(--red-tx); }

.card { background: var(--bg-card); border: 1px solid var(--sage-50); border-radius: var(--radius-lg); padding: 32px; margin-bottom: 26px; box-shadow: var(--shadow-md); }
.page-head { margin-bottom: 24px; }
.page-head h2 { font-size: 24px; font-weight: 800; color: var(--sage-900); letter-spacing: -0.3px; margin-bottom: 6px; }
.page-head p { color: var(--sage-600); font-size: 14px; font-weight: 500; margin: 0; }

.section-title { font-size: 18px; font-weight: 800; color: var(--sage-800); margin-bottom: 20px; display: flex; align-items: center; gap: 10px; }
.section-title::before { content: ''; display: block; width: 8px; height: 24px; background: var(--sage-500); border-radius: 4px; }

/* ================= FORM ================= */
label { display: block; font-size: 13px; font-weight: 700; margin-bottom: 8px; color: var(--sage-800); }
input, select, textarea { width: 100%; padding: 14px 18px; border: 1px solid var(--sage-100); border-radius: var(--radius-sm); background: var(--sage-body); font-family: inherit; font-size: 14px; font-weight: 500; margin-bottom: 18px; transition: .25s; color: var(--sage-900); outline: none; }
input:focus, textarea:focus, select:focus { border-color: var(--sage-500); background: #fff; box-shadow: 0 0 0 4px rgba(109, 140, 109, 0.1); }
input::placeholder, textarea::placeholder { color: var(--sage-300); }
textarea { resize: vertical; }
select { cursor: pointer; }
.form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }

.btn { background: var(--sage-500); color: #fff; border: none; padding: 12px 26px; border-radius: 50px; font-size: 14px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 9px; transition: .25s; box-shadow: 0 4px 12px rgba(109, 140, 109, 0.3); }
.btn:hover { background: var(--sage-600); transform: translateY(-2px); box-shadow: 0 6px 16px rgba(109, 140, 109, 0.4); }
.btn:active { transform: scale(.98); }
.btn-ghost { background: #fff; color: var(--sage-800); border: 1px solid var(--sage-100); box-shadow: none; }
.btn-ghost:hover { background: var(--sage-50); border-color: var(--sage-300); transform: none; }
.btn-danger { background: #fff; color: var(--red-tx); border: 1px solid var(--red-bd); padding: 10px 18px; border-radius: 50px; font-size: 13px; font-weight: 700; box-shadow: none; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 6px; transition: .2s; }
.btn-danger:hover { background: var(--red-bg); transform: none; }
.btn-approve { background: #fff; color: var(--green-tx); border: 1px solid var(--green-bd); padding: 10px 18px; border-radius: 50px; font-size: 13px; font-weight: 700; box-shadow: none; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 6px; transition: .2s; }
.btn-approve:hover { background: var(--green-bg); transform: none; }

/* ================= HERO WAKA ================= */
.waka-hero { background: var(--sage-900); border-radius: var(--radius-lg); padding: 46px 44px; color: #fff; display: flex; justify-content: space-between; align-items: center; margin-bottom: 32px; position: relative; overflow: hidden; box-shadow: var(--shadow-lg); }
.waka-hero::before { content: ''; position: absolute; right: -5%; top: -50%; width: 400px; height: 400px; background: radial-gradient(circle, rgba(109, 140, 109, 0.35) 0%, transparent 70%); border-radius: 50%; }
.waka-hero::after { content: ''; position: absolute; left: -10%; bottom: -50%; width: 300px; height: 300px; background: radial-gradient(circle, rgba(255, 248, 214, 0.12) 0%, transparent 70%); border-radius: 50%; }
.waka-hero-content { position: relative; z-index: 2; max-width: 650px; }
.waka-hero h1 { color: #fff; font-size: 32px; margin: 0 0 14px; font-weight: 800; letter-spacing: -0.5px; }
.waka-hero h1 span { color: var(--nav-yellow); }
.waka-hero p { font-size: 15px; color: #D1E0D1; margin: 0 0 24px; line-height: 1.7; font-weight: 500; }
.waka-hero-btn { background: #fff; color: var(--sage-900); padding: 13px 24px; border-radius: 50px; font-weight: 700; font-size: 13.5px; display: inline-flex; align-items: center; gap: 9px; transition: .25s; }
.waka-hero-btn:hover { transform: translateY(-3px); box-shadow: var(--shadow-lg); background: var(--nav-yellow); }
.waka-hero-btn svg { color: var(--sage-600); }
.waka-hero-date { position: absolute; top: 30px; right: 38px; background: rgba(255, 255, 255, 0.1); backdrop-filter: blur(10px); padding: 8px 16px; border-radius: 50px; font-size: 12px; font-weight: 600; border: 1px solid rgba(255, 255, 255, 0.12); display: flex; align-items: center; gap: 7px; color: #fff; z-index: 2; }
.waka-hero-date svg { color: var(--nav-yellow); }

/* ================= STATISTIK ================= */
.grid-stat { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px; margin-bottom: 32px; }
.stat-box { background: #fff; border: 1px solid var(--sage-50); border-radius: var(--radius-lg); padding: 26px 24px; display: flex; flex-direction: column; transition: .25s; box-shadow: var(--shadow-sm); position: relative; overflow: hidden; }
.stat-box:hover { transform: translateY(-4px); box-shadow: var(--shadow-md); }
.stat-icon { width: 48px; height: 48px; background: var(--sage-50); color: var(--sage-600); border-radius: 14px; display: flex; align-items: center; justify-content: center; margin-bottom: 18px; }
.stat-box.danger .stat-icon { background: var(--red-bg); color: var(--red-tx); }
.stat-box h3 { margin: 0 0 4px; font-size: 34px; color: var(--sage-900); font-weight: 800; line-height: 1; }
.stat-box p { margin: 0; font-size: 13px; color: var(--sage-600); font-weight: 600; }

/* ================= BERANDA GRID ================= */
.beranda-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-bottom: 32px; }
.panel-section { background: #fff; border-radius: var(--radius-lg); border: 1px solid var(--sage-50); padding: 30px; box-shadow: var(--shadow-sm); }
.panel-title { font-size: 17px; font-weight: 800; color: var(--sage-900); margin-bottom: 22px; display: flex; align-items: center; justify-content: space-between; letter-spacing: -0.2px; }
.panel-title a { font-size: 12.5px; color: var(--sage-600); font-weight: 700; padding: 6px 12px; background: var(--sage-50); border-radius: 50px; transition: .2s; }
.panel-title a:hover { background: var(--sage-100); color: var(--sage-800); }

.quick-action-list { display: flex; flex-direction: column; gap: 14px; }
.quick-action-item { display: flex; align-items: center; gap: 16px; padding: 18px 20px; border-radius: var(--radius-md); border: 1px solid var(--sage-50); background: var(--sage-body); transition: .25s; }
.quick-action-item:hover { background: #fff; border-color: var(--sage-300); transform: translateX(6px); box-shadow: var(--shadow-sm); }
.quick-action-item .qa-icon { width: 48px; height: 48px; min-width: 48px; border-radius: 14px; background: #fff; color: var(--sage-600); display: flex; align-items: center; justify-content: center; box-shadow: var(--shadow-sm); }
.quick-action-item .qa-text h4 { margin: 0 0 5px; font-size: 14.5px; color: var(--sage-900); font-weight: 700; }
.quick-action-item .qa-text p { margin: 0; font-size: 12.5px; color: var(--sage-600); font-weight: 500; line-height: 1.45; }

.mini-feed-item { padding: 15px 0; border-bottom: 1px solid var(--sage-50); display: flex; gap: 14px; align-items: flex-start; }
.mini-feed-item:last-child { border-bottom: none; padding-bottom: 0; }
.mini-feed-icon { width: 40px; height: 40px; min-width: 40px; border-radius: 12px; background: var(--sage-50); color: var(--sage-600); display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
.mini-feed-icon.report { background: var(--red-bg); color: var(--red-tx); }
.mini-feed-content { flex: 1; }
.mini-feed-content h5 { margin: 0 0 5px; font-size: 14px; color: var(--sage-900); font-weight: 700; line-height: 1.4; }
.mini-feed-content p { margin: 0; font-size: 12px; color: var(--sage-600); font-weight: 500; }
.mini-feed-content p strong { color: var(--sage-800); font-weight: 700; }
.feed-label { font-size: 11px; color: var(--sage-300); font-weight: 800; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 12px; }
.feed-empty { padding: 14px; background: var(--sage-body); border-radius: var(--radius-sm); text-align: center; font-size: 13px; color: var(--sage-300); font-weight: 600; }

<<<<<<< HEAD
/* ================= PENGUMUMAN ================= */
/* 24px rhythm keeps the form, summary, and history as three separate reading steps. */
.announce-summary { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:var(--space-3); margin-bottom:var(--space-4); }
.announce-summary-item { display:flex; flex-direction:column; justify-content:center; min-width:0; background:#fff; border:1px solid var(--sage-50); border-radius:var(--radius-md); padding:18px 20px; box-shadow:var(--shadow-sm); }
.announce-summary-item span { display:block; font-size:12px; font-weight:700; color:var(--sage-600); margin-bottom:6px; overflow-wrap:anywhere; }
.announce-summary-item strong { display:block; font-size:20px; font-weight:800; color:var(--sage-900); line-height:1.2; overflow-wrap:anywhere; }
=======
/* ================= PENGUMUMAN (Disamakan dengan desain Beranda) ================= */
.announce-grid { display: grid; grid-template-columns: 1fr 1.15fr; gap: 24px; align-items: start; margin-bottom: 32px; }
.announce-form-panel { position: sticky; top: 24px; }
.field-foot { display: flex; justify-content: space-between; gap: 8px; margin: -10px 0 16px; font-size: 12px; color: var(--sage-600); font-weight: 600; }
.announce-form-actions { border-top: 1px solid var(--sage-50); padding-top: 16px; display: flex; justify-content: flex-end; }
.announce-form-actions .btn { width: 100%; min-height: 46px; }
>>>>>>> 685473ce73750e8cbfcbbec5be4e82d819682c21

.announce-toolbar { display: grid; grid-template-columns: 1.5fr 1fr 1fr; gap: 10px; margin-bottom: 18px; padding: 14px; background: var(--sage-body); border: 1px solid var(--sage-50); border-radius: var(--radius-md); }
.announce-toolbar input, .announce-toolbar select { margin-bottom: 0; padding: 11px 14px; font-size: 13px; background: #fff; }
.announce-toolbar .search-field { min-width: 0; margin-bottom: 0; }
.announce-toolbar .search-field input { padding-left: 38px; }
.announce-toolbar .search-field svg { left: 13px; width: 15px; height: 15px; }

.announce-list { display: flex; flex-direction: column; gap: 14px; }
.announcement-card { background: var(--sage-body); border: 1px solid var(--sage-50); border-radius: var(--radius-md); padding: 18px 20px; display: flex; gap: 16px; transition: .25s; }
.announcement-card[hidden] { display: none; }
.announcement-card:hover { background: #fff; border-color: var(--sage-300); box-shadow: var(--shadow-sm); transform: translateY(-2px); }

.announcement-date { width: 56px; min-width: 56px; height: 56px; background: #fff; border: 1px solid var(--sage-100); border-radius: 14px; display: flex; flex-direction: column; align-items: center; justify-content: center; box-shadow: var(--shadow-sm); }
.announcement-date strong { font-size: 19px; line-height: 1; font-weight: 800; color: var(--sage-800); }
.announcement-date span { margin-top: 3px; font-size: 10.5px; font-weight: 700; color: var(--sage-600); text-transform: uppercase; }

.announcement-main { flex: 1; min-width: 0; }
.announcement-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; margin-bottom: 10px; }
.announcement-title { font-size: 16px; font-weight: 800; color: var(--sage-900); margin: 0 0 6px; line-height: 1.35; overflow-wrap: anywhere; }
.announcement-meta { font-size: 12px; color: var(--sage-600); font-weight: 600; display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.announce-date-inline { display: inline-flex; align-items: center; gap: 5px; }
.badge-target { display: inline-flex; align-items: center; padding: 4px 10px; border-radius: 50px; font-size: 11px; font-weight: 700; }
.bg-semua { background: var(--sage-100); color: var(--sage-800); }
.bg-guru { background: var(--nav-yellow); color: var(--amber-dark); border: 1px solid var(--nav-yellow-dark); }
.bg-murid { background: #fff; color: var(--sage-800); border: 1px solid var(--sage-100); }

.announcement-body { font-size: 13.5px; color: var(--sage-800); line-height: 1.65; background: #fff; padding: 14px 16px; border-radius: var(--radius-sm); border: 1px solid var(--sage-50); font-weight: 500; overflow-wrap: anywhere; }
.announce-empty { text-align: center; padding: 42px 20px; background: var(--sage-body); border: 1px dashed var(--sage-100); border-radius: var(--radius-md); }
.announce-empty[hidden] { display: none; }
.announce-empty svg { color: var(--sage-300); margin-bottom: 12px; }
.announce-empty p { color: var(--sage-600); font-weight: 600; font-size: 13.5px; margin: 0 0 14px; }

/* ================= TABEL ================= */
.table-container { overflow-x: auto; border-radius: var(--radius-md); border: 1px solid var(--sage-50); }
.table-wrap-pad { padding: 22px 28px; background: #fff; border-bottom: 1px solid var(--sage-50); }
.table-title { margin: 0; font-size: 17px; color: var(--sage-900); font-weight: 800; display: flex; align-items: center; gap: 10px; letter-spacing: -0.2px; }
table { width: 100%; border-collapse: collapse; text-align: left; font-size: 14px; background: #fff; }
th { padding: 15px 24px; background: var(--sage-body); color: var(--sage-600); font-weight: 700; font-size: 12px; text-transform: uppercase; letter-spacing: 0.6px; border-bottom: 1px solid var(--sage-50); white-space: nowrap; }
td { padding: 15px 24px; color: var(--sage-900); border-bottom: 1px solid #F4F7F5; vertical-align: middle; font-weight: 500; }
tr:last-child td { border-bottom: none; }
tr:hover td { background: #F4F7F5; }
.cell-muted { color: var(--sage-600); font-weight: 600; }
.mono { font-family: ui-monospace, Consolas, monospace; font-size: 13.5px; }
.role-tag { font-size: 10px; padding: 3px 8px; background: var(--sage-50); color: var(--sage-600); border-radius: 6px; font-weight: 800; letter-spacing: 0.5px; }
.role-tag.red { background: var(--red-bg); color: var(--red-tx); }
.jurusan-chip { font-size: 11px; padding: 5px 12px; background: var(--nav-yellow); color: var(--amber-dark); border: 1px solid var(--nav-yellow-dark); border-radius: 20px; font-weight: 700; display: inline-block; }
.empty-cell { padding: 52px 20px !important; text-align: center; }
.empty-cell svg { color: var(--sage-100); margin-bottom: 12px; }
.empty-cell p { color: var(--sage-600); font-weight: 600; font-size: 15px; margin: 0; }

/* ================= PENCARIAN ================= */
.search-bar-wrapper { display: flex; gap: 14px; margin-top: 16px; flex-wrap: wrap; }
.search-field { flex: 1; min-width: 250px; position: relative; margin-bottom: 0; }
.search-field svg { position: absolute; left: 15px; top: 50%; transform: translateY(-50%); color: var(--sage-300); pointer-events: none; }
.search-field input { width: 100%; padding-left: 44px; margin-bottom: 0; }
.search-select { width: 300px; margin-bottom: 0; cursor: pointer; }
.section-sub { font-size: 13px; color: var(--sage-600); font-weight: 500; margin: 0; }
.card-title { margin: 0 0 4px; color: var(--sage-900); font-weight: 800; font-size: 17px; letter-spacing: -0.2px; display: flex; align-items: center; gap: 10px; }
.card-title svg { color: var(--sage-600); }

@media (prefers-reduced-motion: reduce) { .announcement-card, .btn { transition: none !important; transform: none !important; animation: none !important; } }

@media (max-width: 900px) {
    .announce-grid { grid-template-columns: 1fr; }
    .announce-form-panel { position: static; }
}

@media (max-width: 768px) {
    .header-top { flex-wrap: wrap; gap: 14px; padding: 0 20px 14px; }
    .nav-tabs { padding: 0 16px; }
    .container { padding: 26px 16px; }
    .waka-hero { padding: 32px 26px; flex-direction: column; align-items: flex-start; }
    .waka-hero-date { position: relative; top: 0; right: 0; display: inline-flex; margin-bottom: 18px; }
    .waka-hero-content { margin: 0 auto; }
    .form-grid { grid-template-columns: 1fr; }
    .beranda-grid { grid-template-columns: 1fr; }
    .search-select { width: 100%; }
    .announce-toolbar { grid-template-columns: 1fr; }
    .announcement-card { flex-direction: column; gap: 12px; padding: 16px; }
    .announcement-date { width: auto; height: auto; flex-direction: row; gap: 6px; padding: 6px 12px; align-self: flex-start; }
    .announcement-date strong { font-size: 15px; }
    .announcement-date span { margin-top: 0; }
    .announcement-header { flex-direction: column; gap: 10px; }
    .announcement-header form, .announcement-header .btn-danger { width: 100%; }
    .card { padding: 22px; }
}
</style>
</head>
<body>

<header class="header">
  <div class="header-top">
    <div class="logo-container">
      <a href="waka.php?page=profil" class="waka-avatar-link" title="Pengaturan Profil">
        <div class="waka-avatar-placeholder"><?= e(inisial_nama($nama_waka)) ?></div>
      </a>
      <a href="waka.php?page=beranda" class="logo">
        <span class="logo-mark">
          <img src="assets/img/logo-slearning.png" alt="Logo SLearning" width="34" height="34">
        </span>
        Slearning <span class="role-chip">Waka</span>
      </a>
    </div>

    <div class="header-icons">
      <!-- Ikon Buku Panduan -->
      <a href="#" onclick="bukaPanduan(event)" title="Buku Panduan Penggunaan">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
      </a>

      <!-- Menu Titik Tiga -->
      <div class="dropdown">
        <a href="#" onclick="toggleDropdown(event)" title="Menu Lanjutan">
          <?php if ($total_laporan_baru > 0): ?><div class="notif-dot"></div><?php endif; ?>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="1.5"/><circle cx="12" cy="5" r="1.5"/><circle cx="12" cy="19" r="1.5"/></svg>
        </a>

        <div id="menuLanjutan" class="dropdown-content">
          <a href="waka.php?page=report">
            Laporan Masalah
            <?php if ($total_laporan_baru > 0): ?><span class="badge-notif"><?= $total_laporan_baru ?></span><?php endif; ?>
          </a>
          <a href="waka.php?page=profil">Pengaturan Profil</a>
          <a href="logout.php" onclick="return confirm('Apakah Anda yakin ingin keluar dari Slearning?')" style="color: var(--red-tx);">Keluar Akun</a>
        </div>
      </div>
    </div>
  </div>

  <nav class="nav-tabs">
    <a href="waka.php?page=beranda" class="nav-tab <?= $page==='beranda'?'active':'' ?>">Beranda</a>
    <a href="waka.php?page=pengumuman" class="nav-tab <?= $page==='pengumuman'?'active':'' ?>">Pengumuman</a>
    <a href="waka.php?page=report" class="nav-tab tab-warning <?= $page==='report'?'active':'' ?>">Laporan Masalah<?= $stat['report'] > 0 ? ' <span class="tab-count">'.$stat['report'].'</span>' : '' ?></a>
    <a href="waka.php?page=pengguna" class="nav-tab <?= $page==='pengguna'?'active':'' ?>">Data Pengguna</a>
  </nav>
</header>

<main class="container">
  <?php if ($flash): ?>
    <div class="alert <?= $flash['tipe'] ?>">
      <?php if ($flash['tipe'] === 'success'): ?>
        <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="m8.5 12.5 2.5 2.5 5-5.5"/></svg>
      <?php else: ?>
        <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
      <?php endif; ?>
      <span><?= e($flash['pesan']) ?></span>
    </div>
  <?php endif; ?>

  <!-- ================= HALAMAN BERANDA ================= -->
  <?php if ($page === 'beranda'): ?>

    <div class="waka-hero">
      <div class="waka-hero-date">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
        <?= tanggal_sekarang() ?>
      </div>
      <div class="waka-hero-content">
        <h1>Selamat Datang, <span><?= e($nama_waka) ?></span></h1>
        <p>Anda berada di pusat kendali SLearning. Kelola data siswa dan guru, tindak lanjuti laporan masalah, serta sebarkan pengumuman penting secara instan ke seluruh warga sekolah.</p>
        <a href="waka.php?page=pengumuman" class="waka-hero-btn">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
          Buat Pengumuman Baru
        </a>
      </div>
    </div>

    <!-- 4 KOTAK STATISTIK -->
    <div class="grid-stat">
      <div class="stat-box">
        <div class="stat-icon">
          <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
        </div>
        <div><h3><?= $stat['guru'] ?></h3><p>Total Guru Terdaftar</p></div>
      </div>
      <div class="stat-box">
        <div class="stat-icon">
          <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
        </div>
        <div><h3><?= $stat['murid'] ?></h3><p>Total Murid Aktif</p></div>
      </div>
      <div class="stat-box">
        <div class="stat-icon">
          <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
        </div>
        <div><h3><?= $stat['kelas'] ?></h3><p>Ruang Kelas Berjalan</p></div>
      </div>
      <div class="stat-box <?= $stat['report'] > 0 ? 'danger' : '' ?>" style="<?= $stat['report'] > 0 ? 'border-color:var(--red-bd);' : '' ?>">
        <div class="stat-icon">
          <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/><line x1="4" y1="22" x2="4" y2="15"/></svg>
        </div>
        <div>
          <h3 style="<?= $stat['report'] > 0 ? 'color:var(--red-tx);' : '' ?>"><?= $stat['report'] ?></h3>
          <p style="<?= $stat['report'] > 0 ? 'color:var(--red-tx);' : '' ?>">Laporan Masalah Baru</p>
        </div>
      </div>
    </div>

    <!-- PANEL BERANDA (Split View) -->
    <div class="beranda-grid">
      <div class="panel-section">
        <div class="panel-title">Akses Cepat</div>
        <div class="quick-action-list">
          <a href="waka.php?page=report" class="quick-action-item">
            <div class="qa-icon" style="color:var(--sage-600);">
              <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
            </div>
            <div class="qa-text">
              <h4>Tinjau Laporan Masalah</h4>
              <p>Cek keluhan pelanggaran dari guru atau siswa.</p>
            </div>
          </a>
          <a href="waka.php?page=pengguna" class="quick-action-item">
            <div class="qa-icon">
              <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
            </div>
            <div class="qa-text">
              <h4>Manajemen Pengguna</h4>
              <p>Lihat rekap data guru, murid, dan performa akademik.</p>
            </div>
          </a>
          <a href="waka.php?page=profil" class="quick-action-item">
            <div class="qa-icon" style="color:var(--sage-800);">
              <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            </div>
            <div class="qa-text">
              <h4>Pengaturan Keamanan</h4>
              <p>Perbarui identitas dan ubah kata sandi administrator.</p>
            </div>
          </a>
        </div>
      </div>

      <div class="panel-section">
        <div class="panel-title">
          Pembaruan Terkini
          <a href="waka.php?page=pengumuman">Lihat Semua</a>
        </div>

        <div style="margin-bottom:22px;">
          <p class="feed-label">Pengumuman Sistem</p>
          <?php
          $q_cek_pengumuman = mysqli_query($koneksi, "SHOW TABLES LIKE 'pengumuman'");
          if ($q_cek_pengumuman && mysqli_num_rows($q_cek_pengumuman) > 0) {
              $q_minifeed_info = mysqli_query($koneksi, "SELECT judul, waktu FROM pengumuman ORDER BY waktu DESC LIMIT 2");
              if ($q_minifeed_info && mysqli_num_rows($q_minifeed_info) > 0) {
                  while ($finfo = mysqli_fetch_assoc($q_minifeed_info)) {
                      echo '<div class="mini-feed-item">
                              <div class="mini-feed-icon">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                              </div>
                              <div class="mini-feed-content">
                                <h5>'.e($finfo['judul']).'</h5>
                                <p>Disiarkan pada '.tanggal_id($finfo['waktu']).'</p>
                              </div>
                            </div>';
                  }
              } else {
                  echo '<div class="feed-empty">Belum ada pengumuman disiarkan.</div>';
              }
          } else {
              echo '<div class="feed-empty">Tabel pengumuman sedang dipersiapkan...</div>';
          }
          ?>
        </div>

        <div>
          <p class="feed-label">Laporan Terakhir</p>
          <?php
          $mini_laporan = [];
          if ($q_cek_report && mysqli_num_rows($q_cek_report) > 0) {
              $q_minifeed_report = mysqli_query($koneksi, "SELECT r.tanggal,
                                                          (SELECT nama FROM login WHERE id = r.guru_id) as pelapor,
                                                          (SELECT nama FROM login WHERE id = r.murid_id) as terlapor
                                                          FROM report_murid r LIMIT 2");
              if ($q_minifeed_report) while ($f = mysqli_fetch_assoc($q_minifeed_report)) $mini_laporan[] = $f;
          }
          if (@mysqli_query($koneksi, "SELECT 1 FROM laporan_pengguna LIMIT 1")) {
              $q_minifeed_lap = mysqli_query($koneksi, "SELECT l.created_at as tanggal,
                                                          (SELECT nama FROM login WHERE id = l.pelapor_id) as pelapor,
                                                          (SELECT nama FROM login WHERE id = l.terlapor_id) as terlapor
                                                          FROM laporan_pengguna l WHERE l.status <> 'selesai' LIMIT 2");
              if ($q_minifeed_lap) while ($f = mysqli_fetch_assoc($q_minifeed_lap)) $mini_laporan[] = $f;
          }
          usort($mini_laporan, function($a, $b) { return strtotime($b['tanggal']) <=> strtotime($a['tanggal']); });
          $mini_laporan = array_slice($mini_laporan, 0, 2);
          if (count($mini_laporan) > 0) {
              foreach ($mini_laporan as $frep) {
                  $nama_pelapor = $frep['pelapor'] ?? 'Seseorang';
                  $nama_terlapor = $frep['terlapor'] ?? 'Pengguna Lain';
                  echo '<div class="mini-feed-item">
                          <div class="mini-feed-icon report">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/><line x1="4" y1="22" x2="4" y2="15"/></svg>
                          </div>
                          <div class="mini-feed-content">
                            <h5>Laporan dari '.e($nama_pelapor).'</h5>
                            <p>Terkait <strong style="color:var(--red-tx);">'.e($nama_terlapor).'</strong> pada '.date('d/m', strtotime($frep['tanggal'])).'</p>
                          </div>
                        </div>';
              }
          } else {
              echo '<div class="feed-empty">Tidak ada laporan. Semua aman.</div>';
          }
          ?>
        </div>
      </div>
    </div>

  <!-- ================= HALAMAN PENGUMUMAN ================= -->
  <?php elseif ($page === 'pengumuman'): ?>

    <?php
    $q_pengumuman = mysqli_query($koneksi, "SELECT id, judul, isi, target, waktu FROM pengumuman ORDER BY waktu DESC, id DESC");
    $daftar_pengumuman = [];
    if ($q_pengumuman) {
        while ($baris = mysqli_fetch_assoc($q_pengumuman)) {
            $daftar_pengumuman[] = $baris;
        }
    }
    $total_pengumuman = count($daftar_pengumuman);
    $total_semua = 0;
    foreach ($daftar_pengumuman as $item) {
        if ($item['target'] === 'semua') $total_semua++;
    }
    $terbaru = $total_pengumuman ? tanggal_id($daftar_pengumuman[0]['waktu']) : 'Belum ada';
    ?>

<<<<<<< HEAD
    <div class="page-head">
        <h2>Pengumuman Sistem</h2>
        <p>Siarkan Informasi Penting Ke Beranda Guru Dan Murid. Pengumuman Tampil Sesuai Target Penerima.</p>
    </div>

    <div class="announce-summary" role="group" aria-label="Ringkasan Pengumuman">
        <div class="announce-summary-item">
            <span>Total Pengumuman</span>
            <strong><?= $total_pengumuman ?></strong>
        </div>
        <div class="announce-summary-item">
            <span>Disiarkan Ke Semua</span>
            <strong><?= $total_semua ?></strong>
        </div>
        <div class="announce-summary-item">
            <span>Pengumuman Terbaru</span>
            <strong><?= judul_ui($terbaru) ?></strong>
        </div>
    </div>

    <div class="card announce-form">
      <form method="POST">
        <div class="announce-form-head">
          <h3 class="announce-card-title">Buat Pengumuman</h3>
          <p class="announce-card-sub">Isi Singkat Dan Jelas Agar Penerima Langsung Paham Maksudnya.</p>
        </div>
        <div class="form-grid">
            <div>
                <label for="judul">Judul Pengumuman</label>
                <input id="judul" type="text" name="judul" maxlength="120" placeholder="Contoh: Pemberitahuan Ujian Akhir" required>
                <div class="field-foot"><span>Judul Yang Mudah Dikenali</span><span>Maks. 120 Karakter</span></div>
            </div>
            <div>
                <label for="target">Target Penerima</label>
                <select id="target" name="target" required>
                  <option value="semua">Semua, Guru Dan Murid</option>
                  <option value="guru">Khusus Guru</option>
                  <option value="murid">Khusus Murid</option>
                </select>
                <div class="field-foot"><span>Pilih Siapa Yang Melihat Pengumuman</span></div>
            </div>
        </div>

        <label for="isi">Isi Pengumuman</label>
        <textarea id="isi" name="isi" rows="5" maxlength="1000" placeholder="Tulis Informasi Yang Perlu Diketahui Penerima..." required></textarea>
        <div class="field-foot"><span>Gunakan Baris Baru Untuk Poin Terpisah</span><span id="isiCount">0 / 1000</span></div>

        <div class="announce-form-actions">
            <button type="submit" name="buat_pengumuman" class="btn">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m22 2-7 20-4-9-9-4z"/><path d="M22 2 11 13"/></svg>
                Siarkan Pengumuman
            </button>
        </div>
      </form>
    </div>

    <div class="announce-list-head">
        <div>
            <h2>Riwayat Pengumuman</h2>
            <p>Menampilkan <strong id="announceShown"><?= $total_pengumuman ?></strong> Dari <?= $total_pengumuman ?> Pengumuman</p>
        </div>
    </div>

    <div class="announce-toolbar" role="group" aria-label="Filter Pengumuman">
      <div class="announce-field">
        <label for="announceSearch">Cari Pengumuman</label>
        <div class="search-field">
          <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
          <input id="announceSearch" type="search" placeholder="Cari Judul Atau Isi..." autocomplete="off">
        </div>
      </div>
      <div class="announce-field">
        <label for="announceTarget">Target Penerima</label>
        <select id="announceTarget">
          <option value="semua">Semua Target</option>
          <option value="guru">Khusus Guru</option>
          <option value="murid">Khusus Murid</option>
        </select>
      </div>
      <div class="announce-field">
        <label for="announceSort">Urutkan</label>
        <select id="announceSort">
          <option value="baru">Terbaru Dulu</option>
          <option value="lama">Terlama Dulu</option>
        </select>
      </div>
    </div>

    <div class="announce-list" id="announceList">
      <?php if ($total_pengumuman === 0): ?>
        <div class="announce-empty" id="announceEmpty">
            <svg width="46" height="46" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
            <p>Belum Ada Pengumuman. Buat Pengumuman Pertama Lewat Form Di Atas.</p>
        </div>
      <?php else: foreach ($daftar_pengumuman as $p):
            $kelas_badge = 'bg-semua'; $teks_badge = 'Semua Penerima';
            if ($p['target'] === 'guru') { $kelas_badge = 'bg-guru'; $teks_badge = 'Khusus Guru'; }
            if ($p['target'] === 'murid') { $kelas_badge = 'bg-murid'; $teks_badge = 'Khusus Murid'; }
        ?>
        <article class="announcement-card" data-id="<?= (int)$p['id'] ?>" data-target="<?= e($p['target']) ?>" data-search="<?= e(strtolower($p['judul'].' '.$p['isi'])) ?>">
            <div class="announcement-date" aria-hidden="true">
=======
    <!-- HERO BANNER (Sama seperti Beranda) -->
    <div class="waka-hero">
      <div class="waka-hero-date">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
        <?= tanggal_sekarang() ?>
      </div>
      <div class="waka-hero-content">
        <h1>Pusat <span>Pengumuman</span></h1>
        <p>Siarkan informasi resmi ke beranda guru dan murid secara instan. Setiap pengumuman akan langsung tampil sesuai target penerima yang dipilih.</p>
        <a href="#judul" class="waka-hero-btn" onclick="setTimeout(()=>document.getElementById('judul').focus(),100)">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m22 2-7 20-4-9-9-4z"/><path d="M22 2 11 13"/></svg>
          Tulis Pengumuman Sekarang
        </a>
      </div>
    </div>

    <!-- 3 KOTAK STATISTIK (Sama seperti .grid-stat di Beranda) -->
    <div class="grid-stat">
      <div class="stat-box">
        <div class="stat-icon">
          <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
        </div>
        <div>
          <h3><?= $total_pengumuman ?></h3>
          <p>Total Pengumuman Aktif</p>
        </div>
      </div>
      <div class="stat-box">
        <div class="stat-icon">
          <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
        </div>
        <div>
          <h3><?= $total_semua ?></h3>
          <p>Disiarkan ke Semua Warga</p>
        </div>
      </div>
      <div class="stat-box">
        <div class="stat-icon">
          <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
        </div>
        <div>
          <h3 style="font-size:24px; line-height:1.35;"><?= e($terbaru) ?></h3>
          <p>Siaran Terakhir</p>
        </div>
      </div>
    </div>

    <!-- SPLIT VIEW PANEL (Sama seperti .beranda-grid) -->
    <div class="announce-grid">
      <!-- PANEL KIRI: FORM BUAT PENGUMUMAN -->
      <div class="panel-section announce-form-panel">
        <div class="section-title">Buat Pengumuman Baru</div>
        <form method="POST">
          <label for="judul">Judul Pengumuman</label>
          <input id="judul" type="text" name="judul" maxlength="120" placeholder="Contoh: Pemberitahuan Ujian Akhir" required>
          <div class="field-foot"><span>Judul singkat &amp; jelas</span><span>Maks. 120 karakter</span></div>

          <label for="target">Target Penerima</label>
          <select id="target" name="target" required>
            <option value="semua">Semua (Guru &amp; Murid)</option>
            <option value="guru">Khusus Guru</option>
            <option value="murid">Khusus Murid</option>
          </select>

          <label for="isi">Isi Pengumuman</label>
          <textarea id="isi" name="isi" rows="6" maxlength="1000" placeholder="Tulis informasi yang perlu diketahui penerima..." required></textarea>
          <div class="field-foot"><span>Gunakan baris baru untuk poin terpisah</span><span id="isiCount">0 / 1000</span></div>

          <div class="announce-form-actions">
            <button type="submit" name="buat_pengumuman" class="btn">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m22 2-7 20-4-9-9-4z"/><path d="M22 2 11 13"/></svg>
              Siarkan Pengumuman
            </button>
          </div>
        </form>
      </div>

      <!-- PANEL KANAN: RIWAYAT PENGUMUMAN -->
      <div class="panel-section">
        <div class="panel-title">
          <span class="section-title" style="margin-bottom:0;">Riwayat Siaran</span>
          <span style="font-size:12px; color:var(--sage-600); font-weight:700; background:var(--sage-50); padding:6px 12px; border-radius:50px;">
            <strong id="announceShown"><?= $total_pengumuman ?></strong> / <?= $total_pengumuman ?> info
          </span>
        </div>

        <div class="announce-toolbar" role="group" aria-label="Filter pengumuman">
          <div class="search-field">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <input id="announceSearch" type="search" placeholder="Cari judul atau isi..." autocomplete="off">
          </div>
          <select id="announceTarget" aria-label="Filter target penerima">
            <option value="semua">Semua Target</option>
            <option value="guru">Khusus Guru</option>
            <option value="murid">Khusus Murid</option>
          </select>
          <select id="announceSort" aria-label="Urutkan pengumuman">
            <option value="baru">Terbaru</option>
            <option value="lama">Terlama</option>
          </select>
        </div>

        <div class="announce-list" id="announceList">
          <?php if ($total_pengumuman === 0): ?>
            <div class="announce-empty" id="announceEmpty">
              <svg width="42" height="42" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
              <p>Belum ada pengumuman disiarkan.</p>
            </div>
          <?php else: foreach ($daftar_pengumuman as $p):
              $kelas_badge = 'bg-semua'; $teks_badge = 'Semua Penerima';
              if ($p['target'] === 'guru') { $kelas_badge = 'bg-guru'; $teks_badge = 'Khusus Guru'; }
              if ($p['target'] === 'murid') { $kelas_badge = 'bg-murid'; $teks_badge = 'Khusus Murid'; }
          ?>
            <article class="announcement-card" data-id="<?= (int)$p['id'] ?>" data-target="<?= e($p['target']) ?>" data-search="<?= e(strtolower($p['judul'].' '.$p['isi'])) ?>">
              <div class="announcement-date" aria-hidden="true">
>>>>>>> 685473ce73750e8cbfcbbec5be4e82d819682c21
                <strong><?= date('j', strtotime($p['waktu'])) ?></strong>
                <span><?= e(bulan_singkat($p['waktu'])) ?></span>
              </div>
              <div class="announcement-main">
                <div class="announcement-header">
<<<<<<< HEAD
                    <div>
                        <h3 class="announcement-title"><?= judul_ui($p['judul']) ?></h3>
                        <div class="announcement-meta">
                            <span class="badge-target <?= $kelas_badge ?>"><?= $teks_badge ?></span>
                            <span class="announce-date-inline">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                                Disiarkan <?= e(tanggal_id($p['waktu'])) ?>
                            </span>
                        </div>
                    </div>
                    <form method="POST" onsubmit="return confirm('Tarik Pengumuman Ini Dari Beranda Pengguna?');">
                        <input type="hidden" name="id_pengumuman" value="<?= (int)$p['id'] ?>">
                        <button type="submit" name="hapus_pengumuman" class="btn-danger" aria-label="Tarik Pengumuman <?= e($p['judul']) ?>" title="Tarik Pengumuman">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                            Tarik Info
                        </button>
                    </form>
=======
                  <div>
                    <h3 class="announcement-title"><?= e($p['judul']) ?></h3>
                    <div class="announcement-meta">
                      <span class="badge-target <?= $kelas_badge ?>"><?= $teks_badge ?></span>
                      <span class="announce-date-inline">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                        <?= e(tanggal_id($p['waktu'])) ?>
                      </span>
                    </div>
                  </div>
                  <form method="POST" onsubmit="return confirm('Tarik pengumuman ini dari beranda pengguna?');">
                    <input type="hidden" name="id_pengumuman" value="<?= (int)$p['id'] ?>">
                    <button type="submit" name="hapus_pengumuman" class="btn-danger" style="padding:7px 13px; font-size:12px;" title="Tarik pengumuman">
                      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                      Tarik
                    </button>
                  </form>
>>>>>>> 685473ce73750e8cbfcbbec5be4e82d819682c21
                </div>
                <div class="announcement-body"><?= nl2br(e($p['isi'])) ?></div>
              </div>
            </article>
          <?php endforeach; ?>
            <div class="announce-empty" id="announceEmpty" hidden>
              <svg width="42" height="42" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
              <p>Tidak ada pengumuman yang cocok dengan pencarian ini.</p>
              <button type="button" class="btn btn-ghost" id="announceReset">Reset Filter</button>
            </div>
<<<<<<< HEAD
        </article>
      <?php endforeach; ?>
        <div class="announce-empty" id="announceEmpty" hidden>
            <svg width="46" height="46" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <p>Tidak Ada Pengumuman Yang Cocok Dengan Pencarian Ini.</p>
            <button type="button" class="btn btn-ghost announce-reset" id="announceReset">Hapus Filter</button>
=======
          <?php endif; ?>
>>>>>>> 685473ce73750e8cbfcbbec5be4e82d819682c21
        </div>
      </div>
    </div>

    <script>
      (function () {
        const search = document.getElementById('announceSearch');
        const target = document.getElementById('announceTarget');
        const sort = document.getElementById('announceSort');
        const list = document.getElementById('announceList');
        if (!search || !list) return;
        const cards = Array.from(list.querySelectorAll('.announcement-card'));
        const empty = document.getElementById('announceEmpty');
        const shown = document.getElementById('announceShown');
        const count = document.getElementById('isiCount');
        const isi = document.getElementById('isi');

        function updateCount() {
          if (count && isi) count.textContent = isi.value.length + ' / 1000';
        }

        function applyFilters() {
          const query = search.value.trim().toLowerCase();
          const picked = target.value;
          let visible = 0;
          cards.forEach(function (card) {
            const match = (!query || card.dataset.search.indexOf(query) !== -1) &&
              (picked === 'semua' || card.dataset.target === picked);
            card.hidden = !match;
            if (match) visible++;
          });
          if (shown) shown.textContent = visible;
          if (empty) empty.hidden = visible !== 0;
          const ordered = cards.slice().sort(function (a, b) {
            return sort.value === 'lama'
              ? Number(a.dataset.id) - Number(b.dataset.id)
              : Number(b.dataset.id) - Number(a.dataset.id);
          });
          ordered.forEach(function (card) { list.insertBefore(card, empty); });
        }

        search.addEventListener('input', applyFilters);
        target.addEventListener('change', applyFilters);
        sort.addEventListener('change', applyFilters);
        if (isi) isi.addEventListener('input', updateCount);
        const reset = document.getElementById('announceReset');
        if (reset) reset.addEventListener('click', function () {
          search.value = '';
          target.value = 'semua';
          sort.value = 'baru';
          applyFilters();
          search.focus();
        });
        updateCount();
      })();
    </script>

  <!-- ================= HALAMAN REPORT ================= -->
  <?php elseif ($page === 'report'): ?>

    <div class="page-head">
      <h2>Laporan Masalah</h2>
      <p>Pantau dan selesaikan keluhan dari pengguna aplikasi.</p>
    </div>

    <div class="card" style="padding:0; overflow:hidden; border-top:4px solid var(--red-tx);">
      <div class="table-container" style="border:none; border-radius:0;">
        <table>
          <thead>
            <tr>
              <th>Tanggal</th>
              <th>Pihak Pelapor</th>
              <th>Pihak Terlapor</th>
              <th>Rincian Laporan</th>
              <th style="text-align:center;">Tindakan</th>
            </tr>
          </thead>
          <tbody>
            <?php
            $q_cek_report = mysqli_query($koneksi, "SHOW TABLES LIKE 'report_murid'");
            $laporan_semua = [];
            if ($q_cek_report && mysqli_num_rows($q_cek_report) > 0) {
                $q_report = mysqli_query($koneksi, "
                    SELECT r.id, r.tanggal, r.alasan, 'guru' as sumber, NULL as kategori,
                    (SELECT nama FROM login WHERE id = r.guru_id) as nama_pelapor,
                    (SELECT jenis FROM login WHERE id = r.guru_id) as role_pelapor,
                    (SELECT nama FROM login WHERE id = r.murid_id) as nama_terlapor,
                    (SELECT jenis FROM login WHERE id = r.murid_id) as role_terlapor
                    FROM report_murid r
                ");
                if ($q_report) while ($row = mysqli_fetch_assoc($q_report)) $laporan_semua[] = $row;
            }
            if (@mysqli_query($koneksi, "SELECT 1 FROM laporan_pengguna LIMIT 1")) {
                $q_lap = mysqli_query($koneksi, "
                    SELECT l.id, l.created_at as tanggal, l.deskripsi as alasan, 'laporan' as sumber, l.kategori,
                    (SELECT nama FROM login WHERE id = l.pelapor_id) as nama_pelapor,
                    (SELECT jenis FROM login WHERE id = l.pelapor_id) as role_pelapor,
                    (SELECT nama FROM login WHERE id = l.terlapor_id) as nama_terlapor,
                    (SELECT jenis FROM login WHERE id = l.terlapor_id) as role_terlapor
                    FROM laporan_pengguna l
                    WHERE l.status <> 'selesai'
                ");
                if ($q_lap) while ($row = mysqli_fetch_assoc($q_lap)) $laporan_semua[] = $row;
            }
            usort($laporan_semua, function($a, $b) { return strtotime($b['tanggal']) <=> strtotime($a['tanggal']); });
            ?>

            <?php if (!$laporan_semua): ?>
              <tr><td colspan="5" class="empty-cell">
                <svg width="46" height="46" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 11.5 2 2 4-4.5"/></svg>
                <p>Tidak ada laporan. Ekosistem aman terkendali.</p>
              </td></tr>
            <?php else: foreach ($laporan_semua as $r):
                $nama_pelapor = $r['nama_pelapor'] ?? 'Pengguna Terhapus';
                $role_pelapor = $r['role_pelapor'] ?? '-';
                $nama_terlapor = $r['nama_terlapor'] ?? 'Pengguna Terhapus';
                $role_terlapor = $r['role_terlapor'] ?? '-';
                $kategori_row = $r['kategori'] ?? null;
            ?>
              <tr>
                <td class="cell-muted">
                  <?= date('d/m/Y', strtotime($r['tanggal'])) ?><br>
                  <span style="font-size:11px;"><?= date('H:i', strtotime($r['tanggal'])) ?> WIB</span>
                </td>
                <td>
                  <strong style="color:var(--sage-900); display:block; margin-bottom:4px; font-weight:700;"><?= e($nama_pelapor) ?></strong>
                  <span class="role-tag"><?= strtoupper(e($role_pelapor)) ?></span>
                </td>
                <td>
                  <strong style="color:var(--red-tx); display:block; margin-bottom:4px; font-weight:700;"><?= e($nama_terlapor) ?></strong>
                  <span class="role-tag red"><?= strtoupper(e($role_terlapor)) ?></span>
                </td>
                <td style="max-width:280px; line-height:1.6;">
                  <?php if (!empty($kategori_row)): ?>
                    <span class="role-tag red" style="display:inline-block; margin-bottom:8px;"><?= e($kategori_row) ?></span><br>
                  <?php endif; ?>
                  <?= e($r['alasan']) ?>
                </td>
                <td style="text-align:center;">
                  <form method="POST" onsubmit="return confirm('Tandai masalah ini sudah diselesaikan? Laporan akan dihapus.');">
                    <input type="hidden" name="id_report" value="<?= $r['id'] ?>">
                    <input type="hidden" name="sumber_laporan" value="<?= e($r['sumber']) ?>">
                    <button type="submit" name="selesaikan_report" class="btn-approve" title="Tandai Selesai">
                      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                      Selesai
                    </button>
                  </form>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>

  <!-- ================= HALAMAN DATA PENGGUNA ================= -->
  <?php elseif ($page === 'pengguna'): ?>

    <div class="page-head">
      <h2>Manajemen Pengguna</h2>
      <p>Analisis aktivitas dan kelola data warga sekolah.</p>
    </div>

    <!-- GRAFIK STATISTIK TUGAS -->
    <div class="card">
      <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; margin-bottom:26px; gap:16px;">
        <div>
          <h3 class="card-title">Statistik Aktivitas Belajar</h3>
          <p class="section-sub">Grafik tingkat penyelesaian tugas siswa.</p>
        </div>

        <select id="filterPeriode" class="search-select" style="width:auto; padding:10px 16px;">
          <option value="minggu">1 Minggu Terakhir</option>
          <option value="bulan" selected>1 Bulan Terakhir</option>
          <option value="semester">1 Semester Terakhir</option>
        </select>
      </div>

      <div style="position:relative; height:300px; width:100%;">
        <canvas id="tugasChart"></canvas>
      </div>
    </div>

    <!-- TABEL REKAP GURU -->
    <div class="card" style="padding:0; overflow:hidden; margin-bottom:26px; border-top:4px solid var(--sage-500);">
      <div class="table-wrap-pad">
        <h3 class="table-title">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="var(--sage-600)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
          Data Guru Pendamping
        </h3>
      </div>
      <div class="table-container" style="border-radius:0; border:none;">
        <table>
          <thead>
            <tr>
              <th>Nama Lengkap</th>
              <th>Username ID</th>
              <th>Kontak Email</th>
            </tr>
          </thead>
          <tbody>
            <?php
            $q_guru = mysqli_query($koneksi, "SELECT * FROM login WHERE jenis = 'guru' ORDER BY nama ASC");
            if (!$q_guru || mysqli_num_rows($q_guru) == 0):
            ?>
              <tr><td colspan="3" class="empty-cell"><p>Belum ada data guru.</p></td></tr>
            <?php else: while ($g = mysqli_fetch_assoc($q_guru)): ?>
              <tr>
                <td style="font-weight:700;"><?= e($g['nama']) ?></td>
                <td class="cell-muted mono"><?= e($g['username']) ?></td>
                <td class="cell-muted"><?= e($g['email'] ?: 'Tidak ada email') ?></td>
              </tr>
            <?php endwhile; endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- TABEL REKAP MURID -->
    <div class="card" style="padding:0; overflow:hidden; border-top:4px solid var(--amber);">
      <div class="table-wrap-pad">
        <h3 class="table-title">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="var(--amber-dark)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
          Direktori Siswa
        </h3>

        <div class="search-bar-wrapper">
          <div class="search-field">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
            <input type="text" id="cariMurid" placeholder="Ketik nama atau NIS siswa..." onkeyup="filterTabelMurid()">
          </div>

          <select id="cariJurusan" class="search-select" onchange="filterTabelMurid()">
            <option value="">Semua Jurusan</option>
            <option value="Rekayasa Perangkat Lunak">Rekayasa Perangkat Lunak</option>
            <option value="Teknik Komputer dan Jaringan">Teknik Komputer dan Jaringan</option>
            <option value="Teknik Instalasi Tenaga Listrik">Teknik Instalasi Tenaga Listrik</option>
            <option value="Teknik Jaringan Komputer dan Telekomunikasi">Teknik Jaringan Komputer dan Telekomunikasi</option>
            <option value="Desain Komunikasi Visual">Desain Komunikasi Visual</option>
            <option value="Manajemen Perkantoran">Manajemen Perkantoran</option>
            <option value="Bisnis Ritel">Bisnis Ritel</option>
          </select>
        </div>
      </div>

      <div class="table-container" style="border-radius:0; border:none;">
        <table id="tabelDataMurid">
          <thead>
            <tr>
              <th>Nama &amp; NIS</th>
              <th>Username</th>
              <th>Jurusan</th>
            </tr>
          </thead>
          <tbody>
            <?php
            $q_murid = mysqli_query($koneksi, "SELECT * FROM login WHERE jenis = 'murid' ORDER BY nama ASC");
            if (!$q_murid || mysqli_num_rows($q_murid) == 0):
            ?>
              <tr><td colspan="3" class="empty-cell"><p>Belum ada data murid.</p></td></tr>
            <?php else: while ($m = mysqli_fetch_assoc($q_murid)):
                $nis = isset($m['nis']) && !empty($m['nis']) ? $m['nis'] : '-';
                $jurusan = isset($m['jurusan']) && !empty($m['jurusan']) ? $m['jurusan'] : '-';
            ?>
              <tr class="row-murid">
                <td>
                  <strong style="color:var(--sage-900); display:block; margin-bottom:4px; font-weight:700;"><?= e($m['nama']) ?></strong>
                  <span class="cell-muted mono" style="font-size:12px;"><?= e($nis) ?></span>
                </td>
                <td class="cell-muted mono"><?= e($m['username']) ?></td>
                <td>
                  <span class="jurusan-chip"><?= e($jurusan) ?></span>
                </td>
              </tr>
            <?php endwhile; endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <script>
      function filterTabelMurid() {
        let input = document.getElementById("cariMurid").value.toLowerCase();
        let selectJurusan = document.getElementById("cariJurusan").value.toLowerCase();
        let table = document.getElementById("tabelDataMurid");
        let rows = table.getElementsByClassName("row-murid");

        for (let i = 0; i < rows.length; i++) {
          let tdNamaNIS = rows[i].getElementsByTagName("td")[0];
          let tdJurusan = rows[i].getElementsByTagName("td")[2];

          if (tdNamaNIS || tdJurusan) {
            let txtNamaNIS = tdNamaNIS.textContent || tdNamaNIS.innerText;
            let txtJurusan = tdJurusan ? (tdJurusan.textContent || tdJurusan.innerText) : "";
            let matchTeks = txtNamaNIS.toLowerCase().indexOf(input) > -1;
            let matchJurusan = selectJurusan === "" || txtJurusan.toLowerCase().indexOf(selectJurusan) > -1;
            rows[i].style.display = (matchTeks && matchJurusan) ? "" : "none";
          }
        }
      }

      document.addEventListener("DOMContentLoaded", function() {
        const dataStatistik = <?= json_encode($stats_tugas) ?>;
        const ctx = document.getElementById('tugasChart').getContext('2d');

        Chart.defaults.font.family = "'Plus Jakarta Sans', sans-serif";
        Chart.defaults.color = '#6D8C6D';

        const defaultData = [dataStatistik['bulan'].tepat, dataStatistik['bulan'].telat, dataStatistik['bulan'].dinilai];
        const tugasChart = new Chart(ctx, {
          type: 'bar',
          data: {
            labels: ['Selesai Tepat Waktu', 'Terlambat Kumpul', 'Telah Dinilai Guru'],
            datasets: [{
              data: defaultData,
              backgroundColor: ['#6d8c6d', '#F2E7B5', '#9fba9f'],
              hoverBackgroundColor: ['#577357', '#F2E7B5', '#9FBA9F'],
              borderRadius: 8,
              barPercentage: 0.5
            }]
          },
          options: {
            indexAxis: 'y', responsive: true, maintainAspectRatio: false,
            plugins: {
              legend: { display: false },
              tooltip: {
                backgroundColor: '#1d261d', titleFont: { size: 14, weight: '600' },
                bodyFont: { size: 14 }, padding: 16, cornerRadius: 12, displayColors: false
              }
            },
            scales: {
              x: { beginAtZero: true, grid: { borderDash: [4, 4], color: '#E8F0E8' }, border: { display: false }, ticks: { stepSize: 1, font: { weight: '500' } } },
              y: { grid: { display: false }, border: { display: false }, ticks: { font: { weight: '700', size: 13 }, color: '#2f402f' } }
            }
          }
        });

        document.getElementById('filterPeriode').addEventListener('change', function() {
          const p = this.value;
          tugasChart.data.datasets[0].data = [dataStatistik[p].tepat, dataStatistik[p].telat, dataStatistik[p].dinilai];
          tugasChart.update();
        });
      });
    </script>

  <!-- ================= HALAMAN PROFIL WAKA ================= -->
  <?php elseif ($page === 'profil'): ?>

    <div class="page-head">
      <h2>Pengaturan Profil &amp; Keamanan Akun</h2>
      <p>Kelola kredensial dan identitas akun Waka Anda.</p>
    </div>

    <div class="card" style="max-width:760px;">
      <form action="waka.php?page=profil" method="POST">
        <input type="hidden" name="update_profil" value="1">

        <h4 style="font-size:15px; margin-bottom:18px; color:var(--sage-900); font-weight:800; display:flex; align-items:center; gap:9px;">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--sage-600)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
          Informasi Dasar
        </h4>

        <div class="form-grid" style="margin-bottom:12px;">
          <div>
            <label>Nama Tampilan Profil</label>
            <input type="text" name="nama" value="<?= e($data_waka['nama']) ?>" required>
          </div>
          <div>
            <label>Email Pemulihan</label>
            <input type="email" name="email" value="<?= e($data_waka['email']) ?>" placeholder="email@sekolah.com">
          </div>
        </div>

        <hr style="border:none; border-top:1px dashed var(--sage-100); margin:12px 0 24px;">

        <h4 style="font-size:15px; margin-bottom:18px; color:var(--sage-900); font-weight:800; display:flex; align-items:center; gap:9px;">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--sage-600)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
          Ubah Kata Sandi <span style="font-weight:600; font-size:12px; color:var(--sage-300);">(Opsional)</span>
        </h4>

        <div class="form-grid">
          <div>
            <label>Sandi Saat Ini</label>
            <input type="password" name="password_lama" placeholder="Ketik sandi saat ini...">
          </div>
          <div>
            <label>Sandi Baru</label>
            <input type="password" name="password_baru" placeholder="Minimal 8 karakter...">
          </div>
        </div>

        <div style="display:flex; justify-content:flex-end; gap:12px; margin-top:12px;">
          <button type="reset" class="btn btn-ghost">Batal Edit</button>
          <button type="submit" class="btn">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
            Simpan Perubahan
          </button>
        </div>
      </form>
    </div>

  <?php endif; ?>

  <!-- ================= MODAL BUKU PANDUAN ================= -->
  <div id="modalPanduan" class="modal-overlay">
    <div class="modal-content">
      <div class="modal-header">
        <h3>
          <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
          Panduan Panel Waka
        </h3>
        <button onclick="tutupPanduan()" class="close-btn" aria-label="Tutup panduan">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
      </div>
      <div class="modal-body">
        <ul>
          <li><strong>Beranda:</strong> Ringkasan jumlah guru, murid, ruang kelas, serta pembaruan pengumuman dan laporan terbaru.</li>
          <li><strong>Pengumuman:</strong> Siarkan pengumuman resmi ke seluruh warga sekolah, khusus guru, atau khusus murid.</li>
          <li><strong>Laporan Masalah:</strong> Tinjau laporan dari guru maupun murid dan tandai selesai setelah ditindaklanjuti.</li>
          <li><strong>Data Pengguna:</strong> Pantau grafik aktivitas penyelesaian tugas serta cari direktori guru dan siswa berdasarkan jurusan.</li>
          <li><strong>Menu Titik Tiga:</strong> Akses cepat menuju laporan masalah masuk, pengaturan profil, atau keluar akun.</li>
        </ul>
      </div>
    </div>
  </div>
</main>

<script>
function toggleDropdown(e) {
    e.preventDefault();
    document.getElementById("menuLanjutan").classList.toggle("show-dropdown");
}
function bukaPanduan(e) {
    e.preventDefault();
    document.getElementById('modalPanduan').style.display = 'flex';
}
function tutupPanduan() {
    document.getElementById('modalPanduan').style.display = 'none';
}
window.addEventListener('click', function(e) {
    if (!e.target.closest('.dropdown')) {
        let dropdown = document.getElementById("menuLanjutan");
        if (dropdown && dropdown.classList.contains('show-dropdown')) {
            dropdown.classList.remove('show-dropdown');
        }
    }
    let modal = document.getElementById('modalPanduan');
    if (e.target === modal) {
        tutupPanduan();
    }
});
</script>
<script src="assets/js/sl-dialog.js"></script>
</body>
</html>