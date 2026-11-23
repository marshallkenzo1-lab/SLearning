<?php
/**
 * SLearning - Dashboard Murid
 * Versi Terintegrasi dengan Dashboard Guru (Absensi Berbasis Waktu, Nilai & Feedback Tugas, Quiz, & Lapor Waka)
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
    die('Koneksi database $koneksi tidak ditemukan. Pastikan file koneksi.php tersedia.');
}
mysqli_set_charset($koneksi, 'utf8mb4');

if (is_file(__DIR__ . '/config/helpers.php')) {
    require_once __DIR__ . '/config/helpers.php';
}

if (!function_exists('e')) {
    function e($value): string {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}
if (!function_exists('tanggal_id')) {
    function tanggal_id($tanggal, $jam = true): string {
        if (!$tanggal) return '-';
        $waktu = strtotime($tanggal);
        if (!$waktu) return e($tanggal);
        $bulan = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
        $hasil = date('j', $waktu).' '.$bulan[(int)date('n', $waktu)].' '.date('Y', $waktu);
        return $jam ? $hasil.' '.date('H:i', $waktu) : $hasil;
    }
}
if (!function_exists('flash_murid')) {
    function flash_murid(string $pesan, string $tipe = 'success', string $judul = 'Informasi'): void {
        $_SESSION['flash_murid'] = ['pesan'=>$pesan, 'tipe'=>$tipe, 'judul'=>$judul];
    }
}
if (!function_exists('stmt_row')) {
    function stmt_row(mysqli $db, string $sql, string $types = '', array $params = []): ?array {
        $stmt = mysqli_prepare($db, $sql);
        if (!$stmt) return null;
        if ($types !== '') mysqli_stmt_bind_param($stmt, $types, ...$params);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $row = $result ? mysqli_fetch_assoc($result) : null;
        mysqli_stmt_close($stmt);
        return $row ?: null;
    }
}
if (!function_exists('stmt_rows')) {
    function stmt_rows(mysqli $db, string $sql, string $types = '', array $params = []): array {
        $stmt = mysqli_prepare($db, $sql);
        if (!$stmt) return [];
        if ($types !== '') mysqli_stmt_bind_param($stmt, $types, ...$params);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $rows = [];
        if ($result) while ($row = mysqli_fetch_assoc($result)) $rows[] = $row;
        mysqli_stmt_close($stmt);
        return $rows;
    }
}

// HELPER SVG ICON (PERBAIKAN FUNGSI YANG HILANG)
if (!function_exists('svg_icon')) {
    function svg_icon(string $name, int $size = 20, float $stroke = 2.0): string {
        $icons = [
            'megaphone' => '<svg width="'.$size.'" height="'.$size.'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="'.$stroke.'" stroke-linecap="round" stroke-linejoin="round"><path d="m3 11 18-5v12L3 14v-3z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/></svg>',
            'flag' => '<svg width="'.$size.'" height="'.$size.'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="'.$stroke.'" stroke-linecap="round" stroke-linejoin="round"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/><line x1="4" y1="22" x2="4" y2="15"/></svg>',
            'smile' => '<svg width="'.$size.'" height="'.$size.'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="'.$stroke.'" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M8 14s1.5 2 4 2 4-2 4-2"/><line x1="9" y1="9" x2="9.01" y2="9"/><line x1="15" y1="9" x2="15.01" y2="9"/></svg>',
            'clipboard' => '<svg width="'.$size.'" height="'.$size.'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="'.$stroke.'" stroke-linecap="round" stroke-linejoin="round"><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="8" height="4" rx="1" ry="1"/></svg>',
            'game' => '<svg width="'.$size.'" height="'.$size.'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="'.$stroke.'" stroke-linecap="round" stroke-linejoin="round"><line x1="6" y1="12" x2="10" y2="12"/><line x1="8" y1="10" x2="8" y2="14"/><circle cx="15" cy="13" r="1"/><circle cx="18" cy="11" r="1"/><rect x="2" y="6" width="20" height="12" rx="6"/></svg>',
            'graduation' => '<svg width="'.$size.'" height="'.$size.'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="'.$stroke.'" stroke-linecap="round" stroke-linejoin="round"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>'
        ];
        return $icons[$name] ?? '';
    }
}

// HELPER SINKRONISASI OTOMATIS ALPHA SESI ABSENSI KADALUARSA (SINKRON DENGAN GURU.PHP)
if (!function_exists('sinkronkanOtomatisAlpha')) {
    function sinkronkanOtomatisAlpha(mysqli $koneksi, ?int $kelas_id = null): void {
        $now = date('Y-m-d H:i:s');
        $sqlSesi = "SELECT id, kelas_id FROM absensi WHERE CONCAT(tanggal, ' ', jam_selesai) < '$now'";
        if ($kelas_id) {
            $sqlSesi .= " AND kelas_id = " . (int)$kelas_id;
        }
        $qSesi = mysqli_query($koneksi, $sqlSesi);
        if ($qSesi) {
            while ($ss = mysqli_fetch_assoc($qSesi)) {
                $aid = (int)$ss['id'];
                $kid = (int)$ss['kelas_id'];
                $qM = mysqli_query($koneksi, "SELECT ak.user_id FROM anggota_kelas ak LEFT JOIN absensi_hadir ah ON ah.absensi_id = $aid AND ah.user_id = ak.user_id WHERE ak.kelas_id = $kid AND COALESCE(ak.status, 'disetujui') = 'disetujui' AND ah.id IS NULL");
                if ($qM) {
                    while ($m = mysqli_fetch_assoc($qM)) {
                        $mid = (int)$m['user_id'];
                        mysqli_query($koneksi, "INSERT IGNORE INTO absensi_hadir (absensi_id, user_id, status) VALUES ($aid, $mid, 'alpa')");
                    }
                }
            }
        }
    }
}

// Jalankan otomatis sync alpha setiap kali murid memuat halaman
sinkronkanOtomatisAlpha($koneksi);

/* =========================
   AUTENTIKASI
   ========================= */
if (empty($_SESSION['user_id'])) {
    if (isset($_GET['gabung'])) {
        $_SESSION['kode_gabung_pending'] = strtoupper(trim((string)$_GET['gabung']));
    }
    header('Location: login.php');
    exit;
}
if (($_SESSION['jenis'] ?? '') === 'guru') { header('Location: guru.php'); exit; }
if (($_SESSION['jenis'] ?? '') === 'waka') { header('Location: waka.php'); exit; }

$uid = (int)$_SESSION['user_id'];
$user = stmt_row($koneksi, "SELECT id,nama,username,email,jenis,level,password,foto FROM login WHERE id=? LIMIT 1", 'i', [$uid]);
if (!$user || ($user['jenis'] ?? '') !== 'murid') {
    session_unset(); session_destroy();
    header('Location: login.php'); exit;
}
foreach (['nama','username','email','jenis','level','foto'] as $kolom) {
    $_SESSION[$kolom] = $user[$kolom] ?? '';
}
$nama_murid = $user['nama'];
$foto_profil = $user['foto'] ?? '';

