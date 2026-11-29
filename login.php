<?php
// Waktu mengikuti WIB agar tanggal registrasi/aktivitas sesuai tanggal nyata (no. 8).
date_default_timezone_set('Asia/Jakarta');
// Perbaikan sesi login (no. 11): cookie sesi tidak bisa dibaca JS & ID sesi asal tidak diterima.
ini_set('session.use_strict_mode', '1');
ini_set('session.cookie_httponly', '1');
session_start();

// Keluar manual: login.php?logout=1
if (isset($_GET["logout"])) {
    session_unset(); session_destroy();
    header("Location: login.php"); exit;
}

// Nama file dashboard tiap peran. Ubah di sini kalau nama halaman dashboard berbeda.
$dashboardFiles = ["murid" => "murid.php", "guru" => "guru.php", "waka" => "waka.php", "admin" => "admin.php"];
$levelByJenis   = ["murid" => ["user"], "guru" => ["admin"], "waka" => ["admin", "super admin"], "admin" => ["super admin"]];

// Pilihan jurusan di form pendaftaran murid. Tambah/ubah jurusan cukup di daftar ini.
$jurusanList = ["Rekayasa Perangkat Lunak (RPL)", "Teknik Instalasi Tenaga Listrik (TITL)", "Teknik Komputer dan Jaringan (TKJ)", "Manajemen Perkantoran (MP)", "Bisnis Retail (BR)", "Desain Komunikasi Visual (DKV)"];

// Akun Petugas/Admin (super admin) dibuat otomatis SEKALI jika belum ada. Super admin tidak bisa mendaftar lewat form.
// GANTI username & password ini sebelum dipakai sungguhan.
$superAdminUsername = "admin";
$superAdminPassword = "admin12345";

function startUserSession(array $user): void {
    session_regenerate_id(true);
    $_SESSION["user_id"] = $user["id"]; $_SESSION["nama"] = $user["nama"]; $_SESSION["username"] = $user["username"];
    $_SESSION["email"] = $user["email"] ?? ""; $_SESSION["jenis"] = $user["jenis"]; $_SESSION["level"] = $user["level"];
}

// Jika sudah login, arahkan ke dashboard sesuai peran.
// Redirect hanya dilakukan jika file dashboard benar-benar ada (mencegah 404 Not Found).
$dashboardMissing = "";
if (isset($_SESSION["user_id"], $_SESSION["jenis"])) {
    $roleNow = $_SESSION["jenis"];
    if (isset($dashboardFiles[$roleNow]) && in_array($_SESSION["level"] ?? "", $levelByJenis[$roleNow], true)) {
        $dest = $dashboardFiles[$roleNow];
        // admin.php belum ada di proyek; waka.php adalah dashboard Waka/Superadmin.
        if ($roleNow === "admin" && is_file(__DIR__ . "/waka.php")) $dest = "waka.php";
        if (is_file(__DIR__ . "/" . $dest)) {
            if ($roleNow === 'murid' && !empty($_SESSION['kode_gabung_pending'])) $dest .= '?page=kelas';
            header("Location: " . $dest); exit;
        }
        $dashboardMissing = $dest;
    } else {
        session_unset(); session_destroy(); session_start();
    }
}

$host = "localhost"; $dbname = "slearning_db"; $dbuser = "root"; $dbpass = "";
$error = ""; $success = ""; $mode = $_POST["mode"] ?? (($_GET["mode"] ?? "") === "register" ? "register" : "login");
$nama = ""; $username = ""; $email = ""; $jenis = "murid"; $registrationCode = "";
$nis = ""; $jurusan = ""; $loginJenis = $_POST["login_type"] ?? "murid"; $loginNama = trim($_POST["login_nama"] ?? ""); $loginNis = trim($_POST["login_nis"] ?? "");
if (!in_array($loginJenis, ["murid", "guru", "waka", "admin"], true)) $loginJenis = "murid";

