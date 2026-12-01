<?php
// SLearning: Dashboard Guru (Sistem Absensi Berbasis Waktu, Read-Only Attendance, & Otomatis Alpha)
session_start();
require_once __DIR__ . '/config/koneksi.php';
require_once __DIR__ . '/config/helpers.php';
require_once __DIR__ . '/config/quiz_import.php';
require_once __DIR__ . '/config/quiz_lib.php';

// Validasi sesi ke database: akun harus masih ada & tidak basi.
session_guard($koneksi);
if (($_SESSION['jenis'] ?? '') === 'murid') { header("Location: murid.php"); exit; }
$user_id = (int)$_SESSION['user_id'];

$page = $_GET['page'] ?? 'beranda';
$detail_kelas_id = (int)($_GET['id'] ?? 0);

function uploadGambarSoal($field = 'gambar_soal') {
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) return [true, ''];
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) return [false, 'Upload foto gagal. Coba pilih foto lagi.'];
    if ($f['size'] > 5 * 1024 * 1024) return [false, 'Ukuran foto maksimal 5 MB.'];
    $info = @getimagesize($f['tmp_name']);
    if (!$info || empty($info['mime'])) return [false, 'File harus berupa gambar JPG, PNG, atau WEBP.'];
    $exts = ['image/jpeg'=>'jpg', 'image/png'=>'png', 'image/webp'=>'webp'];
    if (!isset($exts[$info['mime']])) return [false, 'Format foto harus JPG, PNG, atau WEBP.'];
    $dir = __DIR__ . '/uploads/quiz_soal/';
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) return [false, 'Folder upload foto tidak bisa dibuat.'];
    $nama = 'soal_' . bin2hex(random_bytes(8)) . '.' . $exts[$info['mime']];
    if (!move_uploaded_file($f['tmp_name'], $dir . $nama)) return [false, 'Foto gagal disimpan. Periksa izin folder uploads.'];
    return [true, 'uploads/quiz_soal/' . $nama];
}

/**
 * Simpan daftar soal hasil impor ke database dalam satu transaksi.
 * @return array [berhasil, jumlah, pesan_error]
 */
function quizImporKeDatabase($koneksi, int $quiz_id, array $daftarSoal): array {
    $daftarSoal = array_slice($daftarSoal, 0, 200);
    if (!$daftarSoal) return [false, 0, 'Tidak ada soal yang bisa diimpor.'];

    $transaksi = mysqli_begin_transaction($koneksi);
    $st = $transaksi ? mysqli_prepare($koneksi, "INSERT INTO quiz_soal (quiz_id, pertanyaan, opsi_a, opsi_b, opsi_c, opsi_d, kunci) VALUES (?,?,?,?,?,?,?)") : false;
    if (!$st) {
        if ($transaksi) mysqli_rollback($koneksi);
        return [false, 0, 'Impor gagal. Periksa struktur tabel quiz_soal.'];
    }

    $berhasil = 0;
    foreach ($daftarSoal as $s) {
        mysqli_stmt_bind_param($st, 'issssss', $quiz_id, $s['pertanyaan'], $s['opsi_a'], $s['opsi_b'], $s['opsi_c'], $s['opsi_d'], $s['kunci']);
        if (!@mysqli_stmt_execute($st)) break;
        $berhasil++;
    }
    mysqli_stmt_close($st);

    if ($berhasil === count($daftarSoal)) {
        mysqli_commit($koneksi);
        return [true, $berhasil, ''];
    }

    mysqli_rollback($koneksi);
    return [false, 0, 'Impor gagal. Pastikan semua soal memiliki 4 pilihan dan kunci jawaban A-D.'];
}

function uploadFotoProfil($field = 'foto', $prefix = 'profil') {
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) return [true, ''];
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) return [false, 'Upload foto gagal. Coba pilih foto lagi.'];
    if ($f['size'] > 2 * 1024 * 1024) return [false, 'Ukuran foto maksimal 2 MB.'];
    $info = @getimagesize($f['tmp_name']);
    if (!$info || empty($info['mime'])) return [false, 'File harus berupa gambar JPG, PNG, atau WEBP.'];
    $exts = ['image/jpeg'=>'jpg', 'image/png'=>'png', 'image/webp'=>'webp'];
    if (!isset($exts[$info['mime']])) return [false, 'Format foto harus JPG, PNG, atau WEBP.'];
    $dir = __DIR__ . '/uploads/profil/';
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) return [false, 'Folder upload foto tidak bisa dibuat.'];
    $nama = $prefix . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $exts[$info['mime']];
    if (!move_uploaded_file($f['tmp_name'], $dir . $nama)) return [false, 'Foto gagal disimpan. Periksa izin folder uploads.'];
    return [true, 'uploads/profil/' . $nama];
}

function flash_set($msg, $type='success'){ $_SESSION['flash_msg']=$msg; $_SESSION['flash_type']=$type; }
$flash_msg = $_SESSION['flash_msg'] ?? ''; $flash_type = $_SESSION['flash_type'] ?? 'success';
unset($_SESSION['flash_msg'], $_SESSION['flash_type']);

function validasiLinkMeeting($nilai) {
    $nilai = trim((string)$nilai);
    if ($nilai === '') return '';
    if (strlen($nilai) > 500 || !preg_match('#^https?://#i', $nilai) || filter_var($nilai, FILTER_VALIDATE_URL) === false) return false;
    return $nilai;
}

// ---------- FUNGSI OTOMATIS ALPHA SESI KADALUARSA ----------
function sinkronkanOtomatisAlpha($koneksi, $kelas_id = null) {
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

// Jalankan auto-sync alpha setiap halaman dimuat
sinkronkanOtomatisAlpha($koneksi);

// ---------- REKAP ABSENSI: RENTANG TANGGAL, DATA, DAN EKSPOR ----------
function rekapRentangTanggal($periode, $tanggalInput) {
    $dt = DateTime::createFromFormat('!Y-m-d', $tanggalInput);
    if (!$dt) $dt = new DateTime('today');
    if ($periode === 'mingguan') {
        $mulai = clone $dt;
        $mulai->modify('monday this week');
        $akhir = clone $mulai;
        $akhir->modify('+6 days');
    } else {
        $mulai = new DateTime($dt->format('Y-m-01'));
        $akhir = clone $mulai;
        $akhir->modify('last day of this month');
    }
    return [$mulai->format('Y-m-d'), $akhir->format('Y-m-d')];
}

function rekapAmbilData($koneksi, $user_id, $kelas_id, $mulai, $akhir) {
    $data = [];
    $cek = mysqli_query($koneksi, "SELECT id, nama_kelas FROM kelas WHERE id=".(int)$kelas_id." AND guru_id=".(int)$user_id." LIMIT 1");
    $kelas = $cek ? mysqli_fetch_assoc($cek) : null;
    if (!$kelas) return [$kelas, [], 0];

    sinkronkanOtomatisAlpha($koneksi, $kelas_id);

    $qSesi = mysqli_query($koneksi, "SELECT id, tanggal, jam_mulai, jam_selesai, judul_absensi FROM absensi WHERE guru_id=".(int)$user_id." AND kelas_id=".(int)$kelas_id." AND tanggal BETWEEN '".mysqli_real_escape_string($koneksi,$mulai)."' AND '".mysqli_real_escape_string($koneksi,$akhir)."' ORDER BY tanggal ASC, id ASC");
    $sesi = [];
    if ($qSesi) while ($r = mysqli_fetch_assoc($qSesi)) $sesi[] = $r;
    $totalSesi = count($sesi);
    if (!$totalSesi) return [$kelas, [], 0];

    $qMurid = mysqli_query($koneksi, "SELECT l.id AS user_id, l.nama AS nama_murid FROM anggota_kelas ak JOIN login l ON l.id=ak.user_id WHERE ak.kelas_id=".(int)$kelas_id." AND COALESCE(ak.status, 'disetujui') = 'disetujui' ORDER BY l.nama ASC");
    $now = date('Y-m-d H:i:s');
    while ($qMurid && ($m = mysqli_fetch_assoc($qMurid))) {
        $r = [
            'nama_murid' => $m['nama_murid'], 'total_sesi' => $totalSesi,
            'hadir' => 0, 'izin' => 0, 'sakit' => 0, 'alpa' => 0, 'belum_absen' => 0,
            'persentase' => 0
        ];
        foreach ($sesi as $ss) {
            $aid = (int)$ss['id']; $mid = (int)$m['user_id'];
            $qa = mysqli_query($koneksi, "SELECT status FROM absensi_hadir WHERE absensi_id=$aid AND user_id=$mid LIMIT 1");
            $ah = $qa ? mysqli_fetch_assoc($qa) : null;
            if ($ah && isset($ah['status'])) {
                $st = strtolower(trim($ah['status']));
                if (in_array($st, ['hadir','izin','sakit','alpa'], true)) $r[$st]++;
                else $r['belum_absen']++;
            } else {
                $waktuSelesai = $ss['tanggal'] . ' ' . ($ss['jam_selesai'] ?? '23:59:59');
                if ($waktuSelesai < $now) $r['alpa']++;
                else $r['belum_absen']++;
            }
        }
        $r['persentase'] = $totalSesi > 0 ? round(($r['hadir'] / $totalSesi) * 100, 1) : 0;
        $data[] = $r;
    }
    return [$kelas, $data, $totalSesi];
}

function xlsxKolom($n) {
    $s = '';
    while ($n > 0) { $m = ($n - 1) % 26; $s = chr(65 + $m) . $s; $n = (int)(($n - 1) / 26); }
    return $s;
}
function xlsxEscape($v) { return htmlspecialchars((string)$v, ENT_XML1 | ENT_COMPAT, 'UTF-8'); }
function kirimXlsx($namaFile, $rows) {
    if (!class_exists('ZipArchive')) {
        http_response_code(500);
        echo 'Ekspor XLSX membutuhkan ekstensi PHP ZipArchive. Aktifkan extension=zip di php.ini XAMPP, lalu restart Apache.';
        exit;
    }
    $tmp = tempnam(sys_get_temp_dir(), 'slx');
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) { @unlink($tmp); http_response_code(500); echo 'Gagal membuat file Excel.'; exit; }
    $sheetRows = '';
    foreach ($rows as $ri => $row) {
        $cells = '';
        foreach (array_values($row) as $ci => $val) {
            $ref = xlsxKolom($ci + 1) . ($ri + 1);
            if (is_int($val) || is_float($val) || (is_string($val) && $val !== '' && is_numeric($val))) {
                $cells .= '<c r="'.$ref.'"><v>'.xlsxEscape($val).'</v></c>';
            } else {
                $cells .= '<c r="'.$ref.'" t="inlineStr"><is><t>'.xlsxEscape($val).'</t></is></c>';
            }
        }
        $sheetRows .= '<row r="'.($ri + 1).'">'.$cells.'</row>';
    }
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-spreadsheetml.worksheet+xml"/></Types>');
    $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Rekap Absensi" sheetId="1" r:id="rId1"/></sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
    $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$sheetRows.'</sheetData></worksheet>');
    $zip->close();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="'.$namaFile.'"');
    header('Content-Length: '.filesize($tmp));
    readfile($tmp); @unlink($tmp); exit;
}

if (isset($_GET['ekspor_rekap'])) {
    $kelas_id = (int)($_GET['kelas_id'] ?? 0);
    $periode = ($_GET['periode'] ?? 'bulanan') === 'mingguan' ? 'mingguan' : 'bulanan';
    $tanggal_ref = $_GET['tanggal_ref'] ?? date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal_ref)) $tanggal_ref = date('Y-m-d');
    [$mulai, $akhir] = rekapRentangTanggal($periode, $tanggal_ref);
    [$kelas_rekap, $baris_rekap, $total_sesi_rekap] = rekapAmbilData($koneksi, $user_id, $kelas_id, $mulai, $akhir);
    if (!$kelas_rekap) { http_response_code(403); exit('Kelas tidak ditemukan atau bukan milik akun guru ini.'); }
    $rows = [[ 'REKAP ABSENSI SLearning' ], ['Kelas', $kelas_rekap['nama_kelas']], ['Periode', ucfirst($periode)], ['Rentang tanggal', $mulai.' s.d. '.$akhir], ['Total sesi', $total_sesi_rekap], [], ['Nama Murid','Total Sesi','Hadir','Izin','Sakit','Alpa','Belum Absen','Persentase Kehadiran']];
    foreach ($baris_rekap as $r) $rows[] = [$r['nama_murid'], $r['total_sesi'], $r['hadir'], $r['izin'], $r['sakit'], $r['alpa'], $r['belum_absen'], $r['persentase'].'%'];
    $format = $_GET['ekspor_rekap'];
    $slug = preg_replace('/[^A-Za-z0-9_-]+/', '_', $kelas_rekap['nama_kelas']);
    $filebase = 'rekap_absensi_'.$slug.'_'.$mulai.'_'.$akhir;
    if ($format === 'xlsx') kirimXlsx($filebase.'.xlsx', $rows);
    if ($format === 'csv') {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="'.$filebase.'.csv"');
        echo "\xEF\xBB\xBF";
        $out = fopen('php://output', 'w');
        foreach ($rows as $row) fputcsv($out, $row, ';');
        fclose($out); exit;
    }
    http_response_code(400); exit('Format ekspor tidak valid.');
}

function tahunAjaranNow(): string {
    $y = (int)date('Y');
    if ((int)date('n') < 7) $y--;
    return $y . '/' . ($y + 1);
}

function validasiNamaKelas(string $nama): string {
    if (strlen($nama) < 4) return 'Gagal: Nama Kelas Terlalu Pendek. Minimal 4 Karakter.';
    if (preg_match('/(.)\1{3,}/', $nama)) return 'Gagal: Nama Kelas Tidak Valid. Hindari 1 Karakter Yang Diulang Berurutan.';
    if (preg_match('/(.{2,})\1{2,}/i', $nama)) return 'Gagal: Nama Kelas Terdeteksi Tidak Bermakna (Mengulang Pola Kata Yang Sama).';
    if (preg_match('/[bcdfghjklmnpqrstvwxyz]{5,}/i', $nama)) return 'Gagal: Nama Kelas Tidak Valid. Terdeteksi Sebagai Ketikan Asal.';
    if (strlen($nama) > 15 && strpos($nama, ' ') === false) return 'Gagal: Nama Kelas Lebih Dari 15 Karakter Harus Memiliki Spasi.';
    if (!preg_match('/^[a-zA-Z0-9\s\-\.\,]+$/', $nama)) return 'Gagal: Nama Kelas Hanya Boleh Berisi Huruf, Angka, Spasi, Titik, Koma, Atau Strip (-).';
    return '';
}