/* =========================
   PROSES FORM (Ubah Profil, Gabung Kelas, Absen Berbasis Waktu, Tugas)
   ========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_profil'])) {
        $nama = trim($_POST['nama'] ?? '');
        $email = trim($_POST['email'] ?? '');
        if ($nama === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash_murid('Nama dan email yang valid wajib diisi.', 'error');
        } else {
            $sql = "UPDATE login SET nama=?, email=?";
            $types = 'ss'; $params = [$nama, $email];
            $passLama = $_POST['password_lama'] ?? '';
            $passBaru = $_POST['password_baru'] ?? '';
            
            if ($passBaru !== '') {
                if (!password_verify($passLama, $user['password'])) {
                    flash_murid('Password lama tidak sesuai.', 'error');
                    header('Location: murid.php?page=profil'); exit;
                }
                if (strlen($passBaru) < 8) {
                    flash_murid('Password baru minimal 8 karakter.', 'error');
                    header('Location: murid.php?page=profil'); exit;
                }
                $sql .= ', password=?'; $types .= 's';
                $params[] = password_hash($passBaru, PASSWORD_DEFAULT);
            }
            
            // Proses Upload Foto Profil Baru
            if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
                $f = $_FILES['foto'];
                $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
                $allowed = ['jpg', 'jpeg', 'png', 'webp'];
                
                if (!in_array($ext, $allowed)) {
                    flash_murid('Format foto harus JPG, PNG, atau WEBP.', 'error');
                    header('Location: murid.php?page=profil'); exit;
                }
                
                if ($f['size'] > 2 * 1024 * 1024) {
                    flash_murid('Ukuran foto maksimal 2 MB.', 'error');
                    header('Location: murid.php?page=profil'); exit;
                }
                
                $dir = __DIR__ . '/uploads/profil/';
                if (!is_dir($dir)) mkdir($dir, 0755, true);
                
                $namaFileBaru = 'profil_murid_' . $uid . '_' . time() . '.' . $ext;
                if (move_uploaded_file($f['tmp_name'], $dir . $namaFileBaru)) {
                    $pathFotoDB = 'uploads/profil/' . $namaFileBaru;
                    $sql .= ', foto=?';
                    $types .= 's';
                    $params[] = $pathFotoDB;
                    
                    if (!empty($user['foto']) && is_file(__DIR__ . '/' . $user['foto'])) {
                        @unlink(__DIR__ . '/' . $user['foto']);
                    }
                } else {
                    flash_murid('Gagal mengunggah foto profil.', 'error');
                    header('Location: murid.php?page=profil'); exit;
                }
            }

            $sql .= ' WHERE id=?'; $types .= 'i'; $params[] = $uid;
            
            $st = mysqli_prepare($koneksi, $sql);
            if ($st) {
                mysqli_stmt_bind_param($st, $types, ...$params);
                $ok = mysqli_stmt_execute($st); mysqli_stmt_close($st);
                flash_murid($ok ? 'Profil berhasil diperbarui.' : 'Profil gagal diperbarui.', $ok ? 'success' : 'error');
            }
        }
        header('Location: murid.php?page=profil'); exit;
    }

    if (isset($_POST['gabung_kelas'])) {
        $kode = strtoupper(trim($_POST['kode_gabung'] ?? ''));
        $kelas = $kode !== '' ? stmt_row($koneksi, "SELECT id,nama_kelas FROM kelas WHERE kode_gabung=? LIMIT 1", 's', [$kode]) : null;
        if (!$kelas) {
            flash_murid('Kode kelas tidak ditemukan.', 'error');
        } else {
            $kid = (int)$kelas['id'];
            $anggota = stmt_row($koneksi, "SELECT id,status FROM anggota_kelas WHERE kelas_id=? AND user_id=? LIMIT 1", 'ii', [$kid,$uid]);
            if ($anggota) {
                if (($anggota['status'] ?? 'disetujui') === 'disetujui') {
                    flash_murid('Kamu sudah tergabung di kelas ini.', 'info');
                } else {
                    mysqli_query($koneksi, "UPDATE anggota_kelas SET status='pending' WHERE id=".$anggota['id']);
                    flash_murid('Permintaan bergabung dikirim ulang.', 'success');
                }
            } else {
                mysqli_query($koneksi, "INSERT INTO anggota_kelas (kelas_id,user_id,status) VALUES ($kid, $uid, 'pending')");
                flash_murid('Permintaan bergabung dikirim. Tunggu persetujuan guru.', 'success');
            }
            header('Location: murid.php?page=detail_kelas&id='.$kid); exit;
        }
        header('Location: murid.php?page=kelas'); exit;
    }

    // HANDLER ISI ABSENSI DENGAN VALIDASI WAKTU (SINKRON DENGAN GURU.PHP)
    if (isset($_POST['isi_absen'])) {
        $aid = (int)($_POST['absensi_id'] ?? 0);
        $statusAbsen = strtolower(trim($_POST['status'] ?? 'hadir'));
        if (!in_array($statusAbsen, ['hadir','izin','sakit'], true)) $statusAbsen = 'hadir';
        
        $sesi = stmt_row($koneksi, "SELECT a.id, a.tanggal, a.jam_mulai, a.jam_selesai FROM absensi a JOIN anggota_kelas ak ON ak.kelas_id=a.kelas_id WHERE a.id=? AND ak.user_id=? AND COALESCE(ak.status,'disetujui')='disetujui' LIMIT 1", 'ii', [$aid,$uid]);
        
        if (!$sesi) {
            flash_murid('Sesi absensi tidak ditemukan atau kamu belum disetujui di kelas ini.', 'error');
        } else {
            $waktuSekarang = time();
            $waktuMulai    = strtotime($sesi['tanggal'] . ' ' . $sesi['jam_mulai']);
            $waktuSelesai  = strtotime($sesi['tanggal'] . ' ' . $sesi['jam_selesai']);

            if ($waktuSekarang < $waktuMulai) {
                flash_murid('Sesi absensi ini belum dimulai.', 'error');
            } elseif ($waktuSekarang > $waktuSelesai) {
                // Sesi kadaluarsa -> Otomatis Tandai Alpha
                $st = mysqli_prepare($koneksi, "INSERT INTO absensi_hadir (absensi_id, user_id, status) VALUES (?, ?, 'alpa') ON DUPLICATE KEY UPDATE status='alpa'");
                mysqli_stmt_bind_param($st, 'ii', $aid, $uid);
                mysqli_stmt_execute($st); mysqli_stmt_close($st);
                flash_murid('Batas waktu absensi telah terlewat! Kamu otomatis ditandai ALPA.', 'error');
            } else {
                // Dalam rentang waktu valid
                $st = mysqli_prepare($koneksi, "INSERT INTO absensi_hadir (absensi_id,user_id,status) VALUES (?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status), waktu=CURRENT_TIMESTAMP");
                mysqli_stmt_bind_param($st, 'iis', $aid, $uid, $statusAbsen);
                $ok = mysqli_stmt_execute($st); mysqli_stmt_close($st);
                flash_murid($ok ? 'Kehadiran berhasil dicatat.' : 'Absensi gagal disimpan.', $ok ? 'success' : 'error');
            }
        }
        header('Location: murid.php?page=absensi'); exit;
    }

    if (isset($_POST['kumpulkan_tugas'])) {
        $tid = (int)($_POST['tugas_id'] ?? 0);
        $tugasInfo = stmt_row($koneksi, "SELECT t.id, t.deadline FROM tugas t JOIN anggota_kelas ak ON ak.kelas_id=t.kelas_id WHERE t.id=? AND ak.user_id=? AND COALESCE(ak.status,'disetujui')='disetujui' LIMIT 1", 'ii', [$tid,$uid]);
        
        if (!$tugasInfo) {
            flash_murid('Tugas tidak ditemukan atau akses ditolak.', 'error');
        } elseif (!empty($tugasInfo['deadline']) && strtotime($tugasInfo['deadline']) < time()) {
            flash_murid('Tugas ini telah melewati batas waktu (deadline) dan terkunci.', 'error');
        } elseif (!isset($_FILES['file_tugas']) || $_FILES['file_tugas']['error'] !== UPLOAD_ERR_OK) {
            flash_murid('Pilih file tugas terlebih dahulu.', 'error');
        } else {
            $f = $_FILES['file_tugas'];
            $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
            if ($f['size'] > 10*1024*1024) {
                flash_murid('File maksimal 10 MB.', 'error');
            } else {
                $folder = __DIR__.'/uploads/tugas/';
                if (!is_dir($folder)) mkdir($folder, 0755, true);
                $fileBaru = 'tugas_'.$uid.'_'.$tid.'_'.bin2hex(random_bytes(5)).'.'.$ext;
                $pathDatabase = 'uploads/tugas/'.$fileBaru;
                if (move_uploaded_file($f['tmp_name'], $folder.$fileBaru)) {
                    $lama = stmt_row($koneksi, "SELECT id FROM pengumpulan_tugas WHERE tugas_id=? AND user_id=? LIMIT 1", 'ii', [$tid,$uid]);
                    if ($lama) {
                        $st = mysqli_prepare($koneksi, "UPDATE pengumpulan_tugas SET nama_file=?,file_path=?,nilai=NULL,feedback=NULL,dikumpulkan_at=CURRENT_TIMESTAMP WHERE id=?");
                        mysqli_stmt_bind_param($st, 'ssi', $f['name'], $pathDatabase, $lama['id']);
                    } else {
                        $st = mysqli_prepare($koneksi, "INSERT INTO pengumpulan_tugas (tugas_id,user_id,nama_file,file_path) VALUES (?,?,?,?)");
                        mysqli_stmt_bind_param($st, 'iiss', $tid, $uid, $f['name'], $pathDatabase);
                    }
                    $ok = mysqli_stmt_execute($st); mysqli_stmt_close($st);
                    flash_murid($ok ? 'Tugas berhasil dikumpulkan.' : 'Gagal menyimpan tugas.', $ok ? 'success' : 'error');
                }
            }
        }
        header('Location: murid.php?page=tugas'); exit;
    }

    if (isset($_POST['kirim_laporan'])) {
        $terlaporId = (int)($_POST['terlapor_id'] ?? 0);
        $kategori = trim($_POST['kategori'] ?? '');
        $deskripsi = trim($_POST['deskripsi'] ?? '');

        if ($terlaporId <= 0 || $kategori === '' || $deskripsi === '') {
            flash_murid('Semua kolom laporan wajib diisi.', 'error');
        } else {
            $target = stmt_row($koneksi, "SELECT id,jenis FROM login WHERE id=? AND jenis IN ('guru','murid') AND id<>? LIMIT 1", 'ii', [$terlaporId, $uid]);
            if (!$target) {
                flash_murid('Pengguna yang dilaporkan tidak ditemukan.', 'error');
            } else {
                $st = mysqli_prepare($koneksi, "INSERT INTO laporan_pengguna (pelapor_id,terlapor_id,kategori,deskripsi) VALUES (?,?,?,?)");
                mysqli_stmt_bind_param($st, 'iiss', $uid, $terlaporId, $kategori, $deskripsi);
                $ok = mysqli_stmt_execute($st); mysqli_stmt_close($st);
                flash_murid($ok ? 'Laporan berhasil dikirim. Terima kasih, pihak sekolah akan meninjau laporanmu.' : 'Laporan gagal terkirim, coba lagi.', $ok ? 'success' : 'error');
            }
        }
        header('Location: murid.php?page=laporan'); exit;
    }
}

/* =========================
   DATA DASHBOARD & NOTIFIKASI GABUNGAN
   ========================= */