try {
    // Database & tabel dibuat otomatis bila belum ada (tanpa perlu phpMyAdmin),
    // jadi orang yang baru pertama kali memakai aplikasi langsung bisa login.
    $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+07:00'"];
    // Koneksi pertama tanpa nama database agar bisa menjalankan CREATE DATABASE sendiri.
    $pdo = new PDO("mysql:host=$host;charset=utf8mb4", $dbuser, $dbpass, $options);
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$dbname` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
    $pdo->exec("USE `$dbname`");

    $pdo->exec("CREATE TABLE IF NOT EXISTS login (
        id INT AUTO_INCREMENT PRIMARY KEY, nama VARCHAR(100) NOT NULL,
        username VARCHAR(50) NOT NULL UNIQUE, email VARCHAR(100) NULL UNIQUE,
        password VARCHAR(255) NOT NULL, jenis ENUM('waka','guru','murid','admin') NOT NULL,
        level ENUM('super admin','admin','user') NOT NULL DEFAULT 'user',
        nis VARCHAR(30) NULL UNIQUE, foto VARCHAR(255) NULL,
        status_persetujuan ENUM('pending','approved','rejected') NOT NULL DEFAULT 'approved'
    )");

    // Migrasi untuk tabel lama agar kolom dan nilai level konsisten.
    $cols = $pdo->query("SHOW COLUMNS FROM login")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array("nis", $cols, true)) {
        $pdo->exec("ALTER TABLE login ADD COLUMN nis VARCHAR(30) NULL UNIQUE");
    }
    if (!in_array("jurusan", $cols, true)) {
        $pdo->exec("ALTER TABLE login ADD COLUMN jurusan VARCHAR(100) NULL");
    }
    if (!in_array("foto", $cols, true)) {
        $pdo->exec("ALTER TABLE login ADD COLUMN foto VARCHAR(255) NULL");
    }
    if (in_array("email", $cols, true)) {
        $pdo->exec("ALTER TABLE login MODIFY email VARCHAR(100) NULL");
    }
    if (!in_array("status_persetujuan", $cols, true)) {
        $pdo->exec("ALTER TABLE login ADD COLUMN status_persetujuan ENUM('pending','approved','rejected') NOT NULL DEFAULT 'approved'");
    }

    // Akun Guru dan Waka yang tertahan status pending diaktifkan (tidak ada alur persetujuan).
    $pdo->exec("UPDATE login SET status_persetujuan = 'approved' WHERE jenis IN ('guru', 'waka') AND status_persetujuan = 'pending'");

    // Migrasikan ENUM level hanya jika strukturnya belum sesuai.
    // Ubah sementara ke VARCHAR agar nilai ENUM lama tetap bisa dibaca.
    $levelColumn = $pdo->query("SHOW COLUMNS FROM login LIKE 'level'")->fetch();
    if ($levelColumn && strtolower($levelColumn['Type']) !== "enum('super admin','admin','user')") {
        $pdo->exec("ALTER TABLE login MODIFY level VARCHAR(50) NOT NULL DEFAULT 'user'");
        $pdo->exec("ALTER TABLE login MODIFY level ENUM('super admin','admin','user') NOT NULL DEFAULT 'user'");
    }

    // Level dipaksa konsisten dengan pemetaan tetap (waka=super admin, guru=admin,
    // admin=super admin, murid=user) setiap kali halaman login dibuka. Tanpa ini,
    // akun waka/guru yang level-nya tidak sesuai (mis. diinput manual lewat phpMyAdmin)
    // dihancurkan sesinya oleh pemeriksaan level saat membuka login.php lagi.
    $pdo->exec("UPDATE login SET level = CASE
        WHEN jenis = 'waka' THEN 'super admin'
        WHEN jenis = 'guru' THEN 'admin'
        WHEN jenis = 'admin' THEN 'super admin'
        ELSE 'user'
    END");

    // Pastikan jenis 'admin' (Petugas/Admin) tersedia pada tabel lama.
    $jenisColumn = $pdo->query("SHOW COLUMNS FROM login LIKE 'jenis'")->fetch();
    if ($jenisColumn && stripos($jenisColumn['Type'], "'admin'") === false) {
        $pdo->exec("ALTER TABLE login MODIFY jenis ENUM('waka','guru','murid','admin') NOT NULL");
    }

    // Buat akun super admin otomatis jika belum ada.
    $hasAdmin = $pdo->query("SELECT id FROM login WHERE jenis = 'admin' LIMIT 1")->fetch();
    if (!$hasAdmin) {
        $seed = $pdo->prepare("INSERT IGNORE INTO login (nama, username, email, password, jenis, level, nis, status_persetujuan) VALUES ('Super Admin', ?, NULL, ?, 'admin', 'super admin', NULL, 'approved')");
        $seed->execute([$superAdminUsername, password_hash($superAdminPassword, PASSWORD_DEFAULT)]);
    }
} catch (PDOException $e) {
    die("Koneksi atau struktur database gagal. Periksa database slearning_db dan tabel login.");
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $mode = $_POST["mode"] ?? "login";
    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($mode === "register") {
        $username = trim($_POST["register_username"] ?? "");
        $nama = trim($_POST["nama"] ?? "");
        $email = trim($_POST["email"] ?? "");
        $nis = trim($_POST["nis"] ?? "");
        $jurusan = trim($_POST["jurusan"] ?? "");
        $jenis = $_POST["jenis"] ?? "";
        $confirm = $_POST["confirm_password"] ?? "";
        $isMurid = $jenis === "murid";

        if ($nama === "" || $password === "" || $confirm === "" || ($isMurid ? ($nis === "" || $jurusan === "") : ($username === "" || $email === ""))) {
            $error = "Semua kolom wajib diisi!";
        } elseif (!in_array($jenis, ["guru", "murid"], true)) {
            $error = "Pilih jenis pendaftaran yang valid!";
        } elseif ($isMurid && !in_array($jurusan, $jurusanList, true)) {
            $error = "Pilih jurusan yang valid!";
        } elseif (!$isMurid && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Format email tidak valid!";
        } elseif ($isMurid && !preg_match('/^[0-9]{3,30}$/', $nis)) {
            $error = "NIS hanya boleh berisi angka (3-30 digit).";
        } elseif (strlen($password) < 8) {
            $error = "Password minimal 8 karakter!";
        } elseif ($password !== $confirm) {
            $error = "Konfirmasi password tidak cocok!";
        } else {
            if ($isMurid) {
                $check = $pdo->prepare("SELECT id FROM login WHERE nis = ?");
                $check->execute([$nis]);
            } else {
                $check = $pdo->prepare("SELECT id FROM login WHERE username = ? OR email = ?");
                $check->execute([$username, $email]);
            }
            if ($check->fetch()) {
                $error = $isMurid ? "NIS sudah terdaftar. Periksa kembali NIS atau hubungi pengelola." : "Username atau email sudah terdaftar!";
            } else {
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                $level = $jenis === "murid" ? "user" : "admin";
                // Akun Murid dan Guru langsung aktif.
                $approvalStatus = "approved";
                if ($isMurid) {
                    // Username internal tetap unik, sedangkan murid masuk memakai nama + NIS.
                    $internalUsername = "murid_" . $nis;
                    $stmt = $pdo->prepare("INSERT INTO login (nama, username, email, password, jenis, level, nis, jurusan, status_persetujuan) VALUES (?, ?, NULL, ?, 'murid', 'user', ?, ?, 'approved')");
                    $stmt->execute([$nama, $internalUsername, $hashedPassword, $nis, $jurusan]);
                } else {
                    $stmt = $pdo->prepare("INSERT INTO login (nama, username, email, password, jenis, level, nis, status_persetujuan) VALUES (?, ?, ?, ?, ?, ?, NULL, ?)");
                    $stmt->execute([$nama, $username, $email, $hashedPassword, $jenis, $level, $approvalStatus]);
                }
                $success = $isMurid ? "Pendaftaran murid berhasil! Silakan masuk menggunakan nama, NIS, dan password." : "Pendaftaran " . ($jenis === "waka" ? "waka" : "guru") . " berhasil! Silakan masuk menggunakan username dan password.";
                $loginJenis = $jenis; $mode = "login"; $nama = ""; $username = ""; $email = ""; $nis = ""; $jurusan = ""; $jenis = "murid"; $registrationCode = "";
            }
        }
    } elseif ($mode === "login") {
        $loginType = $_POST["login_type"] ?? "murid";
        if (!in_array($loginType, ["murid", "guru", "waka", "admin"], true)) $loginType = "murid";
        $loginJenis = $loginType;
        $loginNama = trim($_POST["login_nama"] ?? "");
        $loginNis = trim($_POST["login_nis"] ?? "");
        if ($password === "") {
            $error = "Password wajib diisi!";
        } elseif ($loginType === "murid") {
            if ($loginNama === "") $error = "Nama lengkap atau NIS dan password wajib diisi!";
            elseif (!preg_match('/^[A-Za-z0-9 \.\'\,\-]+$/', $loginNama)) $error = "Nama/NIS mengandung karakter yang tidak diizinkan.";
            else {
                // Satu kolom: boleh diisi NIS atau nama lengkap. Jika ada nama yang sama, cocokkan lewat password.
                $stmt = $pdo->prepare("SELECT * FROM login WHERE jenis='murid' AND (nis = ? OR nama = ?)");
                $stmt->execute([$loginNama, $loginNama]);
                $user = null;
                foreach ($stmt->fetchAll() as $row) {
                    if (password_verify($password, $row["password"])) { $user = $row; break; }
                }
                if ($user && ($user["level"] ?? "") === "user" && ($user["status_persetujuan"] ?? "approved") === "approved") {
                    startUserSession($user);
                    $dest = $dashboardFiles["murid"];
                    if (!is_file(__DIR__ . "/" . $dest)) {
                        $dashboardMissing = $dest;
                    } else {
                        if (!empty($_SESSION['kode_gabung_pending'])) $dest .= '?page=kelas';
                        header("Location: " . $dest); exit;
                    }
                } else $error = "Nama/NIS atau password murid salah, atau akun belum disetujui.";
            }
        } else {
            // Guru, Waka, dan Petugas/Admin (super admin) masuk dengan username + password.
            // Dicari berdasarkan username saja (tanpa filter jenis): akun waka bisa saja
            // terdaftar sebagai guru karena form pendaftaran tidak menyediakan waka, dan
            // akun Petugas/Admin juga sering dicoba lewat tab Waka. Tab hanya petunjuk;
            // dashboard tujuan tetap mengikuti jenis akun yang sebenarnya.
            if ($username === "") $error = "Username dan password wajib diisi!";
            else {
                $stmt = $pdo->prepare("SELECT * FROM login WHERE username = ? LIMIT 1");
                $stmt->execute([$username]);
                $user = $stmt->fetch();
                $loginOk = false;
                if ($user && password_verify($password, (string)$user["password"])) {
                    $loginOk = true;
                } elseif ($user && !preg_match('/^\$2[aby]\$|^\$argon/i', (string)$user["password"]) && hash_equals((string)$user["password"], $password)) {
                    // Password tersimpan polos (biasanya diinput langsung lewat phpMyAdmin):
                    // diterima, lalu otomatis diubah menjadi hash agar login berikutnya aman.
                    $hashed = password_hash($password, PASSWORD_DEFAULT);
                    $up = $pdo->prepare("UPDATE login SET password = ? WHERE id = ?");
                    $up->execute([$hashed, $user["id"]]);
                    $user["password"] = $hashed;
                    $loginOk = true;
                }
                if ($loginOk) {
                    if (!in_array($user["jenis"], ["guru", "waka", "admin"], true)) {
                        // Akun murid hanya boleh masuk lewat tab Siswa (nama/NIS + password).
                        $error = "Akun ini akun murid. Masuklah melalui tab Siswa.";
                    } else {
                        $statusAkun = $user["status_persetujuan"] ?? "approved";
                        if ($statusAkun === "pending") {
                            $error = "Akun Anda belum aktif. Hubungi pengelola sekolah.";
                        } elseif ($statusAkun === "rejected") {
                            $error = "Pendaftaran akun ditolak. Hubungi pengelola sekolah.";
                        } else {
                            startUserSession($user);
                            $dest = $dashboardFiles[$user["jenis"]];
                            // admin.php belum ada di proyek, sedangkan waka.php adalah
                            // dashboard Waka/Superadmin, jadi akun admin diarahkan ke sana.
                            if ($user["jenis"] === "admin" && is_file(__DIR__ . "/waka.php")) $dest = "waka.php";
                            if (is_file(__DIR__ . "/" . $dest)) { header("Location: " . $dest); exit; }
                            $dashboardMissing = $dest;
                        }
                    }
                } else {
                    $error = "Username atau password salah!";
                }
            }
        }
    }
}

// Peran yang tampil aktif saat halaman dibuka.
$initRole = $mode === "register" ? $jenis : $loginJenis;
if (!in_array($initRole, ["murid", "guru", "waka", "admin"], true) || $initRole === "admin" || ($mode === "register" && $initRole === "waka")) $initRole = "murid";
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>SLearning | Masuk &amp; Daftar</title>
<link rel="icon" type="image/png" href="assets/img/logo-slearning.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>
:root {
    --nav-yellow:#fff8d6; --nav-yellow-dark:#f2e7b5;
    --sage-body:#f4f7f5; --sage-50:#e8f0e8; --sage-100:#d1e0d1; --sage-300:#9fba9f;
    --sage-500:#6d8c6d; --sage-600:#577357; --sage-800:#2f402f; --sage-900:#1d261d;
    --ink:#1d261d; --muted:#6D8C6D;
    --radius-sm:12px; --radius-md:16px; --radius-lg:24px;
    --shadow-sm:0 4px 12px rgba(109,140,109,.05);
    --shadow-md:0 8px 24px rgba(109,140,109,.08);
    --shadow-lg:0 16px 40px rgba(109,140,109,.12);
}
* { margin:0; padding:0; box-sizing:border-box; font-family:'Plus Jakarta Sans','Segoe UI',system-ui,Arial,sans-serif; }
body { min-height:100vh; color:var(--ink); background:var(--sage-body); -webkit-font-smoothing:antialiased; }
body::before { content:''; position:fixed; top:-10%; left:-5%; width:50vw; height:50vw; background:radial-gradient(circle,rgba(255,248,214,.8) 0%,rgba(255,248,214,0) 70%); border-radius:50%; pointer-events:none; z-index:-1; }
button,input,select { font:inherit; }
a { color:inherit; text-decoration:none; }
:focus-visible { outline:3px solid var(--sage-500); outline-offset:2px; }

/* ===== NAVBAR (kuning lembut, sama seperti beranda & dashboard) ===== */
.navbar { position:sticky; top:0; z-index:50; background:linear-gradient(180deg,var(--nav-yellow) 0%,#FFF8D6 100%); border-bottom:1px solid var(--nav-yellow-dark); box-shadow:var(--shadow-sm); }
.nav-inner { max-width:1200px; margin:0 auto; padding:12px 24px; display:flex; align-items:center; justify-content:space-between; gap:20px; }
.brand { display:flex; align-items:center; gap:12px; min-height:44px; }
.brand img { width:44px; height:44px; object-fit:contain; }
.brand .brand-mark { display:flex; align-items:center; flex-shrink:0; }
.brand .brand-mark img { width:40px; height:40px; object-fit:contain; }
.brand-text strong { font-size:20px; font-weight:800; letter-spacing:-.5px; display:block; color:var(--sage-800); }
.brand-text span { font-size:11px; font-weight:600; color:var(--sage-600); }
.nav-actions { display:flex; gap:10px; }
.btn { display:inline-flex; align-items:center; justify-content:center; gap:8px; font-weight:800; font-size:13px; padding:11px 20px; border-radius:50px; min-height:44px; cursor:pointer; border:1px solid transparent; transition:.25s; }
.btn:active { transform:scale(.98); }
.btn-ghost { background:#fff; border-color:var(--sage-100); color:var(--sage-800); }
.btn-ghost:hover { border-color:var(--sage-300); box-shadow:var(--shadow-sm); }

/* ===== MAIN ===== */
.main { max-width:1200px; margin:0 auto; padding:clamp(28px,5vw,60px) 24px; display:grid; grid-template-columns:minmax(0,1fr) minmax(360px,540px); align-items:center; gap:clamp(32px,5vw,64px); }

/* HERO */
.hero { max-width:560px; }
.badge { display:inline-flex; align-items:center; gap:8px; background:var(--sage-50); border:1px solid var(--sage-100); color:var(--sage-600); font-size:12px; font-weight:800; text-transform:uppercase; letter-spacing:1px; padding:8px 14px; border-radius:50px; margin-bottom:20px; }
.badge-dot { width:8px; height:8px; border-radius:50%; background:var(--sage-500); box-shadow:0 0 0 5px rgba(109,140,109,.2); }
.hero h1 { font-size:clamp(30px,4vw,50px); line-height:1.12; font-weight:800; letter-spacing:-.02em; margin-bottom:18px; color:var(--sage-800); text-transform:uppercase; }
.hero h1 .hl { background:linear-gradient(transparent 62%,var(--nav-yellow-dark) 62%); }
.hero p.lead { color:var(--sage-600); font-size:16px; font-weight:500; line-height:1.75; max-width:500px; margin-bottom:24px; }
.hero-note { display:flex; flex-wrap:wrap; gap:12px 22px; margin-top:6px; }
.hero-note span { display:inline-flex; align-items:center; gap:8px; color:var(--sage-600); font-size:13px; font-weight:700; }
.hero-note .tick { width:22px; height:22px; min-width:22px; border-radius:50%; background:var(--sage-50); border:1px solid var(--sage-100); color:var(--sage-600); display:inline-flex; align-items:center; justify-content:center; }

/* AUTH CARD */
.auth-card { width:100%; max-width:540px; justify-self:end; padding:clamp(22px,3vw,34px); background:#ffffff; border:1px solid var(--sage-50); border-radius:var(--radius-lg); box-shadow:var(--shadow-lg); }
.auth-header h2 { letter-spacing:-.02em; font-weight:800; font-size:clamp(22px,2.5vw,27px); color:var(--sage-800); margin-bottom:6px; }
.auth-header p { color:var(--muted); font-size:13.5px; line-height:1.6; margin-bottom:20px; }

.alert { display:flex; gap:10px; align-items:flex-start; padding:12px 14px; margin-bottom:16px; border-radius:12px; font-size:13px; line-height:1.55; }
.alert svg { flex-shrink:0; margin-top:2px; }
.alert.error { background:#fff0f0; color:#b42318; border:1px solid #f5c2c0; }
.alert.success { background:#E8F0E8; color:#2F402F; border:1px solid #D1E0D1; }

/* TAB */
.tabs { display:grid; grid-template-columns:1fr 1fr; gap:6px; padding:5px; margin-bottom:14px; background:var(--sage-50); border:1px solid var(--sage-100); border-radius:13px; }
.tab { min-height:44px; padding:10px; border:0; border-radius:10px; background:transparent; color:var(--sage-600); font-size:14px; font-weight:700; cursor:pointer; transition:.2s; }
.tab:hover { color:var(--sage-800); }
.tab.active { background:#fff; color:var(--sage-900); box-shadow:0 2px 8px rgba(109,140,109,.12); }
.tabs.role-tabs { grid-template-columns:repeat(var(--cols,3),1fr); margin-bottom:22px; }
.role-tab { font-size:13px; }

/* FORM */
.form-group { margin-bottom:15px; }
.form-group label { display:block; margin-bottom:7px; font-size:13px; font-weight:700; color:var(--sage-800); }
.input-box { min-height:52px; display:flex; align-items:center; padding:0 14px; border:1.5px solid var(--sage-100); border-radius:var(--radius-sm); background:var(--sage-body); transition:.2s; }
.input-box:focus-within { border-color:var(--sage-500); background:#fff; box-shadow:0 0 0 3px rgba(109,140,109,.13); }
.input-box > svg { color:var(--sage-300); margin-right:11px; flex-shrink:0; transition:.2s; }
.input-box:focus-within > svg { color:var(--sage-600); }
.input-box input { width:100%; min-width:0; height:50px; border:0; outline:0; background:transparent; color:var(--ink); font-size:14px; font-weight:500; }
.input-box input::placeholder { color:var(--sage-300); font-weight:500; }
.select-box { width:100%; min-height:52px; padding:0 14px; border:1.5px solid var(--sage-100); border-radius:var(--radius-sm); background:var(--sage-body); color:var(--ink); font-size:14px; font-weight:500; outline:0; cursor:pointer; transition:.2s; }
.select-box:focus { border-color:var(--sage-500); background:#fff; box-shadow:0 0 0 3px rgba(109,140,109,.13); }
.password-toggle { flex-shrink:0; margin-left:8px; padding:6px; border:0; background:transparent; color:var(--sage-300); cursor:pointer; display:inline-flex; border-radius:8px; }
.password-toggle:hover { color:var(--sage-600); background:var(--sage-50); }
.password-toggle .ic-off { display:none; }
.password-toggle.showing .ic-eye { display:none; }
.password-toggle.showing .ic-off { display:block; }

.form-options { display:flex; justify-content:space-between; align-items:center; gap:12px; margin:2px 0 20px; font-size:13px; }
.remember { display:flex; align-items:center; gap:8px; color:var(--muted); font-weight:600; cursor:pointer; }
.remember input { width:16px; height:16px; accent-color:var(--sage-500); cursor:pointer; }
.forgot { color:var(--sage-600); font-weight:700; }
.forgot:hover { color:var(--sage-800); }

.submit-btn { width:100%; min-height:52px; border:0; border-radius:50px; background:var(--sage-500); color:#fff; font-size:15px; font-weight:800; cursor:pointer; transition:.25s; box-shadow:0 4px 14px rgba(109,140,109,.35); }
.submit-btn:hover { background:var(--sage-600); transform:translateY(-1px); box-shadow:0 8px 20px rgba(109,140,109,.4); }
.submit-btn:active { transform:scale(.98); }

.auth-footer { text-align:center; margin:20px 0; color:var(--muted); font-size:13px; font-weight:500; }
.auth-footer button { border:0; background:transparent; color:var(--sage-600); font-weight:800; cursor:pointer; font-size:13px; margin-left:4px; }
.auth-footer button:hover { color:var(--sage-800); }
.security { border-top:1px solid var(--sage-50); padding-top:15px; display:flex; align-items:center; justify-content:center; gap:8px; color:var(--muted); font-size:12px; font-weight:600; }
.security svg { color:var(--sage-300); flex-shrink:0; }

@media(max-width:950px) {
    .main { grid-template-columns:1fr; gap:34px; padding-top:36px; }
    .hero { max-width:620px; text-align:center; margin:0 auto; }
    .hero p.lead { margin:0 auto 24px; }
    .hero-note { justify-content:center; }
    .auth-card { justify-self:center; }
}
@media(max-width:520px) {
    .navbar { padding:0; }
    .nav-inner { padding:10px 16px; }
    .brand img { width:38px; height:38px; }
    .brand-text strong { font-size:17px; }
    .main { padding:28px 16px; }
    .tabs.role-tabs { grid-template-columns:repeat(2,1fr) !important; }
    .auth-card { padding:22px 18px; border-radius:20px; }
    .form-options { flex-direction:column; align-items:flex-start; gap:10px; }
}
</style>
<link rel="stylesheet" href="assets/css/slearning-responsive.css">
</head>

<body>

<!-- NAVBAR -->

<header class="navbar">
  <div class="nav-inner">
    <a class="brand" href="index.php" aria-label="SLearning Beranda">
      <span class="brand-mark">
        <img src="assets/img/logo-slearning.png" alt="Logo SLearning" width="40" height="40">
      </span>
      <span class="brand-text"><strong>SLearning</strong><span>SMKN 7 Batam</span></span>
    </a>
    <div class="nav-actions">
      <a class="btn btn-ghost" href="index.php">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 10 9-7 9 7v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M9 22V12h6v10"/></svg>
        Beranda
      </a>
    </div>
  </div>
</header>

<!-- MAIN -->

<main class="main">

    <!-- HERO -->

    <section class="hero">

        <div class="badge">
            <span class="badge-dot"></span>
            SKAJU LEARNING &bull; SMK NEGERI 7 BATAM
        </div>

        <h1>
            SMK Negeri 7 Batam
            <br>
            Inovatif dan Berbudaya
            <br>
            <span class="hl">SMK Bisa, SMK Hebat</span>
        </h1>

        <p class="lead">
            SLearning menyatukan pembelajaran, pengumpulan tugas, dan pengelolaan kelas
            dalam satu tempat. Tanpa grup chat tercecer, tanpa deadline terlewat.
        </p>

        <div class="hero-note">
            <span>
                <span class="tick"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></span>
                Belajar lebih teratur
            </span>
            <span>
                <span class="tick"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></span>
                Pengumpulan tugas &amp; quiz
            </span>
            <span>
                <span class="tick"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></span>
                Gratis untuk warga sekolah
            </span>
        </div>

    </section>

    <!-- AUTH CARD -->

    <section class="auth-card" id="auth">

        <div class="auth-header">
            <h2 id="formTitle">Masuk ke SLearning</h2>
            <p id="formSubtitle">
                Masuk untuk melanjutkan aktivitas belajarmu.
            </p>
        </div>

        <?php if ($error): ?>
            <div class="alert error">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 8v4M12 16h.01"/></svg>
                <span><?= htmlspecialchars($error) ?></span>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert success">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="m8.5 12.5 2.5 2.5 5-5.5"/></svg>
                <span><?= htmlspecialchars($success) ?></span>
            </div>
        <?php endif; ?>

        <?php if ($dashboardMissing): ?>
            <div class="alert error">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 8v4M12 16h.01"/></svg>
                <span>Login berhasil, tetapi halaman <b><?= htmlspecialchars($dashboardMissing) ?></b> belum ada di folder proyek.
                <a href="login.php?logout=1" style="text-decoration:underline;font-weight:700;">Keluar</a></span>
            </div>
        <?php endif; ?>

        <!-- TAB PERAN -->

        <div class="tabs role-tabs" id="roleTabs">
            <button type="button" class="tab role-tab" data-role="murid" onclick="setRole('murid')">Siswa</button>
            <button type="button" class="tab role-tab" data-role="guru" onclick="setRole('guru')">Guru</button>
            <button type="button" class="tab role-tab" data-role="waka" onclick="setRole('waka')">Waka</button>
        </div>

        <!-- FORM -->

        <form method="POST" action="" id="authForm">

            <input
                type="hidden"
                name="mode"
                id="mode"
                value="<?= htmlspecialchars($mode) ?>">

            <!-- REGISTER FIELDS -->

            <div id="registerFields">

                <input type="hidden" name="jenis" id="jenis" value="<?= htmlspecialchars($initRole) ?>">

                <!-- NAMA -->

                <div class="form-group">

                    <label for="nama">Nama Lengkap</label>

                    <div class="input-box">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4-6 8-6s6.5 2 8 6"/></svg>

                        <input
                            type="text"
                            name="nama"
                            id="nama"
                            placeholder="Masukkan nama lengkap"
                            value="<?= htmlspecialchars($nama) ?>">
                    </div>

                </div>

                <!-- NIS -->

                <div class="form-group" id="nisRegisterGroup" style="display:none;">
                    <label for="nis">NIS (Nomor Induk Siswa)</label>
                    <div class="input-box">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M7 15h4"/><circle cx="9" cy="10" r="1.6"/><path d="M14 9.5h3.5M14 12.5H16"/></svg>
                        <input type="text" name="nis" id="nis" placeholder="Masukkan NIS (hanya angka)" value="<?= htmlspecialchars($nis) ?>" autocomplete="off" inputmode="numeric" pattern="[0-9]{3,30}" maxlength="30" title="NIS hanya boleh berisi angka" oninput="this.value=this.value.replace(/[^0-9]/g,'')">
                    </div>
                </div>

                <div class="form-group" id="jurusanRegisterGroup" style="display:none;">
                    <label for="jurusan">Jurusan</label>
                    <select name="jurusan" id="jurusan" class="select-box">
                        <option value="">-- Pilih jurusan --</option>
                        <?php foreach ($jurusanList as $j): ?>
                            <option value="<?= htmlspecialchars($j) ?>" <?= $jurusan === $j ? "selected" : "" ?>><?= htmlspecialchars($j) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group" id="registerUsernameGroup">
                    <label for="register_username">Username</label>
                    <div class="input-box">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M16 8v5a3 3 0 0 0 6 0v-1a10 10 0 1 0-4 8"/></svg>
                        <input type="text" name="register_username" id="register_username" placeholder="Masukkan username" autocomplete="username" value="<?= htmlspecialchars($username) ?>">
                    </div>
                </div>

                <div class="form-group" id="emailGroup">

                    <label for="email">Gmail / Email</label>

                    <div class="input-box">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/></svg>

                        <input
                            type="email"
                            name="email"
                            id="email"
                            placeholder="nama@gmail.com"
                            autocomplete="email"
                            oninput="limitEmailCom(this)"
                            value="<?= htmlspecialchars($email) ?>">
                    </div>

                </div>

            </div>

            <input type="hidden" name="login_type" id="login_type" value="<?= htmlspecialchars($initRole) ?>">

            <div class="form-group" id="loginNamaGroup">
                <label for="login_nama">Nama Lengkap atau NIS</label>
                <div class="input-box">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4-6 8-6s6.5 2 8 6"/></svg>
                    <input type="text" name="login_nama" id="login_nama" placeholder="Masukkan nama lengkap atau NIS" value="<?= htmlspecialchars($loginNama) ?>" autocomplete="username" maxlength="100" oninput="this.value=this.value.replace(/[^A-Za-z0-9 \.\'\,\-]/g,'')">
                </div>
            </div>

            <div class="form-group" id="loginUsernameGroup">
                <label for="login_username" id="usernameLabel">Username</label>
                <div class="input-box">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M16 8v5a3 3 0 0 0 6 0v-1a10 10 0 1 0-4 8"/></svg>
                    <input type="text" name="username" id="login_username" placeholder="Masukkan username" autocomplete="username" value="<?= htmlspecialchars($username) ?>">
                </div>
            </div>

            <!-- PASSWORD -->

            <div class="form-group">

                <label for="password">Password</label>

                <div class="input-box">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>

                    <input
                        type="password"
                        name="password"
                        id="password"
                        placeholder="Masukkan password"
                        required>

                    <button
                        type="button"
                        class="password-toggle"
                        id="toggle_password"
                        onclick="togglePassword('password')"
                        aria-label="Tampilkan atau sembunyikan password">
                        <svg class="ic-eye" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/></svg>
                        <svg class="ic-off" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.6 10.6 0 0 1 12 19c-6.5 0-10-7-10-7a17.6 17.6 0 0 1 4.06-4.94M9.9 5.1A10.4 10.4 0 0 1 12 5c6.5 0 10 7 10 7a17.7 17.7 0 0 1-2.16 3.19M9.9 9.9a3 3 0 0 0 4.2 4.2"/><path d="m2 2 20 20"/></svg>
                    </button>
                </div>

            </div>

            <!-- CONFIRM PASSWORD -->

            <div class="form-group" id="confirmGroup">

                <label for="confirm_password">Konfirmasi Password</label>

                <div class="input-box">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>

                    <input
                        type="password"
                        name="confirm_password"
                        id="confirm_password"
                        placeholder="Ulangi password">

                    <button
                        type="button"
                        class="password-toggle"
                        id="toggle_confirm_password"
                        onclick="togglePassword('confirm_password')"
                        aria-label="Tampilkan atau sembunyikan password">
                        <svg class="ic-eye" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/></svg>
                        <svg class="ic-off" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.6 10.6 0 0 1 12 19c-6.5 0-10-7-10-7a17.6 17.6 0 0 1 4.06-4.94M9.9 5.1A10.4 10.4 0 0 1 12 5c6.5 0 10 7 10 7a17.7 17.7 0 0 1-2.16 3.19M9.9 9.9a3 3 0 0 0 4.2 4.2"/><path d="m2 2 20 20"/></svg>
                    </button>
                </div>

            </div>

            <!-- LOGIN OPTIONS -->

            <div class="form-options" id="loginOptions">

                <label class="remember">
                    <input type="checkbox" name="remember" value="1" <?= isset($_COOKIE["slearning_remember"]) ? "checked" : "" ?>>
                    Ingat saya
                </label>

                <a href="#" class="forgot">
                    Lupa password?
                </a>

            </div>

            <!-- SUBMIT -->

            <button
                type="submit"
                class="submit-btn"
                id="submitBtn">

                Masuk

            </button>

        </form>

        <!-- FOOTER -->

        <div class="auth-footer">
            <div id="footerNormal">
                <span id="footerText">Belum punya akun?</span>
                <button type="button" id="footerButton" onclick="setMode(currentMode === 'register' ? 'login' : 'register')">Daftar gratis</button>
            </div>
            <div id="footerAdmin" style="display:none;">
                Akun Petugas/Admin dibuat oleh pengelola sistem, jadi tidak ada pendaftaran untuk peran ini.
            </div>
        </div>

        <div class="security">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-3.5 8-10V5l-8-3-8 3v7c0 6.5 8 10 8 10z"/><path d="m9 11.5 2 2 4-4.5"/></svg>
            Akses khusus warga SMK Negeri 7 Batam
        </div>

    </section>

</main>

<script>
let currentMode = <?= json_encode($mode) ?>;
let currentRole = <?= json_encode($initRole) ?>;

function setRole(role) {
    if (role === "admin" || (currentMode === "register" && role === "waka")) role = "murid";
    currentRole = role;
    document.getElementById("jenis").value = role;
    document.getElementById("login_type").value = role;
    document.querySelectorAll(".role-tab").forEach(btn => btn.classList.toggle("active", btn.dataset.role === role));
    const isAdmin = role === "admin";
    document.getElementById("footerNormal").style.display = isAdmin ? "none" : "block";
    document.getElementById("footerAdmin").style.display = isAdmin ? "block" : "none";
    document.getElementById("login_username").placeholder = isAdmin ? "Username petugas / admin" : "Masukkan username";
    updateRegistrationFields();
    updateLoginFields();
}

function setMode(mode) {
    currentMode = mode;
    const isRegister = mode === "register";
    document.getElementById("mode").value = mode;
    document.getElementById("formTitle").textContent = isRegister ? "Buat Akun SLearning" : "Masuk ke SLearning";
    document.getElementById("formSubtitle").textContent = isRegister ? "Pilih jenis akun, lalu lengkapi data berikut." : "Masuk untuk melanjutkan aktivitas belajarmu.";
    document.getElementById("registerFields").style.display = isRegister ? "block" : "none";
    document.getElementById("confirmGroup").style.display = isRegister ? "block" : "none";
    document.getElementById("loginOptions").style.display = isRegister ? "none" : "flex";
    document.getElementById("confirm_password").required = isRegister;
    document.getElementById("submitBtn").textContent = isRegister ? "Buat Akun" : "Masuk";
    document.getElementById("footerText").textContent = isRegister ? "Sudah punya akun?" : "Belum punya akun?";
    document.getElementById("footerButton").textContent = isRegister ? "Masuk di sini" : "Daftar gratis";
    document.getElementById("password").autocomplete = isRegister ? "new-password" : "current-password";
    // Tab Petugas/Admin dihapus; tab Waka disembunyikan saat daftar.
    document.querySelector('.role-tab[data-role="waka"]').style.display = isRegister ? "none" : "";
    document.getElementById("roleTabs").style.setProperty("--cols", isRegister ? 2 : 3);
    setRole(currentRole);
}

function updateRegistrationFields() {
    const isMurid = currentRole === "murid";
    const isRegister = currentMode === "register";
    document.getElementById("nisRegisterGroup").style.display = isRegister && isMurid ? "block" : "none";
    document.getElementById("jurusanRegisterGroup").style.display = isRegister && isMurid ? "block" : "none";
    document.getElementById("jurusan").required = isRegister && isMurid;
    document.getElementById("emailGroup").style.display = isRegister && !isMurid ? "block" : "none";
    document.getElementById("registerUsernameGroup").style.display = isRegister && !isMurid ? "block" : "none";
    document.getElementById("nis").required = isRegister && isMurid;
    document.getElementById("email").required = isRegister && !isMurid;
    document.getElementById("register_username").required = isRegister && !isMurid;
}

function updateLoginFields() {
    const student = currentRole === "murid";
    const isLogin = currentMode === "login";
    document.getElementById("loginNamaGroup").style.display = isLogin && student ? "block" : "none";
    document.getElementById("loginUsernameGroup").style.display = isLogin && !student ? "block" : "none";
    document.getElementById("login_nama").required = isLogin && student;
    document.getElementById("login_username").required = isLogin && !student;
}

// Email berhenti bisa diketik setelah domain berakhir di ".com" (spasi juga dibuang).
function limitEmailCom(input) {
    let v = input.value.replace(/\s/g, "");
    const m = v.match(/^[^@]+@[^@]*?\.com/i);
    if (m) v = m[0];
    if (input.value !== v) input.value = v;
}

function togglePassword(id) {
    const input = document.getElementById(id);
    const btn = document.getElementById("toggle_" + id);
    input.type = input.type === "password" ? "text" : "password";
    if (btn) btn.classList.toggle("showing", input.type === "text");
}
setMode(currentMode);
</script>

<script src="assets/js/sl-dialog.js"></script>
</body>
</html>
