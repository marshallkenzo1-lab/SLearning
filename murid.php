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
if (is_file(__DIR__ . '/config/quiz_lib.php')) {
    require_once __DIR__ . '/config/quiz_lib.php';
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
if (isset($_GET['gabung'])) {
    $kodeUndangan = strtoupper(substr(preg_replace('/[^A-Za-z0-9-]/', '', trim((string)$_GET['gabung'])), 0, 30));
    if ($kodeUndangan !== '') $_SESSION['kode_gabung_pending'] = $kodeUndangan;
}
if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
if (!empty($_SESSION['kode_gabung_pending']) && ($_GET['page'] ?? '') !== 'kelas') {
    header('Location: murid.php?page=kelas');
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
                    flash_murid('Gagal Mengunggah Foto Profil.', 'error');
                    header('Location: murid.php?page=profil'); exit;
                }
            }

            $sql .= ' WHERE id=?'; $types .= 'i'; $params[] = $uid;
            
            $st = mysqli_prepare($koneksi, $sql);
            if ($st) {
                mysqli_stmt_bind_param($st, $types, ...$params);
                $ok = mysqli_stmt_execute($st); mysqli_stmt_close($st);
                flash_murid($ok ? 'Profil Berhasil Diperbarui.' : 'Profil Gagal Diperbarui.', $ok ? 'success' : 'error');
            }
        }
        header('Location: murid.php?page=profil'); exit;
    }

    if (isset($_POST['gabung_kelas'])) {
        $kode = strtoupper(trim($_POST['kode_gabung'] ?? ''));
        $kelas = $kode !== '' ? stmt_row($koneksi, "SELECT id,nama_kelas FROM kelas WHERE kode_gabung=? LIMIT 1", 's', [$kode]) : null;
        if (!$kelas) {
            $_SESSION['kode_gabung_pending'] = $kode;
            $_SESSION['join_error'] = 'Kode kelas tidak ditemukan. Periksa kode lalu coba lagi.';
        } else {
            $kid = (int)$kelas['id'];
            $anggota = stmt_row($koneksi, "SELECT id,status FROM anggota_kelas WHERE kelas_id=? AND user_id=? LIMIT 1", 'ii', [$kid,$uid]);
            if ($anggota) {
                if (($anggota['status'] ?? 'disetujui') === 'disetujui') {
                    flash_murid('Kamu Sudah Tergabung Di Kelas Ini.', 'info');
                } else {
                    mysqli_query($koneksi, "UPDATE anggota_kelas SET status='pending' WHERE id=".$anggota['id']);
                    flash_murid('Permintaan Bergabung Dikirim Ulang.', 'success');
                }
            } else {
                mysqli_query($koneksi, "INSERT INTO anggota_kelas (kelas_id,user_id,status) VALUES ($kid, $uid, 'pending')");
                flash_murid('Permintaan Bergabung Dikirim. Tunggu Persetujuan Guru.', 'success');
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
                flash_murid($ok ? 'Kehadiran Berhasil Dicatat.' : 'Absensi Gagal Disimpan.', $ok ? 'success' : 'error');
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
                    flash_murid($ok ? 'Tugas Berhasil Dikumpulkan.' : 'Gagal Menyimpan Tugas.', $ok ? 'success' : 'error');
                }
            }
        }
        header('Location: murid.php?page=tugas'.($tid > 0 ? '&open='.$tid : '')); exit;
    }

    if (isset($_POST['kirim_laporan'])) {
        $terlaporId = (int)($_POST['terlapor_id'] ?? 0);
        $namaTerlapor = trim($_POST['nama_terlapor'] ?? '');
        $kategori = trim($_POST['kategori'] ?? '');
        $deskripsi = trim($_POST['deskripsi'] ?? '');
        $kategoriValid = ['Perkataan Kasar / Bullying', 'Pelecehan / Tindak Kekerasan', 'Kecurangan / Menyontek', 'Sikap Tidak Profesional', 'Lainnya'];

        // Form murid memakai isian nama (bukan pilihan), jadi ID pengguna dicari dari nama yang diketik.
        if ($terlaporId <= 0 && $namaTerlapor !== '') {
            $cariTarget = stmt_row($koneksi, "SELECT id FROM login WHERE LOWER(nama) = LOWER(?) AND jenis IN ('guru','murid') AND id<>? LIMIT 1", 'si', [$namaTerlapor, $uid]);
            if ($cariTarget) $terlaporId = (int)$cariTarget['id'];
        }

        if ($terlaporId <= 0) {
            flash_murid($namaTerlapor !== '' ? 'Nama pengguna tidak ditemukan. Ketik nama sesuai saran yang muncul, lalu kirim lagi.' : 'Nama pengguna yang dilaporkan wajib diisi.', 'error');
        } elseif (!in_array($kategori, $kategoriValid, true)) {
            flash_murid('Pilih kategori masalah yang sesuai.', 'error');
        } elseif ($deskripsi === '') {
            flash_murid('Keterangan dan detail masalah wajib diisi.', 'error');
        } else {
            $target = stmt_row($koneksi, "SELECT id,jenis FROM login WHERE id=? AND jenis IN ('guru','murid') AND id<>? LIMIT 1", 'ii', [$terlaporId, $uid]);
            if (!$target) {
                flash_murid('Pengguna yang dilaporkan tidak ditemukan.', 'error');
            } else {
                $st = mysqli_prepare($koneksi, "INSERT INTO laporan_pengguna (pelapor_id,terlapor_id,kategori,deskripsi) VALUES (?,?,?,?)");
                mysqli_stmt_bind_param($st, 'iiss', $uid, $terlaporId, $kategori, $deskripsi);
                $ok = mysqli_stmt_execute($st); mysqli_stmt_close($st);
                flash_murid($ok ? 'Laporan Berhasil Dikirim. Terima Kasih, Pihak Sekolah Akan Meninjau Laporanmu.' : 'Laporan Gagal Terkirim, Coba Lagi.', $ok ? 'success' : 'error');
            }
        }
        header('Location: murid.php?page=laporan'); exit;
    }
}

/* =========================
   DATA DASHBOARD & NOTIFIKASI GABUNGAN
   ========================= */
$kelasSaya = stmt_rows($koneksi, "SELECT k.id,k.nama_kelas,k.kode_gabung,k.guru_id,k.tahun_ajaran,COALESCE(ak.status,'disetujui') status_izin,l.nama nama_guru,(SELECT COUNT(*) FROM anggota_kelas a2 WHERE a2.kelas_id=k.id AND COALESCE(a2.status,'disetujui')='disetujui') jumlah_anggota,(SELECT COUNT(*) FROM tugas t2 WHERE t2.kelas_id=k.id) jumlah_tugas FROM anggota_kelas ak JOIN kelas k ON k.id=ak.kelas_id LEFT JOIN login l ON l.id=k.guru_id WHERE ak.user_id=? ORDER BY k.id DESC", 'i', [$uid]);

$kodePrefill = '';
if (!empty($_SESSION['kode_gabung_pending'])) {
    $kodePrefill = strtoupper(substr((string)$_SESSION['kode_gabung_pending'], 0, 30));
    unset($_SESSION['kode_gabung_pending']);
}
$joinError = '';
if (!empty($_SESSION['join_error'])) {
    $joinError = (string)$_SESSION['join_error'];
    unset($_SESSION['join_error']);
}

$jumlahKelasSaya = count($kelasSaya);
$jumlahKelasDisetujui = 0;
$jumlahKelasMenunggu = 0;
$jumlahKelasDitolak = 0;
foreach ($kelasSaya as $itemKelas) {
    $statusKelas = $itemKelas['status_izin'] ?? 'disetujui';
    if ($statusKelas === 'pending') $jumlahKelasMenunggu++;
    elseif ($statusKelas === 'ditolak') $jumlahKelasDitolak++;
    else $jumlahKelasDisetujui++;
}
$kelasDisetujui = [];
foreach ($kelasSaya as $k) if (($k['status_izin'] ?? 'disetujui') === 'disetujui') $kelasDisetujui[] = (int)$k['id'];
$inKelas = $kelasDisetujui ? implode(',', $kelasDisetujui) : '0';

$statTugas = 0; $statQuiz = 0;
if ($inKelas !== '0') {
    $statTugas = (int)(mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) jml FROM tugas WHERE kelas_id IN ($inKelas)"))['jml'] ?? 0);
    $statQuiz = (int)(mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) jml FROM quiz WHERE kelas_id IN ($inKelas) AND published_at IS NOT NULL"))['jml'] ?? 0);
}

$notifikasi = [];
// 1. Ambil Notifikasi Tugas & Kuis dari kelas
if ($inKelas !== '0') {
    $r = mysqli_query($koneksi, "SELECT t.id, t.judul_tugas AS judul, 'tugas' AS tipe, t.created_at AS tanggal, COALESCE(t.deskripsi, '') AS isi FROM tugas t WHERE t.kelas_id IN ($inKelas) UNION ALL SELECT q.id, q.judul AS judul, 'quiz' AS tipe, q.created_at AS tanggal, COALESCE(q.deskripsi, '') AS isi FROM quiz q WHERE q.kelas_id IN ($inKelas)");
    if ($r) {
        while ($x = mysqli_fetch_assoc($r)) {
            $x['kunci'] = notifikasi_kunci($x['tipe'], $x['id']);
            $notifikasi[] = $x;
        }
    }
}

// 2. Ambil Pengumuman / Broadcast dari Waka
try {
    $r_waka = mysqli_query($koneksi, "SELECT p.id, p.judul, 'pengumuman' AS tipe, p.waktu AS tanggal, p.isi FROM pengumuman p WHERE p.target IN ('semua', 'murid')");
    if ($r_waka) {
        while ($p = mysqli_fetch_assoc($r_waka)) {
            $p['kunci'] = notifikasi_kunci('pengumuman', $p['id']);
            $notifikasi[] = $p;
        }
    }
} catch (mysqli_sql_exception $ex) {
    // Abaikan jika tabel belum tersedia
}

// 3. Tandai status dibaca memakai kunci yang stabil, lalu urutkan terbaru lebih dulu.
usort($notifikasi, function($a, $b) {
    return strtotime($b['tanggal']) - strtotime($a['tanggal']);
});
$kunciNotifikasi = [];
foreach ($notifikasi as $n) {
    $kunciNotifikasi[] = $n['kunci'];
}
$sudahDibaca = notifikasi_sudah_dibaca($koneksi, $uid, $kunciNotifikasi);
$jumlahBelumDibaca = 0;
foreach ($notifikasi as &$n) {
    $n['dibaca'] = isset($sudahDibaca[$n['kunci']]);
    if (!$n['dibaca']) $jumlahBelumDibaca++;
}
unset($n);

$halamanNotifikasi = in_array($_GET['page'] ?? '', ['notif', 'notifikasi'], true);
if ($halamanNotifikasi && $jumlahBelumDibaca > 0) {
    notifikasi_tandai_dibaca($koneksi, $uid, $kunciNotifikasi);
    foreach ($notifikasi as &$n) {
        $n['dibaca'] = true;
    }
    unset($n);
    $jumlahBelumDibaca = 0;
}

$kunciTugasBelum = [];
foreach ($notifikasi as $n) {
    if ($n['tipe'] === 'tugas' && empty($n['dibaca'])) $kunciTugasBelum[] = $n['kunci'];
}
$adaTugasBaru = count($kunciTugasBelum) > 0;
if (($_GET['page'] ?? '') === 'tugas' && $adaTugasBaru) {
    notifikasi_tandai_dibaca($koneksi, $uid, $kunciTugasBelum);
    foreach ($notifikasi as &$n) {
        if ($n['tipe'] === 'tugas') $n['dibaca'] = true;
    }
    unset($n);
    $jumlahBelumDibaca -= count($kunciTugasBelum);
    if ($jumlahBelumDibaca < 0) $jumlahBelumDibaca = 0;
    $adaTugasBaru = false;
}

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
<link rel="icon" type="image/png" href="assets/img/logo-slearning.png">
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
    --space-1: 8px; --space-2: 12px; --space-3: 16px; --space-4: 24px; --space-5: 32px;
    --red-bg: #fff0f0; --red-tx: #b42318; --red-bd: #f5c2c0;
    --green-bg: #E8F0E8; --green-tx: #2F402F; --green-bd: #D1E0D1;
    --blue-bg: #FFF8D6; --blue-tx: #2F402F; --blue-bd: #F2E7B5;
    
    --yellow: #fff8d6; --sage: #6d8c6d; --sage-dark: #577357; 
    --sage-light: #e8f0e8; --ink: #2F402F; --muted: #6D8C6D; --line: #D1E0D1;
}
* { box-sizing: border-box; }
body { margin: 0; background: var(--sage-body); color: var(--sage-900); font-family: 'Plus Jakarta Sans', Arial, sans-serif; min-height: 100vh; }
:focus-visible { outline: 3px solid var(--sage-500); outline-offset: 2px; }
a { color: inherit; text-decoration: none; }
a, button, select, summary, label { cursor: pointer; }
button:disabled { cursor: not-allowed; }