$kelasSaya = stmt_rows($koneksi, "SELECT k.id,k.nama_kelas,k.kode_gabung,k.guru_id,k.tahun_ajaran,COALESCE(ak.status,'disetujui') status_izin,l.nama nama_guru FROM anggota_kelas ak JOIN kelas k ON k.id=ak.kelas_id LEFT JOIN login l ON l.id=k.guru_id WHERE ak.user_id=? ORDER BY k.id DESC", 'i', [$uid]);
$kelasDisetujui = [];
foreach ($kelasSaya as $k) if (($k['status_izin'] ?? 'disetujui') === 'disetujui') $kelasDisetujui[] = (int)$k['id'];
$inKelas = $kelasDisetujui ? implode(',', $kelasDisetujui) : '0';

$statTugas = 0; $statQuiz = 0;
if ($inKelas !== '0') {
    $statTugas = (int)(mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) jml FROM tugas WHERE kelas_id IN ($inKelas)"))['jml'] ?? 0);
    $statQuiz = (int)(mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) jml FROM quiz WHERE kelas_id IN ($inKelas)"))['jml'] ?? 0);
}

$notifikasi = [];
// 1. Ambil Notifikasi Tugas & Kuis dari kelas
if ($inKelas !== '0') {
    $r = mysqli_query($koneksi, "SELECT judul_tugas as judul, 'tugas' as tipe, created_at as tanggal, '' as isi FROM tugas WHERE kelas_id IN ($inKelas) UNION SELECT judul, 'quiz' as tipe, created_at as tanggal, '' as isi FROM quiz WHERE kelas_id IN ($inKelas)");
    if ($r) {
        while ($x = mysqli_fetch_assoc($r)) $notifikasi[] = $x;
    }
}

// 2. Ambil Pengumuman / Broadcast dari Waka
try {
    $r_waka = mysqli_query($koneksi, "SELECT judul, 'pengumuman' as tipe, waktu as tanggal, isi FROM pengumuman WHERE target IN ('semua', 'murid')");
    if ($r_waka) {
        while ($p = mysqli_fetch_assoc($r_waka)) {
            $notifikasi[] = $p;
        }
    }
} catch (mysqli_sql_exception $ex) {
    // Abaikan jika tabel belum tersedia
}

// 3. Urutkan semua notifikasi berdasarkan tanggal paling baru (DESC)
usort($notifikasi, function($a, $b) {
    return strtotime($b['tanggal']) - strtotime($a['tanggal']);
});

$page = $_GET['page'] ?? 'beranda';
$quizId = (int)($_GET['quiz_id'] ?? 0);
$flash = $_SESSION['flash_murid'] ?? null;
unset($_SESSION['flash_murid']);

