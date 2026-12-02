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
        if (is_file(__DIR__ . "/" . $dest)) { header("Location: " . $dest); exit; }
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
        // Kolom "Username" dipakai semua peran; untuk murid isinya NIS atau nama lengkap.
        $loginNama = trim($_POST["login_nama"] ?? ($_POST["username"] ?? ""));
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
                    if (is_file(__DIR__ . "/" . $dest)) { header("Location: " . $dest); exit; }
                    $dashboardMissing = $dest;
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
<title>SLearning | Masuk & Daftar</title>
<link rel="icon" type="image/png" href="assets/img/logo-slearning.png">

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>
:root {
    --nav-yellow: #FFF8D6;
    --nav-yellow-dark: #F2E7B5;
    --bg: #F4F7F5;
    --sage-50: #E8F0E8;
    --sage-100: #D1E0D1;
    --sage-300: #9FBA9F;
    --sage-500: #6D8C6D;
    --sage-600: #577357;
    --sage-800: #2F402F;
    --sage-900: #1D261D;
    --line: #DCE7DC;
    --muted: #687968;
    --hl: #F6E9A8;
    --radius-sm: 14px;
    --radius-md: 20px;
    --radius-lg: 28px;
}
* { margin: 0; padding: 0; box-sizing: border-box; }
html { scroll-behavior: smooth; }
body {
    min-height: 100vh;
    color: var(--sage-900);
    font-family: 'Plus Jakarta Sans', 'Segoe UI', system-ui, -apple-system, Arial, sans-serif;
    -webkit-font-smoothing: antialiased;
    background:
        radial-gradient(circle at 12% 8%, rgba(255, 248, 214, .75), transparent 34%),
        radial-gradient(circle at 92% 92%, rgba(209, 224, 209, .55), transparent 36%),
        var(--bg);
}
button, input, select { font: inherit; }
a { color: inherit; text-decoration: none; }
svg { display: block; }