// ---------- PROSES AKSI POST ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi'])) {
    $aksi = $_POST['aksi'];
    $target_page = $_POST['redirect_page'] ?? 'beranda';

    // AKSI PERSETUJUAN MURID
    if (in_array($aksi, ['terima_izin', 'tolak_izin', 'keluarkan_murid'])) {
        $ak_id = (int)($_POST['ak_id'] ?? 0);
        $cek = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT k.guru_id FROM anggota_kelas ak JOIN kelas k ON k.id=ak.kelas_id WHERE ak.id=$ak_id"));
        if ($cek && $cek['guru_id'] == $user_id) {
            if ($aksi === 'terima_izin') {
                mysqli_query($koneksi, "UPDATE anggota_kelas SET status='disetujui' WHERE id=$ak_id");
                flash_set('Permintaan bergabung disetujui.');
            } elseif ($aksi === 'tolak_izin') {
                mysqli_query($koneksi, "UPDATE anggota_kelas SET status='ditolak' WHERE id=$ak_id");
                flash_set('Permintaan bergabung ditolak.', 'error');
            } elseif ($aksi === 'keluarkan_murid') {
                mysqli_query($koneksi, "DELETE FROM anggota_kelas WHERE id=$ak_id");
                flash_set('Murid berhasil dikeluarkan dari kelas.');
            }
        }
        $tab_redirect = ($aksi === 'keluarkan_murid') ? 'murid' : 'undangan';
        header("Location: guru.php?page=detail_kelas&id=".$detail_kelas_id."&tab=".$tab_redirect); exit;
    }

    // AKSI REPORT MURID (DARI PROFIL ATAU MENU GENERAL)
    if ($aksi === 'report_murid' || $aksi === 'lapor_waka_general') {
        $murid_id = (int)($_POST['murid_id'] ?? 0);
        $nama_murid = trim($_POST['nama_murid'] ?? '');
        $alasan = trim($_POST['alasan'] ?? '');
        $is_general = ($aksi === 'lapor_waka_general');
        $kelas_id = (int)($_POST['kelas_id'] ?? 0); 

        // Menu Lapor Waka memakai isian nama (bukan pilihan), jadi ID murid dicari dari nama yang diketik.
        if ($murid_id <= 0 && $nama_murid !== '') {
            $cari_murid = mysqli_prepare($koneksi, "SELECT id FROM login WHERE jenis = 'murid' AND LOWER(nama) = LOWER(?) LIMIT 1");
            if ($cari_murid) {
                mysqli_stmt_bind_param($cari_murid, 's', $nama_murid);
                mysqli_stmt_execute($cari_murid);
                $murid_cocok = mysqli_fetch_assoc(mysqli_stmt_get_result($cari_murid));
                mysqli_stmt_close($cari_murid);
                if ($murid_cocok) $murid_id = (int)$murid_cocok['id'];
            }
        }

        if ($murid_id > 0 && $alasan !== '') {
            $stmt = mysqli_prepare($koneksi, "INSERT INTO report_murid (guru_id, murid_id, alasan) VALUES (?, ?, ?)");
            mysqli_stmt_bind_param($stmt, "iis", $user_id, $murid_id, $alasan);
            if (mysqli_stmt_execute($stmt)) {
                flash_set('Laporan masalah murid berhasil dikirim ke Waka.');
            } else {
                flash_set('Gagal mengirimkan laporan.', 'error');
            }
            mysqli_stmt_close($stmt);
        } elseif ($murid_id <= 0) {
            flash_set('Nama murid tidak ditemukan. Ketik nama sesuai saran yang muncul, lalu kirim lagi.', 'error');
        } else {
            flash_set('Silakan isi alasan pelaporan.', 'error');
        }
        
        if ($is_general) header("Location: guru.php?page=lapor_waka&tab=murid"); 
        else header("Location: guru.php?page=profil_murid&id=" . $murid_id . "&kelas_id=" . $kelas_id); 
        exit;
    }

    // TARIK/HAPUS LAPORAN MURID
    if ($aksi === 'hapus_report') {
        $report_id = (int)($_POST['report_id'] ?? 0);
        mysqli_query($koneksi, "DELETE FROM report_murid WHERE id=$report_id AND guru_id=$user_id");
        flash_set('Laporan murid berhasil ditarik/dihapus.');
        header("Location: guru.php?page=lapor_waka&tab=murid"); exit;
    }

    // AKSI REPORT PRIBADI (PROTES KELUHAN GURU)
    if ($aksi === 'lapor_waka_pribadi') {
        $alasan = trim($_POST['alasan'] ?? '');
        if ($alasan !== '') {
            $stmt = mysqli_prepare($koneksi, "INSERT INTO report_guru (guru_id, alasan) VALUES (?, ?)");
            mysqli_stmt_bind_param($stmt, "is", $user_id, $alasan);
            if (mysqli_stmt_execute($stmt)) {
                flash_set('Saran/Keluhan pribadi Anda berhasil dikirim ke Waka.');
            } else {
                flash_set('Gagal mengirim laporan.', 'error');
            }
            mysqli_stmt_close($stmt);
        } else {
            flash_set('Isi penjelasan keluhan terlebih dahulu.', 'error');
        }
        header("Location: guru.php?page=lapor_waka&tab=pribadi"); exit;
    }

    // HAPUS REPORT PRIBADI
    if ($aksi === 'hapus_report_pribadi') {
        $report_id = (int)($_POST['report_id'] ?? 0);
        mysqli_query($koneksi, "DELETE FROM report_guru WHERE id=$report_id AND guru_id=$user_id");
        flash_set('Saran/Keluhan berhasil ditarik.');
        header("Location: guru.php?page=lapor_waka&tab=pribadi"); exit;
    }

    // AKSI TAMBAH KELAS DENGAN VALIDASI
    if ($aksi === 'tambah_kelas') {
        $nama = trim($_POST['nama_kelas_baru'] ?? '');
        $err = validasiNamaKelas($nama);
        if ($err !== '') {
            flash_set($err, 'error');
        } else {
            $kode = 'KLS-'.strtoupper(substr(md5(mt_rand().time()),0,5));
            $s = mysqli_prepare($koneksi, "INSERT INTO kelas (nama_kelas, kode_gabung, guru_id, tahun_ajaran) VALUES (?,?,?,?)");
            $ta_baru = tahunAjaranNow();
            mysqli_stmt_bind_param($s, "ssis", $nama, $kode, $user_id, $ta_baru);
            if (mysqli_stmt_execute($s)) {
                flash_set('Kelas "'.$nama.'" berhasil dibuat untuk tahun ajaran '.$ta_baru.'.');
            } else {
                flash_set('Gagal membuat kelas, silakan coba lagi.', 'error');
            }
            mysqli_stmt_close($s);
        }
        header("Location: guru.php?page=".$target_page); exit;
    }

    if ($aksi === 'hapus_kelas') {
        $id = (int)($_POST['kelas_id'] ?? 0);
        mysqli_query($koneksi, "DELETE FROM kelas WHERE id=$id AND guru_id=$user_id");
        flash_set('Kelas berhasil dihapus.');
        header("Location: guru.php?page=".$target_page); exit;
    }

    if ($aksi === 'ubah_kelas') {
        $id  = (int)($_POST['kelas_id'] ?? 0);
        $nama = trim($_POST['nama_kelas'] ?? '');
        $ta   = trim($_POST['tahun_ajaran'] ?? '');
        if (!preg_match('/^\d{4}\/\d{4}$/', $ta)) $ta = tahunAjaranNow();
        $err = validasiNamaKelas($nama);
        if ($err !== '') {
            flash_set($err, 'error');
        } else {
            $st = mysqli_prepare($koneksi, "UPDATE kelas SET nama_kelas = ?, tahun_ajaran = ? WHERE id = ? AND guru_id = ?");
            mysqli_stmt_bind_param($st, "ssii", $nama, $ta, $id, $user_id);
            $ok = mysqli_stmt_execute($st);
            mysqli_stmt_close($st);
            flash_set($ok ? 'Nama Kelas & Tahun Ajaran Berhasil Diperbarui.' : 'Gagal Memperbarui Kelas.', $ok ? 'success' : 'error');
        }
        header("Location: guru.php?page=".$target_page); exit;
    }

    if ($aksi === 'toggle_arsip') {
        $id = (int)($_POST['kelas_id'] ?? 0);
        mysqli_query($koneksi, "UPDATE kelas SET arsip = 1 - arsip WHERE id=$id AND guru_id=$user_id");
        flash_set('Status arsip kelas diperbarui.');
        header("Location: guru.php?page=".$target_page); exit;
    }

    if ($aksi === 'simpan_link_meeting') {
        $id = (int)($_POST['detail_kelas_id'] ?? 0);
        $cek = mysqli_prepare($koneksi, "SELECT id FROM kelas WHERE id=? AND guru_id=? LIMIT 1");
        mysqli_stmt_bind_param($cek, 'ii', $id, $user_id); mysqli_stmt_execute($cek);
        $pemilik = mysqli_fetch_assoc(mysqli_stmt_get_result($cek)); mysqli_stmt_close($cek);
        if (!$pemilik) {
            flash_set('Kelas tidak ditemukan.', 'error');
            header('Location: guru.php?page=kelas'); exit;
        }
        $label = ['link_zoom' => 'Zoom', 'link_meet' => 'Google Meet', 'link_classroom' => 'Google Classroom'];
        $nilai = [];
        foreach ($label as $field => $nama) {
            $hasil = validasiLinkMeeting($_POST[$field] ?? '');
            if ($hasil === false) {
                flash_set('Tautan ' . $nama . ' tidak valid. Gunakan alamat lengkap berupa http:// atau https://.', 'error');
                header('Location: guru.php?page=detail_kelas&id=' . $id . '&tab=murid'); exit;
            }
            $nilai[$field] = $hasil;
        }
        $st = mysqli_prepare($koneksi, "UPDATE kelas SET link_zoom=?, link_meet=?, link_classroom=? WHERE id=? AND guru_id=?");
        mysqli_stmt_bind_param($st, 'sssii', $nilai['link_zoom'], $nilai['link_meet'], $nilai['link_classroom'], $id, $user_id);
        $ok = mysqli_stmt_execute($st); mysqli_stmt_close($st);
        flash_set($ok ? 'Link kelas berhasil disimpan. Murid bisa membukanya dari ruang kelas.' : 'Gagal menyimpan link kelas.', $ok ? 'success' : 'error');
        header('Location: guru.php?page=detail_kelas&id=' . $id . '&tab=murid'); exit;
    }

    if ($aksi === 'buat_quiz') {
        $judul = trim($_POST['judul_quiz'] ?? '');
        $deskripsi = trim($_POST['deskripsi_quiz'] ?? '');
        $kelas_id = (int)($_POST['kelas_id'] ?? 0);
        $durasi = max(1, min(300, (int)($_POST['durasi_menit'] ?? 15)));
        $durasi_soal = max(0, min(600, (int)($_POST['durasi_soal'] ?? 30)));
        $mode = ($_POST['mode'] ?? 'mandiri') === 'live' ? 'live' : 'mandiri';
        $acak = isset($_POST['acak_soal']) ? 1 : 0;
        $cekKelas = mysqli_prepare($koneksi, "SELECT id FROM kelas WHERE id=? AND guru_id=? LIMIT 1");
        mysqli_stmt_bind_param($cekKelas, 'ii', $kelas_id, $user_id); mysqli_stmt_execute($cekKelas);
        $kelasValid = mysqli_fetch_assoc(mysqli_stmt_get_result($cekKelas)); mysqli_stmt_close($cekKelas);
        if ($judul !== '' && $kelasValid) {
            $st = mysqli_prepare($koneksi, "INSERT INTO quiz (guru_id, kelas_id, judul, deskripsi, durasi_menit, durasi_soal, mode, acak_soal) VALUES (?,?,?,?,?,?,?,?)");
            mysqli_stmt_bind_param($st, 'iissiisi', $user_id, $kelas_id, $judul, $deskripsi, $durasi, $durasi_soal, $mode, $acak);
            if (mysqli_stmt_execute($st)) { $quizBaru = mysqli_insert_id($koneksi); flash_set('Quiz berhasil dibuat sebagai draft. Tambahkan soal, atur pengaturan, lalu publikasikan agar murid bisa mengerjakan.'); mysqli_stmt_close($st); header('Location: guru.php?page=quiz&kelola_quiz='.$quizBaru.'#pengaturan'); exit; }
            mysqli_stmt_close($st); flash_set('Quiz gagal dibuat: periksa struktur tabel quiz.', 'error');
        } else flash_set('Judul quiz dan kelas yang kamu ajar wajib dipilih.', 'error');
        header('Location: guru.php?page=quiz'); exit;
    }

    if ($aksi === 'simpan_pengaturan_quiz') {
        $quiz_id = (int)($_POST['quiz_id'] ?? 0);
        $tujuan = 'guru.php?page=quiz&kelola_quiz=' . $quiz_id . '#pengaturan';
        $cq = mysqli_prepare($koneksi, "SELECT live_status, live_mulai, live_selesai, (SELECT COUNT(*) FROM quiz_soal qs WHERE qs.quiz_id=quiz.id) AS jumlah_soal FROM quiz WHERE id=? AND guru_id=? LIMIT 1");
        mysqli_stmt_bind_param($cq, 'ii', $quiz_id, $user_id); mysqli_stmt_execute($cq);
        $cek = mysqli_fetch_assoc(mysqli_stmt_get_result($cq)); mysqli_stmt_close($cq);
        if (!$cek) { flash_set('Quiz tidak ditemukan atau bukan milik akunmu.', 'error'); header('Location: guru.php?page=quiz'); exit; }

        $durasi_soal = max(0, min(600, (int)($_POST['durasi_soal'] ?? 0)));
        $durasi_menit = max(1, min(300, (int)($_POST['durasi_menit'] ?? 30)));
        $mode = ($_POST['mode'] ?? 'mandiri') === 'live' ? 'live' : 'mandiri';
        $acak = isset($_POST['acak_soal']) ? 1 : 0;

        $live_status = $cek['live_status'] ?: 'off';
        $live_mulai = $cek['live_mulai'];
        $live_selesai = $cek['live_selesai'];
        if ($mode === 'mandiri') {
            $live_status = 'off'; $live_mulai = null; $live_selesai = null;
        } elseif ($live_status === 'live' && !empty($live_mulai)) {
            $detikLive = $durasi_menit * 60;
            if ($durasi_soal > 0) $detikLive = min($detikLive, max(1, (int)$cek['jumlah_soal']) * $durasi_soal);
            $live_selesai = date('Y-m-d H:i:s', strtotime($live_mulai) + $detikLive);
        }

        $up = mysqli_prepare($koneksi, "UPDATE quiz SET durasi_soal=?, durasi_menit=?, mode=?, acak_soal=?, live_status=?, live_mulai=?, live_selesai=? WHERE id=? AND guru_id=?");
        if ($up) {
            mysqli_stmt_bind_param($up, 'iisisssii', $durasi_soal, $durasi_menit, $mode, $acak, $live_status, $live_mulai, $live_selesai, $quiz_id, $user_id);
            $ok = mysqli_stmt_execute($up); mysqli_stmt_close($up);
            flash_set($ok ? 'Pengaturan quiz berhasil disimpan.' : 'Gagal menyimpan pengaturan quiz.', $ok ? 'success' : 'error');
        } else {
            flash_set('Gagal menyiapkan pengaturan quiz.', 'error');
        }
        header('Location: ' . $tujuan); exit;
    }

    if ($aksi === 'mulai_live_quiz') {
        $quiz_id = (int)($_POST['quiz_id'] ?? 0);
        $tujuan = 'guru.php?page=quiz&kelola_quiz=' . $quiz_id . '#live';
        $cq = mysqli_prepare($koneksi, "SELECT q.id, q.published_at, q.durasi_menit, q.durasi_soal, q.live_status, q.live_selesai, UNIX_TIMESTAMP(NOW()) AS now_ts, (SELECT COUNT(*) FROM quiz_soal qs WHERE qs.quiz_id=q.id) AS jumlah_soal FROM quiz q WHERE q.id=? AND q.guru_id=? LIMIT 1");
        mysqli_stmt_bind_param($cq, 'ii', $quiz_id, $user_id); mysqli_stmt_execute($cq);
        $quizLive = mysqli_fetch_assoc(mysqli_stmt_get_result($cq)); mysqli_stmt_close($cq);
        if (!$quizLive) { flash_set('Quiz tidak ditemukan atau bukan milik akunmu.', 'error'); header('Location: guru.php?page=quiz'); exit; }
        if (empty($quizLive['published_at'])) { flash_set('Publikasikan quiz terlebih dahulu sebelum memulai sesi live.', 'error'); header('Location: ' . $tujuan); exit; }
        if ((int)$quizLive['jumlah_soal'] < 1) { flash_set('Tambahkan minimal satu soal sebelum memulai live.', 'error'); header('Location: ' . $tujuan); exit; }
        $nowTs = (int)$quizLive['now_ts'];
        if ($quizLive['live_status'] === 'live' && !empty($quizLive['live_selesai']) && strtotime($quizLive['live_selesai']) > $nowTs) {
            flash_set('Sesi live quiz ini sedang berjalan.', 'info');
            header('Location: ' . $tujuan); exit;
        }
        $detikLive = max(60, ((int)$quizLive['durasi_menit']) * 60);
        if ((int)$quizLive['durasi_soal'] > 0) {
            $detikLive = max(1, min($detikLive, (int)$quizLive['jumlah_soal'] * (int)$quizLive['durasi_soal']));
        }
        $up = mysqli_prepare($koneksi, "UPDATE quiz SET mode='live', live_status='live', live_mulai=NOW(), live_selesai=DATE_ADD(NOW(), INTERVAL ? SECOND) WHERE id=? AND guru_id=?");
        mysqli_stmt_bind_param($up, 'iii', $detikLive, $quiz_id, $user_id);
        $ok = mysqli_stmt_execute($up); mysqli_stmt_close($up);
        flash_set($ok ? 'Sesi live dimulai. Murid akan melihat quiz LIVE dan mengerjakan secara serentak.' : 'Gagal memulai sesi live.', $ok ? 'success' : 'error');
        header('Location: ' . $tujuan); exit;
    }

    if ($aksi === 'akhiri_live_quiz') {
        $quiz_id = (int)($_POST['quiz_id'] ?? 0);
        $up = mysqli_prepare($koneksi, "UPDATE quiz SET live_status='ended', live_selesai=NOW() WHERE id=? AND guru_id=?");
        mysqli_stmt_bind_param($up, 'ii', $quiz_id, $user_id);
        $ok = mysqli_stmt_execute($up); mysqli_stmt_close($up);
        flash_set($ok ? 'Sesi live diakhiri. Murid tidak bisa lagi mengirim jawaban.' : 'Gagal mengakhiri sesi live.', $ok ? 'success' : 'error');
        header('Location: guru.php?page=quiz&kelola_quiz=' . $quiz_id . '#live'); exit;
    }

    if ($aksi === 'publikasikan_quiz') {
        $quiz_id = (int)($_POST['quiz_id'] ?? 0);
        $st = mysqli_prepare($koneksi, "SELECT q.id, q.published_at, (SELECT COUNT(*) FROM quiz_soal qs WHERE qs.quiz_id=q.id) AS jumlah_soal FROM quiz q WHERE q.id=? AND q.guru_id=? LIMIT 1");
        mysqli_stmt_bind_param($st, 'ii', $quiz_id, $user_id); mysqli_stmt_execute($st);
        $quizPub = mysqli_fetch_assoc(mysqli_stmt_get_result($st)); mysqli_stmt_close($st);
        if (!$quizPub) {
            flash_set('Quiz tidak ditemukan atau bukan milik akunmu.', 'error');
            header('Location: guru.php?page=quiz'); exit;
        }
        if ((int)$quizPub['jumlah_soal'] < 1) {
            flash_set('Tambahkan minimal satu soal sebelum mempublikasikan quiz.', 'error');
            header('Location: guru.php?page=quiz&kelola_quiz='.$quiz_id.'#daftar-soal'); exit;
        }
        $up = mysqli_prepare($koneksi, "UPDATE quiz SET published_at = NOW() WHERE id=? AND guru_id=?");
        mysqli_stmt_bind_param($up, 'ii', $quiz_id, $user_id);
        $ok = mysqli_stmt_execute($up); mysqli_stmt_close($up);
        flash_set($ok ? 'Quiz berhasil dipublikasikan. Murid di kelas sudah bisa mengerjakan quiz ini.' : 'Gagal mempublikasikan quiz. Coba lagi.', $ok ? 'success' : 'error');
        header('Location: guru.php?page=quiz'); exit;
    }

    if ($aksi === 'draftkan_quiz') {
        $quiz_id = (int)($_POST['quiz_id'] ?? 0);
        $up = mysqli_prepare($koneksi, "UPDATE quiz SET published_at=NULL, live_status='off', live_mulai=NULL, live_selesai=NULL WHERE id=? AND guru_id=?");
        mysqli_stmt_bind_param($up, 'ii', $quiz_id, $user_id);
        $ok = mysqli_stmt_execute($up); mysqli_stmt_close($up);
        flash_set($ok ? 'Quiz dikembalikan ke draft dan sesi live dihentikan.' : 'Gagal mengubah status quiz.', $ok ? 'success' : 'error');
        header('Location: guru.php?page=quiz&kelola_quiz='.$quiz_id); exit;
    }

    if ($aksi === 'tambah_soal_quiz') {
        $quiz_id = (int)($_POST['quiz_id'] ?? 0);
        $pertanyaan = trim($_POST['pertanyaan'] ?? '');
        $opsi_a = trim($_POST['opsi_a'] ?? ''); $opsi_b = trim($_POST['opsi_b'] ?? '');
        $opsi_c = trim($_POST['opsi_c'] ?? ''); $opsi_d = trim($_POST['opsi_d'] ?? '');
        $kunci = strtoupper(trim($_POST['kunci'] ?? ''));
        $cekQuiz = mysqli_prepare($koneksi, "SELECT id, published_at FROM quiz WHERE id=? AND guru_id=? LIMIT 1");
        mysqli_stmt_bind_param($cekQuiz, 'ii', $quiz_id, $user_id); mysqli_stmt_execute($cekQuiz);
        $quizValid = mysqli_fetch_assoc(mysqli_stmt_get_result($cekQuiz)); mysqli_stmt_close($cekQuiz);
        if (!$quizValid) { flash_set('Quiz tidak ditemukan atau bukan milik akunmu.', 'error'); header('Location: guru.php?page=quiz'); exit; }
        $masihDraft = empty($quizValid['published_at']);
        if ($pertanyaan === '' || $opsi_a === '' || $opsi_b === '' || $opsi_c === '' || $opsi_d === '' || !in_array($kunci, ['A','B','C','D'], true)) {
            flash_set('Isi pertanyaan, semua pilihan A-D, dan kunci jawaban.', 'error'); header('Location: guru.php?page=quiz&kelola_quiz='.$quiz_id); exit;
        }
        [$okUpload, $gambarAtauPesan] = uploadGambarSoal('gambar_soal');
        if (!$okUpload) { flash_set($gambarAtauPesan, 'error'); header('Location: guru.php?page=quiz&kelola_quiz='.$quiz_id); exit; }
        $gambar = $gambarAtauPesan;
        $st = mysqli_prepare($koneksi, "INSERT INTO quiz_soal (quiz_id, pertanyaan, opsi_a, opsi_b, opsi_c, opsi_d, kunci, gambar) VALUES (?,?,?,?,?,?,?,?)");
        if ($st) {
            mysqli_stmt_bind_param($st, 'isssssss', $quiz_id, $pertanyaan, $opsi_a, $opsi_b, $opsi_c, $opsi_d, $kunci, $gambar);
            if (mysqli_stmt_execute($st)) {
                $msgSoal = 'Soal berhasil ditambahkan' . ($gambar !== '' ? ' beserta fotonya.' : '.');
                if ($masihDraft) $msgSoal .= ' Quiz masih draft; klik Selesai & Publikasikan agar murid bisa mengerjakan.';
                flash_set($msgSoal);
            }
            else { if ($gambar !== '') @unlink(__DIR__ . '/' . $gambar); flash_set('Gagal menyimpan soal. Pastikan kolom gambar tersedia di tabel quiz_soal.', 'error'); }
            mysqli_stmt_close($st);
        } else { if ($gambar !== '') @unlink(__DIR__ . '/' . $gambar); flash_set('Gagal menyiapkan penyimpanan soal.', 'error'); }
        header('Location: guru.php?page=quiz&kelola_quiz='.$quiz_id.'#daftar-soal'); exit;
    }

    if ($aksi === 'impor_soal_quiz') {
        $quiz_id = (int)($_POST['quiz_id'] ?? 0);
        $tujuan = 'guru.php?page=quiz&kelola_quiz=' . $quiz_id . '#daftar-soal';
        $cekQuiz = mysqli_prepare($koneksi, "SELECT id FROM quiz WHERE id=? AND guru_id=? LIMIT 1");
        mysqli_stmt_bind_param($cekQuiz, 'ii', $quiz_id, $user_id); mysqli_stmt_execute($cekQuiz);
        $quizValid = mysqli_fetch_assoc(mysqli_stmt_get_result($cekQuiz)); mysqli_stmt_close($cekQuiz);
        if (!$quizValid) {
            flash_set('Quiz tidak ditemukan atau bukan milik akunmu.', 'error');
            header('Location: guru.php?page=quiz'); exit;
        }
        if (!isset($_FILES['file_soal']) || $_FILES['file_soal']['error'] !== UPLOAD_ERR_OK) {
            flash_set('Pilih file soal terlebih dahulu.', 'error');
            header('Location: ' . $tujuan); exit;
        }
        $file = $_FILES['file_soal'];
        if ($file['size'] > 5 * 1024 * 1024) {
            flash_set('Ukuran file soal maksimal 5 MB.', 'error');
            header('Location: ' . $tujuan); exit;
        }
        [$okBaca, $hasilBaca] = quiz_import_baca_file($file['tmp_name'], $file['name']);
        if (!$okBaca) {
            flash_set($hasilBaca, 'error');
            header('Location: ' . $tujuan); exit;
        }
        $daftarSoal = array_slice($hasilBaca['soal'], 0, 200);
        if (!$daftarSoal) {
            $detailError = !empty($hasilBaca['errors']) ? ' ' . $hasilBaca['errors'][0] : '';
            flash_set('Tidak ada soal yang bisa diimpor.' . $detailError, 'error');
            header('Location: ' . $tujuan); exit;
        }
        [$okImpor, $berhasil, $pesanImpor] = quizImporKeDatabase($koneksi, $quiz_id, $daftarSoal);
        if (!$okImpor) { flash_set($pesanImpor, 'error'); header('Location: ' . $tujuan); exit; }
        $pesan = $berhasil . ' soal berhasil diimpor.';
        $dilewati = count($hasilBaca['soal']) - $berhasil + count($hasilBaca['errors']);
        if ($dilewati > 0) $pesan .= ' ' . $dilewati . ' baris dilewati.';
        flash_set($pesan);
        header('Location: ' . $tujuan); exit;
    }

    if ($aksi === 'impor_soal_teks') {
        $quiz_id = (int)($_POST['quiz_id'] ?? 0);
        $tujuan = 'guru.php?page=quiz&kelola_quiz=' . $quiz_id . '#daftar-soal';
        $cq = mysqli_prepare($koneksi, "SELECT id FROM quiz WHERE id=? AND guru_id=? LIMIT 1");
        mysqli_stmt_bind_param($cq, 'ii', $quiz_id, $user_id); mysqli_stmt_execute($cq);
        $quizValid = mysqli_fetch_assoc(mysqli_stmt_get_result($cq)); mysqli_stmt_close($cq);
        if (!$quizValid) { flash_set('Quiz tidak ditemukan atau bukan milik akunmu.', 'error'); header('Location: guru.php?page=quiz'); exit; }
        $teks = trim((string)($_POST['teks_soal'] ?? ''));
        if ($teks === '') { flash_set('Tempel teks soal terlebih dahulu.', 'error'); header('Location: ' . $tujuan); exit; }
        if (strlen($teks) > 500000) { flash_set('Teks soal terlalu panjang (maksimal 500 KB).', 'error'); header('Location: ' . $tujuan); exit; }
        $hasilTeks = quiz_import_teks($teks);
        if (empty($hasilTeks['soal'])) {
            $detail = !empty($hasilTeks['errors']) ? ' ' . $hasilTeks['errors'][0] : '';
            flash_set('Tidak ada soal yang bisa diimpor.' . $detail, 'error');
            header('Location: ' . $tujuan); exit;
        }
        [$okImpor, $berhasil, $pesanImpor] = quizImporKeDatabase($koneksi, $quiz_id, $hasilTeks['soal']);
        if (!$okImpor) { flash_set($pesanImpor, 'error'); header('Location: ' . $tujuan); exit; }
        $pesan = $berhasil . ' soal berhasil diimpor dari teks.';
        $dilewati = count($hasilTeks['soal']) - $berhasil + count($hasilTeks['errors']);
        if ($dilewati > 0) $pesan .= ' ' . $dilewati . ' baris dilewati.';
        flash_set($pesan);
        header('Location: ' . $tujuan); exit;
    }

    if ($aksi === 'hapus_soal_quiz') {
        $soal_id = (int)($_POST['soal_id'] ?? 0); $quiz_id = (int)($_POST['quiz_id'] ?? 0);
        $st = mysqli_prepare($koneksi, "SELECT qs.gambar FROM quiz_soal qs JOIN quiz q ON q.id=qs.quiz_id WHERE qs.id=? AND qs.quiz_id=? AND q.guru_id=? LIMIT 1");
        mysqli_stmt_bind_param($st, 'iii', $soal_id, $quiz_id, $user_id); mysqli_stmt_execute($st); $rowSoal = mysqli_fetch_assoc(mysqli_stmt_get_result($st)); mysqli_stmt_close($st);
        if ($rowSoal) {
            mysqli_query($koneksi, "DELETE FROM quiz_soal WHERE id=$soal_id AND quiz_id=$quiz_id");
            if (!empty($rowSoal['gambar'])) { $path = __DIR__ . '/' . $rowSoal['gambar']; if (is_file($path)) @unlink($path); }
            $sisaSoal = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) AS c FROM quiz_soal WHERE quiz_id=$quiz_id"));
            if ((int)($sisaSoal['c'] ?? 0) === 0) {
                mysqli_query($koneksi, "UPDATE quiz SET published_at=NULL WHERE id=$quiz_id AND guru_id=$user_id");
                flash_set('Soal terakhir dihapus. Quiz otomatis menjadi draft dan tidak tampil ke murid.');
            } else {
                flash_set('Soal berhasil dihapus.');
            }
        }
        else flash_set('Soal tidak ditemukan.', 'error');
        header('Location: guru.php?page=quiz&kelola_quiz='.$quiz_id.'#daftar-soal'); exit;
    }

    if ($aksi === 'hapus_quiz') {
        $quiz_id = (int)($_POST['quiz_id'] ?? 0);
        $st = mysqli_prepare($koneksi, "SELECT id FROM quiz WHERE id=? AND guru_id=? LIMIT 1"); mysqli_stmt_bind_param($st, 'ii', $quiz_id, $user_id); mysqli_stmt_execute($st); $quizValid = mysqli_fetch_assoc(mysqli_stmt_get_result($st)); mysqli_stmt_close($st);
        if ($quizValid) {
            $qg = mysqli_query($koneksi, "SELECT gambar FROM quiz_soal WHERE quiz_id=$quiz_id"); while ($qg && $g=mysqli_fetch_assoc($qg)) { if (!empty($g['gambar']) && is_file(__DIR__.'/'.$g['gambar'])) @unlink(__DIR__.'/'.$g['gambar']); }
            mysqli_query($koneksi, "DELETE FROM quiz_hasil WHERE quiz_id=$quiz_id"); mysqli_query($koneksi, "DELETE FROM quiz_soal WHERE quiz_id=$quiz_id"); mysqli_query($koneksi, "DELETE FROM quiz WHERE id=$quiz_id AND guru_id=$user_id"); flash_set('Quiz dan soal-soalnya berhasil dihapus.');
        } else flash_set('Quiz tidak ditemukan.', 'error');
        header('Location: guru.php?page=quiz'); exit;
    }

    if ($aksi === 'update_profil') {
        $nama_baru = trim($_POST['nama'] ?? '');
        $email_baru = trim($_POST['email'] ?? '');
        $pass_lama = $_POST['password_lama'] ?? '';
        $pass_baru = $_POST['password_baru'] ?? '';

        if ($nama_baru === '' || $email_baru === '') {
            flash_set('Nama dan email wajib diisi.', 'error');
            header("Location: guru.php?page=profil"); exit;
        }

        $q_cek = mysqli_query($koneksi, "SELECT password, foto FROM login WHERE id = $user_id LIMIT 1");
        $res_cek = $q_cek ? mysqli_fetch_assoc($q_cek) : null;

        $set_sql = ["nama = ?", "email = ?"];
        $params = [$nama_baru, $email_baru];
        $types = "ss";

        if ($pass_baru !== '') {
            if (!$res_cek || !password_verify($pass_lama, $res_cek['password'])) {
                flash_set('Password lama salah! Gagal memperbarui sandi.', 'error');
                header("Location: guru.php?page=profil"); exit;
            }
            if (strlen($pass_baru) < 8) {
                flash_set('Password baru minimal 8 karakter.', 'error');
                header("Location: guru.php?page=profil"); exit;
            }
            $set_sql[] = "password = ?";
            $params[] = password_hash($pass_baru, PASSWORD_DEFAULT);
            $types .= "s";
        }

        $foto_baru = '';
        list($upload_ok, $upload_hasil) = uploadFotoProfil('foto', 'profil_guru_' . $user_id);
        if (!$upload_ok) {
            flash_set($upload_hasil, 'error');
            header("Location: guru.php?page=profil"); exit;
        }
        if ($upload_hasil !== '') {
            $foto_baru = $upload_hasil;
            $set_sql[] = "foto = ?";
            $params[] = $foto_baru;
            $types .= "s";
        }

        $params[] = $user_id;
        $types .= "i";

        $upd = mysqli_prepare($koneksi, "UPDATE login SET " . implode(', ', $set_sql) . " WHERE id = ?");
        if ($upd) {
            mysqli_stmt_bind_param($upd, $types, ...$params);
            $ok = mysqli_stmt_execute($upd);
            mysqli_stmt_close($upd);
            if ($ok) {
                $_SESSION['nama'] = $nama_baru;
                if ($foto_baru !== '') {
                    $_SESSION['foto'] = $foto_baru;
                    if (!empty($res_cek['foto']) && is_file(__DIR__ . '/' . $res_cek['foto'])) {
                        @unlink(__DIR__ . '/' . $res_cek['foto']);
                    }
                }
                flash_set('Profil berhasil diperbarui.');
            } else {
                flash_set('Gagal memperbarui profil.', 'error');
            }
        } else {
            flash_set('Gagal menyiapkan pembaruan profil.', 'error');
        }
        header("Location: guru.php?page=profil"); exit;
    }

    // AKSI BUAT ABSEN BERBASIS WAKTU
    if ($aksi === 'buat_absen') {
        $kelas_id   = (int)($_POST['kelas_id'] ?? 0);
        $tanggal    = $_POST['tanggal'] ?? date('Y-m-d');
        $jam_mulai  = $_POST['jam_mulai'] ?? '07:00';
        $jam_selesai= $_POST['jam_selesai'] ?? '08:00';
        $judul      = strtoupper(trim($_POST['judul_absensi'] ?? '')) ?: strtoupper('ABSENSI: ' . $tanggal);
        $ref_url    = $_POST['redirect_url'] ?? "guru.php?page=absensi";
        
        if ($kelas_id > 0) {
            $s = mysqli_prepare($koneksi, "INSERT INTO absensi (guru_id, kelas_id, judul_absensi, tanggal, jam_mulai, jam_selesai) VALUES (?,?,?,?,?,?)");
            mysqli_stmt_bind_param($s, "iissss", $user_id, $kelas_id, $judul, $tanggal, $jam_mulai, $jam_selesai);
            mysqli_stmt_execute($s); mysqli_stmt_close($s);
            flash_set('Sesi absensi berbasis waktu berhasil dibuka (Siswa yang tidak mengisi akan otomatis Alpa setelah jam selesai).');
        } else flash_set('Pilih kelas terlebih dahulu!', 'error');
        header("Location: " . $ref_url); exit;
    }
    
    if ($aksi === 'hapus_absen') {
        $id = (int)($_POST['absen_id'] ?? 0);
        $ref_url = $_POST['redirect_url'] ?? "guru.php?page=absensi";
        mysqli_query($koneksi, "DELETE FROM absensi_hadir WHERE absensi_id=$id");
        mysqli_query($koneksi, "DELETE FROM absensi WHERE id=$id AND guru_id=$user_id");
        flash_set('Sesi absensi berhasil dihapus.');
        header("Location: " . $ref_url); exit;
    }
    
    if ($aksi === 'tambah_tugas') {
        $judul = trim($_POST['judul_tugas'] ?? ''); 
        $kelas_id = (int)($_POST['kelas_id'] ?? 0);
        $deadline = str_replace('T',' ',trim($_POST['deadline'] ?? '')); 
        $desk = trim($_POST['deskripsi'] ?? '');
        
        $file_tugas = '';
        if (isset($_FILES['file_tugas']) && $_FILES['file_tugas']['error'] === UPLOAD_ERR_OK) {
            $ext = pathinfo($_FILES['file_tugas']['name'], PATHINFO_EXTENSION);
            $file_tugas = 'tugas_'.time().'_'.mt_rand(1000,9999).'.'.$ext;
            $upload_dir = __DIR__ . '/uploads/';
            if (!is_dir($upload_dir)) { mkdir($upload_dir, 0777, true); }
            move_uploaded_file($_FILES['file_tugas']['tmp_name'], $upload_dir . $file_tugas);
        }

        if ($judul !== '' && $kelas_id > 0) {
            if ($deadline === '') $deadline = null;
            $st = mysqli_prepare($koneksi, "INSERT INTO tugas (guru_id, kelas_id, judul_tugas, deadline, deskripsi) VALUES (?,?,?,?,?)");
            mysqli_stmt_bind_param($st, "iisss", $user_id, $kelas_id, $judul, $deadline, $desk);
            mysqli_stmt_execute($st); mysqli_stmt_close($st);
            flash_set('Tugas berhasil dipublikasikan.');
        } else flash_set('Judul dan pilih kelas wajib diisi!', 'error');
        header("Location: guru.php?page=tugas"); exit;
    }
    
    if ($aksi === 'hapus_tugas') {
        $id = (int)($_POST['tugas_id'] ?? 0);
        mysqli_query($koneksi, "DELETE FROM pengumpulan_tugas WHERE tugas_id=$id");
        mysqli_query($koneksi, "DELETE FROM tugas WHERE id=$id AND guru_id=$user_id");
        flash_set('Tugas berhasil dihapus.');
        header("Location: guru.php?page=tugas"); exit;
    }
    
    if ($aksi === 'update_deadline') {
        $tugas_id = (int)($_POST['tugas_id'] ?? 0);
        $deadline_baru = str_replace('T',' ',trim($_POST['deadline'] ?? ''));
        if (empty($deadline_baru)) $deadline_baru = null;
        
        $upd_dl = mysqli_prepare($koneksi, "UPDATE tugas SET deadline = ? WHERE id = ? AND guru_id = ?");
        mysqli_stmt_bind_param($upd_dl, "sii", $deadline_baru, $tugas_id, $user_id);
        if (mysqli_stmt_execute($upd_dl)) {
            flash_set('Batas waktu (deadline) tugas berhasil diperbarui/dibuka kembali.');
        } else {
            flash_set('Gagal memperbarui batas waktu.', 'error');
        }
        mysqli_stmt_close($upd_dl);
        header("Location: guru.php?page=detail_kelas&id=".$detail_kelas_id."&tab=tugas"); exit;
    }

    if ($aksi === 'beri_nilai') {
        $pengumpulan_id = (int)($_POST['pengumpulan_id'] ?? 0);
        $nilai = (int)($_POST['nilai'] ?? 0);
        $feedback = trim($_POST['feedback'] ?? '');
        
        $up_n = mysqli_prepare($koneksi, "UPDATE pengumpulan_tugas SET nilai = ?, feedback = ? WHERE id = ?");
        mysqli_stmt_bind_param($up_n, "isi", $nilai, $feedback, $pengumpulan_id);
        if (mysqli_stmt_execute($up_n)) {
            flash_set('Nilai berhasil disimpan.');
        } else {
            flash_set('Gagal menyimpan nilai.', 'error');
        }
        mysqli_stmt_close($up_n);
        header("Location: guru.php?page=detail_kelas&id=".$detail_kelas_id."&tab=tugas"); exit;
    }
}

// Ambil Data User
$q_user = mysqli_query($koneksi, "SELECT id, nama, username, email, jenis, level, foto FROM login WHERE id = $user_id LIMIT 1");
$user = $q_user ? mysqli_fetch_assoc($q_user) : ['nama' => 'Guru', 'username' => 'guru', 'email' => '', 'foto' => ''];

$nama_guru = $user['nama'] ?? 'Guru';
$username_guru = $user['username'] ?? 'guru';
$email_guru = $user['email'] ?? '';
$foto_guru = $user['foto'] ?? '';