// Fungsi inisial nama jika foto profil tidak ada
function inisial_nama($nama) {
    $parts = explode(' ', trim($nama));
    $inisial = '';
    foreach ($parts as $p) {
        if (!empty($p)) {
            $inisial .= strtoupper($p[0]);
            if (strlen($inisial) >= 2) break;
        }
    }
    return $inisial ?: '?';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>SLearning | Dashboard Murid</title>
<link rel="icon" type="image/png" href="assets/img/logo-smkn7.png">
<style>
@import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap');

:root { 
    --nav-yellow: #FFF8D6; --nav-yellow-dark: #F2E7B5; 
    --sage-body: #F4F7F5; --sage-50: #E8F0E8; --sage-100: #D1E0D1;
    --sage-300: #9FBA9F; --sage-500: #6D8C6D; --sage-600: #577357; 
    --sage-800: #2F402F; --sage-900: #1D261D; --bg-card: #FFFFFF;
    --shadow-sm: 0 4px 12px rgba(109, 140, 109, 0.05);
    --shadow-md: 0 8px 24px rgba(109, 140, 109, 0.08);
    --shadow-lg: 0 16px 40px rgba(109, 140, 109, 0.12);
    --radius-sm: 12px; --radius-md: 16px; --radius-lg: 24px;
    
    --yellow: #fff8d6; --sage: #6d8c6d; --sage-dark: #577357; 
    --sage-light: #e8f0e8; --ink: #263326; --muted: #687968; --line: #dce7dc;
}
* { box-sizing: border-box; }
body { margin: 0; background: var(--sage-body); color: var(--sage-900); font-family: 'Plus Jakarta Sans', Arial, sans-serif; min-height: 100vh; }
a { color: inherit; text-decoration: none; }

/* ================= Navbar Konsisten dengan Guru.php ================= */
.header { background: linear-gradient(180deg, var(--nav-yellow) 0%, #FFFDF6 100%); position: relative; z-index: 10; padding-top: 16px; border-bottom: 1px solid var(--nav-yellow-dark); box-shadow: 0 2px 10px rgba(0,0,0,0.02); }
.header-top { display: flex; justify-content: space-between; align-items: center; max-width: 1200px; margin: 0 auto; padding: 0 32px 16px; }
.logo-container { display: flex; align-items: center; gap: 16px; }

/* Avatar Murid */
.murid-avatar-link { display: flex; align-items: center; justify-content: center; text-decoration: none; transition: transform 0.2s ease; }
.murid-avatar-link:hover { transform: scale(1.05); }
.murid-avatar { width: 42px; height: 42px; border-radius: 12px; object-fit: cover; border: 2px solid var(--sage-300); background-color: var(--sage-50); }
.murid-avatar-placeholder { width: 42px; height: 42px; border-radius: 12px; background-color: var(--sage-100); color: var(--sage-800); display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 16px; border: 2px solid var(--sage-300); }

.logo { display: flex; align-items: center; gap: 10px; text-decoration: none; font-size: 22px; font-weight: 800; color: var(--sage-800); letter-spacing: -0.5px; }
.logo svg { width: 30px; height: 30px; color: var(--sage-600); }

.header-icons { display: flex; align-items: center; gap: 24px; }
.header-icons a { color: var(--sage-600); transition: all 0.3s ease; position: relative; display: flex; align-items: center; text-decoration: none; background: #FFFFFF; padding: 10px; border-radius: 50%; border: 1px solid var(--sage-50); box-shadow: 0 2px 6px rgba(0,0,0,0.02); }
.header-icons a:hover { color: var(--sage-900); background: var(--sage-50); transform: translateY(-2px); border-color: var(--sage-100); }
.header-icons svg { width: 20px; height: 20px; }
.notif-dot { position: absolute; top: -2px; right: -2px; width: 10px; height: 10px; background: #E07A5F; border-radius: 50%; border: 2px solid #FFFFFF; }

.nav-tabs { display: flex; justify-content: flex-start; gap: 8px; max-width: 1200px; margin: 0 auto; padding: 0 32px; overflow-x: auto; white-space: nowrap; -webkit-overflow-scrolling: touch; }
.nav-tabs::-webkit-scrollbar { display: none; }
.nav-tab { display: flex; align-items: center; padding: 14px 20px; text-decoration: none; color: var(--sage-600); font-size: 14px; font-weight: 700; transition: all 0.3s ease; position: relative; border-radius: var(--radius-sm) var(--radius-sm) 0 0; }
.nav-tab:hover { color: var(--sage-800); background: rgba(255, 255, 255, 0.6); }
.nav-tab.active { color: var(--sage-900); background: #FFFFFF; }
.nav-tab.active::after { content: ''; position: absolute; bottom: 0; left: 15%; width: 70%; height: 3px; background: var(--sage-500); border-radius: 4px 4px 0 0; }
.nav-tab.tab-warning { color: #D84315; }
.nav-tab.tab-warning.active { color: #C62828; }
.nav-tab.tab-warning.active::after { background: #C62828; }

.dropdown { position: relative; }
.dropdown-content { display: none; position: absolute; right: 0; top: 55px; background-color: #FFFFFF; min-width: 180px; box-shadow: var(--shadow-md); border-radius: var(--radius-sm); border: 1px solid var(--sage-100); z-index: 100; overflow: hidden; }
.dropdown-content a { color: var(--sage-800); padding: 14px 18px; text-decoration: none; display: flex; align-items: center; justify-content: space-between; font-size: 13px; font-weight: 700; border-bottom: 1px solid var(--sage-50); border-radius: 0; box-shadow: none; }
.dropdown-content a:hover { background-color: var(--sage-50); transform: none; }
.dropdown-content .badge-notif { background: #E07A5F; color: white; padding: 2px 6px; border-radius: 4px; font-size: 10px; }
.show-dropdown { display: block; }

/* Modal Panduan */
.modal-overlay { display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(29, 38, 29, 0.6); align-items: center; justify-content: center; backdrop-filter: blur(4px); }
.modal-content { background-color: #fff; padding: 30px; border-radius: var(--radius-md); max-width: 500px; width: 90%; box-shadow: var(--shadow-lg); animation: modalFadeIn 0.3s ease-out; }
@keyframes modalFadeIn { from { transform: translateY(-20px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
.modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; border-bottom: 2px dashed var(--sage-100); padding-bottom: 16px; }
.modal-header h3 { color: var(--sage-900); font-size: 18px; font-weight: 800; display: flex; align-items: center; gap: 8px; margin: 0; }
.close-btn { background: var(--sage-50); border: none; width: 32px; height: 32px; border-radius: 50%; font-size: 20px; cursor: pointer; display: flex; align-items: center; justify-content: center; transition: 0.2s; }
.close-btn:hover { background: #E07A5F; color: #fff; }
.modal-body ul { list-style: none; padding-left: 0; margin: 0; }
.modal-body li { margin-bottom: 14px; font-size: 13.5px; color: var(--sage-600); line-height: 1.6; padding-left: 28px; position: relative; }
.modal-body li::before { content: '✅'; position: absolute; left: 0; top: 2px; font-size: 14px; }
.modal-body li strong { color: var(--sage-900); font-weight: 800; }

/* ================= Body Styling ================= */
.container{max-width:1100px;margin:30px auto;padding:0 22px 60px}
.card{background:#fff;border:1px solid var(--line);border-radius:18px;padding:25px;margin-bottom:18px;box-shadow:0 5px 18px #6d8c6d0c}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px}.stat{display:flex;gap:15px;align-items:center}.stat-icon{font-size:25px;background:var(--yellow);padding:15px;border-radius:14px; display:flex; align-items:center; justify-content:center;}
.muted{color:var(--muted);font-size:13px}
.btn{display:inline-block;background:var(--sage);color:#fff;border:0;border-radius:30px;padding:11px 17px;font-weight:800;font-size:13px;cursor:pointer; text-decoration:none; text-align:center;}
.btn:hover{background:var(--sage-dark)}.btn-light{background:#fff;color:var(--sage-dark);border:1px solid var(--line)}
input,select,textarea{font:inherit;width:100%;padding:12px;border:1px solid var(--line);border-radius:10px;background:#fbfdfb;margin:6px 0 14px; outline: none; transition: all 0.3s ease;}
input:focus,select:focus,textarea:focus { border-color: var(--sage); box-shadow: 0 0 0 4px rgba(109, 140, 109, 0.1); }
label{font-size:13px;font-weight:700}
table{width:100%;border-collapse:collapse}td,th{text-align:left;padding:12px;border-bottom:1px solid var(--line);font-size:13px}
.alert{padding:13px 16px;border-radius:12px;margin-bottom:18px;background:#e8f5e9;color:#28652d; border-left:4px solid #6d8c6d;}
.alert.error{background:#ffefed;color:#a43b30; border-left-color:#E07A5F;}
.alert.info{background:#E3F2FD;color:#1565C0; border-left-color:#2196F3;}

/* Status Badges untuk Absensi & Tugas */
.badge-status { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 700; padding: 6px 12px; border-radius: 50px; }
.badge-hijau { background: #E8F5E9; color: #2E7D32; border: 1px solid #C8E6C9; }
.badge-kuning { background: #FFF8E1; color: #F57F17; border: 1px solid #FFE082; }
.badge-biru { background: #E3F2FD; color: #1565C0; border: 1px solid #90CAF9; }
.badge-merah { background: #FFEBEE; color: #C62828; border: 1px solid #FFCDD2; }
.badge-abu { background: #F5F5F5; color: #616161; border: 1px solid #E0E0E0; }

.badge-pengumuman { background: #FFECB3 !important; color: #E65100 !important; border: 1px solid #FFE082; }
.isi-pengumuman { margin-top: 8px; font-size: 13px; color: var(--ink); line-height: 1.6; padding-left: 12px; border-left: 3px solid #FFCA28; background: #FFFAEC; padding: 10px 12px; border-radius: 0 8px 8px 0; }
@media(max-width:768px){.header-top{padding:14px 20px;flex-wrap:wrap;gap:16px}.nav-tabs{padding:0 16px}.container{padding:0 13px}.card{padding:18px}}
</style>
</head>
<body>
<header class="header">
  <div class="header-top">
    <div class="logo-container">
      <a href="murid.php?page=profil" class="murid-avatar-link" title="Pengaturan Profil">
        <?php if (!empty($foto_profil) && file_exists(__DIR__ . '/' . $foto_profil)): ?>
            <img src="<?= e($foto_profil) ?>" alt="Profil <?= e($nama_murid) ?>" class="murid-avatar">
        <?php else: ?>
            <div class="murid-avatar-placeholder"><?= e(inisial_nama($nama_murid)) ?></div>
        <?php endif; ?>
      </a>
      <a href="murid.php?page=beranda" class="logo">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
        Slearning <span style="font-size: 12px; background: var(--sage-100); padding: 4px 8px; border-radius: 20px; color: var(--sage-800); margin-left: 4px;">Murid</span>
      </a>
    </div>
    
    <div class="header-icons">
      <a href="#" onclick="bukaPanduan(event)" title="Buku Panduan Penggunaan">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
      </a>

      <div class="dropdown">
        <a href="#" onclick="toggleDropdown(event)" title="Menu Lanjutan">
          <?php if(!empty($notifikasi)): ?><div class="notif-dot"></div><?php endif; ?>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="1.5"/><circle cx="12" cy="5" r="1.5"/><circle cx="12" cy="19" r="1.5"/></svg>
        </a>
        
        <div id="menuLanjutan" class="dropdown-content">
          <a href="murid.php?page=notif">
            Notifikasi 
            <?php if(!empty($notifikasi)): ?><span class="badge-notif">Baru</span><?php endif; ?>
          </a>
          <a href="murid.php?page=profil">Pengaturan Profil</a>
          <a href="logout.php" onclick="return confirm('Apakah Anda yakin ingin keluar dari Slearning?')" style="color: #E07A5F;">Keluar Akun</a>
        </div>
      </div>
    </div>
  </div>

  <nav class="nav-tabs">
    <a href="murid.php?page=beranda" class="nav-tab <?= $page==='beranda'?'active':'' ?>">Beranda</a>
    <a href="murid.php?page=kelas" class="nav-tab <?= in_array($page, ['kelas','detail_kelas']) ?'active':'' ?>">Kelas</a>
    <a href="murid.php?page=absensi" class="nav-tab <?= $page==='absensi'?'active':'' ?>">Absensi</a>
    <a href="murid.php?page=tugas" class="nav-tab <?= $page==='tugas'?'active':'' ?>">Tugas</a>
    <a href="murid.php?page=quiz" class="nav-tab <?= in_array($page, ['quiz','kerjakan_quiz']) ?'active':'' ?>">Quiz</a>
    <a href="murid.php?page=laporan" class="nav-tab tab-warning <?= $page==='laporan'?'active':'' ?>">Lapor</a>
  </nav>
</header>
<main class="container">
<?php if ($flash): ?>
  <div class="alert <?= ($flash['tipe'] ?? '')==='error' ? 'error' : (($flash['tipe'] ?? '')==='info' ? 'info' : 'success') ?>"><?= e($flash['pesan']) ?></div>
<?php endif; ?>

<!-- ================= HALAMAN KELAS ================= -->
<?php if ($page === 'kelas'): ?>
  <section class="card">
    <h2>Kelas Saya</h2>
    <p class="muted">Masukkan kode gabung dari guru untuk meminta izin masuk kelas.</p>
    <form method="post">
      <label>Kode Gabung Kelas</label>
      <input name="kode_gabung" placeholder="Contoh: KLS-XXXXX" style="text-transform: uppercase;" required>
      <button class="btn" name="gabung_kelas">Gabung Kelas</button>
    </form>
  </section>
  <div class="grid">
  <?php if (!$kelasSaya): ?><div class="card">Kamu belum bergabung dengan kelas mana pun.</div><?php endif; ?>
  <?php foreach ($kelasSaya as $k): ?>
    <div class="card">
      <span class="badge" style="background:var(--sage-100); color:var(--sage-800);"><?= e(ucfirst($k['status_izin'] ?? 'disetujui')) ?></span>
      <h3 style="margin-top:10px; font-size:18px; color:var(--sage-900);"><?= e($k['nama_kelas']) ?></h3>
      <p class="muted">Guru Pengampu: <strong><?= e($k['nama_guru'] ?? '-') ?></strong><?= !empty($k['tahun_ajaran']) ? ' • TA '.e($k['tahun_ajaran']) : '' ?></p>
      <a class="btn" href="murid.php?page=detail_kelas&id=<?= (int)$k['id'] ?>" style="margin-top:12px; display:inline-block;">Lihat Detail Kelas</a>
    </div>
  <?php endforeach; ?>
  </div>

<!-- ================= HALAMAN DETAIL KELAS ================= -->
<?php elseif ($page === 'detail_kelas'): ?>
  <?php
  $kid=(int)($_GET['id']??0);
  $detail=stmt_row($koneksi,"SELECT k.*,l.nama nama_guru,COALESCE(ak.status,'disetujui') status_izin FROM kelas k JOIN anggota_kelas ak ON ak.kelas_id=k.id LEFT JOIN login l ON l.id=k.guru_id WHERE k.id=? AND ak.user_id=?",'ii',[$kid,$uid]);
  ?>
  <div class="card">
  <?php if (!$detail): ?><h2>Kelas tidak ditemukan</h2>
  <?php elseif ($detail['status_izin']==='pending'): ?>
    <h2>⏳ Sedang Menunggu Izin Guru</h2><p>Permintaan bergabung ke kelas <b><?= e($detail['nama_kelas']) ?></b> sudah dikirim. Tunggu persetujuan guru.</p>
    <a class="btn btn-light" href="murid.php?page=kelas" style="margin-top:12px;">Kembali</a>
  <?php elseif ($detail['status_izin']==='ditolak'): ?>
    <h2>Permintaan Ditolak</h2><p>Guru belum menyetujui permintaan masuk kelas ini.</p><a class="btn" href="murid.php?page=kelas" style="margin-top:12px;">Kembali</a>
  <?php else: ?>
    <h2><?= e($detail['nama_kelas']) ?></h2>
    <p class="muted" style="margin-bottom:20px;">Guru Pengampu: <strong><?= e($detail['nama_guru']??'-') ?></strong></p>
    
    <h3 style="font-size:16px; margin-bottom:12px; border-bottom:2px dashed var(--line); padding-bottom:8px;">📄 Daftar Tugas di Kelas Ini</h3>
    <?php 
    $daftar=stmt_rows($koneksi,"
        SELECT t.id, t.judul_tugas, t.deadline, pt.nilai, pt.feedback, pt.nama_file 
        FROM tugas t 
        LEFT JOIN pengumpulan_tugas pt ON pt.tugas_id=t.id AND pt.user_id=? 
        WHERE t.kelas_id=? ORDER BY t.id DESC
    ",'ii',[$uid, $kid]); 
    ?>
    <?php if (!$daftar): ?>
      <p class="muted">Belum ada tugas di kelas ini.</p>
    <?php else: foreach($daftar as $t): 
      $is_expired = (!empty($t['deadline']) && strtotime($t['deadline']) < time());
    ?>
      <div style="padding:14px; border:1px solid var(--line); border-radius:12px; margin-bottom:12px; background:#FAFCFA;">
        <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:10px;">
          <div>
            <b style="font-size:15px; color:var(--sage-900);"><?= e($t['judul_tugas']) ?></b>
            <p class="muted" style="margin-top:4px;">
              Deadline: <strong style="color:<?= $is_expired ? '#C62828' : 'var(--sage-800)' ?>;"><?= e(tanggal_id($t['deadline']??'', true)) ?></strong>
            </p>
          </div>
          <div>
            <?php if (!empty($t['nama_file'])): ?>
              <span class="badge-status badge-hijau">✔ Sudah Dikumpul</span>
            <?php else: ?>
              <span class="badge-status <?= $is_expired ? 'badge-merah' : 'badge-kuning' ?>">
                <?= $is_expired ? '🔴 Terlewat Deadline' : '⏳ Belum Dikumpul' ?>
              </span>
            <?php endif; ?>
          </div>
        </div>

        <!-- TAMPILAN NILAI & FEEDBACK DARI GURU -->
        <?php if ($t['nilai'] !== null && $t['nilai'] !== ''): ?>
          <div style="margin-top:12px; padding:10px 14px; background:#FFF8E1; border:1px solid #FFE082; border-radius:8px; display:flex; gap:12px; align-items:center; flex-wrap:wrap;">
            <span style="font-size:14px; font-weight:800; color:#F57F17;">⭐ Nilai Guru: <?= (int)$t['nilai'] ?> / 100</span>
            <?php if (!empty($t['feedback'])): ?>
              <span style="font-size:13px; color:#5D4037;">📝 Feedback: <em>"<?= e($t['feedback']) ?>"</em></span>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </div>
    <?php endforeach; endif; ?>
  <?php endif; ?>
  </div>

<!-- ================= HALAMAN ABSENSI (BERBASIS WAKTU) ================= -->
<?php elseif ($page === 'absensi'): ?>
  <div class="card">
    <h2>Absensi Kehadiran Murid</h2>
    <p class="muted" style="margin-bottom:20px;">Isi kehadiran sesuai rentang waktu yang telah dibuka oleh guru. Sistem akan otomatis mengunci sesi dan menandai <strong>ALPA</strong> jika jam selesai terlewat.</p>
    
    <?php 
    $absen = $inKelas !== '0' ? stmt_rows($koneksi, "
        SELECT a.id, a.judul_absensi, a.tanggal, a.jam_mulai, a.jam_selesai, k.nama_kelas, ah.status 
        FROM absensi a 
        JOIN kelas k ON k.id=a.kelas_id 
        LEFT JOIN absensi_hadir ah ON ah.absensi_id=a.id AND ah.user_id=? 
        WHERE a.kelas_id IN ($inKelas) 
        ORDER BY a.tanggal DESC, a.jam_mulai DESC
    ", 'i', [$uid]) : []; 
    ?>
    
    <?php if (!$absen): ?>
      <p class="muted">Belum ada sesi absensi yang dibuka oleh guru.</p>
    <?php else: foreach($absen as $a): 
        $nowStr = date('Y-m-d H:i:s');
        $waktuMulai = $a['tanggal'] . ' ' . $a['jam_mulai'];
        $waktuSelesai = $a['tanggal'] . ' ' . $a['jam_selesai'];
        
        $belumDimulai = ($nowStr < $waktuMulai);
        $sudahSelesai = ($nowStr > $waktuSelesai);
        $st = strtolower(trim($a['status'] ?? ''));
    ?>
      <div style="padding:16px; border:1px solid var(--line); border-radius:14px; margin-bottom:14px; background:#FFFFFF; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px;">
        <div>
          <b style="font-size:16px; color:var(--sage-900);"><?= e($a['judul_absensi']) ?></b>
          <p class="muted" style="margin-top:4px;">
            📍 Kelas: <strong><?= e($a['nama_kelas']) ?></strong> &nbsp;|&nbsp; 📅 <?= date('d M Y', strtotime($a['tanggal'])) ?>
          </p>
          <p class="muted" style="margin-top:2px;">
            ⏰ Jam: <strong><?= substr($a['jam_mulai'],0,5) ?> - <?= substr($a['jam_selesai'],0,5) ?> WIB</strong>
          </p>
        </div>

        <div>
          <?php if (!empty($st)): ?>
            <?php if ($st === 'hadir'): ?>
              <span class="badge-status badge-hijau" style="font-size:13px;">🟢 HADIR</span>
            <?php elseif ($st === 'izin'): ?>
              <span class="badge-status badge-kuning" style="font-size:13px;">🟡 IZIN</span>
            <?php elseif ($st === 'sakit'): ?>
              <span class="badge-status badge-biru" style="font-size:13px;">🔵 SAKIT</span>
            <?php elseif ($st === 'alpa'): ?>
              <span class="badge-status badge-merah" style="font-size:13px;">🔴 ALPA (Waktu Terlewat)</span>
            <?php endif; ?>
          <?php else: ?>
            <?php if ($belumDimulai): ?>
              <span class="badge-status badge-abu" style="font-size:12px;">⏳ Sesi Belum Dimulai</span>
            <?php elseif ($sudahSelesai): ?>
              <span class="badge-status badge-merah" style="font-size:12px;">🔴 ALPA (Batas Waktu Habis)</span>
            <?php else: ?>
              <form method="post" style="display:flex; gap:8px; align-items:center;">
                <input type="hidden" name="absensi_id" value="<?= (int)$a['id'] ?>">
                <select name="status" style="margin:0; padding:8px 12px; width:auto;">
                  <option value="hadir">Hadir</option>
                  <option value="izin">Izin</option>
                  <option value="sakit">Sakit</option>
                </select>
                <button class="btn" name="isi_absen" style="padding:8px 16px;">Kirim Absen</button>
              </form>
            <?php endif; ?>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; endif; ?>
  </div>

<!-- ================= HALAMAN TUGAS (DENGAN NILAI & FEEDBACK GURU) ================= -->
<?php elseif ($page === 'tugas'): ?>
  <div class="card">
    <h2>Daftar Tugas Murid</h2>
    <p class="muted" style="margin-bottom:20px;">Unggah hasil pengerjaan tugasmu sebelum deadline terlewat, dan lihat nilai serta feedback dari guru pengampu.</p>
    
    <?php 
    $tugas = $inKelas !== '0' ? stmt_rows($koneksi, "
        SELECT t.id, t.judul_tugas, t.deadline, t.deskripsi, k.nama_kelas, pt.nama_file, pt.nilai, pt.feedback, pt.dikumpulkan_at 
        FROM tugas t 
        JOIN kelas k ON k.id=t.kelas_id 
        LEFT JOIN pengumpulan_tugas pt ON pt.tugas_id=t.id AND pt.user_id=? 
        WHERE t.kelas_id IN ($inKelas) 
        ORDER BY t.id DESC
    ", 'i', [$uid]) : []; 
    ?>
    
    <?php if (!$tugas): ?>
      <p class="muted">Belum ada tugas tersedia.</p>
    <?php else: foreach($tugas as $t): 
        $is_expired = (!empty($t['deadline']) && strtotime($t['deadline']) < time());
        $sudah_kumpul = !empty($t['nama_file']);
    ?>
      <div style="padding:18px; border:1px solid var(--line); border-radius:14px; margin-bottom:16px; background:#FFFFFF;">
        <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:12px; margin-bottom:10px;">
          <div>
            <b style="font-size:16px; color:var(--sage-900);"><?= e($t['judul_tugas']) ?></b>
            <p class="muted" style="margin-top:4px;">📍 Kelas: <strong><?= e($t['nama_kelas']) ?></strong> &nbsp;|&nbsp; Deadline: <strong style="color:<?= $is_expired ? '#C62828' : 'var(--sage-800)' ?>;"><?= e(tanggal_id($t['deadline']??'', true)) ?></strong></p>
          </div>
          <div>
            <?php if ($sudah_kumpul): ?>
              <span class="badge-status badge-hijau">✔ Sudah Dikumpulkan</span>
            <?php else: ?>
              <span class="badge-status <?= $is_expired ? 'badge-merah' : 'badge-kuning' ?>">
                <?= $is_expired ? '🔴 Terkunci (Terlewat Deadline)' : '⏳ Belum Dikumpulkan' ?>
              </span>
            <?php endif; ?>
          </div>
        </div>

        <?php if (!empty($t['deskripsi'])): ?>
          <p style="font-size:13.5px; color:var(--ink); background:var(--sage-body); padding:10px 14px; border-radius:8px; margin-bottom:12px; border-left:3px solid var(--sage-300);">
            <strong>Instruksi Guru:</strong><br><?= nl2br(e($t['deskripsi'])) ?>
          </p>
        <?php endif; ?>

        <!-- PENILAIAN DARI GURU -->
        <?php if ($t['nilai'] !== null && $t['nilai'] !== ''): ?>
          <div style="padding:12px 16px; background:#FFF8E1; border:1px solid #FFE082; border-radius:10px; margin-bottom:12px;">
            <span style="font-size:14px; font-weight:800; color:#F57F17; display:block; margin-bottom:4px;">💯 Nilai Guru: <?= (int)$t['nilai'] ?> / 100</span>
            <?php if (!empty($t['feedback'])): ?>
              <span style="font-size:13px; color:#5D4037;">💬 Feedback: <em>"<?= e($t['feedback']) ?>"</em></span>
            <?php endif; ?>
          </div>
        <?php endif; ?>

        <!-- FORM KUMPULKAN TUGAS -->
        <?php if (!$is_expired || $sudah_kumpul): ?>
          <form method="post" enctype="multipart/form-data" style="margin-top:10px; display:flex; gap:12px; align-items:center; flex-wrap:wrap;">
            <input type="hidden" name="tugas_id" value="<?= (int)$t['id'] ?>">
            <input type="file" name="file_tugas" style="margin:0; width:auto; flex:1; min-width:220px;" required>
            <button class="btn" name="kumpulkan_tugas" style="white-space:nowrap;">
              <?= $sudah_kumpul ? 'Ubah File Tugas' : 'Kumpulkan Tugas' ?>
            </button>
          </form>
        <?php else: ?>
          <p style="font-size:12px; color:#C62828; font-weight:700; margin-top:8px;">Batas waktu telah habis. Kamu tidak dapat mengunggah berkas lagi.</p>
        <?php endif; ?>
      </div>
    <?php endforeach; endif; ?>
  </div>

<!-- ================= HALAMAN QUIZ ================= -->
<?php elseif ($page === 'quiz'): ?>
  <div class="card">
    <h2>Quiz Tersedia</h2>
    <p class="muted" style="margin-bottom:20px;">Kerjakan quiziz pilihan ganda interaktif dari gurumu dan dapatkan nilai instan.</p>
    
    <?php 
    $quiz = $inKelas !== '0' ? stmt_rows($koneksi, "
        SELECT q.id, q.judul, q.durasi_menit, k.nama_kelas, qh.skor, qh.dikerjakan_at 
        FROM quiz q 
        JOIN kelas k ON k.id=q.kelas_id 
        LEFT JOIN quiz_hasil qh ON qh.quiz_id=q.id AND qh.user_id=? 
        WHERE q.kelas_id IN ($inKelas) 
        ORDER BY q.id DESC
    ", 'i', [$uid]) : []; 
    ?>
    
    <?php if (!$quiz): ?>
      <p class="muted">Belum ada quiz tersedia.</p>
    <?php else: foreach($quiz as $q): 
        $sudah_quiz = ($q['skor'] !== null);
    ?>
      <div style="padding:16px; border:1px solid var(--line); border-radius:14px; margin-bottom:12px; background:#FFFFFF; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
        <div>
          <b style="font-size:16px; color:var(--sage-900);"><?= e($q['judul']) ?></b>
          <p class="muted" style="margin-top:4px;">📍 Kelas: <strong><?= e($q['nama_kelas']) ?></strong> &nbsp;|&nbsp; ⏱️ Durasi: <strong><?= (int)$q['durasi_menit'] ?> Menit</strong></p>
        </div>
        <div>
          <?php if ($sudah_quiz): ?>
            <span class="badge-status badge-hijau" style="font-size:14px; padding:8px 16px;">⭐ Skor: <?= (int)$q['skor'] ?> / 100</span>
          <?php else: ?>
            <a class="btn" href="quiziz_murid.php?id=<?= (int)$q['id'] ?>" style="padding:10px 20px;">Buka & Kerjakan Quiz →</a>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; endif; ?>
  </div>

<!-- ================= HALAMAN NOTIFIKASI ================= -->
<?php elseif ($page === 'notif' || $page === 'notifikasi'): ?>
  <div class="card">
      <h2>Pemberitahuan & Pengumuman Sekolah</h2>
      <p class="muted" style="margin-bottom: 20px;">Daftar tugas, aktivitas kuis, dan pengumuman siaran langsung dari sekolah.</p>
      
      <?php if (!$notifikasi): ?>
          <p class="muted">Belum ada pemberitahuan baru.</p>
      <?php else: foreach($notifikasi as $n): 
          $is_pengumuman = ($n['tipe'] === 'pengumuman');
      ?>
          <div class="notif-item">
            <p style="margin: 0 0 6px 0;">
              <span class="badge <?= $is_pengumuman ? 'badge-pengumuman' : '' ?>">
                  <?= $is_pengumuman ? svg_icon('megaphone', 12, 2.5).' PENGUMUMAN' : e(strtoupper($n['tipe'])) ?>
              </span> 
              <b style="margin-left: 4px;"><?= e($n['judul']) ?></b> 
              <span class="muted" style="font-size:11px; margin-left: 8px;">• <?= e(tanggal_id($n['tanggal'])) ?></span>
            </p>
            
            <?php if ($is_pengumuman && !empty($n['isi'])): ?>
                <div class="isi-pengumuman">
                    <?= nl2br(e($n['isi'])) ?>
                </div>
            <?php endif; ?>
          </div>
      <?php endforeach; endif; ?>
  </div>

<!-- ================= HALAMAN PROFIL ================= -->
<?php elseif ($page === 'profil'): ?>
  <div class="card">
    <h2>Pengaturan Profil Murid</h2>
    <form method="post" enctype="multipart/form-data">
      <div style="display:flex; align-items:center; gap:20px; margin-bottom: 20px;">
          <?php if (!empty($foto_profil) && file_exists(__DIR__ . '/' . $foto_profil)): ?>
              <img src="<?= e($foto_profil) ?>" alt="Foto Profil" style="width: 80px; height: 80px; border-radius: 20px; object-fit: cover; border: 2px solid var(--sage-300);">
          <?php else: ?>
              <div style="width: 80px; height: 80px; border-radius: 20px; background: var(--sage-100); display:flex; align-items:center; justify-content:center; font-size:32px; font-weight:800; color:var(--sage-800); border: 2px solid var(--sage-300);">
                  <?= e(inisial_nama($nama_murid)) ?>
              </div>
          <?php endif; ?>
          <div>
              <label style="margin-bottom:4px; display:block;">Ubah Foto Profil</label>
              <input type="file" name="foto" accept=".jpg,.jpeg,.png,.webp" style="margin:0; padding:8px; width:auto; border:none; background:transparent;">
              <p class="muted" style="margin:4px 0 0 0; font-size:11px;">Format: JPG, PNG, WEBP (Maks: 2MB)</p>
          </div>
      </div>
      
      <label>Nama Lengkap</label>
      <input name="nama" value="<?= e($user['nama']) ?>" required>
      
      <label>Email</label>
      <input type="email" name="email" value="<?= e($user['email']) ?>" required>
      
      <hr style="border:0; border-top:1px dashed var(--line); margin: 24px 0;">
      <h3 style="font-size:15px; margin-bottom:12px;">Ubah Kata Sandi</h3>
      
      <label>Password Lama (isi jika ingin mengganti password)</label>
      <input type="password" name="password_lama">
      
      <label>Password Baru</label>
      <input type="password" name="password_baru" minlength="8">
      
      <button class="btn" name="update_profil">Simpan Perubahan Profil</button>
    </form>
  </div>

<!-- ================= HALAMAN LAPORAN ================= -->
<?php elseif ($page === 'laporan'): ?>
  <div class="card">
    <h2 style="display:flex; align-items:center; gap:10px;"><?= svg_icon('flag', 22, 2) ?> Lapor Pelanggaran</h2>
    <p class="muted" style="margin-bottom:20px;">Laporkan tindak kecurangan, bullying, atau masalah lain langsung ke pihak sekolah secara rahasia.</p>
    
    <form method="post">
      <label>Pengguna yang dilaporkan</label>
      <select name="terlapor_id" required>
        <option value="">-- Pilih Pengguna --</option>
        <?php foreach(stmt_rows($koneksi,"SELECT id,nama,jenis FROM login WHERE jenis IN ('guru','murid') AND id<>? ORDER BY nama",'i',[$uid]) as $x): ?>
          <option value="<?= (int)$x['id'] ?>"><?= e($x['nama']) ?> (<?= e(ucfirst($x['jenis'])) ?>)</option>
        <?php endforeach; ?>
      </select>
      
      <label>Kategori Masalah</label>
      <select name="kategori" required>
        <option value="">-- Pilih Kategori --</option>
        <option>Perkataan Kasar / Bullying</option>
        <option>Pelecehan / Tindak Kekerasan</option>
        <option>Kecurangan / Menyontek</option>
        <option>Sikap Tidak Profesional</option>
        <option>Lainnya</option>
      </select>
      
      <label>Keterangan & Detail Masalah</label>
      <textarea name="deskripsi" rows="4" placeholder="Jelaskan kronologi kejadian secara detail..." required></textarea>
      
      <button class="btn" name="kirim_laporan" style="background: #C62828;">Kirim Laporan</button>
    </form>
  </div>

<!-- ================= HALAMAN BERANDA ================= -->
<?php else: ?>
  <div class="card">
      <h1 style="margin-bottom: 8px; display:flex; align-items:center; gap:10px;">Halo, <?= e($nama_murid) ?> <?= svg_icon('smile', 24, 2) ?></h1>
      <p class="muted">Selamat datang di SLearning SMK Negeri 7 Batam.</p>
  </div>
  
  <div class="grid">
    <div class="card stat"><span class="stat-icon" style="color:var(--sage-dark);"><?= svg_icon('clipboard', 24, 2) ?></span><div><h2><?= $statTugas ?></h2><p class="muted">Tugas Aktif</p></div></div>
    <div class="card stat"><span class="stat-icon" style="color:var(--sage-dark);"><?= svg_icon('game', 24, 2) ?></span><div><h2><?= $statQuiz ?></h2><p class="muted">Quiz Tersedia</p></div></div>
    <div class="card stat"><span class="stat-icon" style="color:var(--sage-dark);"><?= svg_icon('graduation', 24, 2) ?></span><div><h2><?= count($kelasSaya) ?></h2><p class="muted">Kelas Diikuti</p></div></div>
  </div>
  
  <div class="card">
      <h2>Aktivitas & Pengumuman Terbaru</h2>
      <?php if (!$notifikasi): ?>
          <p class="muted">Belum ada aktivitas atau pengumuman baru.</p>
      <?php else: 
          $tampil_beranda = array_slice($notifikasi, 0, 5);
          foreach($tampil_beranda as $n): 
              $is_pengumuman = ($n['tipe'] === 'pengumuman');
      ?>
          <div class="notif-item">
            <p style="margin: 0 0 6px 0;">
                <span class="badge <?= $is_pengumuman ? 'badge-pengumuman' : '' ?>">
                    <?= $is_pengumuman ? svg_icon('megaphone', 12, 2.5).' PENGUMUMAN' : e(strtoupper($n['tipe'])) ?>
                </span> 
                <b style="margin-left: 4px;"><?= e($n['judul']) ?></b> 
                <span class="muted" style="font-size: 11px; margin-left: 6px;">• <?= e(tanggal_id($n['tanggal'])) ?></span>
            </p>
            <?php if ($is_pengumuman && !empty($n['isi'])): ?>
                <p style="margin: 0; font-size: 12.5px; color: var(--muted); padding-left: 4px;">
                    <?= nl2br(e(strlen($n['isi']) > 120 ? substr($n['isi'], 0, 120).'...' : $n['isi'])) ?>
                </p>
            <?php endif; ?>
          </div>
      <?php endforeach; endif; ?>
      
      <?php if(count($notifikasi) > 5): ?>
          <div style="margin-top: 16px; text-align: center;">
              <a href="murid.php?page=notif" class="btn btn-light" style="width: 100%;">Lihat Semua Pemberitahuan</a>
          </div>
      <?php endif; ?>
  </div>
<?php endif; ?>

<!-- ================= MODAL BUKU PANDUAN ================= -->
<div id="modalPanduan" class="modal-overlay">
  <div class="modal-content">
    <div class="modal-header">
      <h3>
        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
        Panduan Siswa
      </h3>
      <button onclick="tutupPanduan()" class="close-btn">&times;</button>
    </div>
    <div class="modal-body">
      <ul>
        <li><strong>Beranda:</strong> Halaman utama berisi ringkasan tugas aktif, quiz, dan pengumuman sekolah.</li>
        <li><strong>Kelas:</strong> Tempat untuk meminta izin bergabung kelas menggunakan kode dari guru.</li>
        <li><strong>Absensi:</strong> Fitur untuk mengisi kehadiran (Hadir/Izin/Sakit) pada sesi absensi berbasis waktu yang telah dibuka.</li>
        <li><strong>Tugas:</strong> Panel untuk melihat instruksi tugas, deadline, mengunggah jawaban, serta melihat nilai & feedback dari guru.</li>
        <li><strong>Quiz:</strong> Mengerjakan kuis pilihan ganda interaktif yang disiapkan oleh guru pengampu.</li>
        <li><strong>Lapor:</strong> Mengirimkan laporan pelanggaran tata tertib secara rahasia langsung ke pihak sekolah/waka.</li>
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
</html>ere