/* ================= Navbar Konsisten dengan Guru.php ================= */
.header { background: linear-gradient(180deg, var(--nav-yellow) 0%, #FFF8D6 100%); position: relative; z-index: 10; padding-top: 16px; border-bottom: 1px solid var(--nav-yellow-dark); box-shadow: var(--shadow-sm); }
.header-top { display: flex; justify-content: space-between; align-items: center; max-width: 1200px; margin: 0 auto; padding: 0 32px 16px; }
.logo-container { display: flex; align-items: center; gap: 16px; }

/* Chip profil di kanan header (sama dengan guru.php & waka.php) */
.header-icons > .profile-chip { display: flex; align-items: center; gap: 10px; padding: 5px 12px 5px 5px; border-radius: 999px; background: #FFFFFF; border: 1px solid var(--sage-50); box-shadow: var(--shadow-sm); }
.header-icons > .profile-chip:hover { background: #FFFFFF; border-color: var(--sage-100); transform: translateY(-2px); }
.profile-chip-avatar { width: 38px; height: 38px; border-radius: 50%; object-fit: cover; border: 2px solid var(--sage-100); background: var(--sage-50); flex-shrink: 0; }
span.profile-chip-avatar { display: flex; align-items: center; justify-content: center; font-size: 13px; font-weight: 800; color: var(--sage-800); letter-spacing: 0.02em; }
.profile-chip-text { display: flex; flex-direction: column; line-height: 1.25; min-width: 0; text-align: left; }
.profile-chip-text strong { font-size: 13px; font-weight: 800; color: var(--sage-800); max-width: 150px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.profile-chip-text small { font-size: 10.5px; font-weight: 700; color: var(--sage-500); text-transform: uppercase; letter-spacing: 0.06em; }
.profile-chip-chevron { width: 14px !important; height: 14px !important; color: var(--sage-300); flex-shrink: 0; }

/* Foto profil di halaman pengaturan */
.profile-photo-row { display: flex; align-items: center; gap: 20px; margin-bottom: 28px; padding: 20px; background: var(--sage-body); border: 1px dashed var(--sage-100); border-radius: var(--radius-md); }
.profile-avatar-lg { width: 88px; height: 88px; border-radius: 24px; object-fit: cover; border: 3px solid #FFFFFF; box-shadow: var(--shadow-md); background: var(--sage-50); flex-shrink: 0; }
span.profile-avatar-lg { display: flex; align-items: center; justify-content: center; font-size: 28px; font-weight: 800; color: var(--sage-800); background: var(--sage-100); }
.profile-photo-field { flex: 1; min-width: 0; }
.profile-photo-field input[type="file"] { max-width: 100%; background: #FFFFFF; }

/* ================= HALAMAN QUIZ MURID ================= */
.kelas-stat-icon.live { background: var(--red-bg); color: var(--red-tx); border-color: var(--red-bd); }
.quiz-filter { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; padding: 12px 14px; margin-bottom: 18px; background: var(--sage-body); border: 1px solid var(--sage-50); border-radius: var(--radius-md); }
.quiz-filter-label { margin-right: auto; font-size: 11px; font-weight: 800; letter-spacing: 0.7px; text-transform: uppercase; color: var(--sage-600); }
.quiz-filter button { display: inline-flex; align-items: center; gap: 5px; border: 1px solid var(--sage-100); background: #fff; color: var(--sage-600); padding: 8px 14px; border-radius: 999px; font-size: 11.5px; font-weight: 800; font-family: inherit; cursor: pointer; transition: 0.2s ease; }
.quiz-filter button:hover { border-color: var(--sage-300); color: var(--sage-800); }
.quiz-filter button.active { background: var(--sage-800); border-color: var(--sage-800); color: #fff; }
.quiz-filter button span { opacity: 0.7; margin-left: 2px; }
.quiz-hero-desc { margin: 0 0 16px; max-width: 620px; font-size: 13px; line-height: 1.7; color: #D1E0D1; font-weight: 500; }
.quiz-item { border-left-color: var(--sage-300); }
.quiz-item.is-live { border-left-color: var(--red-tx); box-shadow: 0 0 0 3px rgba(180, 35, 24, 0.06); }
.quiz-item.is-done { border-left-color: var(--sage-600); }
.quiz-item.is-live .tugas-item-icon { background: var(--red-bg); color: var(--red-tx); border-color: var(--red-bd); }
.quiz-item.is-done .tugas-item-icon { background: var(--sage-50); color: var(--sage-600); border-color: var(--sage-100); }
.quiz-desc { margin: 12px 0 0; padding: 11px 14px; background: var(--sage-body); border-left: 3px solid var(--sage-100); border-radius: 10px; font-size: 13px; line-height: 1.6; color: var(--sage-800); font-weight: 500; overflow-wrap: anywhere; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.quiz-live-strip { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; margin-top: 14px; padding: 10px 13px; border-radius: 10px; background: var(--red-bg); border: 1px solid var(--red-bd); color: var(--red-tx); font-size: 12px; font-weight: 700; }
.quiz-live-strip b { font-variant-numeric: tabular-nums; font-size: 13px; }
.quiz-note { display: flex; align-items: center; gap: 7px; margin-top: 14px; padding: 10px 13px; border-radius: 10px; background: #FFF8D6; border: 1px solid #F2E7B5; color: #577357; font-size: 12px; font-weight: 600; }
.quiz-note.muted { background: var(--sage-body); border-color: var(--sage-100); color: var(--sage-600); }
.quiz-card-foot { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-top: 16px; padding-top: 14px; border-top: 1px dashed var(--sage-100); }
.quiz-help { font-size: 12px; font-weight: 700; color: var(--sage-600); }
.quiz-btn { display: inline-flex; align-items: center; justify-content: center; gap: 7px; min-height: 42px; padding: 0 20px; border-radius: 50px; background: var(--sage-600); color: #fff; font-size: 12.5px; font-weight: 800; text-decoration: none; border: 0; transition: 0.2s ease; white-space: nowrap; }
.quiz-btn:hover { background: var(--sage-800); transform: translateY(-1px); }
.quiz-btn.live { background: var(--red-tx); }
.quiz-btn.live:hover { background: #951d14; }
.quiz-btn.disabled { background: var(--sage-50); color: var(--sage-600); border: 1px solid var(--sage-100); cursor: not-allowed; }
.quiz-btn.disabled:hover { transform: none; background: var(--sage-50); }
.quiz-item .tugas-nilai { margin-top: 14px; margin-bottom: 0; }
.quiz-live-dot { width: 7px; height: 7px; border-radius: 50%; background: currentColor; flex-shrink: 0; animation: quizPulse 1.7s infinite; }
@keyframes quizPulse { 70% { box-shadow: 0 0 0 7px rgba(180, 35, 24, 0); } 100% { box-shadow: 0 0 0 0 rgba(180, 35, 24, 0); } }
@media (max-width: 768px) {
    .quiz-filter { gap: 6px; padding: 10px; }
    .quiz-filter-label { width: 100%; margin: 0 0 2px; }
    .quiz-card-foot .quiz-btn { width: 100%; }
}

.logo { display: flex; align-items: center; gap: 10px; text-decoration: none; font-size: 22px; font-weight: 800; color: var(--sage-800); letter-spacing: -0.5px; }
.logo .logo-mark { display:flex; align-items:center; flex-shrink:0; }
.logo .logo-mark img { width:34px; height:34px; object-fit:contain; }

.header-icons { display: flex; align-items: center; gap: 14px; }
.header-icons a { color: var(--sage-600); transition: all 0.3s ease; position: relative; display: flex; align-items: center; text-decoration: none; background: #FFFFFF; padding: 10px; border-radius: 50%; border: 1px solid var(--sage-50); box-shadow: var(--shadow-sm); }
.header-icons a:hover { color: var(--sage-900); background: var(--sage-50); transform: translateY(-2px); border-color: var(--sage-100); }
.header-icons svg { width: 20px; height: 20px; }
.notif-dot { position: absolute; top: -2px; right: -2px; width: 10px; height: 10px; background: var(--red-tx); border-radius: 50%; border: 2px solid #FFFFFF; }

.nav-tabs { display: flex; justify-content: flex-start; gap: 8px; max-width: 1200px; margin: 0 auto; padding: 0 32px; overflow-x: auto; white-space: nowrap; -webkit-overflow-scrolling: touch; }
.nav-tabs::-webkit-scrollbar { display: none; }
.nav-tab { display: flex; align-items: center; padding: 14px 20px; text-decoration: none; color: var(--sage-600); font-size: 14px; font-weight: 700; transition: all 0.3s ease; position: relative; border-radius: var(--radius-sm) var(--radius-sm) 0 0; }
.nav-tab:hover { color: var(--sage-800); background: rgba(255, 255, 255, 0.6); }
.nav-tab.active { color: var(--sage-900); background: #FFFFFF; }
.nav-tab.active::after { content: ''; position: absolute; bottom: 0; left: 15%; width: 70%; height: 3px; background: var(--sage-500); border-radius: 4px 4px 0 0; }
.nav-tab .notif-dot { top: 9px; right: 6px; width: 9px; height: 9px; border-width: 2px; }
.nav-tab.tab-warning { color: var(--red-tx); }
.nav-tab.tab-warning.active { color: var(--red-tx); }
.nav-tab.tab-warning.active::after { background: var(--red-tx); }

.dropdown { position: relative; }
.dropdown-content { display: none; position: absolute; right: 0; top: 55px; background-color: #FFFFFF; min-width: 180px; box-shadow: var(--shadow-md); border-radius: var(--radius-sm); border: 1px solid var(--sage-100); z-index: 100; overflow: hidden; }
.dropdown-content a { color: var(--sage-800); padding: 14px 18px; text-decoration: none; display: flex; align-items: center; justify-content: space-between; font-size: 13px; font-weight: 700; border-bottom: 1px solid var(--sage-50); border-radius: 0; box-shadow: none; }
.dropdown-content a:hover { background-color: var(--sage-50); transform: none; }
.dropdown-content .badge-notif { background: var(--red-tx); color: white; padding: 2px 6px; border-radius: 4px; font-size: 10px; }
.show-dropdown { display: block; }

/* Modal Panduan */
.modal-overlay { display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(29, 38, 29, 0.6); align-items: center; justify-content: center; backdrop-filter: blur(4px); }
.modal-content { background-color: #fff; padding: 30px; border-radius: var(--radius-md); max-width: 500px; width: 90%; box-shadow: var(--shadow-lg); animation: modalFadeIn 0.3s ease-out; }
@keyframes modalFadeIn { from { transform: translateY(-20px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
.modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; border-bottom: 2px dashed var(--sage-100); padding-bottom: 16px; }
.modal-header h3 { color: var(--sage-900); font-size: 18px; font-weight: 800; display: flex; align-items: center; gap: 8px; margin: 0; }
.close-btn { background: var(--sage-50); border: none; width: 32px; height: 32px; border-radius: 50%; font-size: 20px; cursor: pointer; display: flex; align-items: center; justify-content: center; transition: 0.2s; }
.close-btn:hover { background: var(--red-tx); color: #fff; }
.modal-body ul { list-style: none; padding-left: 0; margin: 0; }
.modal-body li { margin-bottom: 14px; font-size: 13.5px; color: var(--sage-600); line-height: 1.6; padding-left: 28px; position: relative; }
.modal-body li::before { content: ''; position: absolute; left: 0; top: 2px; width: 16px; height: 16px; background: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23577357' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Ccircle cx='12' cy='12' r='9'/%3E%3Cpath d='m8.5 12.5 2.5 2.5 5-5.5'/%3E%3C/svg%3E") center / contain no-repeat; }
.modal-body li strong { color: var(--sage-900); font-weight: 800; }

/* ================= Body Styling ================= */
.container{max-width:1100px;margin:30px auto;padding:0 22px 60px}
.card{background:#fff;border:1px solid var(--line);border-radius:18px;padding:25px;margin-bottom:18px;box-shadow:var(--shadow-sm)}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px}.stat{display:flex;gap:15px;align-items:center}.stat-icon{font-size:25px;background:var(--yellow);padding:15px;border-radius:14px; display:flex; align-items:center; justify-content:center;}
.muted{color:var(--muted);font-size:13px}
.btn{display:inline-block;background:var(--sage);color:#fff;border:0;border-radius:30px;padding:11px 17px;font-weight:800;font-size:13px;cursor:pointer; text-decoration:none; text-align:center;}
.btn:hover{background:var(--sage-dark)}.btn-light{background:#fff;color:var(--sage-dark);border:1px solid var(--line)}
input,select,textarea{font:inherit;width:100%;padding:12px;border:1px solid var(--line);border-radius:10px;background:#F4F7F5;margin:6px 0 14px; outline: none; transition: all 0.3s ease;}
input:focus,select:focus,textarea:focus { border-color: var(--sage); box-shadow: 0 0 0 4px rgba(109, 140, 109, 0.1); }
label{font-size:13px;font-weight:700}
table{width:100%;border-collapse:collapse}td,th{text-align:left;padding:12px;border-bottom:1px solid var(--line);font-size:13px}
.alert{padding:13px 16px;border-radius:12px;margin-bottom:18px;background:#E8F0E8;color:#2F402F; border-left:4px solid #6d8c6d;}
.alert.error{background:var(--red-bg);color:var(--red-tx); border-left-color:var(--red-tx);}
.alert.info{background:#FFF8D6;color:#2F402F; border-left-color:#577357;}

/* Status Badges untuk Absensi & Tugas */
.badge-status { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 700; padding: 6px 12px; border-radius: 50px; }
.badge-hijau { background: var(--green-bg); color: var(--green-tx); border: 1px solid var(--green-bd); }
.badge-kuning { background: var(--nav-yellow); color: #577357; border: 1px solid var(--nav-yellow-dark); }
.badge-biru { background: var(--blue-bg); color: var(--blue-tx); border: 1px solid var(--blue-bd); }
.badge-sage { background: var(--sage-50); color: var(--sage-800); border: 1px solid var(--sage-100); }
.badge-merah { background: var(--red-bg); color: var(--red-tx); border: 1px solid var(--red-bd); }
.badge-abu { background: #F4F7F5; color: #577357; border: 1px solid #D1E0D1; }

/* ================= NOTIFIKASI & PENGUMUMAN ================= */
/* 24px rhythm separates the summary, filters, and list so each item can be scanned. */
.notice-summary { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: var(--space-3); margin-bottom: var(--space-4); }
.notice-summary-item { display: flex; flex-direction: column; justify-content: center; min-width: 0; background: #fff; border: 1px solid var(--sage-50); border-radius: var(--radius-md); padding: 18px 20px; box-shadow: var(--shadow-sm); }
.notice-summary-item span { display: block; font-size: 12px; font-weight: 700; color: var(--sage-600); margin-bottom: 6px; overflow-wrap: anywhere; }
.notice-summary-item strong { display: block; font-size: 20px; font-weight: 800; color: var(--sage-900); line-height: 1.2; overflow-wrap: anywhere; }
.notice-toolbar { display: grid; grid-template-columns: minmax(220px, 2fr) minmax(150px, 1fr) minmax(150px, 1fr); gap: var(--space-3); padding: var(--space-3); margin-bottom: var(--space-4); background: #fff; border: 1px solid var(--sage-50); border-radius: var(--radius-md); }
.notice-field label { display: block; font-size: 12px; font-weight: 700; color: var(--sage-800); margin-bottom: 8px; }
.notice-field input, .notice-field select { margin: 0; min-height: 44px; }
.notice-search { position: relative; margin: 0; }
.notice-search svg { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: var(--sage-300); pointer-events: none; }
.notice-search input { padding-left: 42px; }
.notice-list-head { display: flex; justify-content: space-between; align-items: baseline; gap: var(--space-3); flex-wrap: wrap; margin-bottom: var(--space-3); }
.notice-list-head h3 { font-size: 18px; font-weight: 800; color: var(--sage-900); margin: 0; }
.notice-list-head p { font-size: 13px; color: var(--sage-600); font-weight: 600; margin: 0; }
.notice-list { display: flex; flex-direction: column; gap: var(--space-3); }
.notice-card { display: flex; gap: var(--space-3); padding: 22px; background: #fff; border: 1px solid var(--sage-50); border-radius: var(--radius-lg); box-shadow: var(--shadow-sm); transition: transform 0.2s, box-shadow 0.2s, border-color 0.2s; }
.notice-card:hover { transform: translateY(-2px); box-shadow: var(--shadow-md); border-color: var(--sage-100); }
.notice-card[hidden] { display: none; }
.notice-icon { width: 46px; height: 46px; min-width: 46px; border-radius: 14px; display: flex; align-items: center; justify-content: center; background: var(--sage-50); color: var(--sage-600); border: 1px solid var(--sage-100); }
.notice-icon.pengumuman { background: var(--nav-yellow); color: var(--sage-800); border: 1px solid var(--nav-yellow-dark); }
.notice-main { flex: 1; min-width: 0; display: flex; flex-direction: column; }
.notice-head { display: flex; align-items: center; min-height: 60px; gap: var(--space-3); }
.notice-foot { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); min-height: 68px; margin-top: var(--space-3); }
.notice-title { font-size: 16.5px; line-height: 1.4; font-weight: 800; color: var(--sage-900); margin: 0 0 10px; overflow-wrap: anywhere; }
.notice-meta { display: flex; align-items: center; gap: var(--space-2); flex-wrap: wrap; font-size: 12.5px; color: var(--sage-600); font-weight: 600; }
.notice-date-inline { display: inline-flex; align-items: center; gap: 6px; }
.notice-badge { display: inline-flex; align-items: center; padding: 5px 11px; border-radius: 8px; font-size: 11.5px; font-weight: 700; background: var(--sage-50); color: var(--sage-800); }
.notice-badge.pengumuman { background: var(--nav-yellow); color: var(--sage-800); border: 1px solid var(--nav-yellow-dark); }
.notice-badge.quiz { background: var(--sage-100); color: var(--sage-800); }
.notice-link { display: inline-flex; align-items: center; flex-shrink: 0; margin-left: auto; min-height: 44px; padding: 0 16px; border-radius: var(--radius-sm); background: var(--sage-50); color: var(--sage-800); font-size: 13px; font-weight: 700; white-space: nowrap; }
.notice-link:hover { background: var(--sage-100); }
.notice-body { flex: 1; min-width: 0; height: 68px; padding: 10px 14px; border-radius: var(--radius-sm); background: var(--sage-body); color: var(--sage-800); font-size: 14px; line-height: 1.65; font-weight: 500; overflow-wrap: anywhere; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.notice-empty { text-align: center; padding: 48px 24px; background: #fff; border: 1px dashed var(--sage-100); border-radius: var(--radius-lg); }
.notice-empty[hidden] { display: none; }
.notice-empty svg { color: var(--sage-300); margin-bottom: 14px; }
.notice-empty p { color: var(--sage-600); font-weight: 600; font-size: 14px; margin: 0 0 var(--space-3); }
.notice-reset { min-height: 44px; }
@media (prefers-reduced-motion: reduce) { .notice-card, .kelas-card, .btn, .modal-content { transition: none !important; transform: none !important; animation: none !important; } }

/* ================= KELAS MURID ================= */
/* Tombol aksi kelas memakai bahasa tombol yang sama dengan "Lihat Ruang Kelas": sage tua, teks putih, radius 12px, tipografi 13px/700. */
.kelas-action-card { display: flex; align-items: center; gap: var(--space-3); padding: var(--space-3); margin-bottom: var(--space-4); }
.kelas-action-icon { width: 44px; height: 44px; min-width: 44px; border-radius: 14px; display: flex; align-items: center; justify-content: center; background: var(--sage-50); color: var(--sage-600); border: 1px solid var(--sage-100); }
.kelas-action-copy { flex: 1; min-width: 0; }
.kelas-action-copy h2 { margin: 0 0 4px; font-size: 17px; font-weight: 800; color: var(--sage-900); line-height: 1.35; }
.kelas-action-copy p { margin: 0; font-size: 12.5px; font-weight: 600; color: var(--sage-600); line-height: 1.5; }
.join-trigger,
.join-batal,
.join-submit {
  align-items: center;
  background: var(--sage-600);
  border: 0;
  border-radius: var(--radius-sm);
  color: #fff;
  display: inline-flex;
  font-family: inherit;
  font-size: 13px;
  font-weight: 700;
  gap: 8px;
  justify-content: center;
  min-height: 44px;
  padding: 0 16px;
  white-space: nowrap;
}
.join-trigger:hover,
.join-batal:hover,
.join-submit:hover { background: var(--sage-800); }
.join-trigger svg { width: 18px; height: 18px; flex-shrink: 0; }

.join-overlay:not([hidden]) { display: flex; padding: var(--space-3); }
.join-modal { width: min(420px, 100%); max-height: calc(100vh - 32px); padding: 22px; overflow-y: auto; }
.join-modal .modal-header { align-items: flex-start; gap: var(--space-3); margin-bottom: var(--space-3); padding-bottom: var(--space-3); }
.join-modal .close-btn { width: 44px; height: 44px; min-width: 44px; border-radius: var(--radius-sm); }
.join-modal-desc { margin: 0 0 var(--space-3); font-size: 13.5px; font-weight: 600; color: var(--sage-600); line-height: 1.6; }
.join-error { margin: 0 0 var(--space-3); padding: 12px 14px; border-radius: var(--radius-sm); background: var(--red-bg); border: 1px solid var(--red-bd); color: var(--red-tx); font-size: 13px; font-weight: 700; line-height: 1.5; }
.join-form { display: grid; gap: 6px; margin: 0; }
.join-form label { display: block; color: var(--sage-800); }
.join-form input { margin: 0; min-height: 44px; background: #fff; border-color: var(--nav-yellow-dark); text-transform: uppercase; font-weight: 700; letter-spacing: 0.4px; }
.join-form input:focus { border-color: var(--sage-500); }
.join-help { margin: 0 !important; font-size: 12px !important; font-weight: 600 !important; color: var(--sage-600) !important; line-height: 1.5; }
.join-modal-actions { display: grid; grid-template-columns: 1fr 1fr; gap: var(--space-2); margin-top: var(--space-3); }
.join-modal-actions .btn { min-height: 44px; width: 100%; }
.join-modal-actions .join-batal { order: 1; }
.join-modal-actions .join-submit { order: 2; }
.join-modal-actions .join-submit[aria-busy="true"] { opacity: 0.8; }
.join-modal-open { overflow: hidden; }

.kelas-list { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: var(--space-3); }
.kelas-card { display: flex; flex-direction: column; gap: var(--space-3); padding: 20px; background: #fff; border: 1px solid var(--sage-50); border-radius: var(--radius-md); box-shadow: var(--shadow-sm); transition: transform 0.2s, box-shadow 0.2s, border-color 0.2s; }
.kelas-card:hover { transform: translateY(-2px); box-shadow: var(--shadow-md); border-color: var(--sage-100); }
.kelas-card[hidden] { display: none; }
.notice-list-title { display: flex; align-items: center; gap: var(--space-2); }
.notice-list-icon { width: 40px; height: 40px; border-radius: 12px; display: flex; align-items: center; justify-content: center; background: var(--sage-50); color: var(--sage-600); }
.kelas-card-top { display: flex; align-items: flex-start; gap: var(--space-2); }
.kelas-initial { width: 44px; height: 44px; min-width: 44px; border-radius: 12px; display: flex; align-items: center; justify-content: center; background: var(--sage-50); color: var(--sage-800); font-size: 18px; font-weight: 800; border: 1px solid var(--sage-100); }
.kelas-card-heading { flex: 1; min-width: 0; }
.kelas-card-heading h4 { margin: 0 0 4px; font-size: 16px; font-weight: 800; color: var(--sage-900); line-height: 1.35; overflow-wrap: anywhere; }
.kelas-card-heading p { margin: 0; font-size: 12.5px; font-weight: 600; color: var(--sage-600); line-height: 1.5; }
.kelas-card-heading p strong { color: var(--sage-800); }
.kelas-card .badge-status { align-self: flex-start; white-space: nowrap; }
.kelas-meta { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1px; background: var(--sage-50); border: 1px solid var(--sage-50); border-radius: var(--radius-sm); overflow: hidden; }
.kelas-meta > div { background: #fff; padding: 10px 12px; min-width: 0; }
.kelas-meta span { display: block; font-size: 10.5px; font-weight: 700; color: var(--sage-600); letter-spacing: 0.3px; margin-bottom: 4px; }
.kelas-meta strong { display: block; font-size: 13px; font-weight: 800; color: var(--sage-800); overflow-wrap: anywhere; }
.kelas-card .notice-link { width: 100%; justify-content: center; gap: 8px; margin-top: auto; background: var(--sage-600); color: #fff; }
.kelas-card .notice-link:hover { background: var(--sage-800); }

/* ================= BERANDA MURID (SENADA DENGAN WAKA) ================= */
.murid-hero { background: var(--sage-900); border-radius: var(--radius-lg); padding: 46px 44px; color: #fff; display: flex; justify-content: space-between; align-items: center; margin-bottom: 32px; position: relative; overflow: hidden; box-shadow: var(--shadow-lg); }
.murid-hero::before { content: ''; position: absolute; right: -5%; top: -50%; width: 400px; height: 400px; background: radial-gradient(circle, rgba(109, 140, 109, 0.35) 0%, transparent 70%); border-radius: 50%; }
.murid-hero::after { content: ''; position: absolute; left: -10%; bottom: -50%; width: 300px; height: 300px; background: radial-gradient(circle, rgba(255, 248, 214, 0.12) 0%, transparent 70%); border-radius: 50%; }
.murid-hero-content { position: relative; z-index: 2; max-width: 650px; }
.murid-hero h1 { color: #fff; font-size: 34px; margin: 0 0 14px; font-weight: 800; letter-spacing: -0.5px; }
.murid-hero h1 span { color: var(--nav-yellow); }
.murid-hero p { font-size: 15.5px; color: #D1E0D1; margin: 0 0 24px; line-height: 1.7; font-weight: 500; }
.murid-hero-btn { background: #fff; color: var(--sage-900); padding: 13px 24px; border-radius: 50px; font-weight: 700; font-size: 13.5px; display: inline-flex; align-items: center; gap: 9px; transition: 0.25s; }
.murid-hero-btn:hover { transform: translateY(-3px); box-shadow: var(--shadow-lg); background: var(--nav-yellow); }
.murid-hero-btn svg { color: var(--sage-600); }
.murid-hero-date { position: absolute; top: 30px; right: 38px; background: rgba(255, 255, 255, 0.1); backdrop-filter: blur(10px); padding: 8px 16px; border-radius: 50px; font-size: 12px; font-weight: 600; border: 1px solid rgba(255, 255, 255, 0.12); display: flex; align-items: center; gap: 7px; color: #fff; z-index: 2; }
.murid-hero-date svg { color: var(--nav-yellow); }

.grid-stat { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px; margin-bottom: 32px; }
.stat-box { background: #fff; border: 1px solid var(--sage-50); border-radius: var(--radius-lg); padding: 26px 24px; display: flex; flex-direction: column; transition: 0.25s; box-shadow: var(--shadow-sm); position: relative; overflow: hidden; }
.stat-box:hover { transform: translateY(-4px); box-shadow: var(--shadow-md); }
.stat-box .stat-icon { width: 48px; height: 48px; padding: 0; background: var(--sage-50); color: var(--sage-600); border-radius: 14px; display: flex; align-items: center; justify-content: center; margin-bottom: 18px; }
.stat-box h3 { margin: 0 0 4px; font-size: 34px; color: var(--sage-900); font-weight: 800; line-height: 1; }
.stat-box p { margin: 0; font-size: 13px; color: var(--sage-600); font-weight: 600; }

.beranda-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-bottom: 32px; }
.panel-section { background: #fff; border-radius: var(--radius-lg); border: 1px solid var(--sage-50); padding: 30px; box-shadow: var(--shadow-sm); }
.panel-title { font-size: 17px; font-weight: 800; color: var(--sage-900); margin-bottom: 22px; display: flex; align-items: center; justify-content: space-between; letter-spacing: -0.2px; gap: 12px; }
.panel-title a { font-size: 12.5px; color: var(--sage-600); font-weight: 700; padding: 6px 12px; background: var(--sage-50); border-radius: 50px; transition: 0.2s; white-space: nowrap; }
.panel-title a:hover { background: var(--sage-100); color: var(--sage-800); }

.quick-action-list { display: flex; flex-direction: column; gap: 14px; }
.quick-action-item { display: flex; align-items: center; gap: 16px; padding: 18px 20px; border-radius: var(--radius-md); border: 1px solid var(--sage-50); background: var(--sage-body); transition: 0.25s; }
.quick-action-item:hover { background: #fff; border-color: var(--sage-300); transform: translateX(6px); box-shadow: var(--shadow-sm); }
.quick-action-item .qa-icon { width: 48px; height: 48px; min-width: 48px; border-radius: 14px; background: #fff; color: var(--sage-600); display: flex; align-items: center; justify-content: center; box-shadow: var(--shadow-sm); }
.quick-action-item .qa-text h4 { margin: 0 0 5px; font-size: 14.5px; color: var(--sage-900); font-weight: 700; }
.quick-action-item .qa-text p { margin: 0; font-size: 12.5px; color: var(--sage-600); font-weight: 500; line-height: 1.45; }

.mini-feed-item { padding: 18px 0; border-bottom: 1px solid var(--sage-50); display: flex; gap: var(--space-3); align-items: flex-start; }
.mini-feed-item:first-child { padding-top: 0; }
.mini-feed-item:last-child { border-bottom: none; padding-bottom: 0; }
.mini-feed-icon { width: 44px; height: 44px; min-width: 44px; border-radius: 14px; background: var(--sage-50); color: var(--sage-600); display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
.mini-feed-icon.pengumuman { background: var(--nav-yellow); color: var(--sage-800); border: 1px solid var(--nav-yellow-dark); }
.mini-feed-icon.quiz { background: var(--sage-100); color: var(--sage-800); }
.mini-feed-content { flex: 1; min-width: 0; }
.mini-feed-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; margin-bottom: 8px; }
.mini-feed-content h5 { margin: 0; font-size: 14.5px; color: var(--sage-900); font-weight: 800; line-height: 1.4; overflow-wrap: anywhere; }
.mini-feed-content p { margin: 0; font-size: 12.5px; color: var(--sage-600); font-weight: 500; line-height: 1.5; }
.feed-type { font-size: 11.5px; padding: 5px 10px; border-radius: 8px; font-weight: 700; flex-shrink: 0; background: var(--sage-50); color: var(--sage-800); }
.feed-type.pengumuman { background: var(--nav-yellow); color: var(--sage-800); border: 1px solid var(--nav-yellow-dark); }
.feed-type.quiz { background: var(--sage-100); color: var(--sage-800); }
.feed-empty { padding: 18px; background: var(--sage-body); border-radius: var(--radius-sm); text-align: center; font-size: 13px; color: var(--sage-600); font-weight: 600; }

/* ================= DETAIL KELAS MURID ================= */
.kelas-hero { position: relative; overflow: hidden; background: linear-gradient(135deg, #1D261D 0%, #1d261d 48%, #2f402f 100%); border-radius: var(--radius-lg); padding: 38px 40px; color: #fff; margin-bottom: 26px; box-shadow: var(--shadow-lg); }
.kelas-hero::before { content: ''; position: absolute; right: -6%; top: -55%; width: 360px; height: 360px; background: radial-gradient(circle, rgba(255, 248, 214, 0.18) 0%, transparent 68%); border-radius: 50%; }
.kelas-hero::after { content: ''; position: absolute; left: -8%; bottom: -60%; width: 320px; height: 320px; background: radial-gradient(circle, rgba(109, 140, 109, 0.4) 0%, transparent 70%); border-radius: 50%; }
.kelas-hero-mark { position: absolute; right: 26px; bottom: -24px; z-index: 1; color: rgba(255, 248, 214, 0.1); pointer-events: none; }
.kelas-hero-top { position: relative; z-index: 2; display: flex; justify-content: space-between; align-items: center; gap: 14px; margin-bottom: 22px; }
.kelas-back { display: inline-flex; align-items: center; gap: 7px; font-size: 12.5px; font-weight: 700; color: #D1E0D1; padding: 7px 13px; border-radius: 50px; background: rgba(255, 255, 255, 0.08); border: 1px solid rgba(255, 255, 255, 0.12); transition: 0.2s; }
.kelas-back:hover { background: rgba(255, 255, 255, 0.16); color: #fff; }
.kelas-status-chip { background: var(--nav-yellow); color: #577357; border: 1px solid var(--nav-yellow-dark); padding: 6px 13px; border-radius: 50px; font-size: 11px; font-weight: 800; letter-spacing: 0.4px; text-transform: uppercase; white-space: nowrap; }
.kelas-hero-content { position: relative; z-index: 2; max-width: 720px; }
.kelas-eyebrow { display: inline-flex; align-items: center; gap: 7px; font-size: 11.5px; font-weight: 800; letter-spacing: 1.2px; text-transform: uppercase; color: var(--nav-yellow); margin-bottom: 10px; }
.kelas-hero h1 { margin: 0 0 16px; font-size: 32px; line-height: 1.2; letter-spacing: -0.5px; color: #fff; font-weight: 800; }
.kelas-hero-meta { display: flex; flex-wrap: wrap; gap: 10px; }
.kelas-meta-item { display: inline-flex; align-items: center; gap: 7px; padding: 7px 12px; border-radius: 50px; background: rgba(255, 255, 255, 0.07); border: 1px solid rgba(255, 255, 255, 0.1); font-size: 12px; font-weight: 600; color: #D1E0D1; }
.kelas-meta-item svg { color: var(--nav-yellow); flex-shrink: 0; }
.kelas-meta-item strong { color: #fff; font-weight: 700; }

.kelas-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 22px; }
.kelas-stat { background: #fff; border: 1px solid var(--sage-50); border-radius: var(--radius-md); padding: 20px; display: flex; align-items: center; gap: 15px; min-width: 0; box-shadow: var(--shadow-sm); transition: transform 0.2s, box-shadow 0.2s, border-color 0.2s; }
.kelas-stat:hover { transform: translateY(-3px); box-shadow: var(--shadow-md); border-color: var(--sage-100); }
.kelas-stat-icon { width: 46px; height: 46px; min-width: 46px; border-radius: 13px; display: flex; align-items: center; justify-content: center; background: var(--nav-yellow); color: #577357; border: 1px solid var(--nav-yellow-dark); }
.kelas-stat-icon.dark { background: var(--sage-900); color: var(--nav-yellow); border-color: var(--sage-900); }
.kelas-stat-icon.green { background: var(--sage-50); color: var(--sage-600); border-color: var(--sage-100); }
.kelas-stat-icon.warn { background: #FFF8D6; color: #577357; border-color: #F2E7B5; }
.kelas-stat h3 { margin: 0 0 3px; font-size: 28px; line-height: 1; color: var(--sage-900); font-weight: 800; overflow-wrap: anywhere; }
.kelas-stat p { margin: 0; font-size: 12px; font-weight: 700; color: var(--sage-600); overflow-wrap: anywhere; }

.kkm-card { background: var(--nav-yellow); border: 1px solid var(--nav-yellow-dark); border-radius: var(--radius-lg); padding: 28px 30px; margin-bottom: 28px; display: grid; grid-template-columns: 0.9fr 1.4fr; gap: 28px; align-items: center; position: relative; overflow: hidden; box-shadow: var(--shadow-sm); }
.kkm-card::after { content: ''; position: absolute; right: -40px; top: -60px; width: 180px; height: 180px; border-radius: 50%; background: rgba(255, 255, 255, 0.35); }
.kkm-left, .kkm-right { position: relative; z-index: 2; }
.kkm-eyebrow { display: inline-flex; align-items: center; gap: 7px; font-size: 11px; font-weight: 800; letter-spacing: 1.2px; text-transform: uppercase; color: #577357; margin-bottom: 8px; }
.kkm-left h2 { margin: 0 0 8px; font-size: 26px; color: var(--sage-900); font-weight: 800; letter-spacing: -0.4px; display: flex; align-items: center; gap: 9px; }
.kkm-left h2 span { display: inline-flex; align-items: center; justify-content: center; min-width: 58px; padding: 3px 12px; border-radius: 50px; background: var(--sage-900); color: var(--nav-yellow); font-size: 22px; }
.kkm-left p { margin: 0 0 8px; font-size: 13px; color: #577357; line-height: 1.6; font-weight: 500; }
.kkm-note { display: inline-flex; align-items: center; gap: 6px; font-size: 11.5px; color: #577357; font-weight: 700; }
.kkm-right { background: rgba(255, 255, 255, 0.6); border: 1px solid rgba(242, 231, 181, 0.9); border-radius: var(--radius-md); padding: 20px 22px; }
.kkm-numbers { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-3); margin-bottom: 16px; }
.kkm-num strong { display: block; font-size: 28px; line-height: 1; font-weight: 800; color: var(--sage-900); }
.kkm-num span { font-size: 11.5px; font-weight: 700; color: var(--sage-600); }
.kkm-num.tuntas strong { color: #2F402F; }
.kkm-num.tidak strong { color: #577357; }
.kkm-progress-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 7px; font-size: 11.5px; font-weight: 700; color: #577357; }
.kkm-progress-head strong { color: var(--sage-900); }
.kkm-track { height: 9px; background: #fff; border: 1px solid #F2E7B5; border-radius: 50px; overflow: hidden; }
.kkm-fill { height: 100%; background: linear-gradient(90deg, var(--sage-500), var(--sage-800)); border-radius: 50px; transition: width 0.4s ease; }
.kkm-progress-note { margin: 8px 0 0; font-size: 11px; color: #577357; font-weight: 600; }

.tugas-section { background: #fff; border: 1px solid var(--sage-50); border-radius: var(--radius-lg); padding: 30px; box-shadow: var(--shadow-sm); }
.tugas-section-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; margin-bottom: 22px; }
.tugas-section-head h2 { margin: 0 0 5px; font-size: 20px; color: var(--sage-900); font-weight: 800; letter-spacing: -0.3px; }
.tugas-section-head p { margin: 0; font-size: 13px; color: var(--sage-600); font-weight: 500; }
.tugas-count { flex-shrink: 0; font-size: 11.5px; font-weight: 800; color: #577357; background: var(--nav-yellow); border: 1px solid var(--nav-yellow-dark); padding: 7px 13px; border-radius: 50px; }
.tugas-item { border: 1px solid var(--sage-50); border-left: 4px solid var(--sage-300); border-radius: var(--radius-md); padding: 18px 20px; margin-bottom: 14px; background: #fff; transition: 0.2s; }
.tugas-item:last-child { margin-bottom: 0; }
.tugas-item:hover { border-color: var(--sage-100); box-shadow: var(--shadow-sm); }
.tugas-item.is-tidak-tuntas { border-left-color: #F2E7B5; }
.tugas-item-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 14px; flex-wrap: wrap; }
.tugas-item-title { display: flex; gap: 12px; align-items: flex-start; }
.tugas-item-title > div { min-width: 0; }
.tugas-item-icon { width: 38px; height: 38px; min-width: 38px; border-radius: 11px; background: var(--nav-yellow); color: #577357; border: 1px solid var(--nav-yellow-dark); display: flex; align-items: center; justify-content: center; }
.tugas-item-title h3 { margin: 0 0 5px; font-size: 15px; font-weight: 800; color: var(--sage-900); overflow-wrap: anywhere; }
.tugas-meta { display: flex; flex-wrap: wrap; gap: 10px; font-size: 12px; color: var(--sage-600); font-weight: 600; }
.tugas-meta span { display: inline-flex; align-items: center; gap: 5px; }
.tugas-meta strong { color: var(--sage-800); }
.tugas-meta .deadline-lewat { color: #577357; }
.tugas-badges { display: flex; flex-wrap: wrap; gap: 7px; justify-content: flex-end; }
.tugas-nilai { margin-top: 14px; padding: 12px 15px; background: var(--nav-yellow); border: 1px solid var(--nav-yellow-dark); border-radius: 12px; display: flex; align-items: center; gap: 14px; flex-wrap: wrap; }
.tugas-nilai.is-tidak-tuntas { background: #FFF8D6; border-color: #F2E7B5; }
.tugas-nilai-score { display: flex; align-items: baseline; gap: 3px; flex-shrink: 0; }
.tugas-nilai-score span { font-size: 10.5px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.6px; color: #577357; margin-right: 4px; }
.tugas-nilai-score strong { font-size: 24px; line-height: 1; font-weight: 800; color: var(--sage-900); }
.tugas-nilai-score small { font-size: 11px; font-weight: 700; color: #577357; }
.tugas-nilai-info { flex: 1; min-width: 200px; font-size: 12.5px; font-weight: 700; color: #577357; }
.tugas-nilai-info .status-tuntas { display: inline-flex; align-items: center; gap: 6px; color: var(--green-tx); }
.tugas-nilai-info .status-tidak { display: inline-flex; align-items: center; gap: 6px; color: #577357; }
.tugas-nilai-info em { display: block; margin-top: 4px; font-size: 12px; font-weight: 500; color: #2F402F; }
.tugas-empty { text-align: center; padding: 40px 20px; background: var(--sage-body); border-radius: var(--radius-md); color: var(--sage-600); font-size: 13.5px; font-weight: 600; }

/* ================= HALAMAN ABSENSI ================= */
.absensi-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(175px, 1fr)); gap: 16px; margin-bottom: 22px; }
.tugas-stats { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: var(--space-3); margin-bottom: var(--space-4); }
.kelas-stat-icon.soft { background: #F4F7F5; color: #577357; border-color: #D1E0D1; }
.absen-form-wrap { margin-top: 14px; padding: 12px 15px; background: var(--nav-yellow); border: 1px solid var(--nav-yellow-dark); border-radius: 12px; }
.absen-form { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
.absen-form-label { font-size: 12px; font-weight: 700; color: #577357; }
.absen-form select { margin: 0; padding: 9px 13px; width: auto; min-width: 150px; background: #fff; border-color: var(--nav-yellow-dark); }
.absen-form .btn { padding: 9px 18px; box-shadow: none; }
.absen-note { margin: 12px 0 0; font-size: 12px; font-weight: 600; color: #577357; background: #FFF8D6; border: 1px solid #F2E7B5; border-radius: 10px; padding: 9px 13px; }

/* ================= REKAP KEHADIRAN DI DETAIL KELAS ================= */
.kehadiran-panel { background: #fff; border: 1px solid var(--sage-50); border-radius: var(--radius-lg); padding: 26px 30px; margin-bottom: 28px; box-shadow: var(--shadow-sm); }
.kehadiran-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; margin-bottom: 20px; }
.kehadiran-head h2 { margin: 0 0 5px; font-size: 20px; font-weight: 800; color: var(--sage-900); letter-spacing: -0.3px; }
.kehadiran-head p { margin: 0; font-size: 13px; color: var(--sage-600); font-weight: 500; }
.kehadiran-badge { flex-shrink: 0; font-size: 11.5px; font-weight: 800; color: #577357; background: var(--nav-yellow); border: 1px solid var(--nav-yellow-dark); padding: 7px 13px; border-radius: 50px; }
.kehadiran-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; }
.kehadiran-item { padding: 16px; border-radius: var(--radius-md); border: 1px solid var(--sage-50); background: var(--sage-body); text-align: center; }
.kehadiran-item strong { display: block; font-size: 24px; line-height: 1; font-weight: 800; color: var(--sage-900); margin-bottom: 5px; }
.kehadiran-item span { font-size: 11.5px; font-weight: 700; color: var(--sage-600); }
.kehadiran-item.hadir { background: #F4F7F5; border-color: #D1E0D1; }
.kehadiran-item.hadir strong { color: #2F402F; }
.kehadiran-item.izin { background: var(--nav-yellow); border-color: var(--nav-yellow-dark); }
.kehadiran-item.izin strong { color: #577357; }
.kehadiran-item.sakit { background: #F4F7F5; border-color: #D1E0D1; }
.kehadiran-item.alpa { background: #FFF8D6; border-color: #F2E7B5; }
.kehadiran-item.alpa strong { color: #577357; }
.kehadiran-note { margin: 14px 0 0; font-size: 11.5px; color: var(--sage-600); font-weight: 600; }

/* ================= HALAMAN TUGAS ================= */
.tugas-accordion { border: 1px solid var(--sage-50); border-left: 4px solid var(--sage-300); border-radius: var(--radius-md); margin-bottom: 14px; background: #fff; overflow: hidden; transition: 0.2s; }
.tugas-accordion[open] { border-color: var(--sage-100); border-left-color: var(--sage-500); box-shadow: var(--shadow-sm); }
.tugas-accordion:last-child { margin-bottom: 0; }
.tugas-accordion summary { list-style: none; cursor: pointer; padding: 18px 20px; display: flex; justify-content: space-between; align-items: flex-start; gap: 14px; flex-wrap: wrap; }
.tugas-accordion summary::-webkit-details-marker { display: none; }
.tugas-accordion summary::marker { content: ''; }
.tugas-accordion summary:hover { background: #F4F7F5; }
.tugas-accordion summary:focus-visible { outline: 2px solid var(--sage-300); outline-offset: -2px; }
.tugas-accordion-right { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
.tugas-chevron { width: 32px; height: 32px; min-width: 32px; border-radius: 50%; background: var(--sage-body); color: var(--sage-600); display: flex; align-items: center; justify-content: center; transition: transform 0.25s ease, background 0.25s ease, color 0.25s ease; }
.tugas-accordion[open] .tugas-chevron { transform: rotate(180deg); background: var(--nav-yellow); color: #577357; }
.tugas-accordion-body { padding: 16px 20px 20px; border-top: 1px dashed var(--sage-50); }
.tugas-detail-desc { margin: 0 0 14px; font-size: 13.5px; color: var(--ink); background: var(--sage-body); padding: 12px 15px; border-radius: 10px; border-left: 3px solid var(--sage-300); line-height: 1.6; }
.tugas-detail-desc strong { display: block; margin-bottom: 4px; color: var(--sage-900); }
.tugas-grade { padding: 12px 16px; background: var(--nav-yellow); border: 1px solid var(--nav-yellow-dark); border-radius: 12px; margin-bottom: 14px; }
.tugas-grade-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; margin-bottom: 5px; }
.tugas-grade-head strong { display: inline-flex; align-items: center; gap: 7px; font-size: 14px; font-weight: 800; color: #577357; }
.tugas-grade p { margin: 0; font-size: 13px; color: #2F402F; line-height: 1.6; }
.tugas-upload-wrap { margin-top: 14px; padding: 13px 15px; background: var(--sage-body); border: 1px dashed var(--sage-100); border-radius: 12px; }
.tugas-upload-form { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; margin: 0; }
.tugas-upload-form input[type="file"] { margin: 0; padding: 9px 11px; width: auto; flex: 1; min-width: 220px; background: #fff; }
.tugas-upload-form .btn { padding: 10px 18px; white-space: nowrap; }
.tugas-upload-note { display: inline-flex; align-items: center; gap: 6px; flex-wrap: wrap; margin: 10px 0 0; font-size: 11.5px; color: var(--sage-600); font-weight: 600; }
.tugas-locked { display: inline-flex; align-items: center; gap: 6px; margin: 12px 0 0; font-size: 12px; font-weight: 700; color: var(--red-tx); background: var(--red-bg); border: 1px solid var(--red-bd); border-radius: 10px; padding: 10px 13px; }

/* ================= HALAMAN LAPOR ================= */
.lapor-hero { position: relative; overflow: hidden; background: linear-gradient(135deg, #1D261D 0%, #1D261D 48%, #2F402F 100%); border-radius: var(--radius-lg); padding: 34px 38px; color: #fff; margin-bottom: 22px; box-shadow: var(--shadow-lg); }
.lapor-hero::before { content: ''; position: absolute; right: -6%; top: -55%; width: 340px; height: 340px; background: radial-gradient(circle, rgba(255, 248, 214, 0.18) 0%, transparent 68%); border-radius: 50%; }
.lapor-hero::after { content: ''; position: absolute; left: -8%; bottom: -60%; width: 300px; height: 300px; background: radial-gradient(circle, rgba(109, 140, 109, 0.4) 0%, transparent 70%); border-radius: 50%; }
.lapor-hero-mark { position: absolute; right: 26px; bottom: -26px; z-index: 1; color: rgba(255, 248, 214, 0.1); pointer-events: none; }
.lapor-hero-top { position: relative; z-index: 2; display: flex; justify-content: space-between; align-items: center; gap: 14px; margin-bottom: 18px; }
.lapor-eyebrow { display: inline-flex; align-items: center; gap: 7px; font-size: 11px; font-weight: 800; letter-spacing: 1.2px; text-transform: uppercase; color: var(--nav-yellow); }
.lapor-eyebrow.dark { color: var(--red-tx); margin-bottom: 6px; }
.lapor-status-chip { background: var(--nav-yellow); color: #577357; border: 1px solid var(--nav-yellow-dark); padding: 6px 13px; border-radius: 50px; font-size: 11px; font-weight: 800; letter-spacing: 0.4px; text-transform: uppercase; white-space: nowrap; }
.lapor-hero-content { position: relative; z-index: 2; max-width: 700px; }
.lapor-hero h1 { margin: 0 0 10px; font-size: 30px; line-height: 1.2; letter-spacing: -0.5px; color: #fff; font-weight: 800; }
.lapor-hero p { margin: 0 0 16px; font-size: 13.5px; line-height: 1.65; color: #D1E0D1; font-weight: 500; }
.lapor-hero-meta { display: flex; flex-wrap: wrap; gap: 10px; }
.lapor-meta-item { display: inline-flex; align-items: center; gap: 7px; padding: 7px 12px; border-radius: 50px; background: rgba(255, 255, 255, 0.07); border: 1px solid rgba(255, 255, 255, 0.1); font-size: 12px; font-weight: 600; color: #D1E0D1; }
.lapor-meta-item svg { color: var(--nav-yellow); flex-shrink: 0; }
.lapor-meta-item strong { color: #fff; font-weight: 700; }

.lapor-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 16px; margin-bottom: 22px; }
.lapor-stat { background: #fff; border: 1px solid var(--sage-50); border-radius: var(--radius-md); padding: 18px 20px; display: flex; align-items: center; gap: 14px; min-width: 0; box-shadow: var(--shadow-sm); }
.lapor-stat-icon { width: 46px; height: 46px; min-width: 46px; border-radius: 13px; display: flex; align-items: center; justify-content: center; background: var(--nav-yellow); color: #577357; border: 1px solid var(--nav-yellow-dark); }
.lapor-stat-icon.dark { background: var(--red-tx); color: #fff; border-color: var(--red-tx); }
.lapor-stat-icon.green { background: var(--sage-50); color: var(--sage-600); border-color: var(--sage-100); }
.lapor-stat h3 { margin: 0 0 3px; font-size: 26px; line-height: 1; color: var(--sage-900); font-weight: 800; overflow-wrap: anywhere; }
.lapor-stat p { margin: 0; font-size: 12px; font-weight: 700; color: var(--sage-600); overflow-wrap: anywhere; }

.lapor-panel { background: #fff; border: 1px solid var(--sage-50); border-radius: var(--radius-lg); padding: 28px 30px; margin-bottom: 24px; box-shadow: var(--shadow-sm); }
.lapor-panel-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; margin-bottom: 20px; flex-wrap: wrap; }
.lapor-panel-head h2 { margin: 0 0 5px; font-size: 20px; color: var(--sage-900); font-weight: 800; letter-spacing: -0.3px; }
.lapor-panel-head p { margin: 0; font-size: 13px; color: var(--sage-600); font-weight: 500; }
.lapor-count { flex-shrink: 0; font-size: 11.5px; font-weight: 800; color: var(--red-tx); background: var(--red-bg); border: 1px solid var(--red-bd); padding: 7px 13px; border-radius: 50px; }

.lapor-form { display: grid; gap: 18px; }
.lapor-form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; }
.lapor-field label { display: block; margin-bottom: 8px; font-size: 13px; font-weight: 700; color: var(--sage-800); }
.lapor-input-wrap { position: relative; }
.lapor-input-wrap > svg { position: absolute; left: 16px; top: 22px; transform: translateY(-50%); color: var(--sage-300); pointer-events: none; }
.lapor-input-wrap input { padding-left: 46px; min-height: 48px; margin: 0; background: var(--sage-body); border: 1px solid var(--sage-100); border-radius: 10px; }
.lapor-form select { min-height: 48px; margin: 0; background: var(--sage-body); border: 1px solid var(--sage-100); border-radius: 10px; cursor: pointer; }
.lapor-form textarea { min-height: 140px; resize: vertical; line-height: 1.65; margin: 0; background: var(--sage-body); border: 1px solid var(--sage-100); border-radius: 10px; }
.lapor-form input:focus, .lapor-form select:focus, .lapor-form textarea:focus { border-color: var(--sage); box-shadow: 0 0 0 4px rgba(109, 140, 109, 0.1); }
.lapor-hint { margin: 8px 0 0; font-size: 12px; color: var(--sage-600); font-weight: 600; }
.lapor-match { margin: 6px 0 0; font-size: 12px; font-weight: 700; min-height: 18px; }
.lapor-match.is-ok { color: var(--green-tx); }
.lapor-match.is-warn { color: var(--red-tx); }
.lapor-note { display: flex; align-items: flex-start; gap: 9px; padding: 11px 14px; border-radius: 12px; background: var(--red-bg); border: 1px solid var(--red-bd); color: var(--red-tx); font-size: 12.5px; font-weight: 600; line-height: 1.55; }
.lapor-note svg { flex-shrink: 0; margin-top: 1px; }
.lapor-submit { display: inline-flex; align-items: center; gap: 8px; justify-content: center; width: 100%; min-height: 48px; background: var(--red-tx); color: #fff; border: 0; border-radius: 30px; padding: 0 20px; font-size: 13.5px; font-weight: 800; cursor: pointer; transition: 0.2s; box-shadow: 0 4px 12px rgba(180, 35, 24, 0.28); }
.lapor-submit:hover { background: #951d14; transform: translateY(-1px); box-shadow: 0 6px 16px rgba(180, 35, 24, 0.34); }

.lapor-history { display: grid; gap: 14px; }
.lapor-history-item { padding: 18px 20px; background: #fff; border: 1px solid var(--sage-50); border-left: 4px solid var(--red-tx); border-radius: var(--radius-md); box-shadow: var(--shadow-sm); transition: border-color 0.2s, box-shadow 0.2s; }
.lapor-history-item:hover { border-color: var(--sage-100); border-left-color: var(--red-tx); box-shadow: var(--shadow-md); }
.lapor-history-top { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 8px; }
.lapor-history-title { display: flex; align-items: center; gap: 10px; margin: 0; font-size: 15.5px; font-weight: 800; color: var(--sage-900); overflow-wrap: anywhere; }
.lapor-history-icon { width: 34px; height: 34px; min-width: 34px; border-radius: 10px; display: flex; align-items: center; justify-content: center; background: var(--red-bg); color: var(--red-tx); border: 1px solid var(--red-bd); }
.lapor-history-meta { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 12px; }
.lapor-cat { display: inline-flex; align-items: center; padding: 5px 11px; border-radius: 8px; background: var(--sage-50); border: 1px solid var(--sage-100); color: var(--sage-800); font-size: 11.5px; font-weight: 700; }
.lapor-history-date { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 700; color: var(--sage-500); }
.lapor-history-text { margin: 0; padding: 12px 14px; background: var(--sage-body); border-left: 3px solid var(--red-bd); border-radius: 10px; font-size: 13.5px; line-height: 1.65; color: var(--sage-800); overflow-wrap: anywhere; }
.lapor-status { display: inline-flex; align-items: center; gap: 6px; flex-shrink: 0; padding: 6px 12px; border-radius: 50px; font-size: 11px; font-weight: 800; white-space: nowrap; }
.lapor-status.pending { background: var(--nav-yellow); border: 1px solid var(--nav-yellow-dark); color: #577357; }
.lapor-status.diproses { background: var(--sage-50); border: 1px solid var(--sage-100); color: var(--sage-800); }
.lapor-status.selesai { background: var(--green-bg); border: 1px solid var(--green-bd); color: var(--green-tx); }
.lapor-empty { text-align: center; padding: 38px 20px; background: var(--sage-body); border: 1px dashed var(--sage-100); border-radius: var(--radius-md); color: var(--sage-600); font-weight: 600; }
.lapor-empty svg { color: var(--sage-300); margin: 0 auto 12px; }
.lapor-empty p { margin: 0; font-size: 13.5px; }

@media (max-width: 768px) {
    .lapor-hero { padding: 28px 24px; }
    .lapor-hero h1 { font-size: 26px; }
    .lapor-hero-top { flex-wrap: wrap; }
    .lapor-hero-mark { display: none; }
    .lapor-stats { grid-template-columns: 1fr; }
    .lapor-panel { padding: 22px; }
    .lapor-form-grid { grid-template-columns: 1fr; }
}

@media(max-width:768px){.header-top{padding:14px 20px;flex-wrap:wrap;gap:16px}.nav-tabs{padding:0 16px}.container{padding:0 13px}.card{padding:18px}.murid-hero{padding:32px 26px;flex-direction:column;align-items:flex-start}.murid-hero-date{position:relative;top:0;right:0;display:inline-flex;margin-bottom:18px}.murid-hero-content{margin:0 auto}.murid-hero h1{font-size:28px}.beranda-grid{grid-template-columns:1fr}.panel-section{padding:22px}.kelas-hero{padding:28px 24px}.kelas-hero h1{font-size:26px}.kelas-hero-top{flex-wrap:wrap}.kelas-hero-mark{display:none}.kkm-card{grid-template-columns:1fr;padding:24px;gap:18px}.tugas-section{padding:22px}.tugas-section-head{flex-direction:column}.tugas-badges{justify-content:flex-start}.kehadiran-panel{padding:22px}.kehadiran-head{flex-direction:column}.kehadiran-grid{grid-template-columns:1fr 1fr}.tugas-accordion summary{padding:16px}.tugas-accordion-body{padding:14px 16px 18px}.tugas-accordion-right{width:100%;justify-content:space-between}.tugas-upload-form input[type="file"]{min-width:100%}.notice-summary{grid-template-columns:1fr;gap:12px}.notice-toolbar{grid-template-columns:1fr;gap:12px}.tugas-stats{grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.notice-card{flex-direction:column;gap:14px;padding:18px}.notice-head{flex-direction:column;gap:12px}.notice-foot .notice-link{width:auto}.notice-body{padding:10px 14px}.join-modal-actions{grid-template-columns:1fr}.kelas-list{grid-template-columns:1fr}.profile-chip-text,.profile-chip-chevron{display:none}.header-icons>.profile-chip{padding:4px}}
@media(max-width:480px){.tugas-stats{grid-template-columns:1fr}}
</style>
<link rel="stylesheet" href="assets/css/slearning-responsive.css">
</head>
<body>
<header class="header">
  <div class="header-top">
    <div class="logo-container">
      <a href="murid.php?page=beranda" class="logo">
        <span class="logo-mark">
          <img src="assets/img/logo-slearning.png" alt="Logo SLearning" width="34" height="34">
        </span>
        Slearning <span style="font-size: 12px; background: var(--sage-100); padding: 4px 8px; border-radius: 20px; color: var(--sage-800); margin-left: 4px;">Murid</span>
      </a>
    </div>
    
    <div class="header-icons">
      <a href="#" onclick="bukaPanduan(event)" title="Buku Panduan Penggunaan" aria-label="Buku Panduan Penggunaan">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
      </a>

      <div class="dropdown">
        <a href="#" onclick="toggleDropdown(event)" title="Menu Lanjutan" aria-label="Menu Lanjutan">
          <?php if($jumlahBelumDibaca > 0): ?><div class="notif-dot"></div><?php endif; ?>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="1.5"/><circle cx="12" cy="5" r="1.5"/><circle cx="12" cy="19" r="1.5"/></svg>
        </a>
        
        <div id="menuLanjutan" class="dropdown-content">
          <a href="murid.php?page=notif">
            Notifikasi 
            <?php if($jumlahBelumDibaca > 0): ?><span class="badge-notif">Baru</span><?php endif; ?>
          </a>
          <a href="murid.php?page=profil">Pengaturan Profil</a>
          <a href="logout.php" onclick="return confirm('Apakah Anda yakin ingin keluar dari Slearning?')" style="color: var(--red-tx);">Keluar Akun</a>
        </div>
      </div>

      <a href="murid.php?page=profil" class="profile-chip" title="Buka Pengaturan Profil">
        <?php if (!empty($foto_profil) && file_exists(__DIR__ . '/' . $foto_profil)): ?>
          <img src="<?= e($foto_profil) ?>" alt="Foto profil <?= e($nama_murid) ?>" class="profile-chip-avatar">
        <?php else: ?>
          <span class="profile-chip-avatar"><?= e(inisial_nama($nama_murid)) ?></span>
        <?php endif; ?>
        <span class="profile-chip-text">
          <strong><?= e($nama_murid) ?></strong>
          <small>Murid</small>
        </span>
        <svg class="profile-chip-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
      </a>
    </div>
  </div>

  <nav class="nav-tabs">
    <a href="murid.php?page=beranda" class="nav-tab <?= $page==='beranda'?'active':'' ?>">Beranda</a>
    <a href="murid.php?page=kelas" class="nav-tab <?= in_array($page, ['kelas','detail_kelas']) ?'active':'' ?>">Kelas</a>
    <a href="murid.php?page=absensi" class="nav-tab <?= $page==='absensi'?'active':'' ?>">Absensi</a>
    <a href="murid.php?page=tugas" class="nav-tab <?= $page==='tugas'?'active':'' ?>" <?= $adaTugasBaru ? 'title="Ada tugas baru" aria-label="Tugas, ada tugas baru"' : '' ?>>Tugas<?php if ($adaTugasBaru): ?><span class="notif-dot" aria-hidden="true"></span><?php endif; ?></a>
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
  <section class="card kelas-action-card" aria-labelledby="kelasActionTitle">
    <span class="kelas-action-icon" aria-hidden="true">
      <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14"/></svg>
    </span>
    <div class="kelas-action-copy">
      <h2 id="kelasActionTitle">Gabung Ke Kelas</h2>
    </div>
    <button type="button" class="btn join-trigger" id="bukaGabung" aria-haspopup="dialog" aria-controls="joinModal" aria-expanded="false">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
      Gabung Kelas
    </button>
  </section>

  <div id="joinModal" class="modal-overlay join-overlay" role="dialog" aria-modal="true" aria-labelledby="joinModalTitle" aria-hidden="true" hidden>
    <div class="modal-content join-modal">
      <div class="modal-header">
        <h3 id="joinModalTitle">Gabung Ke Kelas</h3>
        <button type="button" class="close-btn" id="tutupGabung" aria-label="Tutup Form Gabung Kelas"><?= svg_icon('x', 18, 2) ?></button>
      </div>
      <div class="modal-body">
        <?php if ($joinError !== ''): ?>
          <p class="join-error" role="alert"><?= e($joinError) ?></p>
        <?php endif; ?>
        <form method="post" id="formGabung" class="join-form">
          <label for="kodeGabungModal">Kode Undangan Kelas</label>
          <input id="kodeGabungModal" name="kode_gabung" type="text" value="<?= e($kodePrefill) ?>" placeholder="KLS-XXXXX" maxlength="30" pattern="[A-Z0-9\-]{1,30}" title="Gunakan Huruf, Angka, Atau Tanda Hubung, Maksimal 30 Karakter." autocomplete="off" autocapitalize="characters" spellcheck="false" aria-describedby="kodeGabungModalHelp" required>
          <p class="join-help" id="kodeGabungModalHelp">Kode hanya huruf besar, angka, dan tanda hubung. Maksimal 30 karakter.</p>
          <div class="join-modal-actions">
            <button type="button" class="btn join-batal" id="batalGabung">Batal</button>
            <button type="submit" class="btn join-submit" name="gabung_kelas">Kirim Permintaan</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <div class="notice-summary" role="group" aria-label="Ringkasan Kelas Murid">
    <div class="notice-summary-item">
      <span>Semua Kelas</span>
      <strong><?= $jumlahKelasSaya ?></strong>
    </div>
    <div class="notice-summary-item">
      <span>Disetujui</span>
      <strong><?= $jumlahKelasDisetujui ?></strong>
    </div>
    <div class="notice-summary-item">
      <span>Menunggu Persetujuan</span>
      <strong><?= $jumlahKelasMenunggu ?></strong>
    </div>
  </div>

  <div class="notice-toolbar" role="group" aria-label="Filter Kelas Murid">
    <div class="notice-field">
      <label for="kelasCari">Cari Kelas</label>
      <div class="notice-search">
        <?= svg_icon('search', 17, 2) ?>
        <input id="kelasCari" type="search" placeholder="Cari Nama Kelas, Guru, Atau Kode..." autocomplete="off">
      </div>
    </div>
    <div class="notice-field">
      <label for="kelasStatus">Status</label>
      <select id="kelasStatus">
        <option value="semua">Semua Status</option>
        <option value="disetujui">Disetujui</option>
        <option value="pending">Menunggu</option>
        <option value="ditolak">Ditolak</option>
      </select>
    </div>
    <div class="notice-field">
      <label for="kelasUrut">Urutkan</label>
      <select id="kelasUrut">
        <option value="baru">Kelas Terbaru</option>
        <option value="lama">Kelas Terlama</option>
        <option value="nama">Nama Kelas</option>
      </select>
    </div>
  </div>

  <div class="notice-list-head">
    <div class="notice-list-title">
      <span class="notice-list-icon"><?= svg_icon('book', 20, 2) ?></span>
      <div>
        <h3>Kelas Saya</h3>
        <p>Menampilkan <strong id="kelasShown"><?= $jumlahKelasSaya ?></strong> Dari <?= $jumlahKelasSaya ?> Kelas</p>
      </div>
    </div>
  </div>

  <div class="kelas-list" id="kelasList">
    <?php if (!$kelasSaya): ?>
      <div class="notice-empty">
        <?= svg_icon('book', 46, 1.5) ?>
        <p>Belum Ada Kelas. Masukkan Kode Undangan Guru Di Atas Untuk Mengajukan Gabung.</p>
      </div>
    <?php else: foreach ($kelasSaya as $k):
        $statusKelas = $k['status_izin'] ?? 'disetujui';
        $labelStatus = $statusKelas === 'pending' ? 'Menunggu Persetujuan' : ($statusKelas === 'ditolak' ? 'Ditolak' : 'Disetujui');
        $badgeStatus = $statusKelas === 'pending' ? 'badge-kuning' : ($statusKelas === 'ditolak' ? 'badge-merah' : 'badge-hijau');
        $inisialKelas = strtoupper(substr(trim((string)$k['nama_kelas']), 0, 1));
    ?>
      <article class="kelas-card"
               data-search="<?= e(strtolower($k['nama_kelas'].' '.$k['nama_guru'].' '.$k['kode_gabung'].' '.$k['tahun_ajaran'])) ?>"
               data-status="<?= e($statusKelas) ?>"
               data-id="<?= (int)$k['id'] ?>"
               data-nama="<?= e(strtolower($k['nama_kelas'])) ?>">
        <div class="kelas-card-top">
          <span class="kelas-initial" aria-hidden="true"><?= e($inisialKelas) ?></span>
          <div class="kelas-card-heading">
            <h4><?= judul_ui($k['nama_kelas']) ?></h4>
            <p>Guru Pembimbing: <strong><?= judul_ui($k['nama_guru'] ?? '-') ?></strong></p>
          </div>
          <span class="badge-status <?= $badgeStatus ?>"><?= e($labelStatus) ?></span>
        </div>
        <div class="kelas-meta">
          <div><span>Tahun Ajaran</span><strong><?= e($k['tahun_ajaran'] ?? '-') ?></strong></div>
          <div><span>Kode Kelas</span><strong><?= e($k['kode_gabung']) ?></strong></div>
          <div><span>Anggota</span><strong><?= (int)($k['jumlah_anggota'] ?? 0) ?></strong></div>
          <div><span>Tugas</span><strong><?= (int)($k['jumlah_tugas'] ?? 0) ?></strong></div>
        </div>
        <a class="notice-link" href="murid.php?page=detail_kelas&id=<?= (int)$k['id'] ?>">Lihat Ruang Kelas <?= svg_icon('arrow-right', 16, 2) ?></a>
      </article>
    <?php endforeach; ?>
      <div class="notice-empty" id="kelasEmpty" hidden>
        <?= svg_icon('search', 46, 1.5) ?>
        <p>Tidak Ada Kelas Yang Cocok Dengan Pencarian Ini.</p>
        <button type="button" class="btn btn-light notice-reset" id="kelasReset">Hapus Filter</button>
      </div>
    <?php endif; ?>
  </div>

  <script>
    (function () {
      const cari = document.getElementById('kelasCari');
      const status = document.getElementById('kelasStatus');
      const urut = document.getElementById('kelasUrut');
      const list = document.getElementById('kelasList');
      if (!cari || !list) return;
      const cards = Array.from(list.querySelectorAll('.kelas-card'));
      if (!cards.length) return;
      const empty = document.getElementById('kelasEmpty');
      const shown = document.getElementById('kelasShown');
      const reset = document.getElementById('kelasReset');

      function terapkan() {
        const q = cari.value.trim().toLowerCase();
        let tampil = 0;
        cards.forEach(function (card) {
          const cocok = (!q || card.dataset.search.indexOf(q) !== -1) &&
            (status.value === 'semua' || card.dataset.status === status.value);
          card.hidden = !cocok;
          if (cocok) tampil++;
        });
        if (shown) shown.textContent = tampil;
        if (empty) empty.hidden = tampil !== 0;
        cards.slice().sort(function (a, b) {
          if (urut.value === 'lama') return Number(a.dataset.id) - Number(b.dataset.id);
          if (urut.value === 'nama') return a.dataset.nama.localeCompare(b.dataset.nama, 'id');
          return Number(b.dataset.id) - Number(a.dataset.id);
        }).forEach(function (card) { list.insertBefore(card, empty); });
      }

      cari.addEventListener('input', terapkan);
      status.addEventListener('change', terapkan);
      urut.addEventListener('change', terapkan);
      if (reset) reset.addEventListener('click', function () {
        cari.value = '';
        status.value = 'semua';
        urut.value = 'baru';
        terapkan();
        cari.focus();
      });
    })();
  </script>

<!-- ================= HALAMAN DETAIL KELAS ================= -->
<?php elseif ($page === 'detail_kelas'): ?>
  <?php
  $kid = (int)($_GET['id'] ?? 0);
  $detail = stmt_row($koneksi, "SELECT k.*, l.nama nama_guru, COALESCE(ak.status,'disetujui') status_izin FROM kelas k JOIN anggota_kelas ak ON ak.kelas_id=k.id LEFT JOIN login l ON l.id=k.guru_id WHERE k.id=? AND ak.user_id=? LIMIT 1", 'ii', [$kid, $uid]);
  ?>
  <?php if (!$detail): ?>
    <div class="card">
      <h2>Kelas Tidak Ditemukan</h2>
      <p class="muted">Kelas Ini Tidak Tersedia Atau Kamu Belum Terdaftar Di Dalamnya.</p>
      <a class="btn btn-light" href="murid.php?page=kelas" style="margin-top:12px;">Kembali Ke Kelas</a>
    </div>
  <?php elseif ($detail['status_izin'] === 'pending'): ?>
    <div class="card" style="text-align:center; padding:48px 28px;">
      <h2 style="display:inline-flex; align-items:center; gap:10px;"><?= svg_icon('hourglass', 24, 2) ?> Sedang Menunggu Izin Guru</h2>
      <p class="muted">Permintaan Bergabung Ke Kelas <b><?= judul_ui($detail['nama_kelas']) ?></b> Sudah Dikirim. Tunggu Persetujuan Guru.</p>
      <a class="btn btn-light" href="murid.php?page=kelas" style="margin-top:12px;">Kembali</a>
    </div>
  <?php elseif ($detail['status_izin'] === 'ditolak'): ?>
    <div class="card" style="text-align:center; padding:48px 28px;">
      <h2>Permintaan Ditolak</h2>
      <p class="muted">Guru Belum Menyetujui Permintaan Masuk Kelas Ini.</p>
      <a class="btn" href="murid.php?page=kelas" style="margin-top:12px;">Kembali</a>
    </div>
  <?php else: ?>
    <?php
    // KKM sementara di-hardcode 75. Nanti bisa diambil dari pengaturan guru.
    $kkm = 75;

    $daftar = stmt_rows($koneksi, "
        SELECT t.id, t.judul_tugas, t.deadline, pt.nilai, pt.feedback, pt.nama_file, pt.dikumpulkan_at
        FROM tugas t
        LEFT JOIN pengumpulan_tugas pt ON pt.tugas_id=t.id AND pt.user_id=?
        WHERE t.kelas_id=? ORDER BY t.id DESC
    ", 'ii', [$uid, $kid]);

    $rowAnggota = stmt_row($koneksi, "SELECT COUNT(*) jml FROM anggota_kelas WHERE kelas_id=? AND COALESCE(status,'disetujui')='disetujui'", 'i', [$kid]);
    $jumlahAnggota = (int)($rowAnggota['jml'] ?? 0);

    $totalTugas = count($daftar);
    $sudahKumpul = 0;
    $belumKumpul = 0;
    $tuntas = 0;
    $tidakTuntas = 0;

    foreach ($daftar as $t) {
        if (!empty($t['nama_file'])) { $sudahKumpul++; } else { $belumKumpul++; }
        if ($t['nilai'] !== null && $t['nilai'] !== '') {
            if ((float)$t['nilai'] < $kkm) { $tidakTuntas++; } else { $tuntas++; }
        }
    }
    $sudahDinilai = $tuntas + $tidakTuntas;
    $persenTuntas = $sudahDinilai > 0 ? (int)round(($tuntas / $sudahDinilai) * 100) : 0;

    $absenKelas = stmt_rows($koneksi, "
        SELECT a.id, a.tanggal, a.jam_selesai, ah.status
        FROM absensi a
        LEFT JOIN absensi_hadir ah ON ah.absensi_id=a.id AND ah.user_id=?
        WHERE a.kelas_id=?
    ", 'ii', [$uid, $kid]);

    $hadirKelas = 0; $izinKelas = 0; $sakitKelas = 0; $alpaKelas = 0; $belumAbsenKelas = 0;
    foreach ($absenKelas as $a) {
        $st = strtolower(trim($a['status'] ?? ''));
        if ($st === '' && !empty($a['jam_selesai'])) {
            $selesai = strtotime(($a['tanggal'] ?? '') . ' ' . $a['jam_selesai']);
            if ($selesai && time() > $selesai) { $st = 'alpa'; }
        }
        if ($st === 'hadir') { $hadirKelas++; }
        elseif ($st === 'izin') { $izinKelas++; }
        elseif ($st === 'sakit') { $sakitKelas++; }
        elseif ($st === 'alpa') { $alpaKelas++; }
        else { $belumAbsenKelas++; }
    }
    $totalAbsenKelas = count($absenKelas);
    $tercatatKelas = $hadirKelas + $izinKelas + $sakitKelas + $alpaKelas;
    $persenHadirKelas = $tercatatKelas > 0 ? (int)round(($hadirKelas / $tercatatKelas) * 100) : 0;
    ?>

    <div class="kelas-hero">
        <div class="kelas-hero-mark"><?= svg_icon('graduation', 160, 1.2) ?></div>
        <div class="kelas-hero-top">
            <a href="murid.php?page=kelas" class="kelas-back">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
                Kembali ke Kelas
            </a>
            <span class="kelas-status-chip">Kelas Aktif</span>
        </div>
        <div class="kelas-hero-content">
            <span class="kelas-eyebrow">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
                Detail Kelas
            </span>
            <h1><?= e($detail['nama_kelas']) ?></h1>
            <div class="kelas-hero-meta">
                <span class="kelas-meta-item">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                    Guru: <strong><?= e($detail['nama_guru'] ?? '-') ?></strong>
                </span>
                <?php if (!empty($detail['tahun_ajaran'])): ?>
                    <span class="kelas-meta-item">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                        TA <strong><?= e($detail['tahun_ajaran']) ?></strong>
                    </span>
                <?php endif; ?>
                <span class="kelas-meta-item">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                    <strong><?= $jumlahAnggota ?></strong> Anggota
                </span>
            </div>
        </div>
    </div>

    <?php
    $linkMeetingMurid = [];
    foreach ([['link_zoom', 'Zoom'], ['link_meet', 'Google Meet'], ['link_classroom', 'Google Classroom']] as $pasangan) {
        $url = (string)($detail[$pasangan[0]] ?? '');
        if (preg_match('#^https?://#i', $url) && filter_var($url, FILTER_VALIDATE_URL) !== false) $linkMeetingMurid[] = [$url, $pasangan[1]];
    }
    ?>
    <?php if ($linkMeetingMurid): ?>
      <div style="background:#fff;border:1px solid var(--sage-100);border-radius:var(--radius-md);padding:18px 20px;margin-bottom:22px;">
        <strong style="color:var(--sage-800);font-size:14px;">Link Kelas</strong>
        <div style="display:flex;flex-wrap:wrap;gap:10px;margin-top:12px;">
          <?php foreach ($linkMeetingMurid as $lm): ?>
            <a class="btn-primary" href="<?= e($lm[0]) ?>" target="_blank" rel="noopener noreferrer" style="padding:10px 16px;"><?= e($lm[1]) ?> <?= svg_icon('arrow-right', 14, 2) ?></a>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>

    <div class="kelas-stats">
        <div class="kelas-stat">
            <div class="kelas-stat-icon dark">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
            </div>
            <div><h3><?= $jumlahAnggota ?></h3><p>Anggota Kelas</p></div>
        </div>
        <div class="kelas-stat">
            <div class="kelas-stat-icon"><?= svg_icon('clipboard', 22, 2) ?></div>
            <div><h3><?= $totalTugas ?></h3><p>Total Tugas</p></div>
        </div>
        <div class="kelas-stat">
            <div class="kelas-stat-icon green">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
            </div>
            <div><h3><?= $sudahKumpul ?></h3><p>Sudah Dikumpulkan</p></div>
        </div>
        <div class="kelas-stat">
            <div class="kelas-stat-icon warn">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
            </div>
            <div><h3><?= $belumKumpul ?></h3><p>Belum Dikumpulkan</p></div>
        </div>
    </div>

    <div class="kkm-card">
        <div class="kkm-left">
            <span class="kkm-eyebrow">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/></svg>
                Ketuntasan Nilai
            </span>
            <h2>KKM <span><?= $kkm ?></span></h2>
        </div>
        <div class="kkm-right">
            <div class="kkm-numbers">
                <div class="kkm-num tuntas"><strong><?= $tuntas ?></strong><span>Tuntas</span></div>
                <div class="kkm-num tidak"><strong><?= $tidakTuntas ?></strong><span>Belum Tuntas</span></div>
            </div>
            <div class="kkm-progress">
                <div class="kkm-progress-head"><span>Progres Ketuntasan</span><strong><?= $persenTuntas ?>%</strong></div>
                <div class="kkm-track"><div class="kkm-fill" style="width: <?= $persenTuntas ?>%;"></div></div>
                <p class="kkm-progress-note"><?= $sudahDinilai ?> tugas sudah dinilai dari <?= $totalTugas ?> tugas di kelas ini.</p>
            </div>
        </div>
    </div>

    <div class="kehadiran-panel">
        <div class="kehadiran-head">
            <div>
                <span class="kkm-eyebrow">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>
                    Kehadiran Saya
                </span>
                <h2>Rekap Absensi di Kelas Ini</h2>
            </div>
            <span class="kehadiran-badge"><?= $persenHadirKelas ?>% Hadir</span>
        </div>
        <div class="kehadiran-grid">
            <div class="kehadiran-item hadir"><strong><?= $hadirKelas ?></strong><span>Hadir</span></div>
            <div class="kehadiran-item izin"><strong><?= $izinKelas ?></strong><span>Izin</span></div>
            <div class="kehadiran-item sakit"><strong><?= $sakitKelas ?></strong><span>Sakit</span></div>
            <div class="kehadiran-item alpa"><strong><?= $alpaKelas ?></strong><span>Alpa</span></div>
        </div>
        <p class="kehadiran-note"><?= $tercatatKelas ?> sesi tercatat dari <?= $totalAbsenKelas ?> sesi · <?= $belumAbsenKelas ?> sesi belum diisi.</p>
    </div>

    <div class="tugas-section">
        <div class="tugas-section-head">
            <div>
                <h2>Daftar Tugas</h2>
            </div>
            <span class="tugas-count"><?= $totalTugas ?> Tugas</span>
        </div>

        <?php if (!$daftar): ?>
            <div class="tugas-empty">Belum ada tugas di kelas ini.</div>
        <?php else: foreach($daftar as $t):
            $is_expired = (!empty($t['deadline']) && strtotime($t['deadline']) < time());
            $nilai = ($t['nilai'] !== null && $t['nilai'] !== '') ? (float)$t['nilai'] : null;
            $is_tuntas = ($nilai !== null && $nilai >= $kkm);
            $is_tidak_tuntas = ($nilai !== null && $nilai < $kkm);
        ?>
            <div class="tugas-item <?= $is_tidak_tuntas ? 'is-tidak-tuntas' : '' ?>">
                <div class="tugas-item-top">
                    <div class="tugas-item-title">
                        <div class="tugas-item-icon"><?= svg_icon('clipboard', 18, 2) ?></div>
                        <div>
                            <h3><?= judul_ui($t['judul_tugas']) ?></h3>
                            <div class="tugas-meta">
                                <span>
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                                    Deadline: <strong class="<?= $is_expired ? 'deadline-lewat' : '' ?>"><?= e(tanggal_id($t['deadline'] ?? '', true)) ?></strong>
                                </span>
                                <?php if (!empty($t['dikumpulkan_at'])): ?>
                                    <span>
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                                        Dikumpulkan: <strong><?= e(tanggal_id($t['dikumpulkan_at'], true)) ?></strong>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="tugas-badges">
                        <?php if (!empty($t['nama_file'])): ?>
                            <span class="badge-status badge-hijau"><?= svg_icon('check-circle', 13, 2) ?> Sudah Dikumpul</span>
                        <?php else: ?>
                            <span class="badge-status <?= $is_expired ? 'badge-merah' : 'badge-kuning' ?>">
                                <?= $is_expired ? svg_icon('x-circle', 13, 2).' Terlewat Deadline' : svg_icon('clock', 13, 2).' Belum Dikumpul' ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($nilai !== null): ?>
                    <div class="tugas-nilai <?= $is_tuntas ? '' : 'is-tidak-tuntas' ?>">
                        <div class="tugas-nilai-score">
                            <span>Nilai</span>
                            <strong><?= (int)$t['nilai'] ?></strong>
                            <small>/100</small>
                        </div>
                        <div class="tugas-nilai-info">
                            <span class="<?= $is_tuntas ? 'status-tuntas' : 'status-tidak' ?>">
                                <?= $is_tuntas ? svg_icon('check-circle', 13, 2).' Tuntas KKM ('.$kkm.')' : svg_icon('alert-triangle', 13, 2).' Belum tuntas KKM ('.$kkm.')' ?>
                            </span>
                            <?php if (!empty($t['feedback'])): ?>
                                <em>“<?= e($t['feedback']) ?>”</em>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; endif; ?>
    </div>
  <?php endif; ?>

<!-- ================= HALAMAN ABSENSI (BERBASIS WAKTU) ================= -->
<?php elseif ($page === 'absensi'): ?>
  <?php
  $absen = $inKelas !== '0' ? stmt_rows($koneksi, "
      SELECT a.id, a.judul_absensi, a.tanggal, a.jam_mulai, a.jam_selesai, k.nama_kelas, ah.status
      FROM absensi a
      JOIN kelas k ON k.id=a.kelas_id
      LEFT JOIN absensi_hadir ah ON ah.absensi_id=a.id AND ah.user_id=?
      WHERE a.kelas_id IN ($inKelas)
      ORDER BY a.tanggal DESC, a.jam_mulai DESC
  ", 'i', [$uid]) : [];

  $totalSesi = count($absen);
  $jumlahHadir = 0;
  $jumlahIzin = 0;
  $jumlahSakit = 0;
  $jumlahAlpa = 0;
  $belumDiisi = 0;

  foreach ($absen as $a) {
      $st = strtolower(trim($a['status'] ?? ''));
      if ($st === '' && !empty($a['jam_selesai'])) {
          $selesai = strtotime(($a['tanggal'] ?? '') . ' ' . $a['jam_selesai']);
          if ($selesai && time() > $selesai) { $st = 'alpa'; }
      }
      if ($st === 'hadir') { $jumlahHadir++; }
      elseif ($st === 'izin') { $jumlahIzin++; }
      elseif ($st === 'sakit') { $jumlahSakit++; }
      elseif ($st === 'alpa') { $jumlahAlpa++; }
      else { $belumDiisi++; }
  }
  $totalTercatat = $jumlahHadir + $jumlahIzin + $jumlahSakit + $jumlahAlpa;
  $persenHadir = $totalTercatat > 0 ? (int)round(($jumlahHadir / $totalTercatat) * 100) : 0;
  $jumlahTidakHadir = $jumlahIzin + $jumlahSakit + $jumlahAlpa;
  ?>

  <div class="kelas-hero">
      <div class="kelas-hero-mark">
          <svg width="160" height="160" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
      </div>
      <div class="kelas-hero-top">
          <a href="murid.php?page=beranda" class="kelas-back">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
              Kembali Ke Beranda
          </a>
          <span class="kelas-status-chip">Kehadiran <?= $persenHadir ?>%</span>
      </div>
      <div class="kelas-hero-content">
          <span class="kelas-eyebrow">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
              Absensi Kehadiran
          </span>
          <h1>Rekap Absensi Saya</h1>
          <div class="kelas-hero-meta">
              <span class="kelas-meta-item">Total <strong><?= $totalSesi ?></strong> Sesi</span>
              <span class="kelas-meta-item">Hadir <strong><?= $jumlahHadir ?></strong> Sesi</span>
              <span class="kelas-meta-item">Tercatat <strong><?= $totalTercatat ?></strong> Sesi</span>
          </div>
      </div>
  </div>

  <div class="absensi-stats">
      <div class="kelas-stat">
          <div class="kelas-stat-icon dark">
              <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
          </div>
          <div><h3><?= $totalSesi ?></h3><p>Total Absensi</p></div>
      </div>
      <div class="kelas-stat">
          <div class="kelas-stat-icon green">
              <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
          </div>
          <div><h3><?= $jumlahHadir ?></h3><p>Hadir</p></div>
      </div>
      <div class="kelas-stat">
          <div class="kelas-stat-icon">
              <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
          </div>
          <div><h3><?= $jumlahIzin ?></h3><p>Izin</p></div>
      </div>
      <div class="kelas-stat">
          <div class="kelas-stat-icon soft">
              <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
          </div>
          <div><h3><?= $jumlahSakit ?></h3><p>Sakit</p></div>
      </div>
      <div class="kelas-stat">
          <div class="kelas-stat-icon warn">
              <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
          </div>
          <div><h3><?= $jumlahAlpa ?></h3><p>Alpa</p></div>
      </div>
  </div>

  <div class="kkm-card">
      <div class="kkm-left">
          <span class="kkm-eyebrow">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>
              Rekap Kehadiran
          </span>
          <h2>Hadir <span><?= $persenHadir ?>%</span></h2>
      </div>
      <div class="kkm-right">
          <div class="kkm-numbers">
              <div class="kkm-num tuntas"><strong><?= $jumlahHadir ?></strong><span>Hadir</span></div>
              <div class="kkm-num tidak"><strong><?= $jumlahTidakHadir ?></strong><span>Tidak Hadir</span></div>
          </div>
          <div class="kkm-progress">
              <div class="kkm-progress-head"><span>Progres Kehadiran</span><strong><?= $persenHadir ?>%</strong></div>
              <div class="kkm-track"><div class="kkm-fill" style="width: <?= $persenHadir ?>%;"></div></div>
              <p class="kkm-progress-note"><?= $totalTercatat ?> sesi tercatat dari <?= $totalSesi ?> sesi · <?= $belumDiisi ?> sesi belum diisi.</p>
          </div>
      </div>
  </div>

  <div class="tugas-section">
      <div class="tugas-section-head">
          <div>
              <h2>Riwayat Sesi Absensi</h2>
          </div>
          <span class="tugas-count"><?= $totalSesi ?> Sesi</span>
      </div>

      <?php if (!$absen): ?>
          <div class="tugas-empty">Belum ada sesi absensi yang dibuka oleh guru.</div>
      <?php else: foreach($absen as $a):
          $nowStr = date('Y-m-d H:i:s');
          $punyaWaktu = !empty($a['jam_mulai']) && !empty($a['jam_selesai']);
          $waktuMulai = $a['tanggal'] . ' ' . $a['jam_mulai'];
          $waktuSelesai = $a['tanggal'] . ' ' . $a['jam_selesai'];
          $belumDimulai = $punyaWaktu && ($nowStr < $waktuMulai);
          $sudahSelesai = $punyaWaktu && ($nowStr > $waktuSelesai);
          $st = strtolower(trim($a['status'] ?? ''));
      ?>
          <div class="tugas-item">
              <div class="tugas-item-top">
                  <div class="tugas-item-title">
                      <div class="tugas-item-icon">
                          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
                      </div>
                      <div>
                          <h3><?= e($a['judul_absensi']) ?></h3>
                          <div class="tugas-meta">
                              <span><?= svg_icon('map-pin', 13, 2) ?> Kelas: <strong><?= e($a['nama_kelas']) ?></strong></span>
                              <span><?= svg_icon('calendar', 13, 2) ?> <?= date('d M Y', strtotime($a['tanggal'])) ?></span>
                              <?php if (!empty($a['jam_mulai']) && !empty($a['jam_selesai'])): ?>
                                  <span><?= svg_icon('clock', 13, 2) ?> <strong><?= substr($a['jam_mulai'],0,5) ?> - <?= substr($a['jam_selesai'],0,5) ?> WIB</strong></span>
                              <?php endif; ?>
                          </div>
                      </div>
                  </div>
                  <div class="tugas-badges">
                      <?php if ($st === 'hadir'): ?>
                          <span class="badge-status badge-hijau"><?= svg_icon('check-circle', 13, 2) ?> HADIR</span>
                      <?php elseif ($st === 'izin'): ?>
                          <span class="badge-status badge-kuning"><?= svg_icon('clock', 13, 2) ?> IZIN</span>
                      <?php elseif ($st === 'sakit'): ?>
                          <span class="badge-status badge-sage"><?= svg_icon('activity', 13, 2) ?> SAKIT</span>
                      <?php elseif ($st === 'alpa'): ?>
                          <span class="badge-status badge-merah"><?= svg_icon('x-circle', 13, 2) ?> ALPA</span>
                      <?php elseif ($belumDimulai): ?>
                          <span class="badge-status badge-abu"><?= svg_icon('hourglass', 13, 2) ?> Belum Dimulai</span>
                      <?php elseif ($sudahSelesai): ?>
                          <span class="badge-status badge-merah"><?= svg_icon('x-circle', 13, 2) ?> ALPA (Waktu Habis)</span>
                      <?php else: ?>
                          <span class="badge-status badge-kuning"><?= svg_icon('clock', 13, 2) ?> Belum Diisi</span>
                      <?php endif; ?>
                  </div>
              </div>

              <?php if (empty($st) && !$belumDimulai && !$sudahSelesai): ?>
                  <div class="absen-form-wrap">
                      <form method="post" class="absen-form">
                          <input type="hidden" name="absensi_id" value="<?= (int)$a['id'] ?>">
                          <span class="absen-form-label">Pilih status kehadiran:</span>
                          <select name="status" aria-label="Status kehadiran">
                              <option value="hadir">Hadir</option>
                              <option value="izin">Izin</option>
                              <option value="sakit">Sakit</option>
                          </select>
                          <button class="btn" name="isi_absen">Kirim Absen</button>
                      </form>
                  </div>
              <?php endif; ?>
          </div>
      <?php endforeach; endif; ?>
  </div>

<!-- ================= HALAMAN TUGAS (DENGAN NILAI & FEEDBACK GURU) ================= -->
<?php elseif ($page === 'tugas'): ?>
  <?php
  $tugas = $inKelas !== '0' ? stmt_rows($koneksi, "
      SELECT t.id, t.judul_tugas, t.deadline, t.deskripsi, k.nama_kelas, pt.nama_file, pt.nilai, pt.feedback, pt.dikumpulkan_at
      FROM tugas t
      JOIN kelas k ON k.id=t.kelas_id
      LEFT JOIN pengumpulan_tugas pt ON pt.tugas_id=t.id AND pt.user_id=?
      WHERE t.kelas_id IN ($inKelas)
      ORDER BY t.id DESC
  ", 'i', [$uid]) : [];

  // KKM sementara di-hardcode 75. Nanti bisa diambil dari pengaturan guru.
  $kkm = 75;
  $totalTugas = count($tugas);
  $sudahKumpulTugas = 0;
  $belumKumpulTugas = 0;
  $tuntasTugas = 0;
  $tidakTuntasTugas = 0;

  foreach ($tugas as $t) {
      if (!empty($t['nama_file'])) { $sudahKumpulTugas++; } else { $belumKumpulTugas++; }
      if ($t['nilai'] !== null && $t['nilai'] !== '') {
          if ((float)$t['nilai'] < $kkm) { $tidakTuntasTugas++; } else { $tuntasTugas++; }
      }
  }
  $sudahDinilaiTugas = $tuntasTugas + $tidakTuntasTugas;
  $persenTuntasTugas = $sudahDinilaiTugas > 0 ? (int)round(($tuntasTugas / $sudahDinilaiTugas) * 100) : 0;
  $persenKumpul = $totalTugas > 0 ? (int)round(($sudahKumpulTugas / $totalTugas) * 100) : 0;
  ?>

  <div class="kelas-hero">
      <div class="kelas-hero-mark"><?= svg_icon('clipboard', 160, 1.2) ?></div>
      <div class="kelas-hero-top">
          <a href="murid.php?page=beranda" class="kelas-back">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
              Kembali Ke Beranda
          </a>
          <span class="kelas-status-chip"><?= $persenKumpul ?>% Dikumpulkan</span>
      </div>
      <div class="kelas-hero-content">
          <span class="kelas-eyebrow">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="8" height="4" rx="1" ry="1"/></svg>
              Daftar Tugas
          </span>
          <h1>Tugas Saya</h1>
          <div class="kelas-hero-meta">
              <span class="kelas-meta-item">Total <strong><?= $totalTugas ?></strong> Tugas</span>
              <span class="kelas-meta-item">Sudah <strong><?= $sudahKumpulTugas ?></strong> Dikumpulkan</span>
              <span class="kelas-meta-item">Belum <strong><?= $belumKumpulTugas ?></strong> Dikumpulkan</span>
          </div>
      </div>
  </div>

  <div class="tugas-stats">
      <div class="kelas-stat">
          <div class="kelas-stat-icon dark"><?= svg_icon('clipboard', 22, 2) ?></div>
          <div><h3><?= $totalTugas ?></h3><p>Total Tugas</p></div>
      </div>
      <div class="kelas-stat">
          <div class="kelas-stat-icon green">
              <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
          </div>
          <div><h3><?= $sudahKumpulTugas ?></h3><p>Sudah Dikumpulkan</p></div>
      </div>
      <div class="kelas-stat">
          <div class="kelas-stat-icon warn">
              <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
          </div>
          <div><h3><?= $belumKumpulTugas ?></h3><p>Belum Dikumpulkan</p></div>
      </div>
      <div class="kelas-stat">
          <div class="kelas-stat-icon green">
              <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/></svg>
          </div>
          <div><h3><?= $tuntasTugas ?></h3><p>Tuntas</p></div>
      </div>
      <div class="kelas-stat">
          <div class="kelas-stat-icon warn">
              <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
          </div>
          <div><h3><?= $tidakTuntasTugas ?></h3><p>Belum Tuntas</p></div>
      </div>
  </div>

  <div class="kkm-card">
      <div class="kkm-left">
          <span class="kkm-eyebrow">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/></svg>
              Ketuntasan Nilai
          </span>
          <h2>KKM <span><?= $kkm ?></span></h2>
      </div>
      <div class="kkm-right">
          <div class="kkm-numbers">
              <div class="kkm-num tuntas"><strong><?= $tuntasTugas ?></strong><span>Tuntas</span></div>
              <div class="kkm-num tidak"><strong><?= $tidakTuntasTugas ?></strong><span>Belum Tuntas</span></div>
          </div>
          <div class="kkm-progress">
              <div class="kkm-progress-head"><span>Progres Ketuntasan</span><strong><?= $persenTuntasTugas ?>%</strong></div>
              <div class="kkm-track"><div class="kkm-fill" style="width: <?= $persenTuntasTugas ?>%;"></div></div>
              <p class="kkm-progress-note"><?= $sudahDinilaiTugas ?> Tugas Sudah Dinilai Dari <?= $totalTugas ?> Tugas.</p>
          </div>
      </div>
  </div>

  <div class="tugas-section">
      <div class="tugas-section-head">
          <div>
              <h2>Daftar Tugas</h2>
          </div>
          <span class="tugas-count"><?= $totalTugas ?> Tugas</span>
      </div>

      <?php if (!$tugas): ?>
          <div class="tugas-empty">Belum Ada Tugas Tersedia.</div>
      <?php else: foreach($tugas as $t):
          $is_expired = (!empty($t['deadline']) && strtotime($t['deadline']) < time());
          $sudah_kumpul = !empty($t['nama_file']);
          $adaNilai = ($t['nilai'] !== null && $t['nilai'] !== '');
          $nilai = $adaNilai ? (float)$t['nilai'] : null;
          $lulus = $adaNilai && $nilai >= $kkm;
          $isOpen = isset($_GET['open']) && (int)$_GET['open'] === (int)$t['id'];
      ?>
          <details class="tugas-accordion"<?= $isOpen ? ' open' : '' ?>>
              <summary title="Buka/tutup detail tugas">
                  <div class="tugas-item-title">
                      <div class="tugas-item-icon"><?= svg_icon('clipboard', 18, 2) ?></div>
                      <div>
                          <h3><?= judul_ui($t['judul_tugas']) ?></h3>
                          <div class="tugas-meta">
                              <span><?= svg_icon('map-pin', 13, 2) ?> Kelas: <strong><?= e($t['nama_kelas']) ?></strong></span>
                              <span><?= svg_icon('calendar', 13, 2) ?> Deadline: <strong style="color:<?= $is_expired ? 'var(--red-tx)' : 'var(--sage-800)' ?>"><?= e(tanggal_id($t['deadline']??'', true)) ?></strong></span>
                              <?php if ($adaNilai): ?>
                                  <span><?= svg_icon('award', 13, 2) ?> Nilai: <strong><?= (int)$t['nilai'] ?></strong></span>
                              <?php endif; ?>
                          </div>
                      </div>
                  </div>
                  <div class="tugas-accordion-right">
                      <div class="tugas-badges">
                          <?php if ($sudah_kumpul): ?>
                              <span class="badge-status badge-hijau"><?= svg_icon('check-circle', 13, 2) ?> Sudah Dikumpulkan</span>
                          <?php elseif ($is_expired): ?>
                              <span class="badge-status badge-merah"><?= svg_icon('lock', 13, 2) ?> Terkunci</span>
                          <?php else: ?>
                              <span class="badge-status badge-kuning"><?= svg_icon('clock', 13, 2) ?> Belum Dikumpulkan</span>
                          <?php endif; ?>
                          <?php if ($adaNilai): ?>
                              <span class="badge-status <?= $lulus ? 'badge-hijau' : 'badge-merah' ?>"><?= $lulus ? svg_icon('check', 13, 2).' Tuntas' : svg_icon('x', 13, 2).' Belum Tuntas' ?></span>
                          <?php endif; ?>
                      </div>
                      <span class="tugas-chevron" aria-hidden="true">
                          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                      </span>
                  </div>
              </summary>

              <div class="tugas-accordion-body">
                  <?php if (!empty($t['deskripsi'])): ?>
                      <div class="tugas-detail-desc">
                          <strong>Instruksi Guru:</strong>
                          <?= nl2br(e($t['deskripsi'])) ?>
                      </div>
                  <?php endif; ?>

                  <?php if ($adaNilai): ?>
                      <div class="tugas-grade">
                          <div class="tugas-grade-head">
                              <strong><?= svg_icon('award', 14, 2) ?> Nilai Guru: <?= (int)$t['nilai'] ?> / 100</strong>
                              <span class="badge-status <?= $lulus ? 'badge-hijau' : 'badge-merah' ?>"><?= $lulus ? svg_icon('check', 13, 2).' Tuntas' : svg_icon('x', 13, 2).' Belum Tuntas' ?></span>
                          </div>
                          <?php if (!empty($t['feedback'])): ?>
                              <p style="display:flex; align-items:center; gap:6px;"><?= svg_icon('message', 14, 2) ?> Feedback: <em>"<?= e($t['feedback']) ?>"</em></p>
                          <?php endif; ?>
                      </div>
                  <?php endif; ?>

                  <?php if (!$is_expired): ?>
                      <div class="tugas-upload-wrap">
                          <form method="post" enctype="multipart/form-data" class="tugas-upload-form">
                              <input type="hidden" name="tugas_id" value="<?= (int)$t['id'] ?>">
                              <input type="file" name="file_tugas" required>
                              <button class="btn" name="kumpulkan_tugas"><?= $sudah_kumpul ? 'Ubah File Tugas' : 'Kumpulkan Tugas' ?></button>
                          </form>
                          <?php if ($sudah_kumpul): ?>
                              <p class="tugas-upload-note"><?= svg_icon('paperclip', 13, 2) ?> File Saat Ini: <strong><?= e($t['nama_file']) ?></strong><?php if (!empty($t['dikumpulkan_at'])): ?> · Dikumpulkan <?= e(tanggal_id($t['dikumpulkan_at'], true)) ?><?php endif; ?></p>
                          <?php endif; ?>
                      </div>
                  <?php else: ?>
                      <?php if ($sudah_kumpul): ?>
                          <p class="tugas-upload-note"><?= svg_icon('paperclip', 13, 2) ?> File Saat Ini: <strong><?= e($t['nama_file']) ?></strong><?php if (!empty($t['dikumpulkan_at'])): ?> · Dikumpulkan <?= e(tanggal_id($t['dikumpulkan_at'], true)) ?><?php endif; ?></p>
                      <?php endif; ?>
                      <p class="tugas-locked"><?= svg_icon('lock', 14, 2) ?> Batas Waktu Telah Habis. <?= $sudah_kumpul ? 'Berkas Yang Sudah Dikumpulkan Tetap Tersimpan.' : 'Kamu Tidak Dapat Mengunggah Berkas Lagi.' ?></p>
                  <?php endif; ?>
              </div>
          </details>
      <?php endforeach; endif; ?>
  </div>

<!-- ================= HALAMAN QUIZ ================= -->
<?php elseif ($page === 'quiz'): ?>
  <?php
    $quiz = $inKelas !== '0' ? stmt_rows($koneksi, "
        SELECT q.id, q.judul, q.deskripsi, q.durasi_menit, q.durasi_soal, q.mode, q.acak_soal,
               q.live_status, q.live_mulai, q.live_selesai, q.published_at,
               k.nama_kelas, qh.skor, qh.dikerjakan_at,
               UNIX_TIMESTAMP(q.live_mulai) AS live_mulai_ts,
               UNIX_TIMESTAMP(q.live_selesai) AS live_selesai_ts,
               UNIX_TIMESTAMP(NOW()) AS now_ts,
               (SELECT COUNT(*) FROM quiz_soal qs WHERE qs.quiz_id=q.id) AS jumlah_soal
        FROM quiz q
        JOIN kelas k ON k.id=q.kelas_id
        LEFT JOIN quiz_hasil qh ON qh.quiz_id=q.id AND qh.user_id=?
        WHERE q.kelas_id IN ($inKelas) AND q.published_at IS NOT NULL
        ORDER BY (q.mode='live' AND q.live_status='live') DESC, q.id DESC
    ", 'i', [$uid]) : [];

    $totalQuizMurid = count($quiz);
    $totalLiveMurid = 0; $totalDoneMurid = 0; $totalSiapMurid = 0;
    $serverNowMurid = time();
    foreach ($quiz as $qStat) {
        $st = quiz_live_state($qStat, (int)$qStat['now_ts']);
        $serverNowMurid = (int)($qStat['now_ts'] ?? $serverNowMurid);
        if ($st === 'live') $totalLiveMurid++;
        if ($qStat['skor'] !== null) $totalDoneMurid++;
        elseif (($qStat['mode'] ?? 'mandiri') !== 'live' || $st === 'live') $totalSiapMurid++;
    }
  ?>
  <div class="kelas-hero">
      <div class="kelas-hero-mark"><?= svg_icon('game', 160, 1.2) ?></div>
      <div class="kelas-hero-top">
          <a href="murid.php?page=beranda" class="kelas-back">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
              Kembali Ke Beranda
          </a>
          <span class="kelas-status-chip"><?= $totalLiveMurid > 0 ? (int)$totalLiveMurid . ' Live' : (int)$totalQuizMurid . ' Quiz' ?></span>
      </div>
      <div class="kelas-hero-content">
          <span class="kelas-eyebrow">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 11h4M8 9v4"/><path d="M15 12h.01M18 10h.01"/><path d="M17.32 5H6.68a4 4 0 0 0-3.98 3.59C2.6 9.42 2 14.46 2 16a3 3 0 0 0 3 3c1 0 1.5-.5 2-1l1.41-1.41A2 2 0 0 1 9.83 16h4.34a2 2 0 0 1 1.42.59L17 18c.5.5 1 1 2 1a3 3 0 0 0 3-3c0-1.54-.6-6.58-.69-7.26A4 4 0 0 0 17.32 5z"/></svg>
              Quiz Murid
          </span>
          <h1>Quiz Saya</h1>
          <p class="quiz-hero-desc">Uji pemahamanmu lewat quiz mandiri maupun sesi live dari gurumu. Perhatikan durasi per soal dan waktu keseluruhan agar semua jawaban sempat terkirim.</p>
          <div class="kelas-hero-meta">
              <span class="kelas-meta-item">Total <strong><?= (int)$totalQuizMurid ?></strong> Quiz</span>
              <span class="kelas-meta-item"><strong><?= (int)$totalLiveMurid ?></strong> Sedang Live</span>
              <span class="kelas-meta-item"><strong><?= (int)$totalDoneMurid ?></strong> Selesai</span>
          </div>
      </div>
  </div>

  <div class="absensi-stats">
      <div class="kelas-stat">
          <div class="kelas-stat-icon dark"><?= svg_icon('game', 22, 2) ?></div>
          <div><h3><?= (int)$totalQuizMurid ?></h3><p>Total Quiz</p></div>
      </div>
      <div class="kelas-stat">
          <div class="kelas-stat-icon live"><?= svg_icon('activity', 22, 2) ?></div>
          <div><h3><?= (int)$totalLiveMurid ?></h3><p>Sedang Live</p></div>
      </div>
      <div class="kelas-stat">
          <div class="kelas-stat-icon warn"><?= svg_icon('list', 22, 2) ?></div>
          <div><h3><?= (int)$totalSiapMurid ?></h3><p>Siap Dikerjakan</p></div>
      </div>
      <div class="kelas-stat">
          <div class="kelas-stat-icon green"><?= svg_icon('award', 22, 2) ?></div>
          <div><h3><?= (int)$totalDoneMurid ?></h3><p>Selesai</p></div>
      </div>
  </div>

  <div class="tugas-section">
      <div class="tugas-section-head">
          <div>
              <h2>Daftar Quiz</h2>
              <p>Quiz live terbuka serentak saat guru memulai sesi.</p>
          </div>
          <span class="tugas-count"><?= (int)$totalQuizMurid ?> Quiz</span>
      </div>

      <?php if (!$quiz): ?>
          <div class="tugas-empty">Belum ada quiz tersedia. Quiz akan muncul di sini setelah gurumu mempublikasikannya.</div>
      <?php else: ?>
          <div class="quiz-filter" role="group" aria-label="Filter quiz">
              <span class="quiz-filter-label">Filter</span>
              <button type="button" class="active" data-quiz-filter="semua">Semua <span><?= (int)$totalQuizMurid ?></span></button>
              <button type="button" data-quiz-filter="live">Live <span><?= (int)$totalLiveMurid ?></span></button>
              <button type="button" data-quiz-filter="tersedia">Tersedia <span><?= (int)$totalSiapMurid ?></span></button>
              <button type="button" data-quiz-filter="selesai">Selesai <span><?= (int)$totalDoneMurid ?></span></button>
          </div>

          <div id="quizList" data-server-now="<?= (int)$serverNowMurid ?>">
              <?php foreach($quiz as $q):
                  $sudah = $q['skor'] !== null;
                  $modeQuiz = $q['mode'] ?? 'mandiri';
                  $state = quiz_live_state($q, (int)$q['now_ts']);
                  $isLive = $state === 'live';
                  $jumlahSoalQ = (int)$q['jumlah_soal'];
                  $sisaLive = quiz_live_sisa($q, (int)$q['now_ts']);
                  $bisaKerjakan = !$sudah && $jumlahSoalQ > 0 && ($modeQuiz !== 'live' || $isLive);
                  $filterStatus = $sudah ? 'selesai' : ($isLive ? 'live tersedia' : (($modeQuiz === 'live' && $state === 'off') ? 'menunggu' : 'tersedia'));
                  $skorQuiz = $sudah ? max(0, min(100, (int)$q['skor'])) : 0;
              ?>
              <article class="tugas-item quiz-item <?= $isLive ? 'is-live' : '' ?> <?= $sudah ? 'is-done' : '' ?>" data-quiz-status="<?= $filterStatus ?>">
                  <div class="tugas-item-top">
                      <div class="tugas-item-title">
                          <div class="tugas-item-icon"><?= svg_icon('game', 18, 2) ?></div>
                          <div>
                              <h3><?= e($q['judul']) ?></h3>
                              <div class="tugas-meta">
                                  <span><?= svg_icon('map-pin', 13, 2) ?> Kelas: <strong><?= e($q['nama_kelas']) ?></strong></span>
                                  <span><?= svg_icon('file-text', 13, 2) ?> <strong><?= $jumlahSoalQ ?></strong> soal</span>
                                  <span><?= svg_icon('clock', 13, 2) ?> <strong><?= (int)$q['durasi_menit'] ?></strong> menit</span>
                                  <span><?= svg_icon('hourglass', 13, 2) ?> <strong><?= e(quiz_format_durasi((int)($q['durasi_soal'] ?? 0))) ?></strong>/soal</span>
                              </div>
                          </div>
                      </div>
                      <div class="tugas-badges">
                          <?php if ($isLive): ?>
                              <span class="badge-status badge-merah"><span class="quiz-live-dot"></span> LIVE</span>
                          <?php elseif ($sudah): ?>
                              <span class="badge-status badge-hijau"><?= svg_icon('check-circle', 13, 2) ?> Selesai</span>
                          <?php elseif ($modeQuiz === 'live' && $state === 'ended'): ?>
                              <span class="badge-status badge-abu"><?= svg_icon('lock', 13, 2) ?> Live Berakhir</span>
                          <?php elseif ($modeQuiz === 'live'): ?>
                              <span class="badge-status badge-kuning"><?= svg_icon('hourglass', 13, 2) ?> Menunggu Live</span>
                          <?php else: ?>
                              <span class="badge-status badge-sage"><?= svg_icon('game', 13, 2) ?> Tersedia</span>
                          <?php endif; ?>
                          <span class="badge-status badge-sage"><?= e(quiz_mode_label($modeQuiz)) ?></span>
                      </div>
                  </div>

                  <?php if (!empty($q['deskripsi'])): ?><p class="quiz-desc"><?= e($q['deskripsi']) ?></p><?php endif; ?>

                  <?php if ($isLive): ?>
                      <div class="quiz-live-strip"><span><span class="quiz-live-dot" style="display:inline-block;margin-right:6px"></span>Sedang berlangsung</span><span>sisa <b data-quiz-countdown data-quiz-deadline="<?= (int)$q['live_selesai_ts'] ?>"><?= gmdate('i:s', $sisaLive) ?></b></span></div>
                  <?php elseif ($modeQuiz === 'live' && $state === 'off'): ?>
                      <div class="quiz-note muted"><?= svg_icon('hourglass', 14, 2) ?> Menunggu gurumu memulai sesi live. Halaman ini bisa dimuat ulang nanti.</div>
                  <?php elseif ($modeQuiz === 'live' && $state === 'ended'): ?>
                      <div class="quiz-note muted"><?= svg_icon('clock', 14, 2) ?> Sesi live untuk quiz ini sudah berakhir.</div>
                  <?php endif; ?>

                  <?php if ($sudah): ?>
                      <div class="tugas-nilai">
                          <div class="tugas-nilai-score"><span>Skor</span><strong><?= $skorQuiz ?></strong><small>/100</small></div>
                          <div class="tugas-nilai-info">
                              <?= svg_icon('check-circle', 14, 2) ?> Sudah dikerjakan<?php if (!empty($q['dikerjakan_at'])): ?> · <?= e(tanggal_id($q['dikerjakan_at'], true)) ?><?php endif; ?>
                          </div>
                      </div>
                  <?php endif; ?>

                  <div class="quiz-card-foot">
                      <?php if ($sudah): ?>
                          <span class="quiz-help">Quiz hanya bisa dikerjakan satu kali.</span>
                          <span class="quiz-btn disabled"><?= svg_icon('check', 14, 2) ?> Sudah Dikerjakan</span>
                      <?php elseif ($bisaKerjakan): ?>
                          <span class="quiz-help"><?= $isLive ? 'Kerjakan sekarang, waktu berjalan.' : 'Bisa dikerjakan kapan saja.' ?></span>
                          <a class="quiz-btn <?= $isLive ? 'live' : '' ?>" href="quiziz_murid.php?id=<?= (int)$q['id'] ?>"><?= $isLive ? 'Masuk Live' : 'Kerjakan Quiz' ?> <?= svg_icon('arrow-right', 13, 2) ?></a>
                      <?php else: ?>
                          <span class="quiz-help"><?= $jumlahSoalQ < 1 ? 'Soal belum disiapkan guru.' : 'Belum bisa dikerjakan.' ?></span>
                          <span class="quiz-btn disabled"><?= $modeQuiz !== 'live' ? 'Belum Siap' : ($state === 'ended' ? 'Sesi Ditutup' : 'Menunggu Guru') ?></span>
                      <?php endif; ?>
                  </div>
              </article>
              <?php endforeach; ?>
          </div>
          <div class="tugas-empty" id="quizEmpty" style="display:none">Tidak ada quiz pada filter ini.</div>
      <?php endif; ?>
  </div>

  <script>
  (function(){
    var buttons = document.querySelectorAll('[data-quiz-filter]');
    var cards = document.querySelectorAll('[data-quiz-status]');
    var empty = document.getElementById('quizEmpty');
    function applyFilter(key) {
      var tampil = 0;
      cards.forEach(function(card){
        var status = ' ' + (card.getAttribute('data-quiz-status') || '') + ' ';
        var cocok = key === 'semua' || status.indexOf(' ' + key + ' ') !== -1;
        card.style.display = cocok ? '' : 'none';
        if (cocok) tampil++;
      });
      if (empty) empty.style.display = tampil === 0 ? 'block' : 'none';
    }
    buttons.forEach(function(btn){
      btn.addEventListener('click', function(){
        buttons.forEach(function(b){ b.classList.remove('active'); });
        btn.classList.add('active');
        applyFilter(btn.getAttribute('data-quiz-filter'));
      });
    });

    var grid = document.getElementById('quizList');
    var els = document.querySelectorAll('[data-quiz-countdown]');
    if (grid && els.length) {
      var serverNow = parseInt(grid.getAttribute('data-server-now') || '0', 10);
      var offset = serverNow > 0 ? (serverNow - Date.now() / 1000) : 0;
      var reloaded = false;
      function fmt(s) {
        s = Math.max(0, Math.floor(s));
        var m = Math.floor(s / 60), d = s % 60;
        return (m < 10 ? '0' : '') + m + ':' + (d < 10 ? '0' : '') + d;
      }
      function tick() {
        var now = Date.now() / 1000 + offset;
        els.forEach(function(el){
          var deadline = parseInt(el.getAttribute('data-quiz-deadline') || '0', 10);
          var sisa = deadline > 0 ? deadline - now : 0;
          el.textContent = sisa > 0 ? fmt(sisa) : 'selesai';
          if (sisa <= 0 && !reloaded) { reloaded = true; setTimeout(function(){ location.reload(); }, 2500); }
        });
      }
      tick();
      setInterval(tick, 1000);
    }
  })();
  </script>

<!-- ================= HALAMAN NOTIFIKASI ================= -->
<?php elseif ($page === 'notif' || $page === 'notifikasi'):
  $jumlahNotif = count($notifikasi);
  $jumlahPengumumanNotif = 0;
  foreach ($notifikasi as $n) {
      if (($n['tipe'] ?? '') === 'pengumuman') $jumlahPengumumanNotif++;
  }
  $jumlahAktivitasNotif = $jumlahNotif - $jumlahPengumumanNotif;
?>
  <div class="card">
      <h2>Pemberitahuan & Pengumuman Sekolah</h2>
  </div>

  <div class="notice-summary" role="group" aria-label="Ringkasan pemberitahuan">
      <div class="notice-summary-item">
          <span>Semua Pemberitahuan</span>
          <strong><?= $jumlahNotif ?></strong>
      </div>
      <div class="notice-summary-item">
          <span>Pengumuman Sekolah</span>
          <strong><?= $jumlahPengumumanNotif ?></strong>
      </div>
      <div class="notice-summary-item">
          <span>Tugas Dan Kuis</span>
          <strong><?= $jumlahAktivitasNotif ?></strong>
      </div>
  </div>

  <div class="notice-toolbar" role="group" aria-label="Filter Pemberitahuan">
      <div class="notice-field">
          <label for="notifCari">Cari Pemberitahuan</label>
          <div class="notice-search">
              <?= svg_icon('search', 17, 2) ?>
              <input id="notifCari" type="search" placeholder="Cari Judul Atau Isi..." autocomplete="off">
          </div>
      </div>
      <div class="notice-field">
          <label for="notifJenis">Jenis</label>
          <select id="notifJenis">
              <option value="semua">Semua Jenis</option>
              <option value="pengumuman">Pengumuman</option>
              <option value="tugas">Tugas</option>
              <option value="quiz">Kuis</option>
          </select>
      </div>
      <div class="notice-field">
          <label for="notifUrut">Urutkan</label>
          <select id="notifUrut">
              <option value="baru">Terbaru Dulu</option>
              <option value="lama">Terlama Dulu</option>
          </select>
      </div>
  </div>

  <div class="notice-list-head">
      <h3>Daftar Pemberitahuan</h3>
      <p>Menampilkan <strong id="notifShown"><?= $jumlahNotif ?></strong> Dari <?= $jumlahNotif ?> Pemberitahuan</p>
  </div>

  <div class="notice-list" id="notifList">
      <?php if (!$notifikasi): ?>
          <div class="notice-empty" id="notifEmpty">
              <?= svg_icon('megaphone', 46, 1.5) ?>
              <p>Belum Ada Pemberitahuan. Informasi Baru Akan Muncul Di Sini.</p>
          </div>
      <?php else: foreach($notifikasi as $n): 
          $is_pengumuman = ($n['tipe'] ?? '') === 'pengumuman';
          $tipe = strtolower($n['tipe'] ?? 'tugas');
          $label_tipe = $is_pengumuman ? 'Pengumuman' : ($tipe === 'quiz' ? 'Kuis' : 'Tugas');
          $icon_tipe = $is_pengumuman ? 'megaphone' : ($tipe === 'quiz' ? 'game' : 'clipboard');
          $tautan = $is_pengumuman ? '' : ($tipe === 'quiz' ? 'murid.php?page=quiz' : 'murid.php?page=tugas');
      ?>
          <article class="notice-card"
                   data-tipe="<?= e($tipe) ?>"
                   data-tanggal="<?= (int)strtotime($n['tanggal']) ?>"
                   data-search="<?= e(strtolower($n['judul'].' '.($n['isi'] ?? ''))) ?>">
              <div class="notice-icon <?= e($tipe) ?>"><?= svg_icon($icon_tipe, 22, 2) ?></div>
              <div class="notice-main">
                  <div class="notice-head">
                      <div>
                          <h4 class="notice-title"><?= judul_ui($n['judul']) ?></h4>
                          <div class="notice-meta">
                              <span class="notice-badge <?= e($tipe) ?>"><?= e($label_tipe) ?></span>
                              <span class="notice-date-inline">
                                  <?= svg_icon('calendar', 14, 2) ?>
                                  <?= $is_pengumuman ? 'Disiarkan ' : 'Ditambahkan ' ?><?= e(tanggal_id($n['tanggal'], false)) ?>
                              </span>
                          </div>
                      </div>
                  </div>
                  <div class="notice-foot">
                      <?php if (!empty($n['isi'])): ?>
                          <div class="notice-body"><?= nl2br(e($n['isi'])) ?></div>
                      <?php endif; ?>
                      <?php if ($tautan): ?>
                          <a class="notice-link" href="<?= $tautan ?>">Lihat <?= e($label_tipe) ?></a>
                      <?php endif; ?>
                  </div>
              </div>
          </article>
      <?php endforeach; ?>
          <div class="notice-empty" id="notifEmpty" hidden>
              <?= svg_icon('search', 46, 1.5) ?>
              <p>Tidak Ada Pemberitahuan Yang Cocok Dengan Pencarian Ini.</p>
              <button type="button" class="btn btn-light notice-reset" id="notifReset">Hapus Filter</button>
          </div>
      <?php endif; ?>
  </div>

  <script>
    (function () {
      const cari = document.getElementById('notifCari');
      const jenis = document.getElementById('notifJenis');
      const urut = document.getElementById('notifUrut');
      const list = document.getElementById('notifList');
      if (!cari || !list) return;
      const cards = Array.from(list.querySelectorAll('.notice-card'));
      const empty = document.getElementById('notifEmpty');
      const shown = document.getElementById('notifShown');

      function terapkan() {
        const q = cari.value.trim().toLowerCase();
        const tipe = jenis.value;
        let tampil = 0;
        cards.forEach(function (card) {
          const cocok = (!q || card.dataset.search.indexOf(q) !== -1) &&
            (tipe === 'semua' || card.dataset.tipe === tipe);
          card.hidden = !cocok;
          if (cocok) tampil++;
        });
        if (shown) shown.textContent = tampil;
        if (empty) empty.hidden = tampil !== 0;
        cards.slice().sort(function (a, b) {
          return urut.value === 'lama'
            ? Number(a.dataset.tanggal) - Number(b.dataset.tanggal)
            : Number(b.dataset.tanggal) - Number(a.dataset.tanggal);
        }).forEach(function (card) { list.insertBefore(card, empty); });
      }

      cari.addEventListener('input', terapkan);
      jenis.addEventListener('change', terapkan);
      urut.addEventListener('change', terapkan);
      const reset = document.getElementById('notifReset');
      if (reset) reset.addEventListener('click', function () {
        cari.value = '';
        jenis.value = 'semua';
        urut.value = 'baru';
        terapkan();
        cari.focus();
      });
    })();
  </script>

<!-- ================= HALAMAN PROFIL ================= -->
<?php elseif ($page === 'profil'): ?>
  <div class="card">
    <h2>Pengaturan Profil Murid</h2>
    <form method="post" enctype="multipart/form-data">
      <div class="profile-photo-row">
          <?php if (!empty($foto_profil) && file_exists(__DIR__ . '/' . $foto_profil)): ?>
              <img src="<?= e($foto_profil) ?>" alt="Foto profil <?= e($nama_murid) ?>" class="profile-avatar-lg">
          <?php else: ?>
              <span class="profile-avatar-lg"><?= e(inisial_nama($nama_murid)) ?></span>
          <?php endif; ?>
          <div class="profile-photo-field">
              <label for="fotoMurid">Foto Profil</label>
              <input type="file" name="foto" id="fotoMurid" accept=".jpg,.jpeg,.png,.webp" style="margin:0; padding:10px; width:100%; background:#fff; border:1px solid var(--sage-100); border-radius:var(--radius-sm);">
              <p class="muted" style="margin:6px 0 0 0; font-size:11px;">Format JPG, PNG, WEBP · maksimal 2 MB. Kosongkan jika tidak ingin mengganti foto.</p>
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
  <?php
  $laporanSaya = stmt_rows($koneksi, "SELECT l.id, l.kategori, l.deskripsi, l.status, l.created_at, t.nama AS nama_terlapor, t.jenis AS jenis_terlapor FROM laporan_pengguna l LEFT JOIN login t ON t.id = l.terlapor_id WHERE l.pelapor_id = ? ORDER BY l.created_at DESC", 'i', [$uid]);
  $jml_laporan = count($laporanSaya);
  $jml_proses = 0;
  $jml_selesai = 0;
  foreach ($laporanSaya as $lap) {
      if (($lap['status'] ?? 'pending') === 'selesai') $jml_selesai++;
      else $jml_proses++;
  }
  $penggunaDilaporkan = stmt_rows($koneksi, "SELECT nama, jenis FROM login WHERE jenis IN ('guru','murid') AND id<>? ORDER BY nama ASC", 'i', [$uid]);
  $pengguna_json = array_map(function ($p) {
      return ['nama' => (string)$p['nama'], 'jenis' => ucfirst((string)$p['jenis'])];
  }, $penggunaDilaporkan);
  ?>
  <div class="lapor-hero">
      <div class="lapor-hero-mark"><?= svg_icon('flag', 160, 1.2) ?></div>
      <div class="lapor-hero-top">
          <span class="lapor-eyebrow"><?= svg_icon('shield', 14, 2) ?> Pusat Pelaporan</span>
          <span class="lapor-status-chip">Rahasia &amp; Aman</span>
      </div>
      <div class="lapor-hero-content">
          <h1>Lapor Pelanggaran</h1>
          <p>Laporkan pelanggaran tata tertib atau perilaku yang mengganggu kenyamanan belajar. Identitasmu sebagai pelapor hanya diketahui pihak sekolah.</p>
          <div class="lapor-hero-meta">
              <span class="lapor-meta-item"><?= svg_icon('lock', 14, 2) ?> Identitas pelapor dirahasiakan</span>
              <span class="lapor-meta-item"><?= svg_icon('shield', 14, 2) ?> Ditindaklanjuti Waka Kesiswaan</span>
          </div>
      </div>
  </div>

  <div class="lapor-stats">
      <div class="lapor-stat">
          <div class="lapor-stat-icon dark"><?= svg_icon('flag', 22, 2) ?></div>
          <div><h3><?= $jml_laporan ?></h3><p>Total Laporan Saya</p></div>
      </div>
      <div class="lapor-stat">
          <div class="lapor-stat-icon"><?= svg_icon('hourglass', 22, 2) ?></div>
          <div><h3><?= $jml_proses ?></h3><p>Dalam Proses</p></div>
      </div>
      <div class="lapor-stat">
          <div class="lapor-stat-icon green"><?= svg_icon('check-circle', 22, 2) ?></div>
          <div><h3><?= $jml_selesai ?></h3><p>Selesai Ditindaklanjuti</p></div>
      </div>
  </div>

  <div class="lapor-panel">
      <div class="lapor-panel-head">
          <div>
              <span class="lapor-eyebrow dark"><?= svg_icon('flag', 14, 2) ?> Laporan Baru</span>
              <h2>Form Laporan Pelanggaran</h2>
              <p>Ketik nama pengguna, pilih kategori, lalu jelaskan kronologi kejadian dengan detail.</p>
          </div>
          <span class="lapor-count"><?= $jml_laporan ?> Terkirim</span>
      </div>
      <form method="post" class="lapor-form">
          <div class="lapor-form-grid">
              <div class="lapor-field">
                  <label for="namaTerlapor">Pengguna yang Dilaporkan</label>
                  <div class="lapor-input-wrap">
                      <?= svg_icon('search', 18, 2) ?>
                      <input type="text" id="namaTerlapor" name="nama_terlapor" list="daftarPengguna" placeholder="Ketik nama guru atau murid..." autocomplete="off" required>
                  </div>
                  <datalist id="daftarPengguna">
                      <?php foreach ($penggunaDilaporkan as $orang): ?>
                          <option value="<?= e($orang['nama']) ?>"><?= e(ucfirst($orang['jenis'])) ?></option>
                      <?php endforeach; ?>
                  </datalist>
                  <p class="lapor-hint">Ketik nama; saran nama akan muncul otomatis. Pastikan nama sama dengan data pengguna.</p>
                  <p class="lapor-match" id="penggunaMatch" aria-live="polite"></p>
              </div>

              <div class="lapor-field">
                  <label for="kategoriLaporan">Kategori Masalah</label>
                  <select id="kategoriLaporan" name="kategori" required>
                      <option value="">-- Pilih Kategori --</option>
                      <option>Perkataan Kasar / Bullying</option>
                      <option>Pelecehan / Tindak Kekerasan</option>
                      <option>Kecurangan / Menyontek</option>
                      <option>Sikap Tidak Profesional</option>
                      <option>Lainnya</option>
                  </select>
                  <p class="lapor-hint">Pilih kategori yang paling sesuai dengan masalah yang dilaporkan.</p>
              </div>
          </div>

          <div class="lapor-field">
              <label for="deskripsiLaporan">Keterangan &amp; Detail Masalah</label>
              <textarea id="deskripsiLaporan" name="deskripsi" placeholder="Jelaskan kronologi kejadian secara detail: siapa, kapan, di mana, dan apa yang terjadi..." required></textarea>
          </div>

          <div class="lapor-note">
              <?= svg_icon('shield', 16, 2) ?>
              <span>Laporanmu bersifat rahasia dan hanya dibaca oleh pihak sekolah. Pastikan informasi yang ditulis benar agar mudah ditindaklanjuti.</span>
          </div>

          <button type="submit" name="kirim_laporan" class="lapor-submit">
              <?= svg_icon('send', 17, 2) ?> Kirim Laporan
          </button>
      </form>
  </div>

  <script>
  (function () {
      var input = document.getElementById('namaTerlapor');
      var petunjuk = document.getElementById('penggunaMatch');
      var daftar = <?= json_encode($pengguna_json, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
      if (!input || !petunjuk || !daftar.length) return;
      var peta = {};
      daftar.forEach(function (p) { peta[p.nama.toLowerCase()] = p; });
      var form = input.closest('form');

      function cekNama(tampilkanPeringatan) {
          var nilai = input.value.trim();
          if (nilai === '') {
              petunjuk.textContent = '';
              petunjuk.className = 'lapor-match';
              return false;
          }
          var cocok = peta[nilai.toLowerCase()];
          if (cocok) {
              petunjuk.textContent = 'Ditemukan: ' + cocok.nama + ' · ' + cocok.jenis;
              petunjuk.className = 'lapor-match is-ok';
              return true;
          }
          if (tampilkanPeringatan) {
              petunjuk.textContent = 'Nama belum cocok. Pilih salah satu saran nama yang muncul.';
              petunjuk.className = 'lapor-match is-warn';
          } else {
              petunjuk.textContent = '';
              petunjuk.className = 'lapor-match';
          }
          return false;
      }

      input.addEventListener('input', function () { cekNama(false); });
      input.addEventListener('change', function () { cekNama(true); });
      input.addEventListener('blur', function () { cekNama(true); });

      if (form) {
          form.addEventListener('submit', function (e) {
              if (!cekNama(true)) {
                  e.preventDefault();
                  input.focus();
                  if (window.SLDialog) SLDialog.toast('Nama pengguna belum cocok dengan data.', { type: 'error' });
                  return;
              }
              if (!window.confirm('Kirim laporan ini ke pihak sekolah?')) {
                  e.preventDefault();
              }
          });
      }
  })();
  </script>

  <div class="lapor-panel">
      <div class="lapor-panel-head">
          <div>
              <span class="lapor-eyebrow dark"><?= svg_icon('clock', 14, 2) ?> Riwayat</span>
              <h2>Riwayat Laporan Saya</h2>
              <p>Pantau status laporan pelanggaran yang pernah kamu kirimkan.</p>
          </div>
          <span class="lapor-count"><?= $jml_laporan ?> Laporan</span>
      </div>
      <?php if ($jml_laporan === 0): ?>
          <div class="lapor-empty">
              <?= svg_icon('inbox', 42, 1.5) ?>
              <p>Belum ada laporan yang kamu kirimkan.</p>
          </div>
      <?php else: ?>
          <div class="lapor-history">
              <?php foreach ($laporanSaya as $lap): ?>
                  <?php
                  $status_laporan = $lap['status'] ?? 'pending';
                  if (!in_array($status_laporan, ['pending', 'diproses', 'selesai'], true)) $status_laporan = 'pending';
                  $status_label = $status_laporan === 'selesai' ? 'Selesai' : ($status_laporan === 'diproses' ? 'Diproses' : 'Menunggu');
                  $status_icon = $status_laporan === 'selesai' ? 'check-circle' : ($status_laporan === 'diproses' ? 'activity' : 'hourglass');
                  $jenis_terlapor = $lap['jenis_terlapor'] ?? '';
                  ?>
                  <article class="lapor-history-item">
                      <div class="lapor-history-top">
                          <h3 class="lapor-history-title">
                              <span class="lapor-history-icon"><?= svg_icon('user', 17, 2) ?></span>
                              <?= e($lap['nama_terlapor'] ?? 'Pengguna Terhapus') ?>
                              <?php if ($jenis_terlapor !== ''): ?> <span class="lapor-cat"><?= e(ucfirst($jenis_terlapor)) ?></span><?php endif; ?>
                          </h3>
                          <span class="lapor-status <?= e($status_laporan) ?>"><?= svg_icon($status_icon, 13, 2) ?> <?= e($status_label) ?></span>
                      </div>
                      <div class="lapor-history-meta">
                          <span class="lapor-cat"><?= e($lap['kategori']) ?></span>
                          <span class="lapor-history-date"><?= svg_icon('calendar', 13, 2) ?> <?= tanggal_id($lap['created_at'], true) ?></span>
                      </div>
                      <p class="lapor-history-text"><?= nl2br(e($lap['deskripsi'])) ?></p>
                  </article>
              <?php endforeach; ?>
          </div>
      <?php endif; ?>
  </div>

<!-- ================= HALAMAN BERANDA ================= -->
<?php else: ?>
  <?php
  $jumlahPengumuman = 0;
  foreach ($notifikasi as $n) {
      if (($n['tipe'] ?? '') === 'pengumuman') $jumlahPengumuman++;
  }
  $tampil_beranda = array_slice($notifikasi, 0, 4);
  ?>
  <div class="murid-hero">
      <div class="murid-hero-date">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
          <?= tanggal_id(date('Y-m-d'), false) ?>
      </div>
      <div class="murid-hero-content">
          <h1>Selamat Datang, <span><?= e($nama_murid) ?></span></h1>
          <a href="murid.php?page=tugas" class="murid-hero-btn">
              <?= svg_icon('clipboard', 18, 2) ?>
              Lihat Tugas Saya
          </a>
      </div>
  </div>

  <div class="grid-stat">
      <div class="stat-box">
          <div class="stat-icon"><?= svg_icon('clipboard', 24, 2) ?></div>
          <div><h3><?= (int)$statTugas ?></h3><p>Tugas Aktif</p></div>
      </div>
      <div class="stat-box">
          <div class="stat-icon"><?= svg_icon('game', 24, 2) ?></div>
          <div><h3><?= (int)$statQuiz ?></h3><p>Quiz Tersedia</p></div>
      </div>
      <div class="stat-box">
          <div class="stat-icon"><?= svg_icon('graduation', 24, 2) ?></div>
          <div><h3><?= count($kelasSaya) ?></h3><p>Kelas Diikuti</p></div>
      </div>
      <div class="stat-box">
          <div class="stat-icon"><?= svg_icon('megaphone', 24, 2) ?></div>
          <div><h3><?= $jumlahPengumuman ?></h3><p>Pengumuman Sekolah</p></div>
      </div>
  </div>

  <div class="beranda-grid">
      <div class="panel-section">
          <div class="panel-title">Akses Cepat</div>
          <div class="quick-action-list">
              <a href="murid.php?page=tugas" class="quick-action-item">
                  <div class="qa-icon"><?= svg_icon('clipboard', 24, 2) ?></div>
                  <div class="qa-text">
                      <h4>Kerjakan Tugas</h4>
                  </div>
              </a>
              <a href="murid.php?page=absensi" class="quick-action-item">
                  <div class="qa-icon">
                      <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
                  </div>
                  <div class="qa-text">
                      <h4>Isi Absensi</h4>
                  </div>
              </a>
              <a href="murid.php?page=quiz" class="quick-action-item">
                  <div class="qa-icon"><?= svg_icon('game', 24, 2) ?></div>
                  <div class="qa-text">
                      <h4>Kerjakan Quiz</h4>
                  </div>
              </a>
          </div>
      </div>

      <div class="panel-section">
          <div class="panel-title">
              Pembaruan Terkini
              <a href="murid.php?page=notif">Lihat Semua</a>
          </div>
          <?php if (!$tampil_beranda): ?>
              <div class="feed-empty">Belum ada aktivitas atau pengumuman baru.</div>
          <?php else: foreach($tampil_beranda as $n):
              $tipe = strtolower($n['tipe'] ?? '');
              $is_pengumuman = ($tipe === 'pengumuman');
              $label_tipe = $is_pengumuman ? 'Pengumuman' : ($tipe === 'tugas' ? 'Tugas' : 'Quiz');
              $icon_tipe = $is_pengumuman ? 'megaphone' : ($tipe === 'tugas' ? 'clipboard' : 'game');
          ?>
              <div class="mini-feed-item">
                  <div class="mini-feed-icon <?= e($tipe) ?>"><?= svg_icon($icon_tipe, 20, 2) ?></div>
                  <div class="mini-feed-content">
                      <div class="mini-feed-head">
                          <h5><?= e($n['judul']) ?></h5>
                          <span class="feed-type <?= e($tipe) ?>"><?= e($label_tipe) ?></span>
                      </div>
                      <p><?= $is_pengumuman ? 'Disiarkan pada ' : 'Ditambahkan pada ' ?><?= e(tanggal_id($n['tanggal'])) ?></p>
                  </div>
              </div>
          <?php endforeach; endif; ?>
      </div>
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
      <button onclick="tutupPanduan()" class="close-btn" aria-label="Tutup panduan"><?= svg_icon('x', 18, 2) ?></button>
    </div>
    <div class="modal-body">
      <ul>
        <li><strong>Beranda:</strong> Halaman utama berisi ringkasan tugas aktif, quiz, dan pengumuman sekolah.</li>
        <li><strong>Kelas:</strong> Tempat untuk meminta izin bergabung kelas menggunakan kode dari guru.</li>
        <li><strong>Absensi:</strong> Fitur untuk mengisi kehadiran (Hadir/Izin/Sakit) pada sesi absensi berbasis waktu yang telah dibuka.</li>
        <li><strong>Tugas:</strong> Panel untuk melihat instruksi tugas, deadline, mengunggah jawaban, serta melihat nilai & feedback dari guru.</li>
        <li><strong>Quiz:</strong> Mengerjakan kuis pilihan ganda interaktif yang disiapkan oleh Guru Pembimbing.</li>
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

(function () {
    const trigger = document.getElementById('bukaGabung');
    const modal = document.getElementById('joinModal');
    if (!trigger || !modal) return;

    const form = document.getElementById('formGabung');
    const input = document.getElementById('kodeGabungModal');
    const closeButton = document.getElementById('tutupGabung');
    const cancelButton = document.getElementById('batalGabung');
    let lastFocus = null;

    function bukaJoin() {
        if (!modal.hidden) return;
        lastFocus = document.activeElement;
        modal.hidden = false;
        modal.setAttribute('aria-hidden', 'false');
        trigger.setAttribute('aria-expanded', 'true');
        document.body.classList.add('join-modal-open');
        input.focus();
        if (input.value) input.select();
    }

    function tutupJoin() {
        if (modal.hidden) return;
        modal.hidden = true;
        modal.setAttribute('aria-hidden', 'true');
        trigger.setAttribute('aria-expanded', 'false');
        document.body.classList.remove('join-modal-open');
        if (lastFocus && typeof lastFocus.focus === 'function') lastFocus.focus();
        else trigger.focus();
    }

    trigger.addEventListener('click', bukaJoin);
    closeButton.addEventListener('click', tutupJoin);
    cancelButton.addEventListener('click', tutupJoin);
    modal.addEventListener('click', function (e) {
        if (e.target === modal) tutupJoin();
    });

    input.addEventListener('input', function () {
        const posisi = input.selectionStart;
        input.value = input.value.toUpperCase();
        if (posisi !== null) input.setSelectionRange(posisi, posisi);
    });

    input.addEventListener('invalid', function () {
        if (!window.SLDialog) return;
        const pesan = input.validity.valueMissing
            ? 'Kode undangan kelas wajib diisi.'
            : 'Periksa format kode undangan kelas.';
        SLDialog.toast(pesan, { type: 'error' });
    });

    form.addEventListener('submit', function () {
        const submitButton = form.querySelector('.join-submit');
        submitButton.textContent = 'Mengirim...';
        submitButton.setAttribute('aria-busy', 'true');
    });

    document.addEventListener('keydown', function (e) {
        if (modal.hidden) return;
        if (e.key === 'Escape') {
            e.preventDefault();
            tutupJoin();
            return;
        }
        if (e.key !== 'Tab') return;

        const bisaDipilih = Array.from(modal.querySelectorAll('a[href], button:not([disabled]), input:not([disabled])'))
            .filter(function (el) { return el.getClientRects().length > 0; });
        if (!bisaDipilih.length) {
            e.preventDefault();
            return;
        }
        const pertama = bisaDipilih[0];
        const terakhir = bisaDipilih[bisaDipilih.length - 1];
        if (e.shiftKey && document.activeElement === pertama) {
            e.preventDefault();
            terakhir.focus();
        } else if (!e.shiftKey && document.activeElement === terakhir) {
            e.preventDefault();
            pertama.focus();
        }
    });

    const bukaOtomatis = <?= (!empty($kodePrefill) || $joinError !== '') ? 'true' : 'false' ?>;
    if (bukaOtomatis) bukaJoin();
})();
</script>
<script src="assets/js/sl-dialog.js"></script>
</body>
</html>