/* ================= NAVBAR ================= */
.navbar {
    position: sticky; top: 0; z-index: 20;
    background: linear-gradient(180deg, var(--nav-yellow) 0%, #FFFDF6 100%);
    border-bottom: 1px solid var(--nav-yellow-dark);
    box-shadow: 0 2px 12px rgba(0, 0, 0, .03);
}
.nav-inner { max-width: 1200px; margin: 0 auto; padding: 14px 32px; display: flex; align-items: center; justify-content: space-between; gap: 24px; }
.logo { display: flex; align-items: center; gap: 12px; }
.logo img { width: 52px; height: 52px; object-fit: contain; }
.logo-text strong { display: block; font-size: 22px; font-weight: 800; letter-spacing: -.04em; color: var(--sage-800); line-height: 1.1; }
.logo-text span { display: block; margin-top: 3px; font-size: 12px; font-weight: 500; color: var(--sage-600); }
.nav-links { display: flex; align-items: center; gap: 30px; }
.nav-links a.link { font-size: 14px; font-weight: 600; color: var(--sage-600); transition: color .2s; }
.nav-links a.link:hover { color: var(--sage-900); }
.nav-actions { display: flex; align-items: center; gap: 12px; margin-left: 6px; }
.pill { white-space: nowrap; display: inline-flex; align-items: center; justify-content: center; gap: 8px; border-radius: 999px; font-weight: 700; font-size: 14px; cursor: pointer; transition: transform .2s, box-shadow .2s, background .2s; border: 0; }
.pill:hover { transform: translateY(-1px); }
.pill-outline { padding: 11px 28px; background: #fff; color: var(--sage-900); border: 2px solid var(--sage-600); box-shadow: 0 0 0 3px rgba(255, 255, 255, .8); }
.pill-fill { padding: 13px 26px; background: var(--sage-500); color: #fff; box-shadow: 0 8px 18px rgba(87, 115, 87, .25); }
.pill-fill:hover { background: var(--sage-600); }
.pill-light { padding: 13px 26px; background: #fff; color: var(--sage-900); border: 1px solid var(--line); }
.pill svg { width: 16px; height: 16px; }

/* ================= HERO ================= */
.main { max-width: 1200px; margin: 0 auto; padding: 56px 32px 72px; }
.hero-grid { display: grid; grid-template-columns: minmax(0, 1.05fr) minmax(0, .95fr); gap: 56px; align-items: start; }
.hero { padding-top: 36px; }
.badge { display: inline-flex; align-items: center; gap: 10px; padding: 10px 18px; background: var(--sage-50); border: 1px solid var(--sage-100); border-radius: 999px; font-size: 12px; font-weight: 800; letter-spacing: .07em; color: var(--sage-800); }
.badge i { width: 14px; height: 14px; border-radius: 50%; background: var(--sage-500); box-shadow: 0 0 0 4px var(--sage-100); }
.hero h1 { margin: 26px 0 22px; font-size: clamp(34px, 4.3vw, 56px); line-height: 1.07; font-weight: 800; letter-spacing: -.045em; color: var(--sage-800); }
.hero h1 mark { white-space: nowrap; background: linear-gradient(transparent 62%, var(--hl) 62%); color: inherit; padding: 0 6px; margin: 0 -6px; }
.hero p.lead { max-width: 520px; font-size: 18px; line-height: 1.7; color: var(--sage-600); }
.hero p.lead strong { color: var(--sage-800); font-weight: 700; }
.hero-cta { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 30px; }
.checks { display: flex; flex-wrap: wrap; gap: 12px 22px; margin-top: 26px; font-size: 13px; font-weight: 500; color: var(--sage-600); }
.checks span { display: inline-flex; align-items: center; gap: 8px; }
.checks svg { width: 16px; height: 16px; color: var(--sage-500); }

/* ================= AUTH CARD (gaya window) ================= */
.auth-card { width: 100%; max-width: 520px; justify-self: end; background: #fff; border: 1px solid var(--line); border-radius: var(--radius-lg); box-shadow: 0 28px 60px rgba(87, 115, 87, .16); overflow: hidden; }
.auth-bar { display: flex; align-items: center; gap: 8px; padding: 16px 22px; background: linear-gradient(180deg, var(--nav-yellow), #FFFBEA); border-bottom: 1px solid var(--nav-yellow-dark); }
.auth-bar i { width: 12px; height: 12px; border-radius: 50%; }
.auth-bar i:nth-child(1) { background: #FF5F57; }
.auth-bar i:nth-child(2) { background: #FEBC2E; }
.auth-bar i:nth-child(3) { background: #28C840; }
.auth-bar span { margin-left: 8px; font-size: 13px; font-weight: 600; color: var(--sage-800); }
.auth-body { padding: 30px 30px 24px; }
.auth-header h2 { font-size: 26px; font-weight: 800; letter-spacing: -.035em; color: var(--sage-800); margin-bottom: 6px; }
.auth-header p { font-size: 14px; line-height: 1.6; color: var(--muted); margin-bottom: 22px; }

.alert { padding: 12px 14px; margin-bottom: 16px; border-radius: 12px; font-size: 13px; line-height: 1.5; font-weight: 500; }
.alert.error { background: #FFF0ED; color: #A43B30; border: 1px solid #EFC5BE; }
.alert.success { background: #EAF6E8; color: #2F6B34; border: 1px solid #BFDDBA; }

.form-group { margin-bottom: 16px; }
.form-group label { display: block; margin-bottom: 8px; font-size: 13px; font-weight: 700; color: var(--sage-800); }
.field { position: relative; }
.field .ico { position: absolute; left: 15px; top: 50%; transform: translateY(-50%); width: 18px; height: 18px; color: var(--sage-500); pointer-events: none; }
.field input, .field select {
    width: 100%; height: 52px; padding: 0 16px 0 46px;
    border: 1.5px solid var(--line); border-radius: var(--radius-sm);
    background: #F9FBF9; color: var(--sage-900); font-size: 14px; font-weight: 500; outline: 0; transition: border-color .2s, box-shadow .2s, background .2s;
}
.field input::placeholder { color: #9AAB9A; font-weight: 400; }
.field input:focus, .field select:focus { border-color: var(--sage-500); background: #fff; box-shadow: 0 0 0 4px rgba(109, 140, 109, .14); }
.field select { appearance: none; -webkit-appearance: none; cursor: pointer; padding-right: 44px; background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23577357' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E"); background-repeat: no-repeat; background-position: right 16px center; background-size: 16px; }
.field.has-toggle input { padding-right: 48px; }
.toggle { position: absolute; right: 8px; top: 50%; transform: translateY(-50%); width: 36px; height: 36px; display: grid; place-items: center; border: 0; background: transparent; color: var(--sage-500); border-radius: 10px; cursor: pointer; transition: background .2s, color .2s; }
.toggle:hover { background: var(--sage-50); color: var(--sage-800); }
.toggle svg { width: 18px; height: 18px; }

.form-options { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin: 4px 0 20px; font-size: 13px; }
.remember { display: flex; align-items: center; gap: 8px; color: var(--muted); font-weight: 500; cursor: pointer; }
.remember input { width: 16px; height: 16px; accent-color: var(--sage-600); }
.forgot { color: var(--sage-600); font-weight: 700; }
.forgot:hover { color: var(--sage-900); }
.submit-btn { width: 100%; height: 54px; border: 0; border-radius: 999px; background: var(--sage-500); color: #fff; font-size: 15px; font-weight: 800; cursor: pointer; transition: transform .2s, background .2s, box-shadow .2s; box-shadow: 0 10px 22px rgba(87, 115, 87, .26); }
.submit-btn:hover { background: var(--sage-600); transform: translateY(-1px); }
.auth-footer { text-align: center; margin: 22px 0 0; font-size: 13px; color: var(--muted); font-weight: 500; }
.auth-footer button { border: 0; background: transparent; color: var(--sage-600); font-weight: 800; cursor: pointer; font-size: 13px; margin-left: 4px; }
.auth-footer button:hover { color: var(--sage-900); }
.security { display: flex; align-items: center; justify-content: center; gap: 8px; margin-top: 20px; padding-top: 18px; border-top: 1px solid var(--line); font-size: 12px; font-weight: 500; color: var(--muted); }
.security svg { width: 15px; height: 15px; color: var(--sage-500); }

/* ================= STATS ================= */
.stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 22px; margin-top: 64px; }
.stat { padding: 30px 16px; text-align: center; background: #fff; border: 1px solid var(--line); border-radius: var(--radius-md); box-shadow: 0 8px 24px rgba(109, 140, 109, .07); }
.stat strong { display: block; font-size: 38px; font-weight: 800; letter-spacing: -.04em; color: var(--sage-800); }
.stat span { display: block; margin-top: 6px; font-size: 14px; font-weight: 500; color: var(--sage-600); }

/* ================= RESPONSIVE ================= */
@media (max-width: 1020px) {
    .hero-grid { grid-template-columns: 1fr; gap: 40px; }
    .auth-card { justify-self: center; }
    .stats { grid-template-columns: repeat(2, 1fr); }
}
@media (max-width: 860px) {
    .nav-links a.link { display: none; }
}
@media (max-width: 560px) {
    .nav-inner { padding: 12px 16px; gap: 10px; }
    .logo { gap: 8px; }
    .logo img { width: 38px; height: 38px; }
    .logo-text strong { font-size: 18px; }
    .nav-links { gap: 0; }
    .logo-text span { display: none; }
    .pill-outline { padding: 8px 14px; }
    .nav-actions { gap: 8px; margin-left: 0; }
    .nav-actions .pill { font-size: 13px; }
    .nav-actions .pill-fill { padding: 10px 14px; }
    .hero { padding-top: 0; }
    .main { padding: 36px 18px 56px; }
    .auth-body { padding: 24px 20px 20px; }
    .hero p.lead { font-size: 16px; }
    .stats { gap: 14px; margin-top: 44px; }
    .stat strong { font-size: 30px; }
}
</style>
</head>

<body>

<!-- NAVBAR -->

<header class="navbar">
    <div class="nav-inner">

        <a href="index.php" class="logo">
            <img src="assets/img/logo-slearning.png" alt="Logo SLearning">
            <div class="logo-text">
                <strong>SLearning</strong>
                <span>SKAJU Learning • SMKN 7</span>
            </div>
        </a>

        <nav class="nav-links">
            <a class="link" href="index.php#fitur">Fitur</a>
            <a class="link" href="index.php#jurusan">Jurusan</a>
            <a class="link" href="index.php#cara-kerja">Cara Kerja</a>
            <a class="link" href="index.php#kontak">Kontak</a>

            <div class="nav-actions">
                <a href="#auth" class="pill pill-outline" onclick="setMode('login')">Masuk</a>
                <a href="#auth" class="pill pill-fill" onclick="setMode('register')">Daftar Gratis</a>
            </div>
        </nav>

    </div>
</header>

<!-- MAIN -->

<main class="main">

    <div class="hero-grid">

        <!-- HERO -->

        <section class="hero">

            <div class="badge"><i></i> SKAJU LEARNING • SMK NEGERI 7 BATAM</div>

            <h1>Belajar lebih cepat.<br>Kumpul <mark>tepat waktu.</mark></h1>

            <p class="lead">
                SLearning menyatukan <strong>Quiziz</strong> dan <strong>pengumpulan tugas</strong>
                dalam satu tempat. Tanpa grup chat tercecer, tanpa deadline terlewat.
            </p>

            <div class="hero-cta">
                <a href="#auth" class="pill pill-fill" onclick="setMode('register')">
                    Mulai Belajar
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                </a>
                <a href="index.php#fitur" class="pill pill-light">Lihat Fitur</a>
            </div>

            <div class="checks">
                <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5L20 7"/></svg>1.280 siswa aktif</span>
                <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5L20 7"/></svg>6 program keahlian</span>
                <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5L20 7"/></svg>Gratis untuk warga sekolah</span>
            </div>

        </section>

        <!-- AUTHENTICATION CARD -->

        <section class="auth-card" id="auth">

            <div class="auth-bar">
                <i></i><i></i><i></i>
                <span>slearning.smkn7 — masuk</span>
            </div>

            <div class="auth-body">

                <div class="auth-header">
                    <h2 id="formTitle">Masuk ke SLearning</h2>
                    <p id="formSubtitle">Masukkan username dan password, lalu pilih peran login.</p>
                </div>

                <?php if ($error): ?>
                    <div class="alert error"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <div class="alert success"><?= htmlspecialchars($success) ?></div>
                <?php endif; ?>

                <?php if ($dashboardMissing): ?>
                    <div class="alert error">
                        Login berhasil, tetapi halaman <b><?= htmlspecialchars($dashboardMissing) ?></b> belum ada di folder proyek.
                        <a href="login.php?logout=1" style="text-decoration:underline;font-weight:700;">Keluar</a>
                    </div>
                <?php endif; ?>

                <!-- FORM -->

                <form method="POST" action="" id="authForm">

                    <input type="hidden" name="mode" id="mode" value="<?= htmlspecialchars($mode) ?>">

                    <!-- REGISTER FIELDS -->

                    <div id="registerFields">

                        <input type="hidden" name="jenis" id="jenis" value="<?= htmlspecialchars($initRole) ?>">

                        <!-- DAFTAR SEBAGAI -->

                        <div class="form-group" id="registerRoleGroup">
                            <label for="registerRoleSelect">Daftar sebagai</label>
                            <div class="field">
                                <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
                                <select id="registerRoleSelect" onchange="setRole(this.value)">
                                    <option value="murid">Murid</option>
                                    <option value="guru">Guru</option>
                                </select>
                            </div>
                        </div>

                        <!-- NAMA -->

                        <div class="form-group">
                            <label for="nama">Nama Lengkap</label>
                            <div class="field">
                                <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
                                <input type="text" name="nama" id="nama" placeholder="Masukkan nama lengkap" value="<?= htmlspecialchars($nama) ?>">
                            </div>
                        </div>

                        <!-- NIS -->

                        <div class="form-group" id="nisRegisterGroup" style="display:none;">
                            <label for="nis">NIS (Nomor Induk Siswa)</label>
                            <div class="field">
                                <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M7 10h4M7 14h6"/></svg>
                                <input type="text" name="nis" id="nis" placeholder="Masukkan NIS (hanya angka)" value="<?= htmlspecialchars($nis) ?>" autocomplete="off" inputmode="numeric" pattern="[0-9]{3,30}" maxlength="30" title="NIS hanya boleh berisi angka" oninput="this.value=this.value.replace(/[^0-9]/g,'')">
                            </div>
                        </div>

                        <!-- JURUSAN -->

                        <div class="form-group" id="jurusanRegisterGroup" style="display:none;">
                            <label for="jurusan">Jurusan</label>
                            <div class="field">
                                <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1 0-5H20"/></svg>
                                <select name="jurusan" id="jurusan">
                                    <option value="">-- Pilih jurusan --</option>
                                    <?php foreach ($jurusanList as $j): ?>
                                        <option value="<?= htmlspecialchars($j) ?>" <?= $jurusan === $j ? "selected" : "" ?>><?= htmlspecialchars($j) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <!-- USERNAME (guru) -->

                        <div class="form-group" id="registerUsernameGroup">
                            <label for="register_username">Username</label>
                            <div class="field">
                                <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
                                <input type="text" name="register_username" id="register_username" placeholder="Masukkan username" autocomplete="username" value="<?= htmlspecialchars($username) ?>">
                            </div>
                        </div>

                        <!-- EMAIL (guru) -->

                        <div class="form-group" id="emailGroup">
                            <label for="email">Gmail / Email</label>
                            <div class="field">
                                <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                                <input type="email" name="email" id="email" placeholder="nama@gmail.com" autocomplete="email" oninput="limitEmailCom(this)" value="<?= htmlspecialchars($email) ?>">
                            </div>
                        </div>

                    </div>

                    <input type="hidden" name="login_type" id="login_type" value="<?= htmlspecialchars($initRole) ?>">

                    <!-- USERNAME (masuk) -->

                    <div class="form-group" id="loginUsernameGroup">
                        <label for="login_username" id="usernameLabel">Username</label>
                        <div class="field">
                            <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
                            <input type="text" name="username" id="login_username" placeholder="Masukkan username" autocomplete="username" value="<?= htmlspecialchars($mode === 'login' && $username === '' ? $loginNama : $username) ?>">
                        </div>
                    </div>

                    <!-- PASSWORD -->

                    <div class="form-group">
                        <label for="password">Password</label>
                        <div class="field has-toggle">
                            <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
                            <input type="password" name="password" id="password" placeholder="Masukkan password" required>
                            <button type="button" class="toggle" onclick="togglePassword('password')" aria-label="Tampilkan password">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                            </button>
                        </div>
                    </div>

                    <!-- CONFIRM PASSWORD -->

                    <div class="form-group" id="confirmGroup">
                        <label for="confirm_password">Konfirmasi Password</label>
                        <div class="field has-toggle">
                            <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
                            <input type="password" name="confirm_password" id="confirm_password" placeholder="Ulangi password">
                            <button type="button" class="toggle" onclick="togglePassword('confirm_password')" aria-label="Tampilkan konfirmasi password">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                            </button>
                        </div>
                    </div>

                    <!-- LOGIN SEBAGAI -->

                    <div class="form-group" id="loginRoleGroup">
                        <label for="loginRoleSelect">Login sebagai</label>
                        <div class="field">
                            <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
                            <select id="loginRoleSelect" onchange="setRole(this.value)">
                                <option value="waka">Waka</option>
                                <option value="guru">Guru</option>
                                <option value="murid">Murid</option>
                            </select>
                        </div>
                    </div>

                    <!-- LOGIN OPTIONS -->

                    <div class="form-options" id="loginOptions">
                        <label class="remember">
                            <input type="checkbox" name="remember" value="1" <?= isset($_COOKIE["slearning_remember"]) ? "checked" : "" ?>>
                            Ingat saya
                        </label>
                        <a href="#" class="forgot">Lupa password?</a>
                    </div>

                    <!-- SUBMIT -->

                    <button type="submit" class="submit-btn" id="submitBtn">Masuk</button>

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
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 4 6v6c0 4.5 3.2 8 8 9 4.8-1 8-4.5 8-9V6z"/><path d="m9 12 2 2 4-4"/></svg>
                    Akses khusus warga SMK Negeri 7 Batam
                </div>

            </div>

        </section>

    </div>

    <!-- STATISTIK -->

    <section class="stats">
        <div class="stat"><strong>1.280</strong><span>Peserta Didik</span></div>
        <div class="stat"><strong>6</strong><span>Program Keahlian</span></div>
        <div class="stat"><strong>2</strong><span>Fitur Inti: Quiziz &amp; Tugas</span></div>
        <div class="stat"><strong>100%</strong><span>Gratis Warga SKAJU</span></div>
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
    document.getElementById("loginRoleSelect").value = role;
    document.getElementById("registerRoleSelect").value = role;
    const isAdmin = role === "admin";
    document.getElementById("footerNormal").style.display = isAdmin ? "none" : "block";
    document.getElementById("footerAdmin").style.display = isAdmin ? "block" : "none";
    document.getElementById("login_username").placeholder = role === "murid" ? "Username (murid: NIS atau nama lengkap)" : "Masukkan username";
    updateRegistrationFields();
    updateLoginFields();
}

function setMode(mode) {
    currentMode = mode;
    const isRegister = mode === "register";
    document.getElementById("mode").value = mode;
    document.getElementById("formTitle").textContent = isRegister ? "Buat akun SLearning" : "Masuk ke SLearning";
    document.getElementById("formSubtitle").textContent = isRegister ? "Pilih jenis akun, lalu lengkapi data berikut." : "Masukkan username dan password, lalu pilih peran login.";
    document.querySelector(".auth-bar span").textContent = isRegister ? "slearning.smkn7 — daftar" : "slearning.smkn7 — masuk";
    document.getElementById("registerFields").style.display = isRegister ? "block" : "none";
    document.getElementById("confirmGroup").style.display = isRegister ? "block" : "none";
    document.getElementById("loginOptions").style.display = isRegister ? "none" : "flex";
    document.getElementById("confirm_password").required = isRegister;
    document.getElementById("submitBtn").textContent = isRegister ? "Daftar Sekarang →" : "Masuk";
    document.getElementById("footerText").textContent = isRegister ? "Sudah punya akun?" : "Belum punya akun?";
    document.getElementById("footerButton").textContent = isRegister ? "Masuk di sini" : "Daftar gratis";
    document.getElementById("password").autocomplete = isRegister ? "new-password" : "current-password";
    // Waka tidak bisa mendaftar lewat form (pilihan peran daftar hanya Murid/Guru).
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
    const isLogin = currentMode === "login";
    document.getElementById("loginUsernameGroup").style.display = isLogin ? "block" : "none";
    document.getElementById("loginRoleGroup").style.display = isLogin ? "block" : "none";
    document.getElementById("login_username").required = isLogin;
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
    input.type = input.type === "password" ? "text" : "password";
}
setMode(currentMode);
</script>

</body>
</html>