// Data Pendukung Dasbor
$list_kelas = [];
$r_kls = mysqli_query($koneksi, "SELECT id AS id_kelas, nama_kelas, tahun_ajaran, arsip, kode_gabung,
    (SELECT COUNT(*) FROM anggota_kelas ak WHERE ak.kelas_id=k.id AND COALESCE(ak.status, 'disetujui') = 'disetujui') AS jml_murid,
    (SELECT COUNT(*) FROM anggota_kelas ak WHERE ak.kelas_id=k.id AND ak.status = 'pending') AS jml_pending
    FROM kelas k WHERE k.guru_id=$user_id ORDER BY k.arsip ASC, k.id DESC");
if($r_kls) { while ($r = mysqli_fetch_assoc($r_kls)) $list_kelas[] = $r; }

$jml_kelas = count($list_kelas);
$jml_kelas_aktif = 0;
$jml_kelas_arsip = 0;
$jml_pending_kelas = 0;
foreach ($list_kelas as $kelasRingkas) {
    if (!empty($kelasRingkas['arsip'])) $jml_kelas_arsip++;
    else $jml_kelas_aktif++;
    $jml_pending_kelas += (int)($kelasRingkas['jml_pending'] ?? 0);
}

$q_tugas = mysqli_query($koneksi, "SELECT COUNT(*) AS c FROM tugas WHERE guru_id=$user_id");
$jml_tugas = $q_tugas ? mysqli_fetch_assoc($q_tugas)['c'] : 0;

$q_absen = mysqli_query($koneksi, "SELECT COUNT(*) AS c FROM absensi WHERE guru_id=$user_id");
$jml_absen = $q_absen ? mysqli_fetch_assoc($q_absen)['c'] : 0;

$notif_tugas_belum_dinilai = [];
$notif_error = null;
$tgl_hari_ini = date('Y-m-d');
$absen_hari_ini = [];
$notifikasi = [];

$query_notif = "SELECT pt.id, pt.dikumpulkan_at, l.nama AS nama_murid, t.judul_tugas, k.nama_kelas, t.kelas_id
    FROM pengumpulan_tugas pt
    LEFT JOIN login l ON pt.user_id = l.id
    JOIN tugas t ON pt.tugas_id = t.id
    JOIN kelas k ON t.kelas_id = k.id
    WHERE t.guru_id = $user_id AND (pt.nilai IS NULL OR pt.nilai = 0 OR pt.nilai = '')
    ORDER BY pt.dikumpulkan_at DESC";

$q_notif = mysqli_query($koneksi, $query_notif);
if ($q_notif) {
    while ($rn = mysqli_fetch_assoc($q_notif)) {
        $notif_tugas_belum_dinilai[] = $rn;
        $notifikasi[] = [
            'judul' => $rn['judul_tugas'],
            'tipe' => 'tugas',
            'tanggal' => $rn['dikumpulkan_at'],
            'isi' => 'Dikumpulkan Oleh '.$rn['nama_murid'].' Di '.$rn['nama_kelas'],
            'kelas_id' => $rn['kelas_id'],
            'kunci' => notifikasi_kunci('pengumpulan', $rn['id'])
        ];
    }
} else {
    $notif_error = mysqli_error($koneksi);
}

try {
    $q_pengumuman = mysqli_query($koneksi, "SELECT id, judul, 'pengumuman' AS tipe, waktu AS tanggal, isi FROM pengumuman WHERE target IN ('semua','guru')");
    if ($q_pengumuman) {
        while ($p = mysqli_fetch_assoc($q_pengumuman)) {
            $p['kunci'] = notifikasi_kunci('pengumuman', $p['id']);
            $notifikasi[] = $p;
        }
    }
} catch (mysqli_sql_exception $ex) {
    // Tabel pengumuman belum tersedia.
}

usort($notifikasi, function($a, $b) {
    return strtotime($b['tanggal']) - strtotime($a['tanggal']);
});
$kunciNotifikasi = [];
foreach ($notifikasi as $n) {
    $kunciNotifikasi[] = $n['kunci'];
}
$sudahDibaca = notifikasi_sudah_dibaca($koneksi, $user_id, $kunciNotifikasi);
$jumlahBelumDibaca = 0;
foreach ($notifikasi as &$n) {
    $n['dibaca'] = isset($sudahDibaca[$n['kunci']]);
    if (!$n['dibaca']) $jumlahBelumDibaca++;
}
unset($n);

$halamanNotifikasi = in_array($page, ['notif', 'notifikasi'], true);
if ($halamanNotifikasi && $jumlahBelumDibaca > 0) {
    notifikasi_tandai_dibaca($koneksi, $user_id, $kunciNotifikasi);
    foreach ($notifikasi as &$n) {
        $n['dibaca'] = true;
    }
    unset($n);
    $jumlahBelumDibaca = 0;
}
$notif_tugas_belum_dinilai = array_slice($notif_tugas_belum_dinilai, 0, 5);

if ($page === 'beranda') {
    $q_absen_hari = mysqli_query($koneksi, "SELECT a.id, a.judul_absensi, a.jam_mulai, a.jam_selesai, k.nama_kelas, 
        (SELECT COUNT(*) FROM anggota_kelas ak WHERE ak.kelas_id=a.kelas_id AND COALESCE(ak.status, 'disetujui') = 'disetujui') AS total_murid,
        (SELECT COUNT(*) FROM absensi_hadir ah WHERE ah.absensi_id=a.id AND ah.status='hadir') AS total_hadir
        FROM absensi a 
        JOIN kelas k ON a.kelas_id = k.id 
        WHERE a.guru_id = $user_id AND a.tanggal = '$tgl_hari_ini'");
    if($q_absen_hari) { while ($ra = mysqli_fetch_assoc($q_absen_hari)) { $absen_hari_ini[] = $ra; } }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Dashboard Guru: Slearning</title>
<link rel="icon" type="image/png" href="assets/img/logo-slearning.png">
<style>
@import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap');

:root { 
    --nav-yellow: #FFF8D6;
    --nav-yellow-dark: #F2E7B5;
    --sage-body: #F4F7F5;
    --sage-50: #E8F0E8;
    --sage-100: #D1E0D1;
    --sage-300: #9FBA9F;
    --sage-500: #6D8C6D;
    --sage-600: #577357;
    --sage-800: #2F402F;
    --sage-900: #1D261D;
    --bg-card: #FFFFFF;
    --shadow-sm: 0 4px 12px rgba(109, 140, 109, 0.05);
    --shadow-md: 0 8px 24px rgba(109, 140, 109, 0.08);
    --shadow-lg: 0 16px 40px rgba(109, 140, 109, 0.12);
    --radius-sm: 12px;
    --radius-md: 16px;
    --radius-lg: 24px;
    --space-1: 8px; --space-2: 12px; --space-3: 16px; --space-4: 24px; --space-5: 32px;
    --red-bg: #fff0f0; --red-tx: #b42318; --red-bd: #f5c2c0;
    --green-bg: #E8F0E8; --green-tx: #2F402F; --green-bd: #D1E0D1;
    --blue-bg: #FFF8D6; --blue-tx: #2F402F; --blue-bd: #F2E7B5;
}
* { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Plus Jakarta Sans', sans-serif; }
:focus-visible { outline: 3px solid var(--sage-500); outline-offset: 2px; }
body { background-color: var(--sage-body); color: var(--sage-900); min-height: 100vh; padding-bottom: 60px; position: relative; }

body::before { content: ''; position: fixed; top: -10%; left: -5%; width: 50vw; height: 50vw; background: radial-gradient(circle, rgba(255, 248, 214, 0.8) 0%, rgba(255, 248, 214, 0) 70%); border-radius: 50%; pointer-events: none; z-index: -1; }
body::after { content: ''; position: fixed; bottom: -10%; right: -5%; width: 60vw; height: 60vw; background: radial-gradient(circle, rgba(109, 140, 109, 0.15) 0%, rgba(109, 140, 109, 0) 70%); border-radius: 50%; pointer-events: none; z-index: -1; }

.header { background: linear-gradient(180deg, var(--nav-yellow) 0%, #FFF8D6 100%); position: relative; z-index: 10; padding-top: 16px; border-bottom: 1px solid var(--nav-yellow-dark); box-shadow: var(--shadow-sm); }
.header-top { display: flex; justify-content: space-between; align-items: center; max-width: 1200px; margin: 0 auto; padding: 0 32px 16px; }
.logo { display: flex; align-items: center; gap: 12px; text-decoration: none; font-size: 22px; font-weight: 800; color: var(--sage-800); letter-spacing: -0.5px; }
.logo .logo-mark { display:flex; align-items:center; flex-shrink:0; }
.logo .logo-mark img { width:34px; height:34px; object-fit:contain; }

.header-icons { display: flex; align-items: center; gap: 14px; }
.header-icons a { color: var(--sage-600); transition: all 0.3s ease; position: relative; display: flex; align-items: center; text-decoration: none; background: #FFFFFF; padding: 10px; border-radius: 50%; border: 1px solid var(--sage-50); box-shadow: var(--shadow-sm); }
.header-icons a:hover { color: var(--sage-900); background: var(--sage-50); transform: translateY(-2px); border-color: var(--sage-100); }
.header-icons svg { width: 20px; height: 20px; }
.notif-dot { position: absolute; top: -2px; right: -2px; width: 10px; height: 10px; background: var(--red-tx); border-radius: 50%; border: 2px solid #FFFFFF; }

/* Chip profil di kanan header */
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

.nav-tabs {
    display: flex;
    justify-content: flex-start;
    gap: 8px;
    max-width: 1200px;
    margin: 0 auto;
    padding: 0 32px;
    overflow-x: auto;
    white-space: nowrap;
    -webkit-overflow-scrolling: touch;
}
.nav-tabs::-webkit-scrollbar { display: none; }

.nav-tab {
    display: inline-flex;
    align-items: center;
    padding: 14px 20px;
    text-decoration: none;
    color: var(--sage-600);
    font-size: 14px;
    font-weight: 700;
    transition: all 0.3s ease;
    position: relative;
    border-radius: var(--radius-sm) var(--radius-sm) 0 0;
}
.nav-tab:hover {
    color: var(--sage-800);
    background: rgba(255, 255, 255, 0.6);
}
.nav-tab.active {
    color: var(--sage-900);
    background: #FFFFFF;
}
.nav-tab.active::after {
    content: '';
    position: absolute;
    bottom: 0;
    left: 15%;
    width: 70%;
    height: 3px;
    background: var(--sage-500);
    border-radius: 4px 4px 0 0;
}
.nav-tab.tab-warning { color: var(--red-tx); }
.nav-tab.tab-warning:hover { color: var(--red-tx); }
.nav-tab.tab-warning.active { color: var(--red-tx); }
.nav-tab.tab-warning.active::after { background: var(--red-tx); }

.container { max-width: 1100px; margin: 0 auto; padding: 40px 32px; position: relative; z-index: 1; }

.card-manage { background: var(--bg-card); border-radius: var(--radius-lg); padding: 36px; margin-bottom: 48px; border: 1px solid var(--sage-50); box-shadow: var(--shadow-md); position: relative; overflow: hidden; }
.card-manage h2 { font-size: 20px; font-weight: 800; color: var(--sage-800); margin-bottom: 6px; letter-spacing: -0.3px; }
.card-manage p { font-size: 14px; color: var(--sage-600); font-weight: 500; }

.btn-primary { background: var(--sage-500); color: #FFFFFF; border: none; padding: 12px 28px; border-radius: 50px; font-size: 14px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 10px; transition: all 0.3s ease; box-shadow: 0 4px 12px rgba(109, 140, 109, 0.3); text-decoration: none; justify-content:center;}
.btn-primary:hover { background: var(--sage-600); transform: translateY(-2px); box-shadow: 0 6px 16px rgba(109, 140, 109, 0.4); }
.btn-primary svg { width: 18px; height: 18px; }

.input-elegant { width: 100%; background: var(--sage-body); border: 1px solid var(--sage-100); border-radius: var(--radius-sm); padding: 16px 20px; font-size: 14px; font-weight: 500; color: var(--sage-900); outline: none; transition: all 0.3s ease; }
.input-elegant:focus { border-color: var(--sage-500); background: #FFFFFF; box-shadow: 0 0 0 4px rgba(109, 140, 109, 0.1); }

.section-title { font-size: 18px; font-weight: 800; color: var(--sage-800); margin-bottom: 24px; display: flex; align-items: center; gap: 10px; }
.section-title::before { content: ''; display: block; width: 8px; height: 24px; background: var(--sage-500); border-radius: 4px; }

.class-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 24px; }
.class-card { background: var(--bg-card); border-radius: var(--radius-md); padding: 28px; box-shadow: var(--shadow-sm); border: 1px solid var(--sage-50); transition: all 0.4s ease; position: relative; overflow: hidden; display: flex; flex-direction: column; text-decoration: none; color: inherit; }
.class-card:hover { transform: translateY(-4px); box-shadow: var(--shadow-lg); border-color: var(--sage-100); }

.class-card-header { display: flex; align-items: center; gap: 18px; margin-bottom: 20px; }
.class-icon { width: 54px; height: 54px; border-radius: 16px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; background: var(--sage-50); color: var(--sage-600); border: 1px solid var(--sage-100); }
.class-icon svg { width: 24px; height: 24px; stroke-width: 2; }
.class-info h4 { font-size: 17px; font-weight: 800; color: var(--sage-800); margin-bottom: 6px; }
.class-info .murid-count { font-size: 13px; color: var(--sage-600); font-weight: 500; display: flex; align-items: center; gap: 6px; }

.kode-badge { display: flex; align-items: stretch; background: var(--nav-yellow); border: 1px dashed #F2E7B5; border-radius: var(--radius-sm); margin-bottom: 24px; overflow: hidden; }
.qr-wrapper { padding: 10px; border-right: 1px dashed #F2E7B5; background: rgba(255, 255, 255, 0.4); display: flex; align-items: center; justify-content: center; }
.qr-image { width: 64px; height: 64px; border-radius: 6px; mix-blend-mode: multiply; }
.kode-info { padding: 12px 16px; flex: 1; display: flex; flex-direction: column; justify-content: center; }
.kode-info span { font-size: 11px; color: var(--sage-600); font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 4px; }
.kode-info strong { font-size: 16px; color: var(--sage-800); font-family: monospace; }
.btn-copy-mini { background: #FFFFFF; border: 1px solid var(--nav-yellow-dark); color: var(--sage-800); padding: 0 16px; font-size: 12px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 6px; transition: 0.2s; border-radius: 10px; }
.btn-copy-mini:hover { background: var(--sage-50); border-color: var(--sage-300); }

.btn-card-action { display: flex; gap: 10px; margin-top: auto; }
.btn-hapus { background: transparent; color: var(--red-tx); border: 1px solid var(--red-bd); padding: 10px 16px; border-radius: var(--radius-sm); font-size: 13px; font-weight: 700; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 6px; transition: 0.2s; }
.btn-hapus:hover { background: var(--red-bg); }
.btn-masuk-kelas { background: var(--sage-600); color: #fff; border: none; padding: 10px 16px; border-radius: var(--radius-sm); font-size: 13px; font-weight: 700; flex: 1; text-align: center; text-decoration: none; display: flex; align-items: center; justify-content: center; gap: 6px; transition: 0.2s; }
.btn-masuk-kelas:hover { background: var(--sage-800); }

.empty-state { text-align: center; padding: 40px 20px; color: var(--sage-600); background: var(--bg-card); border-radius: var(--radius-lg); border: 1px dashed var(--sage-300); }
.empty-state svg { width: 56px; height: 56px; margin-bottom: 16px; opacity: 0.5; }
.alert { padding: 16px 24px; border-radius: var(--radius-sm); font-size: 14px; font-weight: 600; margin-bottom: 24px; display: flex; align-items: center; gap: 12px; }
.alert.success { background: var(--sage-50); color: var(--sage-800); border-left: 4px solid var(--sage-500); }
.alert.error { background: var(--red-bg); color: var(--red-tx); border-left: 4px solid var(--red-tx); }

.form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-bottom: 24px; }
.form-label { display: block; font-size: 13px; font-weight: 700; color: var(--sage-800); margin-bottom: 8px; }

/* Dashboard Beranda & Hero Theme */
.beranda-hero { background: radial-gradient(circle at 85% 20%, rgba(109, 140, 109, 0.3) 0%, transparent 48%), var(--sage-900); border-radius: var(--radius-lg); padding: 42px 44px; border: 1px solid var(--sage-800); display: flex; justify-content: space-between; align-items: center; gap: 24px; margin-bottom: 32px; box-shadow: var(--shadow-lg); }
.beranda-hero h1 { font-size: 28px; font-weight: 800; color: #fff; margin-bottom: 8px; display: flex; align-items: center; gap: 10px; }
.beranda-hero h1 span { color: var(--nav-yellow); }
.beranda-hero p { font-size: 14.5px; color: #D1E0D1; font-weight: 500; max-width: 550px; line-height: 1.6; }
.beranda-hero .btn-primary { background: #fff; color: var(--sage-900); }
.beranda-hero .btn-primary:hover { background: var(--nav-yellow); color: var(--sage-900); }
.stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 20px; margin-bottom: 36px; }
.stat-card { background: #FFFFFF; border-radius: var(--radius-md); padding: 24px; border: 1px solid var(--sage-50); box-shadow: var(--shadow-sm); display: flex; align-items: center; gap: 18px; }
.stat-icon { width: 56px; height: 56px; border-radius: 16px; background: var(--nav-yellow); display: flex; align-items: center; justify-content: center; color: var(--sage-800); font-size: 24px; font-weight: 800; }
.stat-info h3 { font-size: 24px; font-weight: 800; color: var(--sage-800); }
.stat-info p { font-size: 13px; color: var(--sage-600); font-weight: 600; }
.dashboard-panels { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-bottom: 40px; }
.panel { background: #fff; border-radius: var(--radius-md); border: 1px solid var(--sage-50); box-shadow: var(--shadow-sm); padding: 24px; }
.panel-header { font-size: 16px; font-weight: 800; color: var(--sage-800); margin-bottom: 16px; display: flex; align-items: center; gap: 8px; }
.panel-header svg { color: var(--red-tx); }
.panel-list { display: flex; flex-direction: column; gap: 12px; }
.panel-item { padding: 16px; border: 1px solid var(--sage-50); border-radius: var(--radius-sm); background: var(--sage-body); display: flex; justify-content: space-between; align-items: center; flex-wrap:wrap; gap:10px; }
.panel-item h4 { font-size: 14px; font-weight: 700; color: var(--sage-800); margin-bottom: 4px; }
.panel-item p { font-size: 12px; color: var(--sage-600); }
.quick-actions { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; }
.quick-btn { background: #FFFFFF; border: 1px solid var(--sage-100); border-radius: var(--radius-md); padding: 20px; text-decoration: none; color: var(--sage-800); font-weight: 700; display: flex; align-items: center; gap: 14px; transition: 0.3s; box-shadow: var(--shadow-sm); }
.quick-btn:hover { background: var(--sage-50); border-color: var(--sage-300); transform: translateY(-2px); }
.quick-btn svg { width: 22px; height: 22px; color: var(--sage-500); }

/* ================= NOTIFIKASI & PENGUMUMAN GURU ================= */
.notif-card { background: #fff; border: 1px solid var(--sage-50); border-radius: var(--radius-lg); padding: 28px; margin-bottom: var(--space-4); box-shadow: var(--shadow-sm); }
.notif-card h2 { font-size: 22px; font-weight: 800; color: var(--sage-900); margin-bottom: 6px; }
.notif-card p { font-size: 14px; color: var(--sage-600); line-height: 1.6; }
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
.notice-link { display: inline-flex; align-items: center; flex-shrink: 0; margin-left: auto; min-height: 44px; padding: 0 16px; border-radius: var(--radius-sm); background: var(--sage-500); color: #fff; font-size: 13px; font-weight: 700; white-space: nowrap; }
.notice-link:hover { background: var(--sage-600); }
.notice-body { flex: 1; min-width: 0; height: 68px; padding: 10px 14px; border-radius: var(--radius-sm); background: var(--sage-body); color: var(--sage-800); font-size: 14px; line-height: 1.65; font-weight: 500; overflow-wrap: anywhere; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.notice-empty { text-align: center; padding: 48px 24px; background: #fff; border: 1px dashed var(--sage-100); border-radius: var(--radius-lg); }
.notice-empty[hidden] { display: none; }
.notice-empty svg { color: var(--sage-300); margin-bottom: 14px; }
.notice-empty p { color: var(--sage-600); font-weight: 600; font-size: 14px; margin: 0 0 var(--space-3); }
.notice-reset { min-height: 44px; }
.panel-header a { margin-left: auto; font-size: 12.5px; font-weight: 700; color: var(--sage-600); }
.panel-header a:hover { color: var(--sage-900); }
.panel-item { padding: 18px; gap: var(--space-3); }
.panel-item h4 { font-size: 15px; }
.panel-item p { font-size: 13px; line-height: 1.5; }
.panel-item .btn-primary { padding: 10px 16px; font-size: 13px; min-height: 44px; }
@media (prefers-reduced-motion: reduce) { .notice-card, .btn-primary { transition: none !important; transform: none !important; animation: none !important; } }

/* ================= KELAS GURU ================= */
/* Kuning menandai area undangan karena itu tindakan yang paling sering dipakai guru. */
.class-grid { gap: var(--space-3); }
.class-create-head { display: flex; justify-content: space-between; align-items: center; gap: var(--space-3); flex-wrap: wrap; margin-bottom: var(--space-3); }
.class-create-head h2 { margin: 0 0 6px; }
.class-create .form-label { margin-top: var(--space-2); }
.class-create .input-elegant { min-height: 44px; padding: 10px 16px; }

.invite-panel { display: flex; align-items: center; gap: var(--space-3); padding: 20px 22px; margin-bottom: var(--space-4); background: var(--nav-yellow); border: 1px solid var(--nav-yellow-dark); border-radius: var(--radius-lg); }
.invite-icon { width: 48px; height: 48px; min-width: 48px; border-radius: 14px; display: flex; align-items: center; justify-content: center; background: #fff; border: 1px solid var(--nav-yellow-dark); color: var(--sage-800); }
.invite-copy { flex: 1; min-width: 0; }
.invite-copy h2 { margin: 0 0 4px; font-size: 18px; color: var(--sage-900); }
.invite-copy p { margin: 0; font-size: 13px; color: #577357; font-weight: 600; line-height: 1.6; }
.invite-count { flex-shrink: 0; padding: 8px 14px; border-radius: 12px; background: #fff; border: 1px solid var(--nav-yellow-dark); font-size: 12px; font-weight: 700; color: var(--sage-600); }
.invite-count strong { color: var(--sage-900); font-size: 16px; margin-right: 4px; }

.kelas-card { padding: 22px; gap: 14px; }
.class-card-top { display: flex; align-items: flex-start; gap: 14px; }
.class-card-top .class-info { flex: 1; min-width: 0; }
.class-card-top h4 { margin: 0 0 4px; font-size: 16.5px; line-height: 1.35; overflow-wrap: anywhere; }
.class-card-top .murid-count { margin: 0; font-size: 12.5px; color: var(--sage-600); font-weight: 600; }
.class-status { flex-shrink: 0; padding: 5px 11px; border-radius: 999px; background: var(--sage-50); border: 1px solid var(--sage-100); color: var(--sage-800); font-size: 11px; font-weight: 800; }
.class-status.arsip { background: var(--red-bg); border-color: var(--red-bd); color: var(--red-tx); }
.class-count-row { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; font-size: 12.5px; font-weight: 700; color: var(--sage-600); }
.pending-pill { padding: 4px 10px; border-radius: 999px; background: var(--nav-yellow); border: 1px solid var(--nav-yellow-dark); color: #577357; font-size: 11.5px; }

/* Undangan: QR + kode di atas, tombol salin/buka di baris sendiri agar tidak berdesakan. */
.invite-box { display: flex; flex-direction: column; gap: 12px; padding: 14px; background: var(--nav-yellow); border: 1px solid var(--nav-yellow-dark); border-radius: var(--radius-md); }
.invite-head { display: flex; align-items: center; gap: 14px; }
.invite-qr { width: 76px; height: 76px; flex-shrink: 0; padding: 6px; border-radius: 12px; border: 1px solid var(--nav-yellow-dark); background: #fff; cursor: pointer; display: flex; align-items: center; justify-content: center; transition: border-color 0.2s, box-shadow 0.2s; }
.invite-qr:hover { border-color: var(--sage-300); box-shadow: var(--shadow-sm); }
.invite-qr img { width: 100%; height: 100%; display: block; image-rendering: pixelated; }
.invite-detail { min-width: 0; flex: 1; display: flex; flex-direction: column; gap: 4px; }
.invite-detail > span { font-size: 10.5px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.9px; color: var(--sage-600); }
.invite-code { font-family: monospace; font-size: 18px; font-weight: 800; letter-spacing: 0.04em; color: var(--sage-900); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.invite-actions { display: grid; grid-template-columns: 1fr; gap: 8px; }
.btn-copy-mini { min-height: 40px; width: 100%; padding: 0 12px; border: 1px solid var(--nav-yellow-dark); border-radius: 10px; background: #FFFFFF; color: var(--sage-800); font-size: 12px; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; gap: 6px; white-space: nowrap; cursor: pointer; transition: background 0.2s, border-color 0.2s; text-decoration: none; }
.btn-copy-mini:hover, .btn-copy-mini.is-copied { background: var(--sage-50); border-color: var(--sage-300); }
.btn-copy-mini svg { flex-shrink: 0; }

.class-actions { display: grid; gap: 8px; margin-top: 0; }
.btn-masuk-kelas, .btn-hapus { min-height: 44px; border-radius: 10px; }
.btn-masuk-kelas { font-size: 13.5px; gap: 8px; }
.class-edit { border: 1px solid var(--sage-100); border-radius: var(--radius-sm); background: #fff; }
.class-edit summary { min-height: 44px; padding: 10px 14px; cursor: pointer; user-select: none; font-size: 12px; font-weight: 700; color: var(--sage-600); display: flex; align-items: center; gap: 6px; list-style: none; }
.class-edit summary::-webkit-details-marker { display: none; }
.class-edit summary::after { content: '+'; margin-left: auto; font-size: 16px; font-weight: 700; color: var(--sage-300); line-height: 1; }
.class-edit[open] summary::after { content: '–'; }
.class-edit form { display: grid; gap: 8px; padding: 0 12px 12px; }
.class-edit .input-elegant { min-height: 44px; padding: 10px 14px; }
.class-save { min-height: 44px; padding: 0 16px; font-size: 12px; background: var(--sage-800); }
.class-footer { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-top: auto; }
.class-footer form { display: flex; margin: 0; }
.class-archive-form { margin-top: 0; }
.class-archive, .class-delete { width: 100%; font-size: 12px; gap: 6px; }
.class-archive { color: var(--green-tx); border-color: var(--green-bd); }
.class-archive.is-arsip { color: var(--sage-800); border-color: var(--sage-100); background: var(--sage-50); }

.qr-modal-body { display: flex; gap: var(--space-4); align-items: flex-start; }
.qr-modal-qr { width: min(220px, 100%); aspect-ratio: 1; flex-shrink: 0; border: 1px solid var(--sage-100); border-radius: var(--radius-md); background: #fff; display: flex; align-items: center; justify-content: center; padding: 10px; }
.qr-modal-qr img { width: 100%; height: 100%; object-fit: contain; image-rendering: pixelated; }
.qr-modal-qr [hidden], .qr-modal-state[hidden] { display: none !important; }
.qr-modal-info { flex: 1; min-width: 0; }
.qr-modal-info h4 { margin: 0 0 6px; font-size: 16px; color: var(--sage-900); }
.qr-modal-info p { margin: 0 0 12px; font-size: 13px; color: var(--sage-600); font-weight: 600; line-height: 1.6; }
.qr-modal-code { display: inline-block; padding: 6px 12px; border-radius: 8px; background: var(--nav-yellow); border: 1px solid var(--nav-yellow-dark); color: var(--sage-800); font-family: monospace; font-weight: 800; margin-bottom: 12px; }
.qr-modal-link { display: block; font-size: 12px; color: var(--sage-600); font-weight: 700; overflow-wrap: anywhere; margin-bottom: 14px; }
.qr-modal-state { padding: 14px; border-radius: var(--radius-sm); background: var(--sage-body); border: 1px solid var(--sage-100); font-size: 13px; font-weight: 700; color: var(--sage-600); }
.qr-modal-state.error { background: var(--red-bg); border-color: var(--red-bd); color: var(--red-tx); }
.qr-modal-actions { display: flex; gap: 8px; flex-wrap: wrap; margin-top: var(--space-4); }

@media (max-width: 768px) {
    .container { padding: 0 13px 60px; }
    .class-grid { grid-template-columns: 1fr; }
    .invite-panel { align-items: flex-start; flex-wrap: wrap; padding: 18px; }
    .invite-count { width: 100%; }
    .qr-modal-body { flex-direction: column; align-items: center; }
    .qr-modal-qr { width: min(220px, 100%); }
}

/* ================= LAPOR WAKA GURU ================= */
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

.lapor-tabs { margin-bottom: 22px; }
.lapor-tabs .btn-sub-nav { padding-right: 16px; }
.lapor-tabs .btn-sub-nav.active { background: var(--red-tx); border-color: var(--red-tx); box-shadow: 0 4px 12px rgba(180, 35, 24, 0.26); }
.lapor-tab-count { display: inline-flex; align-items: center; justify-content: center; min-width: 20px; height: 20px; padding: 0 6px; border-radius: 50px; background: var(--red-bg); border: 1px solid var(--red-bd); color: var(--red-tx); font-size: 11px; font-weight: 800; }
.lapor-tabs .btn-sub-nav.active .lapor-tab-count { background: rgba(255, 255, 255, 0.16); border-color: rgba(255, 255, 255, 0.24); color: #fff; }

.lapor-panel { background: #fff; border: 1px solid var(--sage-50); border-radius: var(--radius-lg); padding: 28px 30px; margin-bottom: 24px; box-shadow: var(--shadow-sm); }
.lapor-panel-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; margin-bottom: 20px; flex-wrap: wrap; }
.lapor-panel-head h2 { margin: 0 0 5px; font-size: 20px; color: var(--sage-900); font-weight: 800; letter-spacing: -0.3px; }
.lapor-panel-head p { margin: 0; font-size: 13px; color: var(--sage-600); font-weight: 500; }
.lapor-count { flex-shrink: 0; font-size: 11.5px; font-weight: 800; color: var(--red-tx); background: var(--red-bg); border: 1px solid var(--red-bd); padding: 7px 13px; border-radius: 50px; }
.lapor-panel-head > div:first-child { flex: 1 1 0%; min-width: 0; }

.lapor-form { display: grid; gap: 18px; }
.lapor-field .form-label { display: block; margin-bottom: 8px; font-size: 13px; font-weight: 700; color: var(--sage-800); }
.lapor-input-wrap { position: relative; }
.lapor-input-wrap > svg { position: absolute; left: 16px; top: 50%; transform: translateY(-50%); color: var(--sage-300); pointer-events: none; }
.lapor-input-wrap .input-elegant { padding-left: 46px; min-height: 48px; }
.lapor-form textarea.input-elegant { min-height: 130px; resize: vertical; line-height: 1.65; }
.lapor-hint { margin: 8px 0 0; font-size: 12px; color: var(--sage-600); font-weight: 600; }
.lapor-match { margin: 6px 0 0; font-size: 12px; font-weight: 700; min-height: 18px; }
.lapor-match.is-ok { color: var(--green-tx); }
.lapor-match.is-warn { color: var(--red-tx); }
.lapor-note { display: flex; align-items: flex-start; gap: 9px; padding: 11px 14px; border-radius: 12px; background: var(--red-bg); border: 1px solid var(--red-bd); color: var(--red-tx); font-size: 12.5px; font-weight: 600; line-height: 1.55; }
.lapor-note svg { flex-shrink: 0; margin-top: 1px; }
.lapor-submit { width: 100%; justify-content: center; min-height: 48px; background: var(--red-tx); box-shadow: 0 4px 12px rgba(180, 35, 24, 0.28); }
.lapor-submit:hover { background: #951d14; box-shadow: 0 6px 16px rgba(180, 35, 24, 0.34); }

.lapor-history { display: grid; gap: 14px; }
.lapor-history-item { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; padding: 18px 20px; background: #fff; border: 1px solid var(--sage-50); border-left: 4px solid var(--red-tx); border-radius: var(--radius-md); box-shadow: var(--shadow-sm); transition: border-color 0.2s, box-shadow 0.2s; }
.lapor-history-item:hover { border-color: var(--sage-100); border-left-color: var(--red-tx); box-shadow: var(--shadow-md); }
.lapor-history-main { flex: 1; min-width: 240px; }
.lapor-history-title { display: flex; align-items: center; gap: 10px; margin: 0 0 5px; font-size: 15.5px; font-weight: 800; color: var(--sage-900); overflow-wrap: anywhere; }
.lapor-history-icon { width: 34px; height: 34px; min-width: 34px; border-radius: 10px; display: flex; align-items: center; justify-content: center; background: var(--red-bg); color: var(--red-tx); border: 1px solid var(--red-bd); }
.lapor-history-date { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 700; color: var(--sage-500); margin-bottom: 12px; }
.lapor-history-text { margin: 0; padding: 12px 14px; background: var(--sage-body); border-left: 3px solid var(--red-bd); border-radius: 10px; font-size: 13.5px; line-height: 1.65; color: var(--sage-800); overflow-wrap: anywhere; }
.lapor-history-item .btn-hapus { background: #fff; white-space: nowrap; }
.lapor-empty { text-align: center; padding: 38px 20px; background: var(--sage-body); border: 1px dashed var(--sage-100); border-radius: var(--radius-md); color: var(--sage-600); font-weight: 600; }
.lapor-empty svg { color: var(--sage-300); margin: 0 auto 12px; }
.lapor-empty p { margin: 0; font-size: 13.5px; }

/* ================= BERANDA GURU (SELARAS LAPOR WAKA) ================= */
.lapor-hero-actions { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-top: 18px; }
.lapor-hero-actions .btn-primary { background: #fff; color: var(--sage-900); box-shadow: 0 6px 16px rgba(0, 0, 0, 0.18); }
.lapor-hero-actions .btn-primary:hover { background: var(--nav-yellow); color: var(--sage-900); }
.lapor-hero-ghost { display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 44px; padding: 12px 22px; border-radius: 50px; border: 1px solid rgba(255, 255, 255, 0.28); background: rgba(255, 255, 255, 0.06); color: #fff; font-size: 13.5px; font-weight: 700; text-decoration: none; transition: 0.2s; }
.lapor-hero-ghost:hover { background: rgba(255, 255, 255, 0.14); border-color: rgba(255, 255, 255, 0.42); }
.beranda-lapor-panels { margin-bottom: 24px; align-items: start; }
.beranda-lapor-panels .lapor-panel { margin-bottom: 0; }
.beranda-lapor-panels .lapor-history-item { align-items: center; }
.beranda-lapor-panels .lapor-history-meta { margin-bottom: 0; }
.lapor-item-btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; flex-shrink: 0; min-height: 38px; padding: 8px 15px; border-radius: 50px; background: var(--red-tx); color: #fff; font-size: 12.5px; font-weight: 800; text-decoration: none; white-space: nowrap; box-shadow: 0 3px 10px rgba(180, 35, 24, 0.22); transition: 0.2s; }
.lapor-item-btn:hover { background: #951d14; transform: translateY(-1px); }
.lapor-attendance { display: inline-flex; flex-direction: column; align-items: center; justify-content: center; flex-shrink: 0; min-width: 76px; padding: 8px 12px; border-radius: 12px; background: var(--green-bg); border: 1px solid var(--green-bd); color: var(--green-tx); text-decoration: none; transition: 0.2s; }
.lapor-attendance:hover { background: #fff; }
.lapor-attendance strong { font-size: 16px; font-weight: 800; line-height: 1.1; }
.lapor-attendance span { font-size: 10px; font-weight: 800; letter-spacing: 0.4px; text-transform: uppercase; }
.lapor-quick-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
.lapor-quick-item { display: flex; align-items: center; gap: 12px; min-width: 0; padding: 16px; border-radius: 14px; border: 1px solid var(--sage-50); background: var(--sage-body); text-decoration: none; transition: 0.2s; }
.lapor-quick-item:hover { background: #fff; border-color: var(--sage-300); transform: translateY(-2px); box-shadow: var(--shadow-sm); }
.lapor-quick-icon { width: 42px; height: 42px; min-width: 42px; display: flex; align-items: center; justify-content: center; border-radius: 12px; background: #fff; border: 1px solid var(--sage-100); color: var(--sage-600); }
.lapor-quick-icon.yellow { background: var(--nav-yellow); border-color: var(--nav-yellow-dark); color: #577357; }
.lapor-quick-icon.red { background: var(--red-bg); border-color: var(--red-bd); color: var(--red-tx); }
.lapor-quick-text { flex: 1; min-width: 0; }
.lapor-quick-text strong { display: block; font-size: 13.5px; font-weight: 800; color: var(--sage-900); line-height: 1.35; }
.lapor-quick-text small { display: block; margin-top: 3px; font-size: 11.5px; font-weight: 500; color: var(--sage-600); line-height: 1.45; }
.lapor-quick-arrow { color: var(--sage-300); flex-shrink: 0; transition: 0.2s; }
.lapor-quick-item:hover .lapor-quick-arrow { color: var(--sage-600); transform: translateX(3px); }

.lapor-fact-row { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.lapor-fact { display: inline-flex; align-items: center; gap: 6px; padding: 5px 10px; border-radius: 50px; background: var(--sage-body); border: 1px solid var(--sage-50); font-size: 12px; font-weight: 700; color: var(--sage-600); }
.lapor-fact svg { color: var(--sage-500); flex-shrink: 0; }
.lapor-fact strong { color: var(--sage-900); font-weight: 800; }
.lapor-history-actions { display: flex; flex-direction: column; align-items: stretch; gap: 8px; flex-shrink: 0; }
.lapor-history-actions form { margin: 0; }
.lapor-panel-actions { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; flex-shrink: 0; }
.lapor-outline-btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; min-height: 38px; padding: 8px 15px; border-radius: 50px; background: #fff; border: 1px solid var(--sage-100); color: var(--sage-800); font-size: 12.5px; font-weight: 800; text-decoration: none; transition: 0.2s; white-space: nowrap; }
.lapor-outline-btn:hover { background: var(--sage-50); border-color: var(--sage-300); }

/* Halaman guru memakai aksen sage, bukan merah */
.guru-page .lapor-stat-icon.dark { background: var(--sage-600); border-color: var(--sage-600); color: #fff; }
.guru-page .lapor-eyebrow.dark { color: var(--sage-600); }
.guru-page .lapor-count { color: var(--sage-800); background: var(--sage-50); border-color: var(--sage-100); }
.guru-page .lapor-history-item { border-left-color: var(--sage-500); }
.guru-page .lapor-history-item:hover { border-left-color: var(--sage-500); }
.guru-page .lapor-history-icon { background: var(--sage-50); color: var(--sage-600); border-color: var(--sage-100); }
.guru-page .lapor-item-btn { background: var(--sage-600); box-shadow: 0 3px 10px rgba(109, 140, 109, 0.28); }
.guru-page .lapor-item-btn:hover { background: var(--sage-800); }
.guru-page .lapor-quick-icon.red { background: var(--sage-50); border-color: var(--sage-100); color: var(--sage-600); }
.guru-page .lapor-panel { border-color: var(--sage-50); }
.guru-page .lapor-note { background: var(--sage-50); border-color: var(--sage-100); color: var(--sage-800); }
.guru-page .lapor-hero-actions .btn-primary { background: #fff; color: var(--sage-900); }
.guru-page .lapor-hero-actions .btn-primary:hover { background: var(--nav-yellow); color: var(--sage-900); }

@media (max-width: 768px) {
    .lapor-hero { padding: 28px 24px; }
    .lapor-hero h1 { font-size: 26px; }
    .lapor-hero-top { flex-wrap: wrap; }
    .lapor-hero-mark { display: none; }
    .lapor-stats { grid-template-columns: 1fr; }
    .lapor-panel { padding: 22px; }
    .lapor-history-item { flex-direction: column; }
    .lapor-history-item form, .lapor-history-item .btn-hapus { width: 100%; }
    .lapor-history-actions { width: 100%; flex-direction: row; flex-wrap: wrap; }
    .lapor-history-actions > * { flex: 1 1 180px; }
    .lapor-panel-actions { width: 100%; }
    .lapor-panel-actions > * { flex: 1 1 150px; }
    .lapor-hero-actions .btn-primary, .lapor-hero-ghost { width: 100%; }
    .lapor-item-btn { width: 100%; }
    .lapor-attendance { width: 100%; flex-direction: row; gap: 6px; }
    .lapor-quick-grid { grid-template-columns: 1fr; }
}

/* Sub Navigation untuk Detail Kelas */
.sub-nav-wrapper { display: flex; gap: 12px; margin-bottom: 24px; flex-wrap: wrap; }
.btn-sub-nav { padding: 12px 20px; border-radius: 50px; font-size: 13px; font-weight: 800; cursor: pointer; text-decoration: none; transition: 0.3s; display: inline-flex; align-items: center; gap: 8px; border: 1px solid var(--sage-100); background: #FFFFFF; color: var(--sage-600); }
.btn-sub-nav:hover { background: var(--sage-50); color: var(--sage-800); border-color: var(--sage-300); }
.btn-sub-nav.active { background: var(--sage-800); color: #FFFFFF; border-color: var(--sage-800); box-shadow: 0 4px 12px rgba(47, 64, 47, 0.3); }

/* Style Khusus Bagian Detail Tugas & Status Murid */
.task-section-box { background: #fff; border-radius: var(--radius-md); border: 1px solid var(--sage-100); margin-bottom: 24px; overflow: hidden; box-shadow: var(--shadow-sm); }
.task-section-header { background: var(--sage-50); padding: 16px 24px; border-bottom: 1px solid var(--sage-100); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px; }
.student-row-list { list-style: none; padding: 0; margin: 0; }
.student-row-item { display: flex; justify-content: space-between; align-items: center; padding: 16px 24px; border-bottom: 1px solid var(--sage-50); flex-wrap: wrap; gap: 16px; }
.student-row-item:last-child { border-bottom: none; }
.badge-status { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 700; padding: 6px 12px; border-radius: 50px; }
.badge-hijau { background: var(--green-bg); color: var(--green-tx); border: 1px solid var(--green-bd); }
.badge-kuning { background: var(--nav-yellow); color: #577357; border: 1px solid var(--nav-yellow-dark); }
.badge-biru { background: var(--blue-bg); color: var(--blue-tx); border: 1px solid var(--blue-bd); }
.badge-merah { background: var(--red-bg); color: var(--red-tx); border: 1px solid var(--red-bd); }
.badge-abu { background: #F4F7F5; color: #577357; border: 1px solid #D1E0D1; }
.form-penilaian-inline { display: flex; gap: 8px; align-items: center; background: #F4F7F5; padding: 12px; border-radius: 12px; border: 1px solid var(--sage-100); }

/* NAV DROPDOWN & MODAL PANDUAN */
.dropdown { position: relative; }
.dropdown-content {
    display: none;
    position: absolute;
    right: 0;
    top: 55px;
    background-color: #FFFFFF;
    min-width: 180px;
    box-shadow: var(--shadow-md);
    border-radius: var(--radius-sm);
    border: 1px solid var(--sage-100);
    z-index: 100;
    overflow: hidden;
}
.dropdown-content a {
    color: var(--sage-800);
    padding: 14px 18px;
    text-decoration: none;
    display: flex;
    align-items: center;
    justify-content: space-between;
    font-size: 13px;
    font-weight: 700;
    border-bottom: 1px solid var(--sage-50);
    background: transparent;
    border-radius: 0;
    box-shadow: none;
}
.dropdown-content a:last-child { border-bottom: none; }
.dropdown-content a:hover {
    background-color: var(--sage-50);
    transform: none;
    border-color: var(--sage-50);
}
.dropdown-content .badge-notif {
    background: var(--red-tx);
    color: white;
    padding: 2px 6px;
    border-radius: 4px;
    font-size: 10px;
}
.show-dropdown { display: block; }

/* Modal Panduan Styles */
.modal-overlay {
    display: none;
    position: fixed;
    z-index: 1000;
    left: 0; top: 0;
    width: 100%; height: 100%;
    background-color: rgba(29, 38, 29, 0.6);
    align-items: center;
    justify-content: center;
    backdrop-filter: blur(4px);
}
.modal-content {
    background-color: #fff;
    padding: 30px;
    border-radius: var(--radius-md);
    max-width: 500px;
    width: 90%;
    box-shadow: var(--shadow-lg);
    animation: modalFadeIn 0.3s ease-out;
}
@keyframes modalFadeIn {
    from { transform: translateY(-20px); opacity: 0; }
    to { transform: translateY(0); opacity: 1; }
}
.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    border-bottom: 2px dashed var(--sage-100);
    padding-bottom: 16px;
}
.modal-header h3 { color: var(--sage-900); font-size: 18px; font-weight: 800; display: flex; align-items: center; gap: 8px; }
.close-btn {
    background: var(--sage-50);
    border: none;
    width: 32px; height: 32px;
    border-radius: 50%;
    font-size: 20px;
    cursor: pointer;
    color: var(--sage-800);
    display: flex; align-items: center; justify-content: center;
    transition: 0.2s;
}
.close-btn:hover { background: var(--red-tx); color: #fff; }
.modal-body ul { list-style: none; padding-left: 0; }
.modal-body li {
    margin-bottom: 14px;
    font-size: 13.5px;
    color: var(--sage-600);
    line-height: 1.6;
    padding-left: 28px;
    position: relative;
}
.modal-body li::before {
    content: '';
    position: absolute;
    left: 0;
    top: 2px;
    width: 16px;
    height: 16px;
    background: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23577357' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Ccircle cx='12' cy='12' r='9'/%3E%3Cpath d='m8.5 12.5 2.5 2.5 5-5.5'/%3E%3C/svg%3E") center / contain no-repeat;
}
.modal-body li strong { color: var(--sage-900); font-weight: 800; }

@media (max-width: 768px) {
    .header-top { flex-wrap: wrap; gap: 16px; }
    .nav-tabs { overflow-x: auto; justify-content: flex-start; padding: 0 16px; }
    .form-grid { grid-template-columns: 1fr; }
    .beranda-hero { flex-direction: column; align-items: flex-start; gap: 20px; }
    .dashboard-panels { grid-template-columns: 1fr; }
    .notice-summary { grid-template-columns: 1fr; gap: 12px; }
    .notice-toolbar { grid-template-columns: 1fr; gap: 12px; }
    .notice-card { flex-direction: column; gap: 14px; padding: 18px; }
    .notice-head { flex-direction: column; gap: 12px; }
    .notice-foot .notice-link { width: auto; }
    .notice-body { padding: 10px 14px; }
    .panel-item { flex-direction: column; align-items: stretch; }
    .panel-item .btn-primary { width: 100%; }
    .profile-chip-text, .profile-chip-chevron { display: none; }
    .header-icons > .profile-chip { padding: 4px; }
}

/* ================= MODUL QUIZIZ ================= */
.quiz-page { display: grid; gap: 20px; }
.qz-hero {
    position: relative; overflow: hidden; display: flex; justify-content: space-between; align-items: center;
    gap: 28px; flex-wrap: wrap; padding: 32px; border-radius: 24px; color: #fff;
    background: linear-gradient(135deg, #243424 0%, #3D553D 48%, #6D8C6D 100%);
    box-shadow: 0 18px 40px rgba(47, 64, 47, 0.16);
}
.qz-hero::after {
    content: ''; position: absolute; right: -90px; top: -120px; width: 320px; height: 320px; border-radius: 50%;
    background: rgba(255, 248, 214, 0.12);
}
.qz-hero-copy { position: relative; z-index: 1; max-width: 570px; }
.qz-kicker {
    display: inline-flex; align-items: center; gap: 6px; padding: 6px 11px; border-radius: 999px;
    background: rgba(255, 255, 255, 0.14); border: 1px solid rgba(255, 255, 255, 0.2);
    font-size: 10px; font-weight: 800; letter-spacing: 0.14em;
}
.qz-hero h2 { margin: 14px 0 8px; font-size: 28px; line-height: 1.18; letter-spacing: -0.02em; color: #fff; }
.qz-hero p { margin: 0; font-size: 13px; line-height: 1.7; color: rgba(255, 255, 255, 0.78); }
.qz-hero-stats { position: relative; z-index: 1; display: grid; grid-template-columns: repeat(2, minmax(96px, 1fr)); gap: 10px; }
.qz-hero-stats div {
    min-width: 102px; padding: 13px 16px; text-align: center; border-radius: 16px;
    background: rgba(255, 255, 255, 0.1); border: 1px solid rgba(255, 255, 255, 0.16);
    backdrop-filter: blur(4px);
}
.qz-hero-stats strong { display: block; font-size: 24px; font-weight: 800; line-height: 1.1; }
.qz-hero-stats span { display: block; margin-top: 4px; font-size: 10px; font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase; color: rgba(255, 255, 255, 0.68); }

.qz-panel { padding: 24px; background: #fff; border: 1px solid var(--sage-100); border-radius: 20px; box-shadow: var(--shadow-sm); }
.qz-panel-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 14px; flex-wrap: wrap; margin-bottom: 18px; }
.qz-panel-head h3 { margin: 0; font-size: 18px; font-weight: 800; color: var(--sage-900); letter-spacing: -0.01em; }
.qz-panel-head p { margin: 5px 0 0; font-size: 12px; line-height: 1.6; color: var(--sage-600); }
.qz-soft-badge {
    display: inline-flex; align-items: center; padding: 6px 11px; border-radius: 999px;
    background: var(--sage-body); border: 1px solid var(--sage-100); color: var(--sage-600);
    font-size: 10px; font-weight: 800; letter-spacing: 0.06em; text-transform: uppercase; white-space: nowrap;
}
.qz-form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
.qz-field { margin-bottom: 16px; }
.qz-help { display: block; margin-top: 6px; font-size: 11px; line-height: 1.55; color: var(--sage-600); font-weight: 500; }
.qz-check {
    display: flex; align-items: center; gap: 9px; margin: 14px 0 18px;
    font-size: 12.5px; font-weight: 700; color: var(--sage-700, #405540);
}
.qz-check input[type="checkbox"] { width: 17px; height: 17px; margin: 0; padding: 0; accent-color: var(--sage-600); flex-shrink: 0; }

.qz-list { display: grid; gap: 14px; }
.qz-card {
    display: flex; justify-content: space-between; align-items: center; gap: 18px; flex-wrap: wrap;
    padding: 20px; background: #fff; border: 1px solid var(--sage-100); border-radius: 18px;
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}
.qz-card:hover { transform: translateY(-2px); box-shadow: var(--shadow-md); }
.qz-card.is-live { border-color: #F0B4A9; box-shadow: 0 0 0 3px rgba(228, 87, 46, 0.07); }
.qz-card-main { min-width: 0; flex: 1 1 420px; }
.qz-card-title { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.qz-card-title strong { font-size: 16px; font-weight: 800; color: var(--sage-900); }
.qz-meta { display: flex; align-items: center; gap: 7px; flex-wrap: wrap; margin-top: 10px; }
.qz-chip {
    display: inline-flex; align-items: center; gap: 5px; padding: 5px 9px;
    background: var(--sage-body); border: 1px solid var(--sage-100); border-radius: 999px;
    font-size: 10.5px; font-weight: 700; color: var(--sage-600);
}
.qz-chip svg { width: 12px; height: 12px; }
.qz-actions { display: flex; justify-content: flex-end; align-items: center; gap: 8px; flex-wrap: wrap; }
.qz-actions form { margin: 0; }
.qz-mode-badge {
    display: inline-flex; align-items: center; padding: 5px 10px; border-radius: 999px;
    background: var(--sage-50); border: 1px solid var(--sage-100); color: var(--sage-700, #405540);
    font-size: 10px; font-weight: 800; letter-spacing: 0.05em; text-transform: uppercase;
}
.qz-mode-badge.is-live { background: #FFF4E8; border-color: #F3D3AE; color: #9A5B12; }
.qz-live-badge {
    display: inline-flex; align-items: center; gap: 7px; padding: 5px 11px; border-radius: 999px;
    background: #FDECEA; border: 1px solid #F5C2BC; color: #B42318;
    font-size: 10px; font-weight: 800; letter-spacing: 0.09em;
}
.qz-live-badge.is-ended {
    background: var(--sage-50); border-color: var(--sage-100); color: var(--sage-600);
    letter-spacing: 0.02em; text-transform: none;
}
.qz-live-dot {
    width: 7px; height: 7px; border-radius: 50%; background: #E4572E; flex-shrink: 0;
    box-shadow: 0 0 0 0 rgba(228, 87, 46, 0.5); animation: qzPulse 1.7s infinite;
}
@keyframes qzPulse {
    70% { box-shadow: 0 0 0 8px rgba(228, 87, 46, 0); }
    100% { box-shadow: 0 0 0 0 rgba(228, 87, 46, 0); }
}
.qz-live-note {
    display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-top: 12px;
    padding: 9px 12px; border-radius: 10px; background: #FFF7F4; border: 1px dashed #F0B4A9;
    font-size: 11.5px; font-weight: 600; color: #8A3A21;
}
.qz-live-note b { font-variant-numeric: tabular-nums; }

.qz-manage-head {
    display: flex; justify-content: space-between; align-items: flex-start; gap: 18px; flex-wrap: wrap;
    padding: 24px; background: #fff; border: 1px solid var(--sage-100); border-radius: 20px; box-shadow: var(--shadow-sm);
}
.qz-back {
    display: inline-flex; align-items: center; gap: 6px; margin-bottom: 10px;
    font-size: 11.5px; font-weight: 800; color: var(--sage-600); text-decoration: none;
}
.qz-back:hover { color: var(--sage-800); }
.qz-manage-title { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.qz-manage-title h2 { margin: 0; font-size: 23px; font-weight: 800; color: var(--sage-900); letter-spacing: -0.02em; }

.qz-settings-grid { display: grid; grid-template-columns: minmax(0, 1.55fr) minmax(270px, 1fr); gap: 18px; align-items: stretch; }
.qz-settings-form { padding: 20px; background: var(--sage-body); border: 1px solid var(--sage-100); border-radius: 16px; }
.qz-live-panel {
    display: flex; flex-direction: column; gap: 12px; padding: 20px;
    background: linear-gradient(180deg, #FFFDF5 0%, #FFF8D6 100%);
    border: 1px solid var(--nav-yellow-dark); border-radius: 16px;
}
.qz-live-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; flex-wrap: wrap; }
.qz-live-head h4 { margin: 7px 0 0; font-size: 16px; font-weight: 800; color: var(--sage-900); }
.qz-live-clock {
    font-size: 38px; font-weight: 800; line-height: 1; color: var(--sage-900);
    font-variant-numeric: tabular-nums; letter-spacing: -0.02em;
}
.qz-live-facts { display: flex; justify-content: space-between; gap: 8px; flex-wrap: wrap; font-size: 10.5px; font-weight: 700; color: var(--sage-600); }
.qz-live-panel .btn-primary { border-radius: 10px; }

.qz-import-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
.qz-import-card { padding: 18px; background: #fff; border: 1px solid var(--sage-100); border-radius: 16px; }
.qz-import-card h4 { display: flex; align-items: center; gap: 7px; margin: 0 0 12px; font-size: 14px; font-weight: 800; color: var(--sage-800); }
.qz-import-card textarea { min-height: 150px; }
.qz-details { margin-top: 10px; font-size: 11.5px; color: var(--sage-600); }
.qz-details summary { cursor: pointer; font-weight: 700; color: var(--sage-700, #405540); }
.qz-details pre {
    margin: 8px 0 0; padding: 12px; overflow-x: auto; border-radius: 10px;
    background: var(--sage-body); border: 1px solid var(--sage-100);
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 10.5px; line-height: 1.65; color: var(--sage-700, #405540);
}

.qz-soal-list { display: grid; gap: 14px; }
.qz-soal-item { padding: 18px; background: #fff; border: 1px solid var(--sage-100); border-radius: 16px; }
.qz-soal-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 14px; }
.qz-soal-no {
    display: flex; align-items: center; justify-content: center; flex-shrink: 0;
    width: 32px; height: 32px; border-radius: 10px; background: var(--nav-yellow);
    color: var(--sage-800); font-size: 12.5px; font-weight: 800;
}
.qz-soal-question { font-size: 14px; font-weight: 700; line-height: 1.65; color: var(--sage-900); }
.qz-key {
    display: inline-flex; align-items: center; padding: 4px 8px; border-radius: 7px;
    background: var(--sage-50); border: 1px solid var(--sage-100);
    font-size: 10px; font-weight: 800; color: var(--sage-700, #405540); letter-spacing: 0.02em;
}
.qz-opsi-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; margin-top: 14px; }
.qz-opsi {
    display: flex; align-items: flex-start; gap: 7px; padding: 10px 12px; border-radius: 10px;
    background: var(--sage-body); border: 1px solid var(--sage-100);
    font-size: 11.5px; line-height: 1.55; color: var(--sage-600);
}
.qz-opsi b { color: var(--sage-800); flex-shrink: 0; }
.qz-opsi.is-key { background: #E8F0E8; border-color: #BFD4BF; color: var(--sage-800); font-weight: 700; }
.qz-footer-panel { padding: 18px 24px; }

@media (max-width: 900px) {
    .qz-settings-grid, .qz-import-grid { grid-template-columns: 1fr; }
}
@media (max-width: 680px) {
    .qz-hero { padding: 24px; }
    .qz-hero h2 { font-size: 23px; }
    .qz-hero-stats { width: 100%; }
    .qz-form-grid { grid-template-columns: 1fr; }
    .qz-card { align-items: flex-start; }
    .qz-actions { justify-content: flex-start; width: 100%; }
    .qz-opsi-grid { grid-template-columns: 1fr; }
    .qz-soal-top { flex-direction: column; }
    .qz-soal-top form { align-self: flex-end; }
    .qz-manage-title h2 { font-size: 20px; }
}
</style>
<link rel="stylesheet" href="assets/css/slearning-responsive.css">
</head>
<body>

<header class="header">
  <div class="header-top">
    <a href="guru.php?page=beranda" class="logo">
      <span class="logo-mark">
        <img src="assets/img/logo-slearning.png" alt="Logo SLearning" width="34" height="34">
      </span>
      Slearning
    </a>
    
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
          <a href="guru.php?page=notif" <?= $page === 'notif' ? 'class="active"' : '' ?>>
            Notifikasi
            <?php if($jumlahBelumDibaca > 0): ?><span class="badge-notif"><?= $jumlahBelumDibaca ?></span><?php endif; ?>
          </a>
          <a href="guru.php?page=profil">Pengaturan Profil</a>
          <a href="logout.php" onclick="return confirm('Apakah Anda yakin ingin keluar dari Slearning?')" style="color: var(--red-tx);">Keluar Akun</a>
        </div>
      </div>

      <a href="guru.php?page=profil" class="profile-chip" title="Buka Pengaturan Profil">
        <?php if (!empty($foto_guru) && is_file(__DIR__ . '/' . $foto_guru)): ?>
          <img src="<?= e($foto_guru) ?>" alt="Foto profil <?= e($nama_guru) ?>" class="profile-chip-avatar">
        <?php else: ?>
          <span class="profile-chip-avatar"><?= e(inisial_nama($nama_guru)) ?></span>
        <?php endif; ?>
        <span class="profile-chip-text">
          <strong><?= e($nama_guru) ?></strong>
          <small>Guru</small>
        </span>
        <svg class="profile-chip-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
      </a>
    </div>
  </div>

  <nav class="nav-tabs">
    <a href="guru.php?page=beranda" class="nav-tab <?= $page==='beranda'?'active':'' ?>">
      Beranda
    </a>
    <a href="guru.php?page=kelas" class="nav-tab <?= $page==='kelas' || $page==='detail_kelas'?'active':'' ?>">
      Kelas
    </a>
    <a href="guru.php?page=absensi" class="nav-tab <?= $page==='absensi'?'active':'' ?>">
      Absensi
    </a>
    <a href="guru.php?page=rekap_absensi" class="nav-tab <?= $page==='rekap_absensi'?'active':'' ?>">
      Rekap
    </a>
    <a href="guru.php?page=tugas" class="nav-tab <?= $page==='tugas'?'active':'' ?>">
      Tugas
    </a>
    <a href="guru.php?page=quiz" class="nav-tab <?= $page==='quiz'?'active':'' ?>">
      Quiz
    </a>
    <a href="guru.php?page=lapor_waka" class="nav-tab tab-warning <?= $page==='lapor_waka'?'active':'' ?>">
      Lapor Waka
    </a>
  </nav>
</header>

<main class="container<?= $page !== 'lapor_waka' ? ' guru-page' : '' ?>">
  <?php if ($flash_msg): ?>
    <div class="alert <?= $flash_type==='error'?'error':'success' ?>">
      <?= $flash_type==='error' ? '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>' : '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>' ?>
      <?= e($flash_msg) ?>
    </div>
  <?php endif; ?>

  <!-- ================= HALAMAN BERANDA ================= -->
  <?php if ($page === 'beranda'):
      $jumlah_tugas_menunggu = count($notif_tugas_belum_dinilai);
      $jumlah_absen_hari = count($absen_hari_ini);
  ?>
    <div class="beranda-guru">
    <div class="lapor-hero beranda-lapor-hero">
      <div class="lapor-hero-mark"><?= svg_icon('grid', 160, 1.2) ?></div>
      <div class="lapor-hero-top">
        <span class="lapor-eyebrow"><?= svg_icon('home', 14, 2) ?> Dashboard Guru</span>
        <span class="lapor-status-chip">Guru Pengajar</span>
      </div>
      <div class="lapor-hero-content">
        <h1>Halo, <?= e($nama_guru) ?></h1>
        <p>Pantau kelas, tugas, absensi, dan laporan hari ini. Semua aktivitas penting tersaji ringkas dalam satu halaman.</p>
        <div class="lapor-hero-meta">
          <span class="lapor-meta-item"><?= svg_icon('book', 14, 2) ?> <strong><?= (int)$jml_kelas_aktif ?></strong> Kelas Aktif</span>
          <span class="lapor-meta-item"><?= svg_icon('file', 14, 2) ?> <strong><?= (int)$jml_tugas ?></strong> Tugas</span>
          <span class="lapor-meta-item"><?= svg_icon('calendar', 14, 2) ?> <strong><?= (int)$jml_absen ?></strong> Sesi Absensi</span>
        </div>
        <div class="lapor-hero-actions">
          <a href="guru.php?page=kelas" class="btn-primary"><?= svg_icon('book', 18, 2) ?> Kelola Kelas</a>
          <a href="guru.php?page=tugas" class="lapor-hero-ghost"><?= svg_icon('plus', 18, 2) ?> Buat Tugas</a>
        </div>
      </div>
    </div>

    <div class="lapor-stats">
      <div class="lapor-stat">
        <div class="lapor-stat-icon dark"><?= svg_icon('graduation', 22, 2) ?></div>
        <div><h3><?= (int)$jml_kelas_aktif ?></h3><p>Kelas Aktif</p></div>
      </div>
      <div class="lapor-stat">
        <div class="lapor-stat-icon"><?= svg_icon('file', 22, 2) ?></div>
        <div><h3><?= (int)$jml_tugas ?></h3><p>Tugas Dipublikasi</p></div>
      </div>
      <div class="lapor-stat">
        <div class="lapor-stat-icon green"><?= svg_icon('calendar', 22, 2) ?></div>
        <div><h3><?= (int)$jml_absen ?></h3><p>Sesi Absensi</p></div>
      </div>
    </div>

    <div class="dashboard-panels beranda-lapor-panels">
        <!-- Panel Tugas Belum Dinilai -->
        <div class="lapor-panel">
            <div class="lapor-panel-head">
                <div>
                    <span class="lapor-eyebrow dark"><?= svg_icon('bell', 14, 2) ?> Penilaian</span>
                    <h2>Tugas Perlu Dinilai</h2>
                    <p>Tugas murid yang sudah dikumpulkan dan menunggu penilaian Anda.</p>
                </div>
                <span class="lapor-count"><?= $jumlah_tugas_menunggu ?> Tugas</span>
            </div>

            <?php if ($notif_error): ?>
                <div class="lapor-empty">
                    <?= svg_icon('alert-circle', 42, 1.5) ?>
                    <p>Gagal memuat notifikasi tugas. Coba muat ulang halaman.</p>
                </div>
            <?php elseif ($jumlah_tugas_menunggu === 0): ?>
                <div class="lapor-empty">
                    <?= svg_icon('check-circle', 42, 1.5) ?>
                    <p>Semua tugas sudah dinilai. Tidak ada antrean penilaian.</p>
                </div>
            <?php else: ?>
                <div class="lapor-history">
                    <?php foreach($notif_tugas_belum_dinilai as $nt): ?>
                        <article class="lapor-history-item">
                            <div class="lapor-history-main">
                                <h3 class="lapor-history-title">
                                    <span class="lapor-history-icon"><?= svg_icon('user', 17, 2) ?></span>
                                    <?= e($nt['nama_murid'] ?? 'Siswa Tidak Diketahui') ?>
                                </h3>
                                <div class="lapor-history-meta">
                                    <span class="lapor-cat"><?= e($nt['nama_kelas']) ?></span>
                                    <span class="lapor-history-date"><?= svg_icon('file', 13, 2) ?> <?= e($nt['judul_tugas']) ?></span>
                                </div>
                            </div>
                            <a href="guru.php?page=detail_kelas&id=<?= (int)$nt['kelas_id'] ?>&tab=tugas" class="lapor-item-btn">
                                Beri Nilai <?= svg_icon('arrow-right', 14, 2) ?>
                            </a>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Panel Pantauan Absensi Hari Ini -->
        <div class="lapor-panel">
            <div class="lapor-panel-head">
                <div>
                    <span class="lapor-eyebrow dark"><?= svg_icon('calendar', 14, 2) ?> Pantauan</span>
                    <h2>Absensi Murid Hari Ini</h2>
                    <p>Sesi absensi yang dijadwalkan hari ini beserta jumlah kehadiran.</p>
                </div>
                <span class="lapor-count"><?= $jumlah_absen_hari ?> Sesi</span>
            </div>
            <?php if ($jumlah_absen_hari === 0): ?>
                <div class="lapor-empty">
                    <?= svg_icon('inbox', 42, 1.5) ?>
                    <p>Tidak ada sesi absensi untuk hari ini.</p>
                </div>
            <?php else: ?>
                <div class="lapor-history">
                    <?php foreach($absen_hari_ini as $ah): ?>
                        <article class="lapor-history-item">
                            <div class="lapor-history-main">
                                <h3 class="lapor-history-title">
                                    <span class="lapor-history-icon"><?= svg_icon('calendar', 17, 2) ?></span>
                                    <?= e($ah['judul_absensi']) ?>
                                </h3>
                                <div class="lapor-history-meta">
                                    <span class="lapor-cat"><?= e($ah['nama_kelas']) ?></span>
                                    <span class="lapor-history-date"><?= svg_icon('clock', 13, 2) ?> <?= substr($ah['jam_mulai'],0,5) ?> - <?= substr($ah['jam_selesai'],0,5) ?> WIB</span>
                                </div>
                            </div>
                            <a href="guru.php?page=absensi&detail=<?= (int)$ah['id'] ?>" class="lapor-attendance" title="Lihat detail absensi">
                                <strong><?= (int)$ah['total_hadir'] ?>/<?= (int)$ah['total_murid'] ?></strong>
                                <span>Hadir</span>
                            </a>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="lapor-panel">
        <div class="lapor-panel-head">
            <div>
                <span class="lapor-eyebrow dark"><?= svg_icon('grid', 14, 2) ?> Navigasi</span>
                <h2>Akses Cepat</h2>
                <p>Buka halaman yang paling sering dipakai tanpa mencari menu.</p>
            </div>
        </div>
        <div class="lapor-quick-grid">
            <a href="guru.php?page=kelas" class="lapor-quick-item">
                <span class="lapor-quick-icon"><?= svg_icon('book', 20, 2) ?></span>
                <span class="lapor-quick-text">
                    <strong>Daftar Kelas &amp; Nilai</strong>
                    <small>Kelola kelas, anggota, dan nilai murid.</small>
                </span>
                <span class="lapor-quick-arrow"><?= svg_icon('arrow-right', 17, 2) ?></span>
            </a>
            <a href="guru.php?page=absensi" class="lapor-quick-item">
                <span class="lapor-quick-icon yellow"><?= svg_icon('calendar', 20, 2) ?></span>
                <span class="lapor-quick-text">
                    <strong>Buka Sesi Absensi</strong>
                    <small>Buka sesi baru dan pantau kehadiran.</small>
                </span>
                <span class="lapor-quick-arrow"><?= svg_icon('arrow-right', 17, 2) ?></span>
            </a>
            <a href="guru.php?page=tugas" class="lapor-quick-item">
                <span class="lapor-quick-icon"><?= svg_icon('file', 20, 2) ?></span>
                <span class="lapor-quick-text">
                    <strong>Buat &amp; Unggah Tugas</strong>
                    <small>Publikasikan tugas dan bahan belajar.</small>
                </span>
                <span class="lapor-quick-arrow"><?= svg_icon('arrow-right', 17, 2) ?></span>
            </a>
            <a href="guru.php?page=lapor_waka" class="lapor-quick-item">
                <span class="lapor-quick-icon red"><?= svg_icon('flag', 20, 2) ?></span>
                <span class="lapor-quick-text">
                    <strong>Pusat Lapor Waka</strong>
                    <small>Kirim laporan masalah atau keluhan pribadi.</small>
                </span>
                <span class="lapor-quick-arrow"><?= svg_icon('arrow-right', 17, 2) ?></span>
            </a>
        </div>
    </div>
    </div>

  <!-- ================= HALAMAN NOTIFIKASI & PENGUMUMAN ================= -->
  <?php elseif ($page === 'notif' || $page === 'notifikasi'):
    $jumlahNotifikasi = count($notifikasi);
    $jumlahPengumumanNotif = 0;
    foreach ($notifikasi as $n) {
      if (($n['tipe'] ?? '') === 'pengumuman') $jumlahPengumumanNotif++;
    }
    $jumlahTugasNotif = $jumlahNotifikasi - $jumlahPengumumanNotif;
  ?>
    <div class="notif-card">
      <h2>Notifikasi & Pengumuman</h2>
    </div>

    <div class="notice-summary" role="group" aria-label="Ringkasan Notifikasi">
      <div class="notice-summary-item">
        <span>Semua Notifikasi</span>
        <strong><?= $jumlahNotifikasi ?></strong>
      </div>
      <div class="notice-summary-item">
        <span>Tugas Perlu Dinilai</span>
        <strong><?= $jumlahTugasNotif ?></strong>
      </div>
      <div class="notice-summary-item">
        <span>Pengumuman Sekolah</span>
        <strong><?= $jumlahPengumumanNotif ?></strong>
      </div>
    </div>

    <div class="notice-toolbar" role="group" aria-label="Filter Notifikasi">
      <div class="notice-field">
        <label for="notifCari">Cari Notifikasi</label>
        <div class="notice-search">
          <?= svg_icon('search', 17, 2) ?>
          <input id="notifCari" type="search" placeholder="Cari Judul Atau Keterangan..." autocomplete="off">
        </div>
      </div>
      <div class="notice-field">
        <label for="notifJenis">Jenis</label>
        <select id="notifJenis">
          <option value="semua">Semua Jenis</option>
          <option value="tugas">Tugas</option>
          <option value="pengumuman">Pengumuman</option>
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
      <h3>Daftar Notifikasi</h3>
      <p>Menampilkan <strong id="notifShown"><?= $jumlahNotifikasi ?></strong> Dari <?= $jumlahNotifikasi ?> Notifikasi</p>
    </div>

    <div class="notice-list" id="notifList">
      <?php if ($notif_error): ?>
        <div class="notice-empty">
          <?= svg_icon('alert-circle', 46, 1.5) ?>
          <p>Notifikasi Tugas Belum Bisa Dimuat. Coba Muat Ulang Halaman.</p>
        </div>
      <?php elseif (!$notifikasi): ?>
        <div class="notice-empty" id="notifEmpty">
          <?= svg_icon('bell', 46, 1.5) ?>
          <p>Belum Ada Notifikasi. Informasi Baru Akan Muncul Di Sini.</p>
        </div>
      <?php else: foreach ($notifikasi as $n):
        $is_pengumuman = ($n['tipe'] ?? '') === 'pengumuman';
        $label_tipe = $is_pengumuman ? 'Pengumuman' : 'Tugas';
        $icon_tipe = $is_pengumuman ? 'megaphone' : 'clipboard';
      ?>
        <article class="notice-card"
                 data-tipe="<?= $is_pengumuman ? 'pengumuman' : 'tugas' ?>"
                 data-tanggal="<?= (int)strtotime($n['tanggal']) ?>"
                 data-search="<?= e(strtolower($n['judul'].' '.($n['isi'] ?? ''))) ?>">
          <div class="notice-icon <?= $is_pengumuman ? 'pengumuman' : 'tugas' ?>"><?= svg_icon($icon_tipe, 22, 2) ?></div>
          <div class="notice-main">
            <div class="notice-head">
              <div>
                <h4 class="notice-title"><?= judul_ui($n['judul']) ?></h4>
                <div class="notice-meta">
                  <span class="notice-badge <?= $is_pengumuman ? 'pengumuman' : 'tugas' ?>"><?= $label_tipe ?></span>
                  <span class="notice-date-inline">
                    <?= svg_icon('calendar', 14, 2) ?>
                    <?= $is_pengumuman ? 'Disiarkan ' : 'Dikumpulkan ' ?><?= e(tanggal_id($n['tanggal'], false)) ?>
                  </span>
                </div>
              </div>
            </div>
            <div class="notice-foot">
              <?php if (!empty($n['isi'])): ?>
                <div class="notice-body"><?= nl2br(e($n['isi'])) ?></div>
              <?php endif; ?>
              <?php if (!$is_pengumuman && !empty($n['kelas_id'])): ?>
                <a class="notice-link" href="guru.php?page=detail_kelas&id=<?= (int)$n['kelas_id'] ?>&tab=tugas">Beri Nilai</a>
              <?php endif; ?>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
        <div class="notice-empty" id="notifEmpty" hidden>
          <?= svg_icon('search', 46, 1.5) ?>
          <p>Tidak Ada Notifikasi Yang Cocok Dengan Pencarian Ini.</p>
          <button type="button" class="btn-sub-nav notice-reset" id="notifReset">Hapus Filter</button>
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

  <!-- ================= HALAMAN KELAS ================= -->
  <?php elseif ($page === 'kelas'): ?>
    <div class="lapor-hero">
      <div class="lapor-hero-mark"><?= svg_icon('book', 160, 1.2) ?></div>
      <div class="lapor-hero-top">
        <span class="lapor-eyebrow"><?= svg_icon('book', 14, 2) ?> Ruang Kelas</span>
        <span class="lapor-status-chip">Manajemen Kelas</span>
      </div>
      <div class="lapor-hero-content">
        <h1>Kelas &amp; Nilai</h1>
        <p>Kelola semua kelas yang Anda ampu, bagikan kode undangan, dan pantau anggota kelas dalam satu tempat.</p>
        <div class="lapor-hero-meta">
          <span class="lapor-meta-item"><?= svg_icon('book', 14, 2) ?> <strong><?= (int)$jml_kelas ?></strong> Kelas</span>
          <span class="lapor-meta-item"><?= svg_icon('check-circle', 14, 2) ?> <strong><?= (int)$jml_kelas_aktif ?></strong> Aktif</span>
          <span class="lapor-meta-item"><?= svg_icon('hourglass', 14, 2) ?> <strong><?= (int)$jml_pending_kelas ?></strong> Izin Menunggu</span>
        </div>
        <div class="lapor-hero-actions">
          <a href="#form-kelas-baru" onclick="document.getElementById('namaKelasBaru')?.focus();" class="btn-primary"><?= svg_icon('plus', 18, 2) ?> Buat Kelas Baru</a>
          <a href="guru.php?page=absensi" class="lapor-hero-ghost"><?= svg_icon('calendar', 18, 2) ?> Kelola Absensi</a>
        </div>
      </div>
    </div>

    <div class="lapor-stats">
      <div class="lapor-stat">
        <div class="lapor-stat-icon dark"><?= svg_icon('book', 22, 2) ?></div>
        <div><h3><?= (int)$jml_kelas ?></h3><p>Semua Kelas</p></div>
      </div>
      <div class="lapor-stat">
        <div class="lapor-stat-icon"><?= svg_icon('check-circle', 22, 2) ?></div>
        <div><h3><?= (int)$jml_kelas_aktif ?></h3><p>Kelas Aktif</p></div>
      </div>
      <div class="lapor-stat">
        <div class="lapor-stat-icon green"><?= svg_icon('inbox', 22, 2) ?></div>
        <div><h3><?= (int)$jml_kelas_arsip ?></h3><p>Diarsipkan</p></div>
      </div>
      <div class="lapor-stat">
        <div class="lapor-stat-icon"><?= svg_icon('hourglass', 22, 2) ?></div>
        <div><h3><?= (int)$jml_pending_kelas ?></h3><p>Izin Menunggu</p></div>
      </div>
    </div>

    <div class="lapor-panel class-create" id="form-kelas-baru">
      <div class="lapor-panel-head">
        <div>
          <span class="lapor-eyebrow dark"><?= svg_icon('plus', 14, 2) ?> Kelas Baru</span>
          <h2>Buat Kelas Baru</h2>
          <p>Buat ruang kelas terlebih dahulu, lalu bagikan kode undangan ke murid.</p>
        </div>
        <button type="submit" form="form-tambah-kelas" class="btn-primary">
          <?= svg_icon('plus', 18, 2.5) ?>
          Simpan Kelas
        </button>
      </div>
      <form id="form-tambah-kelas" action="guru.php?page=kelas" method="POST">
        <input type="hidden" name="aksi" value="tambah_kelas">
        <input type="hidden" name="redirect_page" value="kelas">
        <label class="form-label" for="namaKelasBaru">Nama Kelas Baru</label>
        <input id="namaKelasBaru" type="text" name="nama_kelas_baru" class="input-elegant" placeholder="Contoh: XII Rekayasa Perangkat Lunak 1" required>
      </form>
    </div>

    <div class="invite-panel" role="group" aria-label="Informasi Undangan Kelas">
      <div class="invite-icon"><?= svg_icon('key', 24, 2) ?></div>
      <div class="invite-copy">
        <h2>Undangan Masuk Kelas</h2>
      </div>
      <span class="invite-count"><strong><?= $jml_pending_kelas ?></strong> Izin Menunggu</span>
    </div>

    <div class="notice-toolbar" role="group" aria-label="Filter Kelas Guru">
      <div class="notice-field">
        <label for="kelasCari">Cari Kelas</label>
        <div class="notice-search">
          <?= svg_icon('search', 17, 2) ?>
          <input id="kelasCari" type="search" placeholder="Cari Nama Kelas Atau Kode..." autocomplete="off">
        </div>
      </div>
      <div class="notice-field">
        <label for="kelasStatus">Status</label>
        <select id="kelasStatus">
          <option value="semua">Semua Status</option>
          <option value="aktif">Aktif</option>
          <option value="arsip">Arsip</option>
          <option value="izin">Ada Izin Menunggu</option>
        </select>
      </div>
      <div class="notice-field">
        <label for="kelasUrut">Urutkan</label>
        <select id="kelasUrut">
          <option value="baru">Kelas Terbaru</option>
          <option value="nama">Nama Kelas</option>
          <option value="murid">Murid Terbanyak</option>
        </select>
      </div>
    </div>

    <div class="lapor-panel">
      <div class="lapor-panel-head">
        <div>
          <span class="lapor-eyebrow dark"><?= svg_icon('list', 14, 2) ?> Daftar</span>
          <h2>Daftar Kelas</h2>
          <p>Menampilkan <strong id="kelasShown"><?= $jml_kelas ?></strong> dari <?= $jml_kelas ?> kelas.</p>
        </div>
        <span class="lapor-count"><?= $jml_kelas ?> Kelas</span>
      </div>

    <?php if (empty($list_kelas)): ?>
      <div class="lapor-empty">
        <?= svg_icon('book', 42, 1.5) ?>
        <p>Belum ada kelas. Buat kelas pertama memakai form di atas.</p>
      </div>
    <?php else: ?>
      <div class="class-grid" id="kelasList">
        <?php foreach ($list_kelas as $kls):
          $id_kls = (int)$kls['id_kelas'];
          $jml_pending = (int)($kls['jml_pending'] ?? 0);
          $link_gabung_kelas = sl_join_url($kls['kode_gabung']);
          $statusKelas = !empty($kls['arsip']) ? 'arsip' : 'aktif';
          $namaKelasTampil = judul_ui($kls['nama_kelas']);
        ?>
        <article class="class-card kelas-card"
                 data-search="<?= e(strtolower($kls['nama_kelas'].' '.$kls['kode_gabung'].' '.$kls['tahun_ajaran'])) ?>"
                 data-status="<?= $statusKelas ?>"
                 data-pending="<?= $jml_pending > 0 ? 'izin' : 'kosong' ?>"
                 data-id="<?= $id_kls ?>"
                 data-nama="<?= e(strtolower($kls['nama_kelas'])) ?>"
                 data-murid="<?= (int)$kls['jml_murid'] ?>">
          <div class="class-card-top">
            <div class="class-icon"><?= svg_icon('users', 24, 2) ?></div>
            <div class="class-info">
              <h4><?= $namaKelasTampil ?></h4>
              <p class="murid-count">Tahun Ajaran <?= e($kls['tahun_ajaran'] ?? '-') ?></p>
            </div>
            <span class="class-status <?= $statusKelas ?>"><?= $statusKelas === 'arsip' ? 'Arsip' : 'Aktif' ?></span>
          </div>

          <div class="class-count-row">
            <span><strong><?= (int)$kls['jml_murid'] ?></strong> Murid Tergabung</span>
            <?php if ($jml_pending > 0): ?>
              <span class="pending-pill"><?= $jml_pending ?> Izin Menunggu</span>
            <?php endif; ?>
          </div>

          <div class="invite-box">
            <div class="invite-head">
              <button type="button" class="invite-qr"
                      data-qr-kelas="<?= e($kls['kode_gabung']) ?>"
                      data-qr-nama="<?= e($namaKelasTampil) ?>"
                      data-qr-link="<?= e($link_gabung_kelas) ?>"
                      aria-label="Lihat QR Undangan <?= e($namaKelasTampil) ?>">
                <img src="qr.php?kode=<?= rawurlencode($kls['kode_gabung']) ?>" alt="QR Undangan <?= e($namaKelasTampil) ?>" width="76" height="76">
              </button>
              <div class="invite-detail">
                <span>Kode Kelas</span>
                <strong class="invite-code"><?= e($kls['kode_gabung']) ?></strong>
              </div>
            </div>
            <div class="invite-actions">
              <button type="button" class="btn-copy-mini" data-copy-link="<?= e($link_gabung_kelas) ?>" aria-label="Salin Tautan Undangan <?= e($namaKelasTampil) ?>">
                <?= svg_icon('copy', 15, 2) ?><span>Salin Link</span>
              </button>
            </div>
          </div>

          <div class="class-actions">
            <a href="guru.php?page=detail_kelas&id=<?= $id_kls ?>&tab=murid" class="btn-masuk-kelas">
              <?= svg_icon('arrow-right', 16, 2) ?>Buka Ruang Kelas
            </a>
          </div>

          <details class="class-edit">
            <summary><?= svg_icon('edit', 14, 2) ?> Ubah Nama Dan Tahun Ajaran</summary>
            <form method="POST" action="guru.php?page=kelas">
              <input type="hidden" name="aksi" value="ubah_kelas">
              <input type="hidden" name="redirect_page" value="kelas">
              <input type="hidden" name="kelas_id" value="<?= $id_kls ?>">
              <input type="text" name="nama_kelas" class="input-elegant" value="<?= e($kls['nama_kelas']) ?>" required>
              <input type="text" name="tahun_ajaran" class="input-elegant" value="<?= e($kls['tahun_ajaran'] ?? '') ?>" pattern="\d{4}/\d{4}" title="Format: 2025/2026" required>
              <button type="submit" class="btn-primary class-save">Simpan Perubahan</button>
            </form>
          </details>

          <div class="class-footer">
            <form method="POST" class="class-archive-form">
              <input type="hidden" name="aksi" value="toggle_arsip">
              <input type="hidden" name="redirect_page" value="kelas">
              <input type="hidden" name="kelas_id" value="<?= $id_kls ?>">
              <button type="submit" class="btn-hapus class-archive <?= $statusKelas === 'arsip' ? 'is-arsip' : '' ?>" aria-label="<?= $statusKelas === 'arsip' ? 'Aktifkan Kelas' : 'Arsipkan Kelas' ?>">
                <?= svg_icon($statusKelas === 'arsip' ? 'check-circle' : 'inbox', 15, 2) ?><?= $statusKelas === 'arsip' ? 'Aktifkan' : 'Arsipkan' ?>
              </button>
            </form>
            <form method="POST" onsubmit="return confirm('Hapus Kelas Ini?')">
              <input type="hidden" name="aksi" value="hapus_kelas">
              <input type="hidden" name="redirect_page" value="kelas">
              <input type="hidden" name="kelas_id" value="<?= $id_kls ?>">
              <button type="submit" class="btn-hapus class-delete"><?= svg_icon('trash', 15, 2) ?>Hapus</button>
            </form>
          </div>
        </article>
        <?php endforeach; ?>
        <div class="notice-empty" id="kelasEmpty" hidden>
          <?= svg_icon('search', 46, 1.5) ?>
          <p>Tidak Ada Kelas Yang Cocok Dengan Pencarian Ini.</p>
          <button type="button" class="btn-sub-nav notice-reset" id="kelasReset">Hapus Filter</button>
        </div>
      </div>
    <?php endif; ?>
    </div>

    <div class="modal-overlay" id="qrModal" role="dialog" aria-modal="true" aria-labelledby="qrModalTitle" aria-hidden="true">
      <div class="modal-content">
        <div class="modal-header">
          <h3 id="qrModalTitle">QR Undangan Kelas</h3>
          <button type="button" class="close-btn" id="qrModalClose" aria-label="Tutup QR"><?= svg_icon('x', 18, 2) ?></button>
        </div>
        <div class="qr-modal-body">
          <div class="qr-modal-qr">
            <img id="qrModalImage" alt="QR Undangan Kelas" width="220" height="220" hidden>
            <span class="qr-modal-state" id="qrModalLoading">Menyiapkan QR...</span>
            <span class="qr-modal-state error" id="qrModalError" hidden>QR Tidak Dapat Dimuat. Coba Buka Kembali.</span>
          </div>
          <div class="qr-modal-info">
            <h4 id="qrModalKelas"></h4>
            <span class="qr-modal-code" id="qrModalCode"></span>
            <a class="qr-modal-link" id="qrModalLink" href="#" target="_blank" rel="noopener noreferrer"></a>
            <button type="button" class="btn-copy-mini" data-copy-link="" id="qrModalCopy">
              <?= svg_icon('copy', 16, 2) ?><span>Salin Link</span>
            </button>
          </div>
        </div>
      </div>
    </div>

    <script>
      (function () {
        const cari = document.getElementById('kelasCari');
        const status = document.getElementById('kelasStatus');
        const urut = document.getElementById('kelasUrut');
        const grid = document.getElementById('kelasList');
        if (cari && grid) {
          const cards = Array.from(grid.querySelectorAll('.kelas-card'));
          const empty = document.getElementById('kelasEmpty');
          const shown = document.getElementById('kelasShown');
          const reset = document.getElementById('kelasReset');

          function terapkan() {
            const q = cari.value.trim().toLowerCase();
            let tampil = 0;
            cards.forEach(function (card) {
              const cocokStatus = status.value === 'semua'
                || (status.value === 'izin' ? card.dataset.pending === 'izin' : card.dataset.status === status.value);
              const cocok = (!q || card.dataset.search.indexOf(q) !== -1) && cocokStatus;
              card.hidden = !cocok;
              if (cocok) tampil++;
            });
            if (shown) shown.textContent = tampil;
            if (empty) empty.hidden = tampil !== 0;
            cards.slice().sort(function (a, b) {
              if (urut.value === 'nama') return a.dataset.nama.localeCompare(b.dataset.nama, 'id');
              if (urut.value === 'murid') return Number(b.dataset.murid) - Number(a.dataset.murid);
              return Number(b.dataset.id) - Number(a.dataset.id);
            }).forEach(function (card) { grid.insertBefore(card, empty); });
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
        }

        const modal = document.getElementById('qrModal');
        if (!modal) return;
        const modalImage = document.getElementById('qrModalImage');
        const modalLoading = document.getElementById('qrModalLoading');
        const modalError = document.getElementById('qrModalError');
        const modalTitle = document.getElementById('qrModalTitle');
        const modalKelas = document.getElementById('qrModalKelas');
        const modalCode = document.getElementById('qrModalCode');
        const modalLink = document.getElementById('qrModalLink');
        const modalCopy = document.getElementById('qrModalCopy');
        const modalClose = document.getElementById('qrModalClose');
        let lastFocus = null;

        function bukaQr(tombol) {
          lastFocus = tombol;
          const nama = tombol.dataset.qrNama || 'kelas';
          const kode = tombol.dataset.qrKelas || '';
          const tautan = tombol.dataset.qrLink || '';
          modalTitle.textContent = 'QR Undangan Kelas';
          modalKelas.textContent = nama;
          modalCode.textContent = kode;
          modalLink.textContent = tautan;
          modalLink.href = tautan;
          modalCopy.dataset.copyLink = tautan;
          modalImage.hidden = true;
          modalLoading.hidden = false;
          modalError.hidden = true;
          modalImage.alt = 'QR Undangan ' + nama;
          modal.style.display = 'flex';
          modal.setAttribute('aria-hidden', 'false');
          modalClose.focus();
          modalImage.onload = function () {
            modalLoading.hidden = true;
            modalImage.hidden = false;
          };
          modalImage.onerror = function () {
            modalLoading.hidden = true;
            modalImage.hidden = true;
            modalError.hidden = false;
          };
          modalImage.src = 'qr.php?kode=' + encodeURIComponent(kode);
        }

        function tutupQr() {
          modal.style.display = 'none';
          modal.setAttribute('aria-hidden', 'true');
          modalImage.removeAttribute('src');
          if (lastFocus) lastFocus.focus();
        }

        function salinManual(teks) {
          const input = document.createElement('textarea');
          input.value = teks;
          input.style.position = 'fixed';
          input.style.opacity = '0';
          document.body.appendChild(input);
          input.select();
          let ok = false;
          try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
          input.remove();
          return ok;
        }

        async function salinTautan(teks, tombol) {
          let ok = false;
          try {
            if (navigator.clipboard && window.isSecureContext) {
              await navigator.clipboard.writeText(teks);
              ok = true;
            } else {
              ok = salinManual(teks);
            }
          } catch (e) {
            ok = salinManual(teks);
          }
          if (!ok) {
            if (window.SLDialog) SLDialog.toast('Gagal Menyalin. Buka Tautan Lalu Salin Manual.', { type: 'error' });
            return;
          }
          const label = tombol.querySelector('span');
          if (label && !tombol.dataset.labelAwal) tombol.dataset.labelAwal = label.textContent;
          if (label) label.textContent = 'Tersalin';
          tombol.classList.add('is-copied');
          if (window.SLDialog) SLDialog.toast('Tautan Undangan Disalin.', { type: 'success' });
          window.setTimeout(function () {
            if (label) label.textContent = tombol.dataset.labelAwal || 'Salin Link';
            tombol.classList.remove('is-copied');
          }, 1800);
        }

        document.addEventListener('click', function (e) {
          if (!e.target || !e.target.closest) return;
          const tombolSalin = e.target.closest('[data-copy-link]');
          if (tombolSalin) {
            e.preventDefault();
            salinTautan(tombolSalin.dataset.copyLink || '', tombolSalin);
            return;
          }
          const tombolQr = e.target.closest('[data-qr-kelas]');
          if (tombolQr) {
            e.preventDefault();
            bukaQr(tombolQr);
          }
        });
        modalClose.addEventListener('click', tutupQr);
        modal.addEventListener('click', function (e) { if (e.target === modal) tutupQr(); });
        document.addEventListener('keydown', function (e) {
          if (e.key === 'Escape' && modal.style.display === 'flex') tutupQr();
        });
      })();
    </script>

  <!-- ================= HALAMAN DETAIL KELAS & PENILAIAN TUGAS ================= -->
  <?php elseif ($page === 'detail_kelas'): ?>
    <?php
    $q_dk = mysqli_query($koneksi, "SELECT * FROM kelas WHERE id = $detail_kelas_id AND guru_id = $user_id LIMIT 1");
    $kelas_ini = $q_dk ? mysqli_fetch_assoc($q_dk) : null;
    $tab = $_GET['tab'] ?? 'murid';

    $q_pending = mysqli_query($koneksi, "SELECT COUNT(*) as c FROM anggota_kelas WHERE kelas_id=$detail_kelas_id AND status='pending'");
    $pending_count = $q_pending ? mysqli_fetch_assoc($q_pending)['c'] : 0;
    ?>
    
    <?php if (!$kelas_ini): ?>
      <div class="empty-state"><p>Kelas tidak ditemukan atau Anda tidak memiliki akses.</p></div>
    <?php else: ?>
      <div class="beranda-hero" style="background: radial-gradient(circle at 85% 20%, rgba(242, 231, 181, 0.25) 0%, transparent 50%), var(--sage-900); padding: 32px 36px; margin-bottom: 28px;">
        <div>
          <a href="guru.php?page=kelas" style="display:inline-flex; align-items:center; gap:6px; color:var(--nav-yellow); text-decoration:none; font-weight:700; font-size:13px; margin-bottom:10px;"><?= svg_icon('arrow-left', 14, 2) ?> Kembali ke Daftar Kelas</a>
          <h1 style="font-size:24px; margin-bottom:6px; color:#fff;"><?= e($kelas_ini['nama_kelas']) ?></h1>
          <p style="color:#D1E0D1; font-size:13.5px;">Tahun Ajaran: <strong style="color:#fff;"><?= e($kelas_ini['tahun_ajaran'] ?? '-') ?></strong> <?= !empty($kelas_ini['arsip']) ? ' • <span style="color:var(--red-bd)">ARSIP</span>' : ' • <span style="color:var(--nav-yellow)">AKTIF</span>' ?></p>
        </div>
        <div style="background: rgba(255, 255, 255, 0.1); border: 1px solid rgba(255, 255, 255, 0.2); border-radius: var(--radius-md); padding: 12px 20px; text-align: center; backdrop-filter: blur(4px);">
          <span style="display:block; font-size:11px; color:#D1E0D1; font-weight:700; text-transform:uppercase; letter-spacing:0.5px; margin-bottom:2px;">Kode Gabung</span>
          <strong style="font-size:18px; color:var(--nav-yellow); font-family:monospace;"><?= e($kelas_ini['kode_gabung']) ?></strong>
        </div>
      </div>

      <div class="card-manage" style="margin-bottom:22px;">
        <h2 style="font-size:16px;color:var(--sage-800);margin-bottom:14px;">Link Kelas</h2>
        <form method="POST" action="guru.php?page=detail_kelas&id=<?= $detail_kelas_id ?>">
          <input type="hidden" name="aksi" value="simpan_link_meeting">
          <input type="hidden" name="detail_kelas_id" value="<?= $detail_kelas_id ?>">
          <div class="form-grid">
            <div>
              <label class="form-label" for="linkZoom">Zoom</label>
              <input id="linkZoom" class="input-elegant" type="url" name="link_zoom" placeholder="https://zoom.us/j/..." value="<?= e($kelas_ini['link_zoom'] ?? '') ?>">
            </div>
            <div>
              <label class="form-label" for="linkMeet">Google Meet</label>
              <input id="linkMeet" class="input-elegant" type="url" name="link_meet" placeholder="https://meet.google.com/..." value="<?= e($kelas_ini['link_meet'] ?? '') ?>">
            </div>
            <div>
              <label class="form-label" for="linkClassroom">Google Classroom</label>
              <input id="linkClassroom" class="input-elegant" type="url" name="link_classroom" placeholder="https://classroom.google.com/c/..." value="<?= e($kelas_ini['link_classroom'] ?? '') ?>">
            </div>
          </div>
          <button class="btn-primary" type="submit" style="margin-top:16px;">Simpan Link</button>
        </form>
        <?php
          $linkTersedia = [];
          foreach ([['link_zoom', 'Zoom'], ['link_meet', 'Google Meet'], ['link_classroom', 'Google Classroom']] as $pasangan) {
              $url = (string)($kelas_ini[$pasangan[0]] ?? '');
              if (preg_match('#^https?://#i', $url) && filter_var($url, FILTER_VALIDATE_URL) !== false) $linkTersedia[] = [$url, $pasangan[1]];
          }
        ?>
        <?php if ($linkTersedia): ?>
          <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:16px;">
            <?php foreach ($linkTersedia as $link): ?>
              <a class="btn-sub-nav" href="<?= e($link[0]) ?>" target="_blank" rel="noopener noreferrer"><?= e($link[1]) ?> <?= svg_icon('arrow-right', 14, 2) ?></a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <div class="sub-nav-wrapper">
          <a href="guru.php?page=detail_kelas&id=<?= $detail_kelas_id ?>&tab=murid" class="btn-sub-nav <?= $tab === 'murid' ? 'active' : '' ?>">
              <?= svg_icon('users', 16, 2) ?> Daftar Murid
          </a>
          <a href="guru.php?page=detail_kelas&id=<?= $detail_kelas_id ?>&tab=tugas" class="btn-sub-nav <?= $tab === 'tugas' ? 'active' : '' ?>">
              <?= svg_icon('file', 16, 2) ?> Tugas &amp; Penilaian
          </a>
          <a href="guru.php?page=detail_kelas&id=<?= $detail_kelas_id ?>&tab=undangan" class="btn-sub-nav <?= $tab === 'undangan' ? 'active' : '' ?>">
              <?= svg_icon('inbox', 16, 2) ?> Undangan Masuk
              <?php if($pending_count > 0): ?>
                  <span style="background:var(--red-tx); color:#fff; border-radius:50px; padding:2px 8px; font-size:11px; margin-left:6px;"><?= $pending_count ?></span>
              <?php endif; ?>
          </a>
          <a href="guru.php?page=detail_kelas&id=<?= $detail_kelas_id ?>&tab=absensi" class="btn-sub-nav <?= $tab === 'absensi' ? 'active' : '' ?>">
              <?= svg_icon('clipboard', 16, 2) ?> Daftar Absensi
          </a>
      </div>

      <!-- TAB: DAFTAR MURID -->
      <?php if ($tab === 'murid'): ?>
          <?php
          $q_murid = mysqli_query($koneksi, "
              SELECT ak.id AS ak_id, l.id AS user_id, l.nama, l.email, l.nis 
              FROM anggota_kelas ak 
              JOIN login l ON ak.user_id = l.id 
              WHERE ak.kelas_id = $detail_kelas_id AND COALESCE(ak.status, 'disetujui') = 'disetujui' 
              ORDER BY l.nama ASC
          ");
          $jumlah_murid = mysqli_num_rows($q_murid);
          ?>
          <div class="task-section-box">
              <div class="task-section-header">
                  <h3 style="font-size:16px; font-weight:800; color:var(--sage-900);">Anggota Kelas Terdaftar (<?= $jumlah_murid ?>)</h3>
              </div>
              <ul class="student-row-list">
                  <?php if($jumlah_murid === 0): ?>
                      <li class="student-row-item" style="justify-content:center; color:var(--sage-600);">Belum ada murid yang disetujui di kelas ini.</li>
                  <?php else: while($m = mysqli_fetch_assoc($q_murid)): ?>
                      <li class="student-row-item">
                          <div>
                              <strong style="font-size: 14.5px; color: var(--sage-900); display:block; margin-bottom:4px;"><?= e($m['nama']) ?></strong>
                              <span style="font-size: 13px; color: var(--sage-600);"><?= e($m['email'] ?: '-') ?><?= !empty($m['nis']) ? ' • NIS <strong>'.e($m['nis']).'</strong>' : '' ?></span>
                          </div>
                          <div style="display:flex; gap:8px;">
                              <a href="guru.php?page=profil_murid&id=<?= $m['user_id'] ?>&kelas_id=<?= $detail_kelas_id ?>" class="btn-primary" style="padding: 8px 14px; font-size:12px; background:var(--sage-500); text-decoration:none; box-shadow:none;">Lihat Profil</a>
                              
                              <form action="guru.php?page=detail_kelas&id=<?= $detail_kelas_id ?>" method="POST" onsubmit="return confirm('Keluarkan murid ini dari kelas?');">
                                  <input type="hidden" name="aksi" value="keluarkan_murid">
                                  <input type="hidden" name="ak_id" value="<?= $m['ak_id'] ?>">
                                  <button type="submit" class="btn-hapus" style="padding: 8px 14px; font-size:12px;">Keluarkan</button>
                              </form>
                          </div>
                      </li>
                  <?php endwhile; endif; ?>
              </ul>
          </div>

      <!-- TAB: TUGAS & PENILAIAN -->
      <?php elseif ($tab === 'tugas'): ?>
          <?php
          $q_tugas_kelas = mysqli_query($koneksi, "SELECT * FROM tugas WHERE kelas_id = $detail_kelas_id ORDER BY id DESC");
          
          if(mysqli_num_rows($q_tugas_kelas) === 0): ?>
              <div class="empty-state"><p>Belum ada tugas yang dibuat untuk kelas ini.</p></div>
          <?php else: 
              while($tugas = mysqli_fetch_assoc($q_tugas_kelas)): 
                  $tugas_id = $tugas['id'];
                  
                  $is_expired = false;
                  $teks_deadline = 'Tanpa Batas Waktu';
                  if(!empty($tugas['deadline'])) {
                      $teks_deadline = date('d M Y, H:i', strtotime($tugas['deadline']));
                      if(strtotime($tugas['deadline']) < time()) {
                          $is_expired = true;
                      }
                  }
          ?>
              <div class="task-section-box">
                  <div class="task-section-header">
                      <div>
                          <h3 style="display:flex; align-items:center; gap:8px; font-size: 17px; font-weight: 800; color: var(--sage-900); margin-bottom: 4px;"><?= svg_icon('file', 17, 2) ?> <?= e($tugas['judul_tugas']) ?></h3>
                          <p style="font-size: 13px; color: var(--sage-600);">
                              Deadline: <strong style="color: <?= $is_expired ? 'var(--red-tx)' : 'var(--sage-800)' ?>"><?= $teks_deadline ?></strong>
                              <?= $is_expired ? '<span style="color: var(--red-tx); font-weight: bold; margin-left: 6px;">(Terkunci untuk Murid)</span>' : '' ?>
                          </p>
                      </div>
                      
                      <form action="guru.php?page=detail_kelas&id=<?= $detail_kelas_id ?>" method="POST" style="display: flex; gap: 8px; align-items: center;">
                          <input type="hidden" name="aksi" value="update_deadline">
                          <input type="hidden" name="tugas_id" value="<?= $tugas_id ?>">
                          <input type="datetime-local" name="deadline" class="input-elegant" style="padding: 8px 12px; font-size: 12px; width: auto;" title="Pilih waktu baru untuk membuka kembali akses">
                          <button type="submit" class="btn-primary" style="padding: 8px 16px; font-size: 12px; background: var(--sage-800); box-shadow: none;">Ubah / Buka Akses</button>
                      </form>
                  </div>

                  <ul class="student-row-list">
                      <?php
                      $q_status_murid = mysqli_query($koneksi, "
                          SELECT l.id AS user_id, l.nama AS nama_murid, 
                                 pt.id AS pengumpulan_id, pt.file_path, pt.nama_file, pt.dikumpulkan_at, pt.nilai, pt.feedback 
                          FROM anggota_kelas ak 
                          JOIN login l ON ak.user_id = l.id 
                          LEFT JOIN pengumpulan_tugas pt ON l.id = pt.user_id AND pt.tugas_id = $tugas_id 
                          WHERE ak.kelas_id = $detail_kelas_id AND COALESCE(ak.status, 'disetujui') = 'disetujui'
                          ORDER BY l.nama ASC
                      ");

                      if(mysqli_num_rows($q_status_murid) === 0):
                      ?>
                          <li class="student-row-item" style="justify-content: center; color: var(--sage-600);">Belum ada murid yang bergabung di kelas ini.</li>
                      <?php 
                      else:
                          while($sm = mysqli_fetch_assoc($q_status_murid)):
                              $sudah_mengerjakan = !empty($sm['pengumpulan_id']);
                      ?>
                          <li class="student-row-item">
                              <div style="flex: 1; min-width: 240px;">
                                  <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 6px;">
                                      <strong style="font-size: 14.5px; color: var(--sage-900);"><?= e($sm['nama_murid']) ?></strong>
                                      
                                      <?php if($sudah_mengerjakan): ?>
                                          <span class="badge-status badge-hijau" title="Murid sudah mengumpulkan tugas">
                                              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
                                              Sudah Mengerjakan
                                          </span>
                                      <?php else: ?>
                                          <span class="badge-status badge-merah" title="Murid belum mengumpulkan tugas">
                                              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                                              Belum Mengerjakan
                                          </span>
                                      <?php endif; ?>
                                  </div>

                                  <?php if($sudah_mengerjakan): 
                                      $file_path = $sm['file_path'] ?? '';
                                      $nama_file = $sm['nama_file'] ?? '';
                                      $link_file = '';
                                      if (!empty($file_path)) {
                                          $link_file = (strpos($file_path, 'uploads/') === false) ? 'uploads/' . ltrim($file_path, '/') : $file_path;
                                      } elseif (!empty($nama_file)) {
                                          $link_file = 'uploads/' . $nama_file;
                                      }
                                  ?>
                                      <div style="display: flex; align-items: center; gap: 12px; margin-top: 4px;">
                                          <?php if(!empty($link_file)): ?>
                                              <a href="<?= e($link_file) ?>" target="_blank" style="font-size: 12px; color: var(--sage-600); text-decoration: underline; font-weight: 600;">Lihat File Lampiran</a>
                                          <?php endif; ?>
                                          <span style="font-size: 11px; color: var(--muted-dark);">Dikumpul: <?= e($sm['dikumpulkan_at']) ?></span>
                                      </div>
                                  <?php endif; ?>
                              </div>

                              <?php if($sudah_mengerjakan): ?>
                                  <form action="guru.php?page=detail_kelas&id=<?= $detail_kelas_id ?>" method="POST" class="form-penilaian-inline">
                                      <input type="hidden" name="aksi" value="beri_nilai">
                                      <input type="hidden" name="pengumpulan_id" value="<?= (int)$sm['pengumpulan_id'] ?>">
                                      
                                      <div>
                                          <label style="font-size: 10px; font-weight: 700; color: var(--sage-600); display: block; margin-bottom: 2px;">Nilai</label>
                                          <input type="number" name="nilai" value="<?= $sm['nilai'] ?>" placeholder="0-100" class="input-elegant" style="width: 75px; padding: 6px 10px; background: #fff;" required>
                                      </div>
                                      
                                      <div>
                                          <label style="font-size: 10px; font-weight: 700; color: var(--sage-600); display: block; margin-bottom: 2px;">Feedback</label>
                                          <input type="text" name="feedback" value="<?= e($sm['feedback'] ?? '') ?>" placeholder="Catatan..." class="input-elegant" style="width: 130px; padding: 6px 10px; background: #fff;">
                                      </div>
                                      
                                      <button type="submit" class="btn-primary" style="padding: 8px 14px; font-size: 12px; margin-top: 15px; box-shadow: none;">Simpan</button>
                                  </form>
                              <?php endif; ?>
                          </li>
                      <?php 
                          endwhile; 
                      endif; 
                      ?>
                  </ul>
              </div>
          <?php 
              endwhile; 
          endif; 
          ?>

      <!-- TAB: UNDANGAN (Izin Masuk Kelas) -->
      <?php elseif ($tab === 'undangan'): ?>
          <?php
          $q_undangan = mysqli_query($koneksi, "
              SELECT ak.id AS ak_id, l.nama, l.email, ak.status
              FROM anggota_kelas ak 
              JOIN login l ON ak.user_id = l.id 
              WHERE ak.kelas_id = $detail_kelas_id AND ak.status = 'pending' 
              ORDER BY ak.id ASC
          ");
          $jumlah_undangan = mysqli_num_rows($q_undangan);
          ?>
          <div class="task-section-box">
              <div class="task-section-header">
                  <h3 style="font-size:16px; font-weight:800; color:var(--sage-900);">Antrean Permintaan Izin Masuk (<?= $jumlah_undangan ?>)</h3>
              </div>
              <ul class="student-row-list">
                  <?php if($jumlah_undangan === 0): ?>
                      <li class="student-row-item" style="justify-content:center; color:var(--sage-600);">Tidak ada permintaan masuk baru.</li>
                  <?php else: while($u = mysqli_fetch_assoc($q_undangan)): ?>
                      <li class="student-row-item">
                          <div>
                              <strong style="font-size: 14.5px; color: var(--sage-900); display:block; margin-bottom:4px;"><?= e($u['nama']) ?></strong>
                              <span style="font-size: 13px; color: var(--sage-600);"><?= e($u['email']) ?></span>
                          </div>
                          <div style="display:flex; gap:8px;">
                              <form action="guru.php?page=detail_kelas&id=<?= $detail_kelas_id ?>" method="POST">
                                  <input type="hidden" name="aksi" value="terima_izin">
                                  <input type="hidden" name="ak_id" value="<?= $u['ak_id'] ?>">
                                  <button type="submit" class="btn-primary" style="padding: 8px 16px; font-size:12px; background:var(--green-tx);"><?= svg_icon('check', 14, 2) ?> Setujui</button>
                              </form>
                              <form action="guru.php?page=detail_kelas&id=<?= $detail_kelas_id ?>" method="POST" onsubmit="return confirm('Tolak permintaan murid ini?');">
                                  <input type="hidden" name="aksi" value="tolak_izin">
                                  <input type="hidden" name="ak_id" value="<?= $u['ak_id'] ?>">
                                  <button type="submit" class="btn-primary" style="padding: 8px 16px; font-size:12px; background:var(--red-tx);"><?= svg_icon('x', 14, 2) ?> Tolak</button>
                              </form>
                          </div>
                      </li>
                  <?php endwhile; endif; ?>
              </ul>
          </div>

      <!-- TAB: DAFTAR ABSENSI KELAS (READ-ONLY GURU) -->
      <?php elseif ($tab === 'absensi'): ?>
          <?php
          $detail_absen_id = (int)($_GET['detail_absen'] ?? 0);
          ?>
          <?php if ($detail_absen_id > 0): ?>
              <?php
              $q_sesi_det = mysqli_query($koneksi, "SELECT a.*, k.nama_kelas FROM absensi a JOIN kelas k ON k.id=a.kelas_id WHERE a.id=$detail_absen_id AND a.kelas_id=$detail_kelas_id AND a.guru_id=$user_id LIMIT 1");
              $sesi_det = $q_sesi_det ? mysqli_fetch_assoc($q_sesi_det) : null;
              ?>
              <?php if (!$sesi_det): ?>
                  <div class="empty-state"><p>Sesi absensi tidak ditemukan.</p></div>
              <?php else: ?>
                  <div class="card-manage" style="padding-bottom: 24px;">
                      <a href="guru.php?page=detail_kelas&id=<?= $detail_kelas_id ?>&tab=absensi" style="display:inline-flex; align-items:center; gap:6px; color:var(--sage-600); text-decoration:none; font-weight:700; font-size:13px; margin-bottom:12px;"><?= svg_icon('arrow-left', 14, 2) ?> Kembali ke Daftar Absensi Kelas</a>
                      <h2 style="font-size:22px; margin-bottom:6px;"><?= e($sesi_det['judul_absensi']) ?></h2>
                      <p>Kelas: <strong><?= e($sesi_det['nama_kelas']) ?></strong> &nbsp;|&nbsp; Tanggal: <strong><?= date('d M Y', strtotime($sesi_det['tanggal'])) ?></strong> &nbsp;|&nbsp; Jam: <strong><?= substr($sesi_det['jam_mulai'],0,5) ?> - <?= substr($sesi_det['jam_selesai'],0,5) ?> WIB</strong></p>
                  </div>

                  <?php
                  sinkronkanOtomatisAlpha($koneksi, $detail_kelas_id);

                  $q_m_absen = mysqli_query($koneksi, "
                      SELECT l.id AS user_id, l.nama, l.nis, l.email, ah.status 
                      FROM anggota_kelas ak 
                      JOIN login l ON l.id=ak.user_id 
                      LEFT JOIN absensi_hadir ah ON ah.absensi_id=$detail_absen_id AND ah.user_id=l.id 
                      WHERE ak.kelas_id=$detail_kelas_id AND COALESCE(ak.status, 'disetujui')='disetujui' 
                      ORDER BY l.nama ASC
                  ");
                  $list_m_absen = [];
                  $rekap_st = ['hadir'=>0, 'izin'=>0, 'sakit'=>0, 'alpa'=>0, 'belum_absen'=>0];
                  $now = date('Y-m-d H:i:s');
                  $waktuSelesaiSesi = $sesi_det['tanggal'] . ' ' . $sesi_det['jam_selesai'];

                  while ($rm = mysqli_fetch_assoc($q_m_absen)) {
                      $st = strtolower(trim($rm['status'] ?? ''));
                      if (in_array($st, ['hadir','izin','sakit','alpa'], true)) {
                          $rekap_st[$st]++;
                      } else {
                          if ($waktuSelesaiSesi < $now) {
                              $rekap_st['alpa']++;
                              $rm['status'] = 'alpa';
                          } else {
                              $rekap_st['belum_absen']++;
                              $rm['status'] = '';
                          }
                      }
                      $list_m_absen[] = $rm;
                  }
                  ?>

                  <div style="display:flex; gap:12px; flex-wrap:wrap; margin-bottom:24px;">
                      <span class="badge-status badge-hijau" style="font-size:13px; padding:8px 16px;">Hadir: <?= $rekap_st['hadir'] ?></span>
                      <span class="badge-status badge-kuning" style="font-size:13px; padding:8px 16px;">Izin: <?= $rekap_st['izin'] ?></span>
                      <span class="badge-status badge-biru" style="font-size:13px; padding:8px 16px;">Sakit: <?= $rekap_st['sakit'] ?></span>
                      <span class="badge-status badge-merah" style="font-size:13px; padding:8px 16px;">Alpa: <?= $rekap_st['alpa'] ?></span>
                      <span class="badge-status badge-abu" style="font-size:13px; padding:8px 16px;">Belum Absen: <?= $rekap_st['belum_absen'] ?></span>
                  </div>

                  <div class="task-section-box">
                      <div class="task-section-header">
                          <h3 style="font-size:16px; font-weight:800; color:var(--sage-900);">Status Kehadiran Siswa (Monitoring Read-Only)</h3>
                          <span style="font-size:12px; color:var(--sage-600); font-weight:600; display:inline-flex; align-items:center; gap:6px;"><?= svg_icon('lock', 14, 2) ?> Guru tidak mengedit absen secara manual. Sistem mengunci otomatis sesuai batas waktu.</span>
                      </div>
                      <ul class="student-row-list">
                          <?php if(empty($list_m_absen)): ?>
                              <li class="student-row-item" style="justify-content:center; color:var(--sage-600);">Belum ada murid di kelas ini.</li>
                          <?php else: foreach($list_m_absen as $ma): 
                              $st_now = strtolower(trim($ma['status'] ?? ''));
                          ?>
                              <li class="student-row-item">
                                  <div>
                                      <strong style="font-size: 14.5px; color: var(--sage-900); display:block; margin-bottom:4px;"><?= e($ma['nama']) ?></strong>
                                      <span style="font-size: 13px; color: var(--sage-600);"><?= e($ma['email'] ?: '-') ?><?= !empty($ma['nis']) ? ' • NIS: '.e($ma['nis']) : '' ?></span>
                                  </div>
                                  <div>
                                      <?php if ($st_now === 'hadir'): ?>
                                          <span class="badge-status badge-hijau" style="font-size:13px;"><?= svg_icon('check-circle', 13, 2) ?> HADIR</span>
                                      <?php elseif ($st_now === 'izin'): ?>
                                          <span class="badge-status badge-kuning" style="font-size:13px;"><?= svg_icon('clock', 13, 2) ?> IZIN</span>
                                      <?php elseif ($st_now === 'sakit'): ?>
                                          <span class="badge-status badge-biru" style="font-size:13px;"><?= svg_icon('activity', 13, 2) ?> SAKIT</span>
                                      <?php elseif ($st_now === 'alpa'): ?>
                                          <span class="badge-status badge-merah" style="font-size:13px;"><?= svg_icon('x-circle', 13, 2) ?> ALPA</span>
                                      <?php else: ?>
                                          <span class="badge-status badge-abu" style="font-size:13px;"><?= svg_icon('hourglass', 13, 2) ?> BELUM ABSEN</span>
                                      <?php endif; ?>
                                  </div>
                              </li>
                          <?php endforeach; endif; ?>
                      </ul>
                  </div>
              <?php endif; ?>

          <?php else: ?>
              <div class="card-manage" style="margin-bottom:24px;">
                  <h3 style="font-size:18px; font-weight:800; color:var(--sage-800); margin-bottom:12px;">+ Buka Sesi Absensi Kelas Ini</h3>
                  <form action="guru.php?page=detail_kelas&id=<?= $detail_kelas_id ?>&tab=absensi" method="POST">
                      <input type="hidden" name="aksi" value="buat_absen">
                      <input type="hidden" name="kelas_id" value="<?= $detail_kelas_id ?>">
                      <input type="hidden" name="redirect_url" value="guru.php?page=detail_kelas&id=<?= $detail_kelas_id ?>&tab=absensi">
                      <div class="form-grid">
                          <div>
                              <label class="form-label">Judul Sesi Absensi</label>
                              <input type="text" name="judul_absensi" class="input-elegant" placeholder="CONTOH: ABSENSI PERTEMUAN KELAS" style="text-transform: uppercase;" required>
                          </div>
                          <div>
                              <label class="form-label">Tanggal Pelaksanaan</label>
                              <input type="date" name="tanggal" class="input-elegant" value="<?= date('Y-m-d') ?>" required>
                          </div>
                      </div>
                      <div class="form-grid">
                          <div>
                              <label class="form-label">Jam Mulai</label>
                              <input type="time" name="jam_mulai" class="input-elegant" value="<?= date('H:i') ?>" required>
                          </div>
                          <div>
                              <label class="form-label">Jam Selesai (Batas Pengisian Siswa)</label>
                              <input type="time" name="jam_selesai" class="input-elegant" required>
                          </div>
                      </div>
                      <button type="submit" class="btn-primary">+ Buka Sesi Absensi Baru</button>
                  </form>
              </div>

              <?php
              $q_absen_kls = mysqli_query($koneksi, "
                  SELECT a.id, a.judul_absensi, a.tanggal, a.jam_mulai, a.jam_selesai, 
                  (SELECT COUNT(*) FROM anggota_kelas ak WHERE ak.kelas_id=a.kelas_id AND COALESCE(ak.status, 'disetujui') = 'disetujui') AS total_murid,
                  (SELECT COUNT(*) FROM absensi_hadir ah WHERE ah.absensi_id=a.id AND ah.status='hadir') AS total_hadir
                  FROM absensi a 
                  WHERE a.kelas_id=$detail_kelas_id AND a.guru_id=$user_id 
                  ORDER BY a.id DESC
              ");
              $list_absen_kls = [];
              if($q_absen_kls) { while ($ra = mysqli_fetch_assoc($q_absen_kls)) $list_absen_kls[] = $ra; }
              ?>
              
              <h3 class="section-title">Riwayat Sesi Absensi Kelas Ini</h3>
              <?php if(empty($list_absen_kls)): ?>
                  <div class="empty-state"><p>Belum ada sesi absensi untuk kelas ini.</p></div>
              <?php else: ?>
                  <div class="class-grid">
                      <?php foreach ($list_absen_kls as $ab): ?>
                      <div class="class-card">
                          <h4 style="font-size:16px; font-weight:800; color:var(--sage-800); margin-bottom:6px;"><?= e($ab['judul_absensi']) ?></h4>
                          <p style="display:flex; align-items:center; gap:6px; font-size:13px; color:var(--sage-600); font-weight:600; margin-bottom:4px;"><?= svg_icon('calendar', 14, 2) ?> Tanggal: <?= date('d M Y', strtotime($ab['tanggal'])) ?></p>
                          <p style="display:flex; align-items:center; gap:6px; font-size:13px; color:var(--sage-600); font-weight:600; margin-bottom:4px;"><?= svg_icon('clock', 14, 2) ?> Jam: <?= substr($ab['jam_mulai'],0,5) ?> - <?= substr($ab['jam_selesai'],0,5) ?> WIB</p>
                          <p style="display:flex; align-items:center; gap:6px; font-size:13px; color:var(--sage-600); font-weight:600; margin-bottom:20px;"><?= svg_icon('users', 14, 2) ?> Hadir: <strong><?= (int)$ab['total_hadir'] ?>/<?= (int)$ab['total_murid'] ?></strong> Murid</p>
                          
                          <div style="display:flex; flex-direction:column; gap:8px; margin-top:auto;">
                              <a href="guru.php?page=detail_kelas&id=<?= $detail_kelas_id ?>&tab=absensi&detail_absen=<?= (int)$ab['id'] ?>" class="btn-primary" style="font-size:12px; padding:10px 14px; text-decoration:none;">
                                  <?= svg_icon('search', 15, 2) ?> Pantau Kehadiran (Read-Only)
                              </a>
                              <form method="POST" onsubmit="return confirm('Hapus sesi absensi ini?')">
                                  <input type="hidden" name="aksi" value="hapus_absen">
                                  <input type="hidden" name="absen_id" value="<?= (int)$ab['id'] ?>">
                                  <input type="hidden" name="redirect_url" value="guru.php?page=detail_kelas&id=<?= $detail_kelas_id ?>&tab=absensi">
                                  <button type="submit" class="btn-hapus" style="width:100%;">Hapus Sesi</button>
                              </form>
                          </div>
                      </div>
                      <?php endforeach; ?>
                  </div>
              <?php endif; ?>
          <?php endif; ?>
      <?php endif; ?>

    <?php endif; ?>

  <!-- ================= HALAMAN PROFIL MURID ================= -->
  <?php elseif ($page === 'profil_murid'): ?>
    <?php
      $murid_id = (int)($_GET['id'] ?? 0);
      $kelas_back_id = (int)($_GET['kelas_id'] ?? 0);
      $qm = mysqli_query($koneksi, "SELECT id, nama, email, username, nis, foto FROM login WHERE id = $murid_id AND jenis = 'murid' LIMIT 1");
      $data_murid = $qm ? mysqli_fetch_assoc($qm) : null;

      $bio = ['gabung' => null, 'tugas' => 0, 'absen' => 0, 'sesi' => 0, 'quiz' => 0, 'rata' => null, 'terbaik' => null];
      if ($data_murid) {
          $kid = (int)$kelas_back_id;
          $qj = mysqli_query($koneksi, "SELECT joined_at FROM anggota_kelas WHERE user_id=$murid_id".($kid>0 ? " AND kelas_id=$kid" : "")." ORDER BY joined_at DESC LIMIT 1");
          if ($qj && ($rj = mysqli_fetch_assoc($qj))) $bio['gabung'] = $rj['joined_at'];

          $qt = mysqli_query($koneksi, "SELECT COUNT(*) c FROM pengumpulan_tugas pt".($kid>0 ? " JOIN tugas t ON t.id=pt.tugas_id" : "")." WHERE pt.user_id=$murid_id".($kid>0 ? " AND t.kelas_id=$kid" : ""));
          if ($qt && ($rt = mysqli_fetch_assoc($qt))) $bio['tugas'] = (int)$rt['c'];

          $qa0 = mysqli_query($koneksi, "SELECT COUNT(*) c FROM absensi".($kid>0 ? " WHERE kelas_id=$kid" : ""));
          if ($qa0 && ($ra0 = mysqli_fetch_assoc($qa0))) $bio['sesi'] = (int)$ra0['c'];
          $qa1 = mysqli_query($koneksi, "SELECT COUNT(*) c FROM absensi_hadir ah".($kid>0 ? " JOIN absensi a ON a.id=ah.absensi_id" : "")." WHERE ah.user_id=$murid_id AND ah.status='hadir'".($kid>0 ? " AND a.kelas_id=$kid" : ""));
          if ($qa1 && ($ra1 = mysqli_fetch_assoc($qa1))) $bio['absen'] = (int)$ra1['c'];

          $qq0 = mysqli_query($koneksi, "SELECT COUNT(*) n, AVG(qh.skor) rata, MAX(qh.skor) terbaik FROM quiz_hasil qh".($kid>0 ? " JOIN quiz q ON q.id=qh.quiz_id" : "")." WHERE qh.user_id=$murid_id".($kid>0 ? " AND q.kelas_id=$kid" : ""));
          if ($qq0 && ($rq0 = mysqli_fetch_assoc($qq0))) {
              $bio['quiz'] = (int)$rq0['n'];
              $bio['rata'] = $rq0['rata'] !== null ? (int)round((float)$rq0['rata']) : null;
              $bio['terbaik'] = $rq0['terbaik'] !== null ? (int)$rq0['terbaik'] : null;
          }
      }
    ?>
    
    <?php if (!$data_murid): ?>
      <div class="empty-state"><p>Data murid tidak ditemukan.</p></div>
    <?php else: ?>
      <div class="card-manage" style="margin-bottom: 24px;">
        <a href="<?= $kelas_back_id > 0 ? 'guru.php?page=detail_kelas&id='.($kelas_back_id).'&tab=murid' : 'guru.php?page=kelas' ?>" style="display:inline-flex; align-items:center; gap:6px; color:var(--sage-600); text-decoration:none; font-weight:700; font-size:13px; margin-bottom:12px;"><?= svg_icon('arrow-left', 14, 2) ?> Kembali ke Daftar Murid</a>
        <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:22px; flex-wrap:wrap;">
          <div style="display:flex; gap:18px; align-items:center; flex-wrap:wrap;">
            <?php $fotoMuridPath = !empty($data_murid['foto']) ? __DIR__ . '/' . $data_murid['foto'] : ''; ?>
            <?php if ($fotoMuridPath && is_file($fotoMuridPath)): ?>
              <img src="<?= e($data_murid['foto']) ?>" alt="Foto <?= e($data_murid['nama']) ?>" style="width:74px; height:74px; border-radius:20px; object-fit:cover; border:1px solid var(--sage-100);">
            <?php else: ?>
              <div style="width:74px; height:74px; border-radius:20px; background:var(--nav-yellow); display:flex; align-items:center; justify-content:center; font-size:26px; font-weight:800; color:var(--sage-800);"><?= e(inisial_nama($data_murid['nama'])) ?></div>
            <?php endif; ?>
            <div>
              <h2 style="margin-bottom:10px;">Biodata Murid: <?= e($data_murid['nama']) ?></h2>
              <p style="margin-top:2px;"><strong>NIS:</strong> <?= e($data_murid['nis'] ?: '-') ?></p>
              <p style="margin-top:4px;"><strong>Username:</strong> <?= e($data_murid['username']) ?></p>
              <p style="margin-top:4px;"><strong>Email:</strong> <?= e($data_murid['email'] ?: '-') ?></p>
              <?php if (!empty($bio['gabung'])): ?><p style="margin-top:4px;"><strong>Bergabung:</strong> <?= e(tanggal_id($bio['gabung'])) ?></p><?php endif; ?>
            </div>
          </div>
          <div style="display:grid; grid-template-columns:repeat(2,150px); gap:10px;">
            <div style="background:var(--sage-50); border:1px solid var(--sage-100); border-radius:var(--radius-md); padding:14px 16px;">
              <div style="font-size:22px; font-weight:800; color:var(--sage-800);"><?= (int)$bio['tugas'] ?></div>
              <div style="font-size:11.5px; color:var(--sage-600); font-weight:600;">Tugas Dikumpul</div>
            </div>
            <div style="background:var(--sage-50); border:1px solid var(--sage-100); border-radius:var(--radius-md); padding:14px 16px;">
              <div style="font-size:22px; font-weight:800; color:var(--sage-800);"><?= (int)$bio['absen'] ?>/<?= (int)$bio['sesi'] ?></div>
              <div style="font-size:11.5px; color:var(--sage-600); font-weight:600;">Kehadiran (Hadir/Sesi)</div>
            </div>
            <div style="background:var(--sage-50); border:1px solid var(--sage-100); border-radius:var(--radius-md); padding:14px 16px;">
              <div style="font-size:22px; font-weight:800; color:var(--sage-800);"><?= (int)$bio['quiz'] ?></div>
              <div style="font-size:11.5px; color:var(--sage-600); font-weight:600;">Quiz Dikerjakan</div>
            </div>
            <div style="background:var(--sage-50); border:1px solid var(--sage-100); border-radius:var(--radius-md); padding:14px 16px;">
              <div style="font-size:22px; font-weight:800; color:var(--sage-800);"><?= $bio['rata'] !== null ? (int)$bio['rata'] : '-' ?></div>
              <div style="font-size:11.5px; color:var(--sage-600); font-weight:600;">Rata-rata Skor<?= $bio['terbaik'] !== null ? ' (Tinggi: '.(int)$bio['terbaik'].')' : '' ?></div>
            </div>
          </div>
        </div>
      </div>

      <div class="card-manage" style="margin-top: 24px;">
        <h3 class="section-title">Lapor Waka (Terkait Murid Ini)</h3>
        
        <form action="guru.php" method="POST">
          <input type="hidden" name="aksi" value="report_murid">
          <input type="hidden" name="murid_id" value="<?= $murid_id ?>">
          <input type="hidden" name="kelas_id" value="<?= $kelas_back_id ?>">
          
          <div style="margin-bottom: 16px;">
            <label class="form-label">Alasan Pelaporan / Catatan Khusus</label>
            <textarea name="alasan" class="input-elegant" style="min-height: 100px; resize: vertical;" required placeholder="Jelaskan alasan pelaporan secara detail..."></textarea>
          </div>
          
          <button type="submit" class="btn-primary" onclick="return confirm('Apakah Anda yakin ingin melaporkan murid ini?');">Kirim Report Murid</button>
        </form>
      </div>

      <?php
      $qr = mysqli_query($koneksi, "SELECT * FROM report_murid WHERE murid_id = $murid_id AND guru_id = $user_id ORDER BY tanggal DESC");
      if ($qr && mysqli_num_rows($qr) > 0):
      ?>
      <h3 class="section-title" style="margin-top: 32px;">Riwayat Report Anda untuk Murid Ini</h3>
      <div style="display:grid; gap:14px;">
          <?php while ($rep = mysqli_fetch_assoc($qr)): ?>
          <div style="background: var(--bg-card); border: 1px solid var(--sage-100); border-radius: 12px; padding: 16px; box-shadow: var(--shadow-sm);">
              <p style="display:flex; align-items:center; gap:6px; font-size: 12px; color: var(--sage-500); margin-bottom: 8px; font-weight: 700;">
                <?= svg_icon('calendar', 14, 2) ?> Dilaporkan pada: <?= date('d M Y, H:i', strtotime($rep['tanggal'])) ?>
              </p>
              <p style="font-size: 14px; color: var(--sage-800); line-height: 1.5; margin: 0; padding: 12px; background: var(--sage-body); border-radius: 8px; border-left: 3px solid var(--sage-300);"><?= nl2br(e($rep['alasan'])) ?></p>
          </div>
          <?php endwhile; ?>
      </div>
      <?php endif; ?>
      
    <?php endif; ?>

  <!-- ================= HALAMAN MENU BARU: LAPOR WAKA ================= -->
  <?php elseif ($page === 'lapor_waka'): ?>
    <?php
    $tab_lapor = ($_GET['tab'] ?? '') === 'pribadi' ? 'pribadi' : 'murid';

    $q_all_murid = mysqli_query($koneksi, "SELECT id, nama, nis, jurusan FROM login WHERE jenis = 'murid' ORDER BY nama ASC");
    $list_all_murid = [];
    if ($q_all_murid) { while ($m = mysqli_fetch_assoc($q_all_murid)) { $list_all_murid[] = $m; } }
    $murid_json = array_map(function ($m) {
        return ['nama' => (string)$m['nama'], 'nis' => (string)($m['nis'] ?? ''), 'jurusan' => (string)($m['jurusan'] ?? '')];
    }, $list_all_murid);

    $q_jml_murid = mysqli_query($koneksi, "SELECT COUNT(*) AS c FROM report_murid WHERE guru_id = $user_id");
    $jml_lapor_murid = $q_jml_murid ? (int)mysqli_fetch_assoc($q_jml_murid)['c'] : 0;
    $q_jml_pribadi = mysqli_query($koneksi, "SELECT COUNT(*) AS c FROM report_guru WHERE guru_id = $user_id");
    $jml_lapor_pribadi = $q_jml_pribadi ? (int)mysqli_fetch_assoc($q_jml_pribadi)['c'] : 0;
    $total_laporan = $jml_lapor_murid + $jml_lapor_pribadi;
    ?>

    <div class="lapor-hero">
        <div class="lapor-hero-mark"><?= svg_icon('flag', 160, 1.2) ?></div>
        <div class="lapor-hero-top">
            <span class="lapor-eyebrow"><?= svg_icon('shield', 14, 2) ?> Pusat Pelaporan</span>
            <span class="lapor-status-chip">Waka Kesiswaan</span>
        </div>
        <div class="lapor-hero-content">
            <h1>Lapor Waka</h1>
            <p>Sampaikan laporan masalah murid atau keluhan pribadi Anda langsung ke Waka. Tulis dengan jelas agar laporan bisa segera ditindaklanjuti.</p>
            <div class="lapor-hero-meta">
                <span class="lapor-meta-item"><?= svg_icon('shield', 14, 2) ?> Laporan bersifat rahasia</span>
                <span class="lapor-meta-item"><?= svg_icon('send', 14, 2) ?> Langsung diterima Waka</span>
            </div>
        </div>
    </div>

    <div class="lapor-stats">
        <div class="lapor-stat">
            <div class="lapor-stat-icon dark"><?= svg_icon('clipboard', 22, 2) ?></div>
            <div><h3><?= $jml_lapor_murid ?></h3><p>Laporan Murid</p></div>
        </div>
        <div class="lapor-stat">
            <div class="lapor-stat-icon"><?= svg_icon('message', 22, 2) ?></div>
            <div><h3><?= $jml_lapor_pribadi ?></h3><p>Keluhan Pribadi</p></div>
        </div>
        <div class="lapor-stat">
            <div class="lapor-stat-icon green"><?= svg_icon('inbox', 22, 2) ?></div>
            <div><h3><?= $total_laporan ?></h3><p>Total Laporan Terkirim</p></div>
        </div>
    </div>

    <div class="sub-nav-wrapper lapor-tabs">
        <a href="guru.php?page=lapor_waka&tab=murid" class="btn-sub-nav <?= $tab_lapor === 'murid' ? 'active' : '' ?>">
            <?= svg_icon('graduation', 16, 2) ?> Laporan Murid
            <span class="lapor-tab-count"><?= $jml_lapor_murid ?></span>
        </a>
        <a href="guru.php?page=lapor_waka&tab=pribadi" class="btn-sub-nav <?= $tab_lapor === 'pribadi' ? 'active' : '' ?>">
            <?= svg_icon('message', 16, 2) ?> Laporan Pribadi Guru
            <span class="lapor-tab-count"><?= $jml_lapor_pribadi ?></span>
        </a>
    </div>

    <!-- TAB 1: LAPORAN MURID -->
    <?php if ($tab_lapor === 'murid'): ?>
        <?php
        $q_riwayat_report = mysqli_query($koneksi, "SELECT r.id, r.tanggal, r.alasan, m.nama AS nama_murid FROM report_murid r JOIN login m ON r.murid_id = m.id WHERE r.guru_id = $user_id ORDER BY r.tanggal DESC");
        ?>

        <div class="lapor-panel">
            <div class="lapor-panel-head">
                <div>
                    <span class="lapor-eyebrow dark"><?= svg_icon('flag', 14, 2) ?> Laporan Murid</span>
                    <h2>Form Laporan Masalah Murid</h2>
                    <p>Ketik nama murid, lalu jelaskan masalah yang perlu ditangani Waka.</p>
                </div>
                <span class="lapor-count"><?= $jml_lapor_murid ?> Terkirim</span>
            </div>
            <form action="guru.php" method="POST" class="lapor-form">
                <input type="hidden" name="aksi" value="lapor_waka_general">

                <div class="lapor-field">
                    <label class="form-label" for="namaMurid">Nama Murid</label>
                    <div class="lapor-input-wrap">
                        <?= svg_icon('search', 18, 2) ?>
                        <input type="text" id="namaMurid" name="nama_murid" class="input-elegant" list="daftarMurid" placeholder="Ketik nama murid, misal: Dion Rafael" autocomplete="off" required>
                    </div>
                    <datalist id="daftarMurid">
                        <?php foreach ($list_all_murid as $murid): ?>
                            <?php
                            $label_murid = [];
                            if (!empty($murid['nis'])) $label_murid[] = 'NIS ' . $murid['nis'];
                            if (!empty($murid['jurusan'])) $label_murid[] = $murid['jurusan'];
                            ?>
                            <option value="<?= e($murid['nama']) ?>"><?= e(implode(' · ', $label_murid)) ?></option>
                        <?php endforeach; ?>
                    </datalist>
                    <p class="lapor-hint">Ketik nama murid; saran nama akan muncul otomatis. Pastikan nama sama dengan data murid.</p>
                    <p class="lapor-match" id="muridMatch" aria-live="polite"></p>
                </div>

                <div class="lapor-field">
                    <label class="form-label" for="alasanMurid">Penjelasan Detail Masalah</label>
                    <textarea id="alasanMurid" name="alasan" class="input-elegant" required placeholder="Tulis kronologi atau detail masalah murid di sini..."></textarea>
                </div>

                <div class="lapor-note">
                    <?= svg_icon('shield', 16, 2) ?>
                    <span>Laporan hanya bisa dibaca oleh Waka dan tidak ditampilkan di halaman murid.</span>
                </div>

                <button type="submit" class="btn-primary lapor-submit" onclick="return confirm('Kirim laporan murid ini ke Waka?');">
                    <?= svg_icon('send', 17, 2) ?> Kirim Laporan Murid
                </button>
            </form>
        </div>

        <script>
        (function () {
            var input = document.getElementById('namaMurid');
            var petunjuk = document.getElementById('muridMatch');
            var daftar = <?= json_encode($murid_json, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
            if (!input || !petunjuk || !daftar.length) return;
            var peta = {};
            daftar.forEach(function (m) { peta[m.nama.toLowerCase()] = m; });

            function cekNama(tampilkanPeringatan) {
                var nilai = input.value.trim();
                if (nilai === '') {
                    petunjuk.textContent = '';
                    petunjuk.className = 'lapor-match';
                    return;
                }
                var cocok = peta[nilai.toLowerCase()];
                if (cocok) {
                    petunjuk.textContent = 'Ditemukan: ' + cocok.nama + (cocok.nis ? ' · NIS ' + cocok.nis : '') + (cocok.jurusan ? ' · ' + cocok.jurusan : '');
                    petunjuk.className = 'lapor-match is-ok';
                } else if (tampilkanPeringatan) {
                    petunjuk.textContent = 'Nama belum cocok. Pilih salah satu saran nama yang muncul.';
                    petunjuk.className = 'lapor-match is-warn';
                } else {
                    petunjuk.textContent = '';
                    petunjuk.className = 'lapor-match';
                }
            }

            input.addEventListener('input', function () { cekNama(false); });
            input.addEventListener('change', function () { cekNama(true); });
            input.addEventListener('blur', function () { cekNama(true); });
        })();
        </script>

        <div class="lapor-panel">
            <div class="lapor-panel-head">
                <div>
                    <span class="lapor-eyebrow dark"><?= svg_icon('clock', 14, 2) ?> Riwayat</span>
                    <h2>Riwayat Laporan Murid</h2>
                    <p>Laporan masalah murid yang pernah Anda kirimkan ke Waka.</p>
                </div>
                <span class="lapor-count"><?= $jml_lapor_murid ?> Laporan</span>
            </div>
            <?php if (!$q_riwayat_report || mysqli_num_rows($q_riwayat_report) === 0): ?>
                <div class="lapor-empty">
                    <?= svg_icon('inbox', 42, 1.5) ?>
                    <p>Belum ada laporan murid yang dikirim.</p>
                </div>
            <?php else: ?>
                <div class="lapor-history">
                    <?php while ($rep = mysqli_fetch_assoc($q_riwayat_report)): ?>
                        <article class="lapor-history-item">
                            <div class="lapor-history-main">
                                <h3 class="lapor-history-title">
                                    <span class="lapor-history-icon"><?= svg_icon('user', 17, 2) ?></span>
                                    <?= e($rep['nama_murid']) ?>
                                </h3>
                                <span class="lapor-history-date"><?= svg_icon('calendar', 13, 2) ?> <?= tanggal_id($rep['tanggal'], true) ?></span>
                                <p class="lapor-history-text"><?= nl2br(e($rep['alasan'])) ?></p>
                            </div>
                            <form action="guru.php" method="POST" onsubmit="return confirm('Tarik/hapus laporan ini?');">
                                <input type="hidden" name="aksi" value="hapus_report">
                                <input type="hidden" name="report_id" value="<?= (int)$rep['id'] ?>">
                                <button type="submit" class="btn-hapus"><?= svg_icon('trash', 14, 2) ?> Tarik Laporan</button>
                            </form>
                        </article>
                    <?php endwhile; ?>
                </div>
            <?php endif; ?>
        </div>

    <!-- TAB 2: LAPORAN PRIBADI GURU -->
    <?php else: ?>
        <?php
        $q_riwayat_pribadi = mysqli_query($koneksi, "SELECT * FROM report_guru WHERE guru_id = $user_id ORDER BY tanggal DESC");
        ?>

        <div class="lapor-panel">
            <div class="lapor-panel-head">
                <div>
                    <span class="lapor-eyebrow dark"><?= svg_icon('message', 14, 2) ?> Keluhan Pribadi</span>
                    <h2>Form Keluhan / Saran Guru</h2>
                    <p>Tuliskan kendala, saran, atau keluhan pribadi Anda untuk Waka.</p>
                </div>
                <span class="lapor-count"><?= $jml_lapor_pribadi ?> Terkirim</span>
            </div>
            <form action="guru.php" method="POST" class="lapor-form">
                <input type="hidden" name="aksi" value="lapor_waka_pribadi">

                <div class="lapor-field">
                    <label class="form-label" for="alasanPribadi">Penjelasan Keluhan Anda</label>
                    <textarea id="alasanPribadi" name="alasan" class="input-elegant" required placeholder="Tulis masukan, kendala fasilitas, masalah jam mengajar, atau keluhan pribadi Anda ke Waka di sini..."></textarea>
                </div>

                <div class="lapor-note">
                    <?= svg_icon('shield', 16, 2) ?>
                    <span>Keluhan pribadi hanya bisa dibaca oleh Waka dan tidak ditampilkan ke murid.</span>
                </div>

                <button type="submit" class="btn-primary lapor-submit" onclick="return confirm('Kirim keluhan ini ke Waka?');">
                    <?= svg_icon('send', 17, 2) ?> Kirim Keluhan ke Waka
                </button>
            </form>
        </div>

        <div class="lapor-panel">
            <div class="lapor-panel-head">
                <div>
                    <span class="lapor-eyebrow dark"><?= svg_icon('clock', 14, 2) ?> Riwayat</span>
                    <h2>Riwayat Keluhan Pribadi</h2>
                    <p>Keluhan pribadi yang pernah Anda kirimkan ke Waka.</p>
                </div>
                <span class="lapor-count"><?= $jml_lapor_pribadi ?> Keluhan</span>
            </div>
            <?php if (!$q_riwayat_pribadi || mysqli_num_rows($q_riwayat_pribadi) === 0): ?>
                <div class="lapor-empty">
                    <?= svg_icon('inbox', 42, 1.5) ?>
                    <p>Belum ada keluhan pribadi yang dikirim.</p>
                </div>
            <?php else: ?>
                <div class="lapor-history">
                    <?php while ($rep = mysqli_fetch_assoc($q_riwayat_pribadi)): ?>
                        <article class="lapor-history-item">
                            <div class="lapor-history-main">
                                <h3 class="lapor-history-title">
                                    <span class="lapor-history-icon"><?= svg_icon('message', 17, 2) ?></span>
                                    Keluhan Pribadi
                                </h3>
                                <span class="lapor-history-date"><?= svg_icon('calendar', 13, 2) ?> <?= tanggal_id($rep['tanggal'], true) ?></span>
                                <p class="lapor-history-text"><?= nl2br(e($rep['alasan'])) ?></p>
                            </div>
                            <form action="guru.php" method="POST" onsubmit="return confirm('Tarik protes ini?');">
                                <input type="hidden" name="aksi" value="hapus_report_pribadi">
                                <input type="hidden" name="report_id" value="<?= (int)$rep['id'] ?>">
                                <button type="submit" class="btn-hapus"><?= svg_icon('trash', 14, 2) ?> Tarik Keluhan</button>
                            </form>
                        </article>
                    <?php endwhile; ?>
                </div>
            <?php endif; ?>
        </div>

    <?php endif; ?>

  <!-- ================= HALAMAN ABSENSI ================= -->
  <?php elseif ($page === 'absensi'): ?>
    <?php
    $detail_absen_id = (int)($_GET['detail'] ?? 0);
    ?>

    <?php if ($detail_absen_id > 0): ?>
        <?php
        $q_sesi_det = mysqli_query($koneksi, "SELECT a.*, k.nama_kelas FROM absensi a JOIN kelas k ON k.id=a.kelas_id WHERE a.id=$detail_absen_id AND a.guru_id=$user_id LIMIT 1");
        $sesi_det = $q_sesi_det ? mysqli_fetch_assoc($q_sesi_det) : null;
        ?>
        <?php if (!$sesi_det): ?>
            <div class="empty-state"><p>Sesi absensi tidak ditemukan atau Anda tidak memiliki akses.</p></div>
        <?php else: ?>
            <div class="lapor-hero">
                <div class="lapor-hero-mark"><?= svg_icon('calendar', 160, 1.2) ?></div>
                <div class="lapor-hero-top">
                    <span class="lapor-eyebrow"><?= svg_icon('calendar', 14, 2) ?> Monitoring Kehadiran</span>
                    <span class="lapor-status-chip">Read-Only</span>
                </div>
                <div class="lapor-hero-content">
                    <h1><?= e($sesi_det['judul_absensi']) ?></h1>
                    <p>Pantau kehadiran murid pada sesi ini. Status dikunci otomatis oleh sistem sesuai batas waktu absensi.</p>
                    <div class="lapor-hero-meta">
                        <span class="lapor-meta-item"><?= svg_icon('book', 14, 2) ?> <strong><?= e($sesi_det['nama_kelas']) ?></strong></span>
                        <span class="lapor-meta-item"><?= svg_icon('calendar', 14, 2) ?> <strong><?= date('d M Y', strtotime($sesi_det['tanggal'])) ?></strong></span>
                        <span class="lapor-meta-item"><?= svg_icon('clock', 14, 2) ?> <strong><?= substr($sesi_det['jam_mulai'],0,5) ?> - <?= substr($sesi_det['jam_selesai'],0,5) ?> WIB</strong></span>
                    </div>
                    <div class="lapor-hero-actions">
                        <a href="guru.php?page=absensi" class="lapor-hero-ghost"><?= svg_icon('arrow-left', 16, 2) ?> Kembali ke Sesi Absensi</a>
                    </div>
                </div>
            </div>

            <?php
            $k_id = (int)$sesi_det['kelas_id'];
            sinkronkanOtomatisAlpha($koneksi, $k_id);

            $q_m_absen = mysqli_query($koneksi, "
                SELECT l.id AS user_id, l.nama, l.nis, l.email, ah.status 
                FROM anggota_kelas ak 
                JOIN login l ON l.id=ak.user_id 
                LEFT JOIN absensi_hadir ah ON ah.absensi_id=$detail_absen_id AND ah.user_id=l.id 
                WHERE ak.kelas_id=$k_id AND COALESCE(ak.status, 'disetujui')='disetujui' 
                ORDER BY l.nama ASC
            ");
            $list_m_absen = [];
            $rekap_st = ['hadir'=>0, 'izin'=>0, 'sakit'=>0, 'alpa'=>0, 'belum_absen'=>0];
            $now = date('Y-m-d H:i:s');
            $waktuSelesaiSesi = $sesi_det['tanggal'] . ' ' . $sesi_det['jam_selesai'];

            while ($rm = mysqli_fetch_assoc($q_m_absen)) {
                $st = strtolower(trim($rm['status'] ?? ''));
                if (in_array($st, ['hadir','izin','sakit','alpa'], true)) {
                    $rekap_st[$st]++;
                } else {
                    if ($waktuSelesaiSesi < $now) {
                        $rekap_st['alpa']++;
                        $rm['status'] = 'alpa';
                    } else {
                        $rekap_st['belum_absen']++;
                        $rm['status'] = '';
                    }
                }
                $list_m_absen[] = $rm;
            }
            ?>

            <div class="lapor-stats">
                <div class="lapor-stat">
                    <div class="lapor-stat-icon green"><?= svg_icon('check-circle', 22, 2) ?></div>
                    <div><h3><?= $rekap_st['hadir'] ?></h3><p>Hadir</p></div>
                </div>
                <div class="lapor-stat">
                    <div class="lapor-stat-icon"><?= svg_icon('clock', 22, 2) ?></div>
                    <div><h3><?= $rekap_st['izin'] ?></h3><p>Izin</p></div>
                </div>
                <div class="lapor-stat">
                    <div class="lapor-stat-icon"><?= svg_icon('activity', 22, 2) ?></div>
                    <div><h3><?= $rekap_st['sakit'] ?></h3><p>Sakit</p></div>
                </div>
                <div class="lapor-stat">
                    <div class="lapor-stat-icon dark"><?= svg_icon('x-circle', 22, 2) ?></div>
                    <div><h3><?= $rekap_st['alpa'] ?></h3><p>Alpa</p></div>
                </div>
                <div class="lapor-stat">
                    <div class="lapor-stat-icon"><?= svg_icon('hourglass', 22, 2) ?></div>
                    <div><h3><?= $rekap_st['belum_absen'] ?></h3><p>Belum Absen</p></div>
                </div>
            </div>

            <div class="lapor-panel">
                <div class="lapor-panel-head">
                    <div>
                        <span class="lapor-eyebrow dark"><?= svg_icon('users', 14, 2) ?> Daftar Murid</span>
                        <h2>Status Kehadiran Murid</h2>
                        <p>Monitoring read-only. Guru tidak mengedit absen secara manual karena sistem mengunci otomatis sesuai batas waktu.</p>
                    </div>
                    <span class="lapor-count"><?= count($list_m_absen) ?> Murid</span>
                </div>
                <ul class="student-row-list">
                    <?php if(empty($list_m_absen)): ?>
                        <li class="student-row-item" style="justify-content:center; color:var(--sage-600);">Belum ada murid di kelas ini.</li>
                    <?php else: foreach($list_m_absen as $ma): 
                        $st_now = strtolower(trim($ma['status'] ?? ''));
                    ?>
                        <li class="student-row-item">
                            <div>
                                <strong style="font-size: 14.5px; color: var(--sage-900); display:block; margin-bottom:4px;"><?= e($ma['nama']) ?></strong>
                                <span style="font-size: 13px; color: var(--sage-600);"><?= e($ma['email'] ?: '-') ?><?= !empty($ma['nis']) ? ' • NIS: '.e($ma['nis']) : '' ?></span>
                            </div>
                            <div>
                                <?php if ($st_now === 'hadir'): ?>
                                    <span class="badge-status badge-hijau" style="font-size:13px;"><?= svg_icon('check-circle', 13, 2) ?> HADIR</span>
                                <?php elseif ($st_now === 'izin'): ?>
                                    <span class="badge-status badge-kuning" style="font-size:13px;"><?= svg_icon('clock', 13, 2) ?> IZIN</span>
                                <?php elseif ($st_now === 'sakit'): ?>
                                    <span class="badge-status badge-biru" style="font-size:13px;"><?= svg_icon('activity', 13, 2) ?> SAKIT</span>
                                <?php elseif ($st_now === 'alpa'): ?>
                                    <span class="badge-status badge-merah" style="font-size:13px;"><?= svg_icon('x-circle', 13, 2) ?> ALPA</span>
                                <?php else: ?>
                                    <span class="badge-status badge-abu" style="font-size:13px;"><?= svg_icon('hourglass', 13, 2) ?> BELUM ABSEN</span>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; endif; ?>
                </ul>
            </div>
        <?php endif; ?>

    <?php else: ?>
        <?php
        $list_absen_sesi = [];
        $qa = mysqli_query($koneksi, "SELECT a.id, a.judul_absensi, a.tanggal, a.jam_mulai, a.jam_selesai, k.nama_kelas, 
            (SELECT COUNT(*) FROM anggota_kelas ak WHERE ak.kelas_id=a.kelas_id AND COALESCE(ak.status, 'disetujui') = 'disetujui') AS total_murid,
            (SELECT COUNT(*) FROM absensi_hadir ah WHERE ah.absensi_id=a.id AND ah.status='hadir') AS total_hadir
            FROM absensi a JOIN kelas k ON k.id=a.kelas_id WHERE a.guru_id=$user_id ORDER BY a.id DESC");
        if($qa) { while ($ra = mysqli_fetch_assoc($qa)) $list_absen_sesi[] = $ra; }

        $sesi_hari_ini_count = 0;
        $sesi_aktif_count = 0;
        $now_time = date('H:i:s');
        foreach ($list_absen_sesi as $ab_stat) {
            if ($ab_stat['tanggal'] === $tgl_hari_ini) {
                $sesi_hari_ini_count++;
                if ($now_time >= $ab_stat['jam_mulai'] && $now_time <= $ab_stat['jam_selesai']) {
                    $sesi_aktif_count++;
                }
            }
        }
        ?>

        <div class="lapor-hero">
          <div class="lapor-hero-mark"><?= svg_icon('calendar', 160, 1.2) ?></div>
          <div class="lapor-hero-top">
            <span class="lapor-eyebrow"><?= svg_icon('calendar', 14, 2) ?> Kehadiran Kelas</span>
            <span class="lapor-status-chip">Sesi Absensi</span>
          </div>
          <div class="lapor-hero-content">
            <h1>Kelola Absensi Siswa</h1>
            <p>Buka sesi absensi berbasis waktu, pantau kehadiran murid secara real-time, dan biarkan sistem mengunci status secara otomatis.</p>
            <div class="lapor-hero-meta">
              <span class="lapor-meta-item"><?= svg_icon('calendar', 14, 2) ?> <strong><?= count($list_absen_sesi) ?></strong> Total Sesi</span>
              <span class="lapor-meta-item"><?= svg_icon('clock', 14, 2) ?> <strong><?= $sesi_hari_ini_count ?></strong> Hari Ini</span>
              <span class="lapor-meta-item"><?= svg_icon('check-circle', 14, 2) ?> <strong><?= $sesi_aktif_count ?></strong> Berlangsung</span>
            </div>
            <div class="lapor-hero-actions">
              <a href="#form-absen-section" onclick="document.querySelector('[name=judul_absensi]')?.focus();" class="btn-primary"><?= svg_icon('plus', 18, 2) ?> Buka Sesi Baru</a>
              <a href="guru.php?page=rekap_absensi" class="lapor-hero-ghost"><?= svg_icon('file-text', 18, 2) ?> Lihat Rekap</a>
            </div>
          </div>
        </div>

        <div class="lapor-stats">
          <div class="lapor-stat">
            <div class="lapor-stat-icon dark"><?= svg_icon('calendar', 22, 2) ?></div>
            <div><h3><?= count($list_absen_sesi) ?></h3><p>Total Sesi Absensi</p></div>
          </div>
          <div class="lapor-stat">
            <div class="lapor-stat-icon"><?= svg_icon('clock', 22, 2) ?></div>
            <div><h3><?= $sesi_hari_ini_count ?></h3><p>Sesi Hari Ini</p></div>
          </div>
          <div class="lapor-stat">
            <div class="lapor-stat-icon green"><?= svg_icon('check-circle', 22, 2) ?></div>
            <div><h3><?= $sesi_aktif_count ?></h3><p>Sedang Berlangsung</p></div>
          </div>
          <div class="lapor-stat">
            <div class="lapor-stat-icon"><?= svg_icon('lock', 22, 2) ?></div>
            <div><h3>Auto</h3><p>Alpha Terkunci Otomatis</p></div>
          </div>
        </div>

        <div class="lapor-panel" id="form-absen-section">
          <div class="lapor-panel-head">
            <div>
              <span class="lapor-eyebrow dark"><?= svg_icon('plus', 14, 2) ?> Sesi Baru</span>
              <h2>Buka Sesi Absensi Berbasis Waktu</h2>
              <p>Tentukan kelas, tanggal, dan rentang jam. Murid hanya bisa absen selama sesi berlangsung.</p>
            </div>
            <span class="lapor-count"><?= count($list_kelas) ?> Kelas Tersedia</span>
          </div>
          <form action="guru.php?page=absensi" method="POST" style="margin-top: 4px;">
            <input type="hidden" name="aksi" value="buat_absen">
            <div class="form-grid">
              <div>
                <label class="form-label">Judul Sesi Absensi</label>
                <input type="text" name="judul_absensi" class="input-elegant" placeholder="CONTOH: PERTEMUAN 1 - JARINGAN DASAR" style="text-transform: uppercase;" required>
              </div>
              <div>
                <label class="form-label">Pilih Kelas</label>
                <select name="kelas_id" class="input-elegant" required style="cursor:pointer;">
                  <option value="" disabled selected>-- Tentukan Kelas --</option>
                  <?php foreach ($list_kelas as $kls): ?>
                    <option value="<?= (int)$kls['id_kelas'] ?>"><?= e($kls['nama_kelas']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>
            
            <div class="form-grid">
              <div>
                <label class="form-label">Tanggal Pelaksanaan</label>
                <input type="date" name="tanggal" class="input-elegant" value="<?= date('Y-m-d') ?>" required>
              </div>
              <div>
                <label class="form-label">Jam Mulai</label>
                <input type="time" name="jam_mulai" class="input-elegant" value="<?= date('H:i') ?>" required>
              </div>
              <div>
                <label class="form-label">Jam Selesai (Batas Absen Siswa)</label>
                <input type="time" name="jam_selesai" class="input-elegant" required>
              </div>
            </div>

            <button type="submit" class="btn-primary" style="margin-top: 12px;">+ Buka Sesi Absensi</button>
          </form>
        </div>

        <div class="lapor-panel">
          <div class="lapor-panel-head">
            <div>
              <span class="lapor-eyebrow dark"><?= svg_icon('clock', 14, 2) ?> Riwayat</span>
              <h2>Riwayat Sesi Absensi</h2>
              <p>Semua sesi absensi yang pernah Anda buka beserta status dan rekap kehadirannya.</p>
            </div>
            <span class="lapor-count"><?= count($list_absen_sesi) ?> Sesi</span>
          </div>

        <?php if(empty($list_absen_sesi)): ?>
          <div class="lapor-empty">
            <?= svg_icon('calendar', 42, 1.5) ?>
            <p>Belum ada sesi absensi yang dibuka.</p>
          </div>
        <?php else: ?>
          <div class="lapor-history">
            <?php foreach ($list_absen_sesi as $ab): 
              $is_today = ($ab['tanggal'] === $tgl_hari_ini);
              $is_active = ($is_today && $now_time >= $ab['jam_mulai'] && $now_time <= $ab['jam_selesai']);
              $is_expired = ($ab['tanggal'] < $tgl_hari_ini || ($is_today && $now_time > $ab['jam_selesai']));
            ?>
            <article class="lapor-history-item">
              <div class="lapor-history-main">
                <h3 class="lapor-history-title">
                  <span class="lapor-history-icon"><?= svg_icon('calendar', 17, 2) ?></span>
                  <?= e($ab['judul_absensi']) ?>
                </h3>
                <div class="lapor-fact-row">
                  <span class="lapor-fact"><?= svg_icon('book', 13, 2) ?> <?= e($ab['nama_kelas']) ?></span>
                  <span class="lapor-fact"><?= svg_icon('calendar', 13, 2) ?> <?= date('d M Y', strtotime($ab['tanggal'])) ?></span>
                  <span class="lapor-fact"><?= svg_icon('clock', 13, 2) ?> <?= substr($ab['jam_mulai'],0,5) ?> - <?= substr($ab['jam_selesai'],0,5) ?> WIB</span>
                  <span class="lapor-fact"><?= svg_icon('users', 13, 2) ?> Hadir <strong><?= (int)$ab['total_hadir'] ?>/<?= (int)$ab['total_murid'] ?></strong></span>
                  <?php if ($is_active): ?>
                    <span class="badge-status badge-hijau">Sedang Berlangsung</span>
                  <?php elseif ($is_expired): ?>
                    <span class="badge-status badge-abu">Selesai / Terkunci</span>
                  <?php else: ?>
                    <span class="badge-status badge-kuning">Belum Dimulai</span>
                  <?php endif; ?>
                </div>
              </div>

              <div class="lapor-history-actions">
                <a href="guru.php?page=absensi&detail=<?= (int)$ab['id'] ?>" class="lapor-item-btn">
                  <?= svg_icon('search', 15, 2) ?> Pantau Kehadiran
                </a>
                <form method="POST" onsubmit="return confirm('Apakah Anda yakin ingin menghapus sesi absensi ini?')">
                  <input type="hidden" name="aksi" value="hapus_absen">
                  <input type="hidden" name="absen_id" value="<?= (int)$ab['id'] ?>">
                  <button type="submit" class="btn-hapus"><?= svg_icon('trash', 14, 2) ?> Hapus Sesi</button>
                </form>
              </div>
            </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        </div>
    <?php endif; ?>

  <!-- ================= HALAMAN REKAP ABSENSI (DESAIN DISESUAIKAN) ================= -->
  <?php elseif ($page === 'rekap_absensi'): ?>
    <?php
      $kelas_rekap_id = (int)($_GET['kelas_id'] ?? ($list_kelas[0]['id_kelas'] ?? 0));
      $periode_rekap = ($_GET['periode'] ?? 'bulanan') === 'mingguan' ? 'mingguan' : 'bulanan';
      $tanggal_ref_rekap = $_GET['tanggal_ref'] ?? date('Y-m-d');
      if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal_ref_rekap)) $tanggal_ref_rekap = date('Y-m-d');
      [$mulai_rekap, $akhir_rekap] = rekapRentangTanggal($periode_rekap, $tanggal_ref_rekap);
      [$kelas_rekap, $data_rekap, $jumlah_sesi_rekap] = rekapAmbilData($koneksi, $user_id, $kelas_rekap_id, $mulai_rekap, $akhir_rekap);
      $query_rekap_base = 'guru.php?page=rekap_absensi&kelas_id='.(int)$kelas_rekap_id.'&periode='.urlencode($periode_rekap).'&tanggal_ref='.urlencode($tanggal_ref_rekap);

      // Hitung ringkasan statistik rekap
      $total_murid_rekap = count($data_rekap);
      $total_persen_rekap = 0;
      foreach ($data_rekap as $dr) {
          $total_persen_rekap += $dr['persentase'];
      }
      $avg_persen_rekap = $total_murid_rekap > 0 ? round($total_persen_rekap / $total_murid_rekap, 1) : 0;
    ?>

    <div class="lapor-hero">
      <div class="lapor-hero-mark"><?= svg_icon('file-text', 160, 1.2) ?></div>
      <div class="lapor-hero-top">
        <span class="lapor-eyebrow"><?= svg_icon('file-text', 14, 2) ?> Laporan Kehadiran</span>
        <span class="lapor-status-chip">Rekap Absensi</span>
      </div>
      <div class="lapor-hero-content">
        <h1>Rekap Kehadiran Siswa</h1>
        <p>Lihat ringkasan kehadiran per kelas dalam periode mingguan atau bulanan, lalu ekspor datanya untuk arsip dan evaluasi.</p>
        <div class="lapor-hero-meta">
          <span class="lapor-meta-item"><?= svg_icon('calendar', 14, 2) ?> <strong><?= (int)$jumlah_sesi_rekap ?></strong> Sesi</span>
          <span class="lapor-meta-item"><?= svg_icon('users', 14, 2) ?> <strong><?= $total_murid_rekap ?></strong> Murid</span>
          <span class="lapor-meta-item"><?= svg_icon('activity', 14, 2) ?> <strong><?= $avg_persen_rekap ?>%</strong> Rata-rata Hadir</span>
        </div>
        <div class="lapor-hero-actions">
          <a href="#form-filter-rekap" onclick="document.querySelector('[name=kelas_id]')?.focus();" class="btn-primary"><?= svg_icon('search', 18, 2) ?> Filter Rekap</a>
          <a href="guru.php?page=absensi" class="lapor-hero-ghost"><?= svg_icon('calendar', 18, 2) ?> Sesi Absensi</a>
        </div>
      </div>
    </div>

    <div class="lapor-stats">
      <div class="lapor-stat">
        <div class="lapor-stat-icon dark"><?= svg_icon('calendar', 22, 2) ?></div>
        <div><h3><?= (int)$jumlah_sesi_rekap ?></h3><p>Total Sesi Rekap</p></div>
      </div>
      <div class="lapor-stat">
        <div class="lapor-stat-icon"><?= svg_icon('users', 22, 2) ?></div>
        <div><h3><?= $total_murid_rekap ?></h3><p>Murid Direkap</p></div>
      </div>
      <div class="lapor-stat">
        <div class="lapor-stat-icon green"><?= svg_icon('activity', 22, 2) ?></div>
        <div><h3><?= $avg_persen_rekap ?>%</h3><p>Rata-rata Hadir</p></div>
      </div>
      <div class="lapor-stat">
        <div class="lapor-stat-icon"><?= svg_icon('clock', 22, 2) ?></div>
        <div><h3><?= ucfirst($periode_rekap) ?></h3><p>Periode Waktu</p></div>
      </div>
    </div>

    <div class="lapor-panel" id="form-filter-rekap">
      <div class="lapor-panel-head">
        <div>
          <span class="lapor-eyebrow dark"><?= svg_icon('search', 14, 2) ?> Filter Data</span>
          <h2>Filter Data &amp; Periode Rekap</h2>
          <p>Pilih kelas, periode, dan tanggal acuan untuk menampilkan rekap kehadiran yang diinginkan.</p>
        </div>
        <span class="lapor-count"><?= count($list_kelas) ?> Kelas</span>
      </div>
      
      <form method="GET" action="guru.php" style="margin-top:4px;">
        <input type="hidden" name="page" value="rekap_absensi">
        <div class="form-grid">
          <div>
            <label class="form-label">Pilih Kelas Pengajaran</label>
            <select name="kelas_id" class="input-elegant" required style="cursor:pointer;">
              <?php foreach ($list_kelas as $kls): ?>
                <option value="<?= (int)$kls['id_kelas'] ?>" <?= (int)$kls['id_kelas']===$kelas_rekap_id?'selected':'' ?>><?= e($kls['nama_kelas']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label class="form-label">Periode Rekap</label>
            <select name="periode" class="input-elegant" style="cursor:pointer;">
              <option value="mingguan" <?= $periode_rekap==='mingguan'?'selected':'' ?>>Mingguan (7 Hari)</option>
              <option value="bulanan" <?= $periode_rekap==='bulanan'?'selected':'' ?>>Bulanan (1 Bulan Penuh)</option>
            </select>
          </div>
        </div>

        <div class="form-grid">
          <div>
            <label class="form-label">Tanggal Acuan Rekap</label>
            <input type="date" name="tanggal_ref" class="input-elegant" value="<?= e($tanggal_ref_rekap) ?>" required>
          </div>
          <div style="display:flex; align-items:flex-end;">
            <button type="submit" class="btn-primary" style="width:100%; justify-center:center;">
              <?= svg_icon('search', 16, 2) ?> Tampilkan Rekap Kehadiran
            </button>
          </div>
        </div>
      </form>
    </div>

    <?php if (empty($list_kelas)): ?>
      <div class="lapor-panel">
        <div class="lapor-empty">
          <?= svg_icon('book', 42, 1.5) ?>
          <p>Belum ada kelas. Buat kelas terlebih dahulu untuk merekap absensi.</p>
        </div>
      </div>
    <?php elseif (!$kelas_rekap): ?>
      <div class="lapor-panel">
        <div class="lapor-empty">
          <?= svg_icon('inbox', 42, 1.5) ?>
          <p>Kelas tidak ditemukan atau bukan milik akun guru ini.</p>
        </div>
      </div>
    <?php else: ?>
      <div class="lapor-panel">
        <div class="lapor-panel-head">
          <div>
            <span class="lapor-eyebrow dark"><?= svg_icon('book', 14, 2) ?> Ringkasan Kelas</span>
            <h2><?= e($kelas_rekap['nama_kelas']) ?></h2>
            <p><?= $periode_rekap==='mingguan'?'Rekap Mingguan':'Rekap Bulanan' ?>: <strong><?= date('d M Y', strtotime($mulai_rekap)) ?></strong> s.d. <strong><?= date('d M Y', strtotime($akhir_rekap)) ?></strong> · Total <strong><?= (int)$jumlah_sesi_rekap ?> sesi</strong></p>
          </div>

          <div class="lapor-panel-actions">
            <a class="lapor-item-btn" href="<?= e($query_rekap_base.'&ekspor_rekap=xlsx') ?>">
              <?= svg_icon('download', 15, 2) ?> Export Excel
            </a>
            <a class="lapor-outline-btn" href="<?= e($query_rekap_base.'&ekspor_rekap=csv') ?>">
              <?= svg_icon('download', 15, 2) ?> Export CSV
            </a>
          </div>
        </div>

        <div class="lapor-note">
          <?= svg_icon('info', 16, 2) ?>
          <span>Sesi absensi yang telah melewati jam selesai dan belum diisi oleh murid akan secara otomatis dihitung sebagai status <strong>Alpa</strong>.</span>
        </div>
      </div>

      <?php if ($jumlah_sesi_rekap === 0): ?>
        <div class="lapor-panel">
          <div class="lapor-empty">
            <?= svg_icon('calendar', 42, 1.5) ?>
            <p>Tidak ada sesi absensi untuk kelas dan rentang tanggal tersebut.</p>
          </div>
        </div>
      <?php elseif (empty($data_rekap)): ?>
        <div class="lapor-panel">
          <div class="lapor-empty">
            <?= svg_icon('users', 42, 1.5) ?>
            <p>Belum ada murid yang bergabung di kelas ini.</p>
          </div>
        </div>
      <?php else: ?>
        <div class="lapor-panel">
          <div class="lapor-panel-head">
            <div>
              <span class="lapor-eyebrow dark"><?= svg_icon('users', 14, 2) ?> Detail Kehadiran</span>
              <h2>Rekap per Murid</h2>
              <p>Jumlah kehadiran tiap murid beserta persentase kehadiran pada periode ini.</p>
            </div>
            <span class="lapor-count"><?= count($data_rekap) ?> Murid</span>
          </div>
          <div style="overflow-x:auto;">
            <table class="table-rekap" style="width:100%">
            <thead>
              <tr style="background:var(--sage-50);color:var(--sage-800);text-align:left; border-bottom: 2px solid var(--sage-100);">
                <th style="font-weight:800;">Nama Murid</th>
                <th style="text-align:center; font-weight:800;">Hadir</th>
                <th style="text-align:center; font-weight:800;">Izin</th>
                <th style="text-align:center; font-weight:800;">Sakit</th>
                <th style="text-align:center; font-weight:800;">Alpa</th>
                <th style="text-align:center; font-weight:800;">Belum Absen</th>
                <th style="text-align:center; font-weight:800;">Persentase Kehadiran</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($data_rekap as $r): ?>
                <tr style="border-top:1px solid var(--sage-50); transition: background 0.2s;" onmouseover="this.style.background='var(--sage-50)'" onmouseout="this.style.background='transparent'">
                  <td style="font-weight:700; color:var(--sage-900);"><?= e($r['nama_murid']) ?></td>
                  <td style="text-align:center;"><span class="badge-status badge-hijau" style="font-size:12px; min-width:32px; justify-content:center;"><?= (int)$r['hadir'] ?></span></td>
                  <td style="text-align:center;"><span class="badge-status badge-kuning" style="font-size:12px; min-width:32px; justify-content:center;"><?= (int)$r['izin'] ?></span></td>
                  <td style="text-align:center;"><span class="badge-status badge-biru" style="font-size:12px; min-width:32px; justify-content:center;"><?= (int)$r['sakit'] ?></span></td>
                  <td style="text-align:center;">
                    <?php if ($r['alpa'] > 0): ?>
                      <span class="badge-status badge-merah" style="font-size:12px; min-width:32px; justify-content:center;"><?= (int)$r['alpa'] ?></span>
                    <?php else: ?>
                      <span style="color:var(--sage-600); font-weight:500;">0</span>
                    <?php endif; ?>
                  </td>
                  <td style="text-align:center;"><span class="badge-status badge-abu" style="font-size:12px; min-width:32px; justify-content:center;"><?= (int)$r['belum_absen'] ?></span></td>
                  <td style="text-align:center;">
                    <?php 
                      $p = $r['persentase'];
                      $badge_class = 'badge-hijau';
                      if ($p < 50) $badge_class = 'badge-merah';
                      elseif ($p < 80) $badge_class = 'badge-kuning';
                    ?>
                    <span class="badge-status <?= $badge_class ?>" style="font-size:13px; font-weight:800; padding:6px 14px;">
                      <?= number_format($p, 1, ',', '.') ?>%
                    </span>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          </div>
        </div>
      <?php endif; ?>
    <?php endif; ?>

  <!-- ================= HALAMAN TUGAS (DESAIN DISESUAIKAN BERANDA) ================= -->
  <?php elseif ($page === 'tugas'): ?>
    <?php 
    $list_tugas = [];
    $q = mysqli_query($koneksi, "SELECT t.id, t.judul_tugas AS judul, t.deadline, t.kelas_id, k.nama_kelas AS kelas,
        (SELECT COUNT(*) FROM anggota_kelas ak WHERE ak.kelas_id=t.kelas_id AND COALESCE(ak.status, 'disetujui') = 'disetujui') AS jml_target,
        (SELECT COUNT(*) FROM pengumpulan_tugas pt WHERE pt.tugas_id=t.id) AS jml_kumpul
        FROM tugas t JOIN kelas k ON t.kelas_id=k.id WHERE t.guru_id=$user_id ORDER BY t.id DESC");
    if($q) { while ($r = mysqli_fetch_assoc($q)) $list_tugas[] = $r; }

    $total_tugas = count($list_tugas);
    $total_pengumpulan = 0;
    $total_target_murid = 0;
    foreach ($list_tugas as $tg_item) {
        $total_pengumpulan += (int)$tg_item['jml_kumpul'];
        $total_target_murid += (int)$tg_item['jml_target'];
    }
    $total_perlu_dinilai = count($notif_tugas_belum_dinilai);
    ?>

    <div class="lapor-hero">
      <div class="lapor-hero-mark"><?= svg_icon('file-text', 160, 1.2) ?></div>
      <div class="lapor-hero-top">
        <span class="lapor-eyebrow"><?= svg_icon('file-text', 14, 2) ?> Tugas Kelas</span>
        <span class="lapor-status-chip">Manajemen Tugas</span>
      </div>
      <div class="lapor-hero-content">
        <h1>Manajemen Tugas Siswa</h1>
        <p>Buat tugas, tetapkan deadline, dan pantau progres pengumpulan serta penilaian seluruh kelas dalam satu tempat.</p>
        <div class="lapor-hero-meta">
          <span class="lapor-meta-item"><?= svg_icon('file-text', 14, 2) ?> <strong><?= $total_tugas ?></strong> Tugas</span>
          <span class="lapor-meta-item"><?= svg_icon('upload', 14, 2) ?> <strong><?= $total_pengumpulan ?></strong> Dikumpulkan</span>
          <span class="lapor-meta-item"><?= svg_icon('bell', 14, 2) ?> <strong><?= $total_perlu_dinilai ?></strong> Perlu Dinilai</span>
        </div>
        <div class="lapor-hero-actions">
          <a href="#form-tugas-section" onclick="document.querySelector('[name=judul_tugas]')?.focus();" class="btn-primary"><?= svg_icon('plus', 18, 2) ?> Buat Tugas Baru</a>
          <a href="guru.php?page=kelas" class="lapor-hero-ghost"><?= svg_icon('book', 18, 2) ?> Ruang Kelas</a>
        </div>
      </div>
    </div>

    <div class="lapor-stats">
      <div class="lapor-stat">
        <div class="lapor-stat-icon dark"><?= svg_icon('file-text', 22, 2) ?></div>
        <div><h3><?= $total_tugas ?></h3><p>Total Tugas</p></div>
      </div>
      <div class="lapor-stat">
        <div class="lapor-stat-icon"><?= svg_icon('upload', 22, 2) ?></div>
        <div><h3><?= $total_pengumpulan ?></h3><p>Tugas Dikumpulkan</p></div>
      </div>
      <div class="lapor-stat">
        <div class="lapor-stat-icon green"><?= svg_icon('bell', 22, 2) ?></div>
        <div><h3><?= $total_perlu_dinilai ?></h3><p>Perlu Dinilai</p></div>
      </div>
      <div class="lapor-stat">
        <div class="lapor-stat-icon"><?= svg_icon('users', 22, 2) ?></div>
        <div><h3><?= $total_target_murid ?></h3><p>Target Murid</p></div>
      </div>
    </div>

    <div class="lapor-panel" id="form-tugas-section">
      <div class="lapor-panel-head">
        <div>
          <span class="lapor-eyebrow dark"><?= svg_icon('plus', 14, 2) ?> Tugas Baru</span>
          <h2>Buat &amp; Publikasikan Tugas</h2>
          <p>Lengkapi detail tugas, tentukan kelas tujuan, dan atur batas waktu pengumpulan.</p>
        </div>
        <span class="lapor-count"><?= count($list_kelas) ?> Kelas Tersedia</span>
      </div>
      
      <form action="guru.php?page=tugas" method="POST" enctype="multipart/form-data" style="margin-top: 4px;">
        <input type="hidden" name="aksi" value="tambah_tugas">
        <div class="form-grid">
          <div>
            <label class="form-label">Judul Tugas</label>
            <input type="text" name="judul_tugas" class="input-elegant" required placeholder="Contoh: Praktik Algoritma Pemrograman">
          </div>
          <div>
            <label class="form-label">Pilih Kelas</label>
            <select name="kelas_id" class="input-elegant" required style="cursor:pointer;">
              <option value="" disabled selected>-- Tentukan Kelas Tujuan --</option>
              <?php foreach ($list_kelas as $kls): ?>
                <option value="<?= (int)$kls['id_kelas'] ?>"><?= e($kls['nama_kelas']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        
        <div class="form-grid">
          <div>
            <label class="form-label">Batas Waktu (Deadline - Ke Depan)</label>
            <input type="datetime-local" name="deadline" class="input-elegant" min="<?= date('Y-m-d\TH:i') ?>">
          </div>
          <div>
            <label class="form-label">Lampiran Berkas / File Tugas (Opsional)</label>
            <input type="file" name="file_tugas" class="input-elegant" style="padding: 12px; background:#fff;">
          </div>
        </div>

        <div style="margin-bottom: 24px;">
          <label class="form-label">Instruksi Pengerjaan</label>
          <textarea name="deskripsi" class="input-elegant" style="min-height: 120px; resize: vertical;" placeholder="Tulis instruksi tugas secara rinci di sini..."></textarea>
        </div>

        <button type="submit" class="btn-primary">Publikasikan Tugas Baru</button>
      </form>
    </div>

    <div class="lapor-panel">
      <div class="lapor-panel-head">
        <div>
          <span class="lapor-eyebrow dark"><?= svg_icon('list', 14, 2) ?> Daftar Tugas</span>
          <h2>Tugas Terkirim</h2>
          <p>Semua tugas yang telah dipublikasikan beserta progres pengumpulan murid.</p>
        </div>
        <span class="lapor-count"><?= $total_tugas ?> Tugas</span>
      </div>

    <?php if (empty($list_tugas)): ?>
      <div class="lapor-empty">
        <?= svg_icon('file-text', 42, 1.5) ?>
        <p>Belum ada tugas yang dipublikasikan.</p>
      </div>
    <?php else: ?>
      <div class="lapor-history">
        <?php foreach ($list_tugas as $tg): ?>
        <article class="lapor-history-item">
          <div class="lapor-history-main">
            <h3 class="lapor-history-title">
              <span class="lapor-history-icon"><?= svg_icon('file-text', 17, 2) ?></span>
              <?= e($tg['judul']) ?>
            </h3>
            <div class="lapor-fact-row">
              <span class="lapor-fact"><?= svg_icon('book', 13, 2) ?> <?= e($tg['kelas']) ?></span>
              <span class="lapor-fact"><?= svg_icon('clock', 13, 2) ?> Deadline: <strong><?= $tg['deadline'] ? date('d M Y, H:i', strtotime($tg['deadline'])) : 'Tanpa Batas' ?></strong></span>
              <span class="lapor-fact"><?= svg_icon('upload', 13, 2) ?> Terkumpul <strong><?= (int)$tg['jml_kumpul'] ?>/<?= (int)$tg['jml_target'] ?></strong></span>
              <?php $persen_tugas = (int)$tg['jml_target'] > 0 ? round(((int)$tg['jml_kumpul'] / (int)$tg['jml_target']) * 100) : 0; ?>
              <span class="badge-status <?= $persen_tugas >= 100 ? 'badge-hijau' : ($persen_tugas > 0 ? 'badge-kuning' : 'badge-abu') ?>"><?= $persen_tugas ?>% Terkumpul</span>
            </div>
          </div>

          <div class="lapor-history-actions">
            <a href="guru.php?page=detail_kelas&id=<?= (int)$tg['kelas_id'] ?>&tab=tugas" class="lapor-item-btn">
              <?= svg_icon('edit', 15, 2) ?> Buka &amp; Nilai
            </a>
            <form method="POST" onsubmit="return confirm('Apakah Anda yakin ingin menghapus tugas ini?')">
              <input type="hidden" name="aksi" value="hapus_tugas">
              <input type="hidden" name="tugas_id" value="<?= (int)$tg['id'] ?>">
              <button type="submit" class="btn-hapus"><?= svg_icon('trash', 14, 2) ?> Hapus Tugas</button>
            </form>
          </div>
        </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    </div>

  <!-- ================= HALAMAN PROFIL ================= -->
  <?php elseif ($page === 'profil'): ?>
    <div class="card-manage">
      <h2>Pengaturan Profil & Keamanan Akun</h2>
      
      <form action="guru.php?page=profil" method="POST" enctype="multipart/form-data" style="margin-top: 24px;">
        <input type="hidden" name="aksi" value="update_profil">
        <div class="profile-photo-row">
          <?php if (!empty($foto_guru) && is_file(__DIR__ . '/' . $foto_guru)): ?>
            <img src="<?= e($foto_guru) ?>" alt="Foto profil <?= e($nama_guru) ?>" class="profile-avatar-lg">
          <?php else: ?>
            <span class="profile-avatar-lg"><?= e(inisial_nama($nama_guru)) ?></span>
          <?php endif; ?>
          <div class="profile-photo-field">
            <label class="form-label" for="fotoGuru">Foto Profil</label>
            <input class="input-elegant" type="file" name="foto" id="fotoGuru" accept="image/jpeg,image/png,image/webp" style="padding:12px;background:#fff;">
            <small style="display:block;color:var(--sage-600);margin-top:6px">Format JPG, PNG, WEBP · maksimal 2 MB. Kosongkan jika tidak ingin mengganti foto.</small>
          </div>
        </div>
        <div class="form-grid">
          <div><label class="form-label">Nama Lengkap</label><input type="text" name="nama" class="input-elegant" value="<?= e($nama_guru) ?>" required></div>
          <div><label class="form-label">Alamat Email</label><input type="email" name="email" class="input-elegant" value="<?= e($email_guru) ?>" required></div>
        </div>
        <div class="form-grid">
          <div><label class="form-label">Password Lama</label><input type="password" name="password_lama" class="input-elegant" placeholder="Password lama..."></div>
          <div><label class="form-label">Password Baru</label><input type="password" name="password_baru" class="input-elegant" placeholder="Password baru..."></div>
        </div>
        <button type="submit" class="btn-primary">Simpan Perubahan Profil</button>
      </form>
    </div>

  <!-- ================= HALAMAN QUIZ ================= -->
  <?php else: ?>
    <?php
      $kelolaQuizId = (int)($_GET['kelola_quiz'] ?? 0);
      $quizKelola = null; $soalKelola = []; $daftarQuiz = []; $quizLiveState = 'off';
      if ($kelolaQuizId > 0) {
        $sq = mysqli_prepare($koneksi, "SELECT q.*, k.nama_kelas, UNIX_TIMESTAMP(q.live_mulai) AS live_mulai_ts, UNIX_TIMESTAMP(q.live_selesai) AS live_selesai_ts, UNIX_TIMESTAMP(NOW()) AS now_ts FROM quiz q JOIN kelas k ON k.id=q.kelas_id WHERE q.id=? AND q.guru_id=? LIMIT 1");
        mysqli_stmt_bind_param($sq, 'ii', $kelolaQuizId, $user_id); mysqli_stmt_execute($sq); $quizKelola = mysqli_fetch_assoc(mysqli_stmt_get_result($sq)); mysqli_stmt_close($sq);
        if ($quizKelola) {
          $quizLiveState = quiz_sinkron_live($koneksi, $quizKelola);
          $ss = mysqli_prepare($koneksi, "SELECT * FROM quiz_soal WHERE quiz_id=? ORDER BY id ASC");
          mysqli_stmt_bind_param($ss, 'i', $kelolaQuizId); mysqli_stmt_execute($ss);
          $rs = mysqli_stmt_get_result($ss); while ($rr = mysqli_fetch_assoc($rs)) $soalKelola[] = $rr; mysqli_stmt_close($ss);
        }
      }
      $dq = mysqli_query($koneksi, "SELECT q.*, k.nama_kelas, (SELECT COUNT(*) FROM quiz_soal qs WHERE qs.quiz_id=q.id) AS jumlah_soal, (SELECT COUNT(*) FROM quiz_hasil qh WHERE qh.quiz_id=q.id) AS peserta, UNIX_TIMESTAMP(q.live_selesai) AS live_selesai_ts, UNIX_TIMESTAMP(NOW()) AS now_ts FROM quiz q JOIN kelas k ON k.id=q.kelas_id WHERE q.guru_id=$user_id ORDER BY q.id DESC");
      while ($dq && $rr = mysqli_fetch_assoc($dq)) {
        $rr['live_state'] = quiz_live_state($rr, (int)$rr['now_ts']);
        $daftarQuiz[] = $rr;
      }
      $totalQuiz = count($daftarQuiz);
      $totalLive = 0; $totalDraft = 0; $totalPeserta = 0; $serverNowQuiz = time();
      foreach ($daftarQuiz as $qzStat) {
        if (($qzStat['live_state'] ?? 'off') === 'live') $totalLive++;
        if (empty($qzStat['published_at'])) $totalDraft++;
        $totalPeserta += (int)($qzStat['peserta'] ?? 0);
        $serverNowQuiz = (int)($qzStat['now_ts'] ?? $serverNowQuiz);
      }
    ?>
    <div class="quiz-page" data-server-now="<?= (int)$serverNowQuiz ?>">
      <?php if (!$quizKelola): ?>
        <div class="lapor-hero">
          <div class="lapor-hero-mark"><?= svg_icon('award', 160, 1.2) ?></div>
          <div class="lapor-hero-top">
            <span class="lapor-eyebrow"><?= svg_icon('award', 14, 2) ?> Modul Quiziz</span>
            <span class="lapor-status-chip">Kuis Interaktif</span>
          </div>
          <div class="lapor-hero-content">
            <h1>Kuis yang Hidup &amp; Fleksibel</h1>
            <p>Atur durasi per soal dan durasi total, impor soal dari Word/Quizizz, lalu jalankan mode live agar seluruh kelas mengerjakan pada waktu yang sama.</p>
            <div class="lapor-hero-meta">
              <span class="lapor-meta-item"><?= svg_icon('file-text', 14, 2) ?> <strong><?= (int)$totalQuiz ?></strong> Total Quiz</span>
              <span class="lapor-meta-item"><?= svg_icon('activity', 14, 2) ?> <strong><?= (int)$totalLive ?></strong> Sedang Live</span>
              <span class="lapor-meta-item"><?= svg_icon('edit', 14, 2) ?> <strong><?= (int)$totalDraft ?></strong> Draft</span>
              <span class="lapor-meta-item"><?= svg_icon('users', 14, 2) ?> <strong><?= (int)$totalPeserta ?></strong> Peserta</span>
            </div>
            <div class="lapor-hero-actions">
              <a href="#form-quiz-baru" onclick="document.querySelector('[name=judul_quiz]')?.focus();" class="btn-primary"><?= svg_icon('plus', 18, 2) ?> Buat Quiz Baru</a>
              <a href="#daftar-quiz" class="lapor-hero-ghost"><?= svg_icon('list', 18, 2) ?> Lihat Daftar Quiz</a>
            </div>
          </div>
        </div>

        <div class="lapor-stats">
          <div class="lapor-stat">
            <div class="lapor-stat-icon dark"><?= svg_icon('file-text', 22, 2) ?></div>
            <div><h3><?= (int)$totalQuiz ?></h3><p>Total Quiz</p></div>
          </div>
          <div class="lapor-stat">
            <div class="lapor-stat-icon green"><?= svg_icon('activity', 22, 2) ?></div>
            <div><h3><?= (int)$totalLive ?></h3><p>Sedang Live</p></div>
          </div>
          <div class="lapor-stat">
            <div class="lapor-stat-icon"><?= svg_icon('edit', 22, 2) ?></div>
            <div><h3><?= (int)$totalDraft ?></h3><p>Draft</p></div>
          </div>
          <div class="lapor-stat">
            <div class="lapor-stat-icon"><?= svg_icon('users', 22, 2) ?></div>
            <div><h3><?= (int)$totalPeserta ?></h3><p>Total Peserta</p></div>
          </div>
        </div>

        <section class="lapor-panel" id="form-quiz-baru">
          <div class="lapor-panel-head">
            <div>
              <span class="lapor-eyebrow dark"><?= svg_icon('plus', 14, 2) ?> Quiz Baru</span>
              <h2>Buat Quiz Baru</h2>
              <p>Isi detail dasar dulu — pengaturan durasi dan mode bisa diubah kapan saja.</p>
            </div>
            <span class="lapor-count">Langkah 1</span>
          </div>
          <form method="post" action="guru.php?page=quiz">
            <input type="hidden" name="aksi" value="buat_quiz">
            <div class="qz-form-grid">
              <div><label class="form-label">Judul Quiz</label><input class="input-elegant" name="judul_quiz" required maxlength="180" placeholder="Contoh: Quiz Basis Data"></div>
              <div><label class="form-label">Kelas</label><select class="input-elegant" name="kelas_id" required><option value="">-- Pilih kelas --</option><?php foreach($list_kelas as $kls): ?><option value="<?= (int)$kls['id_kelas'] ?>"><?= e($kls['nama_kelas']) ?></option><?php endforeach; ?></select></div>
              <div><label class="form-label">Durasi keseluruhan (menit)</label><input class="input-elegant" type="number" name="durasi_menit" min="1" max="300" value="15" required></div>
              <div><label class="form-label">Durasi per soal (detik)</label><input class="input-elegant" type="number" name="durasi_soal" min="0" max="600" value="30" required><small class="qz-help">Isi 0 jika soal tidak dibatasi waktu.</small></div>
              <div><label class="form-label">Mode pengerjaan</label><select class="input-elegant" name="mode"><option value="mandiri">Mandiri — bisa kapan saja</option><option value="live">Live / Serentak — guru memulai</option></select></div>
              <div><label class="form-label">Deskripsi (opsional)</label><input class="input-elegant" name="deskripsi_quiz" placeholder="Petunjuk atau materi quiz"></div>
            </div>
            <label class="qz-check"><input type="checkbox" name="acak_soal" value="1"> Acak urutan soal (semua murid mendapat urutan yang sama)</label>
            <button class="btn-primary" type="submit">+ Buat Quiz</button>
          </form>
        </section>

        <section class="lapor-panel" id="daftar-quiz">
          <div class="lapor-panel-head">
            <div>
              <span class="lapor-eyebrow dark"><?= svg_icon('list', 14, 2) ?> Daftar</span>
              <h2>Daftar Quiz</h2>
              <p>Kelola soal, atur live, atau lihat pratinjau sebelum dibagikan.</p>
            </div>
            <span class="lapor-count"><?= (int)$totalQuiz ?> Quiz</span>
          </div>
          <?php if (!$daftarQuiz): ?>
            <div class="lapor-empty">
              <?= svg_icon('award', 42, 1.5) ?>
              <p>Belum ada quiz. Buat quiz pertamamu di atas.</p>
            </div>
          <?php else: ?>
            <div class="qz-list">
              <?php foreach($daftarQuiz as $qz):
                $isPub = !empty($qz['published_at']);
                $isLive = ($qz['live_state'] ?? 'off') === 'live';
                $qzMode = $qz['mode'] ?? 'mandiri';
                $qzSisa = quiz_live_sisa($qz, (int)$qz['now_ts']);
              ?>
              <article class="qz-card <?= $isLive ? 'is-live' : '' ?>">
                <div class="qz-card-main">
                  <div class="qz-card-title">
                    <strong><?= e($qz['judul']) ?></strong>
                    <span class="badge-status <?= $isPub ? 'badge-hijau' : 'badge-kuning' ?>"><?= $isPub ? 'Dipublikasikan' : 'Draft' ?></span>
                    <span class="qz-mode-badge <?= $qzMode === 'live' ? 'is-live' : '' ?>"><?= e(quiz_mode_label($qzMode)) ?></span>
                    <?= quiz_live_badge($qz['live_state'] ?? 'off') ?>
                  </div>
                  <div class="qz-meta">
                    <span class="qz-chip"><?= svg_icon('map-pin', 12, 2) ?> <?= e($qz['nama_kelas']) ?></span>
                    <span class="qz-chip"><?= svg_icon('file-text', 12, 2) ?> <?= (int)$qz['jumlah_soal'] ?> soal</span>
                    <span class="qz-chip"><?= svg_icon('clock', 12, 2) ?> <?= (int)$qz['durasi_menit'] ?> menit total</span>
                    <span class="qz-chip"><?= svg_icon('hourglass', 12, 2) ?> <?= e(quiz_format_durasi((int)($qz['durasi_soal'] ?? 0))) ?>/soal</span>
                    <span class="qz-chip"><?= svg_icon('users', 12, 2) ?> <?= (int)$qz['peserta'] ?> peserta</span>
                  </div>
                  <?php if ($isLive): ?>
                    <div class="qz-live-note"><span class="qz-live-dot"></span> Sedang berlangsung — sisa <b data-live-countdown data-live-deadline="<?= (int)$qz['live_selesai_ts'] ?>"><?= gmdate('i:s', $qzSisa) ?></b>. Murid bisa masuk sekarang.</div>
                  <?php endif; ?>
                </div>
                <div class="qz-actions">
                  <a class="btn-primary" style="padding:9px 15px" href="guru.php?page=quiz&kelola_quiz=<?= (int)$qz['id'] ?>#pengaturan">Kelola</a>
                  <a class="btn-primary" style="padding:9px 15px;background:var(--sage-800)" href="quiziz.php?id=<?= (int)$qz['id'] ?>">Pratinjau</a>
                  <?php if (!$isPub && (int)$qz['jumlah_soal'] > 0): ?>
                    <form method="post" onsubmit="return confirm('Publikasikan quiz ini sekarang? Murid di kelas akan bisa mengerjakannya.')">
                      <input type="hidden" name="aksi" value="publikasikan_quiz"><input type="hidden" name="quiz_id" value="<?= (int)$qz['id'] ?>">
                      <button class="btn-primary" style="padding:9px 15px" type="submit">Publikasikan</button>
                    </form>
                  <?php endif; ?>
                  <?php if ($isPub && (int)$qz['jumlah_soal'] > 0): ?>
                    <?php if ($isLive): ?>
                      <form method="post" onsubmit="return confirm('Akhiri sesi live sekarang? Murid tidak bisa lagi mengirim jawaban.')">
                        <input type="hidden" name="aksi" value="akhiri_live_quiz"><input type="hidden" name="quiz_id" value="<?= (int)$qz['id'] ?>">
                        <button class="btn-primary" style="padding:9px 15px;background:#B42318" type="submit">Akhiri Live</button>
                      </form>
                    <?php else: ?>
                      <form method="post" onsubmit="return confirm('Mulai sesi LIVE sekarang? Semua murid akan mengerjakan secara serentak.')">
                        <input type="hidden" name="aksi" value="mulai_live_quiz"><input type="hidden" name="quiz_id" value="<?= (int)$qz['id'] ?>">
                        <button class="btn-primary" style="padding:9px 15px;background:#E4572E" type="submit">Mulai Live</button>
                      </form>
                    <?php endif; ?>
                  <?php endif; ?>
                  <form method="post" onsubmit="return confirm('Hapus quiz beserta semua soal dan hasilnya?')">
                    <input type="hidden" name="aksi" value="hapus_quiz"><input type="hidden" name="quiz_id" value="<?= (int)$qz['id'] ?>">
                    <button class="btn-primary" style="padding:9px 15px;background:#8A2A1F" type="submit">Hapus</button>
                  </form>
                </div>
              </article>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </section>
      <?php elseif (!$quizKelola): ?>
        <div class="alert error">Quiz tidak ditemukan atau bukan milik akun guru ini.</div><a class="btn-primary" href="guru.php?page=quiz">Kembali ke daftar quiz</a>
      <?php else: ?>
        <?php
          $quizPublished = !empty($quizKelola['published_at']);
          $jumlahSoal = count($soalKelola);
          $bisaPublikasi = $jumlahSoal > 0;
          $durasiSoal = (int)($quizKelola['durasi_soal'] ?? 0);
          $durasiMenit = max(1, (int)($quizKelola['durasi_menit'] ?? 30));
          $modeQuiz = $quizKelola['mode'] ?? 'mandiri';
          $acakSoal = !empty($quizKelola['acak_soal']);
          $isLiveNow = $quizLiveState === 'live';
          $liveSisa = quiz_live_sisa($quizKelola, (int)($quizKelola['now_ts'] ?? time()));
          $qPeserta = mysqli_query($koneksi, "SELECT COUNT(*) AS c FROM quiz_hasil WHERE quiz_id=" . (int)$quizKelola['id']);
          $jumlahPeserta = $qPeserta ? (int)(mysqli_fetch_assoc($qPeserta)['c'] ?? 0) : 0;
          $deadlineLive = (int)($quizKelola['live_selesai_ts'] ?? 0);
        ?>
        <section class="qz-manage-head">
          <div>
            <a class="qz-back" href="guru.php?page=quiz"><?= svg_icon('arrow-left', 14, 2) ?> Daftar Quiz</a>
            <div class="qz-manage-title">
              <h2><?= e($quizKelola['judul']) ?></h2>
              <span class="badge-status <?= $quizPublished ? 'badge-hijau' : 'badge-kuning' ?>"><?= $quizPublished ? 'Dipublikasikan' : 'Draft' ?></span>
              <span class="qz-mode-badge <?= $modeQuiz === 'live' ? 'is-live' : '' ?>"><?= e(quiz_mode_label($modeQuiz)) ?></span>
              <?= quiz_live_badge($quizLiveState) ?>
            </div>
            <div class="qz-meta">
              <span class="qz-chip"><?= svg_icon('map-pin', 12, 2) ?> <?= e($quizKelola['nama_kelas']) ?></span>
              <span class="qz-chip"><?= svg_icon('file-text', 12, 2) ?> <?= $jumlahSoal ?> soal</span>
              <span class="qz-chip"><?= svg_icon('clock', 12, 2) ?> <?= $durasiMenit ?> menit total</span>
              <span class="qz-chip"><?= svg_icon('hourglass', 12, 2) ?> <?= e(quiz_format_durasi($durasiSoal)) ?>/soal</span>
              <span class="qz-chip"><?= svg_icon('users', 12, 2) ?> <?= $jumlahPeserta ?> peserta</span>
            </div>
          </div>
          <div class="qz-actions">
            <a class="btn-primary" href="quiziz.php?id=<?= (int)$quizKelola['id'] ?>">Pratinjau</a>
            <a class="btn-primary" href="#daftar-soal" style="background:var(--sage-800)">Lihat Soal</a>
          </div>
        </section>

        <section class="qz-panel" id="pengaturan">
          <div class="qz-panel-head">
            <div><h3>Pengaturan Quiz</h3><p>Atur ritme pengerjaan dan mode pelaksanaan. Perubahan langsung dipakai saat murid membuka quiz.</p></div>
            <span class="qz-soft-badge">Fleksibel</span>
          </div>
          <div class="qz-settings-grid">
            <form method="post" action="guru.php?page=quiz&kelola_quiz=<?= (int)$quizKelola['id'] ?>#pengaturan" class="qz-settings-form">
              <input type="hidden" name="aksi" value="simpan_pengaturan_quiz">
              <input type="hidden" name="quiz_id" value="<?= (int)$quizKelola['id'] ?>">
              <div class="qz-form-grid">
                <div>
                  <label class="form-label">Durasi per soal (detik)</label>
                  <input class="input-elegant" type="number" name="durasi_soal" min="0" max="600" value="<?= $durasiSoal ?>" required>
                  <small class="qz-help">Soal berganti otomatis saat waktu habis. Isi <b>0</b> untuk tanpa batas per soal.</small>
                </div>
                <div>
                  <label class="form-label">Durasi keseluruhan (menit)</label>
                  <input class="input-elegant" type="number" name="durasi_menit" min="1" max="300" value="<?= $durasiMenit ?>" required>
                  <small class="qz-help">Batas total pengerjaan, termasuk saat mode live.</small>
                </div>
                <div>
                  <label class="form-label">Mode pengerjaan</label>
                  <select class="input-elegant" name="mode">
                    <option value="mandiri" <?= $modeQuiz === 'mandiri' ? 'selected' : '' ?>>Mandiri — bisa kapan saja</option>
                    <option value="live" <?= $modeQuiz === 'live' ? 'selected' : '' ?>>Live / Serentak — dimulai guru</option>
                  </select>
                </div>
                <div>
                  <label class="form-label">Urutan soal</label>
                  <label class="qz-check" style="margin-top:10px"><input type="checkbox" name="acak_soal" value="1" <?= $acakSoal ? 'checked' : '' ?>> Acak soal untuk semua murid</label>
                  <small class="qz-help">Urutan tetap sama untuk seluruh kelas agar adil saat live.</small>
                </div>
              </div>
              <button class="btn-primary" type="submit" style="margin-top:16px"><?= svg_icon('check', 15, 2) ?> Simpan Pengaturan</button>
            </form>

            <aside class="qz-live-panel" id="live">
              <div class="qz-live-head">
                <div>
                  <span class="qz-kicker" style="background:rgba(47,64,47,.08);color:var(--sage-700,#405540)">SESI LIVE</span>
                  <h4><?= $isLiveNow ? 'Sedang berlangsung' : ($quizLiveState === 'ended' ? 'Sesi terakhir selesai' : 'Belum dimulai') ?></h4>
                </div>
                <?= quiz_live_badge($quizLiveState) ?>
              </div>
              <?php if ($isLiveNow): ?>
                <div class="qz-live-clock" data-live-countdown data-live-deadline="<?= $deadlineLive ?>"><?= gmdate('i:s', $liveSisa) ?></div>
                <p class="qz-help" style="margin:0">Sisa waktu sesi. Murid yang membuka quiz akan langsung masuk ke soal yang sedang berjalan.</p>
              <?php elseif ($modeQuiz !== 'live'): ?>
                <p class="qz-help" style="margin:0">Quiz ini sedang mode <b>Mandiri</b>. Murid bisa mengerjakan sendiri selama quiz dipublikasikan. Klik <b>Mulai Live</b> untuk mengubahnya menjadi serentak.</p>
              <?php else: ?>
                <p class="qz-help" style="margin:0">Mode live sudah aktif, tetapi sesi belum berjalan. Klik <b>Mulai Live</b> agar seluruh murid mulai pada waktu yang sama.</p>
              <?php endif; ?>
              <div class="qz-live-facts">
                <span><?= $jumlahPeserta ?> peserta sudah mengerjakan</span>
                <span><?= $jumlahSoal ?> soal siap</span>
              </div>
              <?php if ($quizPublished && $jumlahSoal > 0): ?>
                <?php if ($isLiveNow): ?>
                  <form method="post" onsubmit="return confirm('Akhiri sesi live sekarang? Murid tidak bisa lagi mengirim jawaban.')">
                    <input type="hidden" name="aksi" value="akhiri_live_quiz"><input type="hidden" name="quiz_id" value="<?= (int)$quizKelola['id'] ?>">
                    <button class="btn-primary" style="width:100%;background:#B42318" type="submit">Akhiri Live Sekarang</button>
                  </form>
                <?php else: ?>
                  <form method="post" onsubmit="return confirm('Mulai sesi LIVE sekarang? Semua murid akan mengerjakan secara serentak.')">
                    <input type="hidden" name="aksi" value="mulai_live_quiz"><input type="hidden" name="quiz_id" value="<?= (int)$quizKelola['id'] ?>">
                    <button class="btn-primary" style="width:100%;background:#E4572E" type="submit">Mulai Live Sekarang</button>
                  </form>
                <?php endif; ?>
              <?php else: ?>
                <button class="btn-primary" style="width:100%;opacity:.55;cursor:not-allowed" type="button" disabled><?= $quizPublished ? 'Tambahkan soal dulu' : 'Publikasikan quiz dulu' ?></button>
              <?php endif; ?>
              <p class="qz-help" style="margin:0;font-size:10.5px">Memulai live tidak menghapus hasil yang sudah ada. Murid yang sudah selesai tidak bisa mengerjakan ulang.</p>
            </aside>
          </div>
        </section>

        <?php if (!$quizPublished): ?>
          <div class="alert info">Quiz ini masih <strong>draft</strong>. Tambahkan minimal satu soal, lalu klik <strong>Selesai &amp; Publikasikan Quiz</strong> di bagian bawah.</div>
        <?php else: ?>
          <div class="alert">Quiz sudah <strong>dipublikasikan</strong>. Murid di kelas <?= e($quizKelola['nama_kelas']) ?> bisa melihat quiz ini<?= $modeQuiz === 'live' ? ' dan masuk saat sesi live dimulai' : '' ?>.</div>
        <?php endif; ?>

        <section class="qz-panel">
          <div class="qz-panel-head">
            <div><h3>Tambah Soal</h3><p>Soal pilihan ganda A–D. Kamu juga bisa menambahkan foto pendukung.</p></div>
            <span class="qz-soft-badge">Soal manual</span>
          </div>
          <form method="post" enctype="multipart/form-data" action="guru.php?page=quiz&kelola_quiz=<?= (int)$quizKelola['id'] ?>#daftar-soal">
            <input type="hidden" name="aksi" value="tambah_soal_quiz"><input type="hidden" name="quiz_id" value="<?= (int)$quizKelola['id'] ?>">
            <div class="qz-field"><label class="form-label">Pertanyaan</label><textarea class="input-elegant" name="pertanyaan" rows="3" required placeholder="Tulis pertanyaan di sini..." style="width:100%;resize:vertical"></textarea></div>
            <div class="qz-form-grid">
              <div><label class="form-label">Pilihan A</label><input class="input-elegant" name="opsi_a" required></div>
              <div><label class="form-label">Pilihan B</label><input class="input-elegant" name="opsi_b" required></div>
              <div><label class="form-label">Pilihan C</label><input class="input-elegant" name="opsi_c" required></div>
              <div><label class="form-label">Pilihan D</label><input class="input-elegant" name="opsi_d" required></div>
            </div>
            <div class="qz-form-grid" style="align-items:start">
              <div><label class="form-label">Kunci Jawaban</label><select class="input-elegant" name="kunci" required><option value="">-- Pilih jawaban benar --</option><option value="A">A</option><option value="B">B</option><option value="C">C</option><option value="D">D</option></select></div>
              <div>
                <label class="form-label">Foto soal (opsional)</label>
                <input class="input-elegant" type="file" name="gambar_soal" id="gambarSoal" accept="image/png,image/jpeg,image/webp">
                <small class="qz-help">JPG, PNG, WEBP · maksimal 5 MB</small>
                <img id="previewGambarSoal" alt="Pratinjau foto soal" style="display:none;max-width:100%;max-height:240px;margin-top:10px;border-radius:12px;border:1px solid var(--sage-100)">
              </div>
            </div>
            <button class="btn-primary" type="submit" style="margin-top:16px">+ Simpan Soal</button>
          </form>
          <script>document.getElementById('gambarSoal')?.addEventListener('change',function(){const f=this.files&&this.files[0],img=document.getElementById('previewGambarSoal');if(!f){img.style.display='none';img.removeAttribute('src');return;}if(!f.type.startsWith('image/')){alert('Pilih file gambar.');this.value='';img.style.display='none';return;}img.src=URL.createObjectURL(f);img.style.display='block';});</script>
        </section>

        <section class="qz-panel">
          <div class="qz-panel-head">
            <div><h3>Impor Soal</h3><p>Masukkan soal dari Word, Quizizz, atau tempel langsung dari dokumen/chat.</p></div>
            <span class="qz-soft-badge">Word · Quizizz · CSV</span>
          </div>
          <div class="qz-import-grid">
            <form method="post" enctype="multipart/form-data" action="guru.php?page=quiz&kelola_quiz=<?= (int)$quizKelola['id'] ?>#daftar-soal" class="qz-import-card">
              <input type="hidden" name="aksi" value="impor_soal_quiz"><input type="hidden" name="quiz_id" value="<?= (int)$quizKelola['id'] ?>">
              <h4><?= svg_icon('upload', 16, 2) ?> Unggah file</h4>
              <label class="form-label" for="fileSoal">File soal</label>
              <input class="input-elegant" type="file" id="fileSoal" name="file_soal" accept=".docx,.txt,.md,.csv,.json" required>
              <small class="qz-help">Word (.docx), TXT, MD, CSV, atau JSON. Untuk Word lama (.doc), simpan ulang sebagai .docx.</small>
              <details class="qz-details">
                <summary>Lihat contoh format</summary>
                <pre>1. Apa ibukota Indonesia?
A. Jakarta
B. Bandung
C. Surabaya
D. Medan
Jawaban: A</pre>
              </details>
              <button class="btn-primary" type="submit" style="margin-top:12px"><?= svg_icon('upload', 15, 2) ?> Impor dari File</button>
            </form>

            <form method="post" action="guru.php?page=quiz&kelola_quiz=<?= (int)$quizKelola['id'] ?>#daftar-soal" class="qz-import-card">
              <input type="hidden" name="aksi" value="impor_soal_teks"><input type="hidden" name="quiz_id" value="<?= (int)$quizKelola['id'] ?>">
              <h4><?= svg_icon('clipboard', 16, 2) ?> Tempel teks soal</h4>
              <label class="form-label" for="teksSoal">Tempel dari Word / Quizizz / dokumen</label>
              <textarea class="input-elegant" id="teksSoal" name="teks_soal" rows="8" placeholder="1. Pertanyaan...&#10;A. Pilihan A&#10;B. Pilihan B&#10;C. Pilihan C&#10;D. Pilihan D&#10;Jawaban: A" style="width:100%;resize:vertical"></textarea>
              <small class="qz-help">Format yang sama seperti contoh di samping. Bisa banyak soal sekaligus.</small>
              <button class="btn-primary" type="submit" style="margin-top:12px"><?= svg_icon('clipboard', 15, 2) ?> Impor dari Teks</button>
            </form>
          </div>
        </section>

        <section class="qz-panel" id="daftar-soal">
          <div class="qz-panel-head">
            <div><h3>Daftar Soal <span style="color:var(--sage-500)">(<?= $jumlahSoal ?>)</span></h3><p>Periksa pertanyaan dan kunci jawaban sebelum publikasi.</p></div>
            <span class="qz-soft-badge"><?= $durasiSoal > 0 ? e(quiz_format_durasi($durasiSoal)) . ' / soal' : 'Tanpa batas / soal' ?></span>
          </div>
          <?php if (!$soalKelola): ?>
            <div class="empty-state"><p>Belum ada soal. Tambahkan soal manual atau impor dari file di atas.</p></div>
          <?php else: ?>
            <div class="qz-soal-list">
              <?php foreach($soalKelola as $i=>$so): ?>
                <article class="qz-soal-item">
                  <div class="qz-soal-top">
                    <div style="display:flex;gap:12px;align-items:flex-start;min-width:0">
                      <span class="qz-soal-no"><?= $i + 1 ?></span>
                      <div style="min-width:0">
                        <div class="qz-soal-question"><?= nl2br(e($so['pertanyaan'])) ?></div>
                        <div class="qz-meta" style="margin-top:8px">
                          <span class="qz-key">Kunci: <?= e($so['kunci']) ?></span>
                          <?php if (!empty($so['gambar'])): ?><span class="qz-chip"><?= svg_icon('file', 12, 2) ?> Berfoto</span><?php endif; ?>
                        </div>
                      </div>
                    </div>
                    <form method="post" onsubmit="return confirm('Hapus soal ini?')" style="flex-shrink:0">
                      <input type="hidden" name="aksi" value="hapus_soal_quiz"><input type="hidden" name="quiz_id" value="<?= (int)$quizKelola['id'] ?>"><input type="hidden" name="soal_id" value="<?= (int)$so['id'] ?>">
                      <button type="submit" class="btn-primary" style="padding:7px 12px;background:#B42318">Hapus</button>
                    </form>
                  </div>
                  <?php if(!empty($so['gambar'])): ?><img src="<?= e($so['gambar']) ?>" alt="Foto soal" style="display:block;max-width:100%;max-height:260px;margin:12px 0 0 44px;border-radius:10px;border:1px solid var(--sage-100)"><?php endif; ?>
                  <div class="qz-opsi-grid">
                    <?php foreach(['A'=>'opsi_a','B'=>'opsi_b','C'=>'opsi_c','D'=>'opsi_d'] as $huruf=>$kolom): ?>
                      <div class="qz-opsi <?= strtoupper($so['kunci']) === $huruf ? 'is-key' : '' ?>"><b><?= $huruf ?>.</b> <span><?= e($so[$kolom]) ?></span><?= strtoupper($so['kunci']) === $huruf ? '<span class="qz-key" style="margin-left:auto">Benar</span>' : '' ?></div>
                    <?php endforeach; ?>
                  </div>
                </article>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </section>

        <section class="qz-panel qz-footer-panel">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
            <a class="btn-primary" style="background:var(--sage-800)" href="guru.php?page=quiz"><?= svg_icon('arrow-left', 15, 2) ?> Kembali ke Daftar Quiz</a>
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
              <?php if (!$quizPublished): ?>
                <?php if (!$bisaPublikasi): ?><small style="color:var(--sage-600);font-weight:600">Tambahkan minimal 1 soal untuk mempublikasikan.</small><?php endif; ?>
                <form method="post" onsubmit="return confirm('Publikasikan quiz ini sekarang? Murid di kelas akan bisa mengerjakannya.')">
                  <input type="hidden" name="aksi" value="publikasikan_quiz"><input type="hidden" name="quiz_id" value="<?= (int)$quizKelola['id'] ?>">
                  <button class="btn-primary" type="submit" <?= $bisaPublikasi ? '' : 'disabled' ?> style="<?= $bisaPublikasi ? '' : 'opacity:.55;cursor:not-allowed;' ?>">Selesai &amp; Publikasikan Quiz</button>
                </form>
              <?php else: ?>
                <form method="post" onsubmit="return confirm('Jadikan quiz ini draft? Murid tidak bisa mengerjakannya dan sesi live akan dihentikan.')">
                  <input type="hidden" name="aksi" value="draftkan_quiz"><input type="hidden" name="quiz_id" value="<?= (int)$quizKelola['id'] ?>">
                  <button class="btn-primary" type="submit" style="background:#8A6D1F">Jadikan Draft</button>
                </form>
              <?php endif; ?>
            </div>
          </div>
        </section>

        <script>
        (function(){
          var els = document.querySelectorAll('[data-live-countdown]');
          if (!els.length) return;
          var root = document.querySelector('.quiz-page');
          var serverNow = root ? parseInt(root.getAttribute('data-server-now') || '0', 10) : 0;
          var offset = serverNow > 0 ? (serverNow - Date.now() / 1000) : 0;
          function format(s) {
            s = Math.max(0, Math.floor(s));
            var m = Math.floor(s / 60), d = s % 60;
            return (m < 10 ? '0' : '') + m + ':' + (d < 10 ? '0' : '') + d;
          }
          function tick() {
            var now = Date.now() / 1000 + offset;
            els.forEach(function(el){
              var deadline = parseInt(el.getAttribute('data-live-deadline') || '0', 10);
              var sisa = deadline > 0 ? deadline - now : 0;
              el.textContent = sisa > 0 ? format(sisa) : 'selesai';
            });
          }
          tick();
          setInterval(tick, 1000);
        })();
        </script>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <!-- ================= MODAL BUKU PANDUAN ================= -->
  <div id="modalPanduan" class="modal-overlay">
    <div class="modal-content">
      <div class="modal-header">
        <h3>
          <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
          Buku Panduan Cepat
        </h3>
        <button onclick="tutupPanduan()" class="close-btn" aria-label="Tutup panduan"><?= svg_icon('x', 18, 2) ?></button>
      </div>
      <div class="modal-body">
        <ul>
          <li><strong>Beranda:</strong> Halaman utama berisi ringkasan akses pintar, pemantauan murid, dan tugas yang harus segera dinilai.</li>
          <li><strong>Kelas:</strong> Tempat untuk membuat ruang kelas, membagikan kode gabung, serta menerima atau menolak murid yang masuk.</li>
          <li><strong>Absensi:</strong> Buka sesi dengan jam mulai dan selesai, lalu pantau status murid.</li>
          <li><strong>Rekap:</strong> Fitur otomatis untuk mencetak riwayat absensi dalam bentuk data file Excel (XLSX) / CSV.</li>
          <li><strong>Tugas:</strong> Panel untuk membagikan tugas ke murid beserta tenggat waktu (deadline), dan memberikan nilai/feedback.</li>
          <li><strong>Quiz:</strong> Membuat soal pilihan ganda interaktif, memasukkan gambar, dan memantau hasil nilai akhir siswa.</li>
          <li><strong>Lapor Waka:</strong> Tempat khusus melaporkan masalah mahasiswa atau menyampaikan keluhan/protes pribadi ke Waka.</li>
          <li><strong>Menu Titik Tiga (titik vertikal):</strong> Klik ikon ini untuk melihat Pemberitahuan baru, mengatur Profil, atau untuk Keluar (Logout).</li>
        </ul>
      </div>
    </div>
  </div>

</main>
<script>
// Logika untuk Dropdown Titik 3
function toggleDropdown(e) {
    e.preventDefault();
    document.getElementById("menuLanjutan").classList.toggle("show-dropdown");
}

// Logika untuk Buku Panduan
function bukaPanduan(e) {
    e.preventDefault();
    document.getElementById('modalPanduan').style.display = 'flex';
}
function tutupPanduan() {
    document.getElementById('modalPanduan').style.display = 'none';
}

// Menutup dropdown atau modal saat klik di luar area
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
