<?php
/**
 * SLearning — Pratinjau Quiziz (POV Guru)
 * Menampilkan daftar soal, opsi, foto lampiran, dan kunci jawaban.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* =========================
   1. KONEKSI DATABASE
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
    die('Koneksi database $koneksi tidak ditemukan.');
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

/* =========================
   2. AUTENTIKASI GURU
   ========================= */
if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
$user_id = (int)$_SESSION['user_id'];
$jenis_user = $_SESSION['jenis'] ?? '';

if ($jenis_user === 'murid') {
    header('Location: murid.php');
    exit;
}

$quiz_id = (int)($_GET['id'] ?? 0);
if ($quiz_id <= 0) {
    header('Location: guru.php?page=quiz');
    exit;
}

/* =========================
   3. AMBIL DATA QUIZ & SOAL
   ========================= */
$stmt = mysqli_prepare($koneksi, "SELECT q.*, k.nama_kelas, UNIX_TIMESTAMP(q.live_mulai) AS live_mulai_ts, UNIX_TIMESTAMP(q.live_selesai) AS live_selesai_ts, UNIX_TIMESTAMP(NOW()) AS now_ts FROM quiz q JOIN kelas k ON k.id = q.kelas_id WHERE q.id = ? AND q.guru_id = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, "ii", $quiz_id, $user_id);
mysqli_stmt_execute($stmt);
$resQuiz = mysqli_stmt_get_result($stmt);
$quiz = mysqli_fetch_assoc($resQuiz);
mysqli_stmt_close($stmt);

if (!$quiz) {
    die('<div style="font-family:sans-serif; text-align:center; padding:50px;"><h2>Quiz tidak ditemukan atau Anda tidak memiliki akses.</h2><a href="guru.php?page=quiz">Kembali ke Dashboard Guru</a></div>');
}

// Ambil semua soal beserta kolom gambar
$stmtSoal = mysqli_prepare($koneksi, "SELECT id, pertanyaan, opsi_a, opsi_b, opsi_c, opsi_d, kunci, gambar FROM quiz_soal WHERE quiz_id = ? ORDER BY id ASC");
mysqli_stmt_bind_param($stmtSoal, "i", $quiz_id);
mysqli_stmt_execute($stmtSoal);
$resSoal = mysqli_stmt_get_result($stmtSoal);
$list_soal = [];
while ($row = mysqli_fetch_assoc($resSoal)) {
    // Normalisasi URL & Cek Keberadaan File Gambar
    $row['gambar_url'] = '';
    if (!empty($row['gambar'])) {
        $cleanPath = ltrim($row['gambar'], '/');
        if (file_exists(__DIR__ . '/' . $cleanPath)) {
            $row['gambar_url'] = $cleanPath;
        }
    }
    $list_soal[] = $row;
}
mysqli_stmt_close($stmtSoal);

if (function_exists('quiz_urutkan_soal')) {
    $list_soal = quiz_urutkan_soal($list_soal, $quiz_id, !empty($quiz['acak_soal']));
}
$modeQuiz = $quiz['mode'] ?? 'mandiri';
$durasiSoal = (int)($quiz['durasi_soal'] ?? 0);
$liveState = function_exists('quiz_live_state') ? quiz_live_state($quiz, (int)($quiz['now_ts'] ?? time())) : 'off';
$sudahPublikasi = !empty($quiz['published_at']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Pratinjau Kuis — <?= e($quiz['judul']) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="icon" type="image/png" href="assets/img/logo-slearning.png">
<style>
@import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap');

:root { 
    --sage-body: #F4F7F5;
    --sage-50: #E8F0E8;
    --sage-100: #D1E0D1;
    --sage-500: #6D8C6D;
    --sage-600: #577357;
    --sage-800: #2F402F;
    --sage-900: #1D261D;
    --nav-yellow: #FFF8D6;
    --nav-yellow-dark: #F2E7B5;
    --sage-300: #9FBA9F;
    --radius-sm: 12px;
    --radius-md: 16px;
    --radius-lg: 24px;
    --shadow-sm: 0 4px 12px rgba(109, 140, 109, 0.05);
    --shadow-md: 0 8px 24px rgba(109, 140, 109, 0.08);
    --green-bg: #E8F0E8; --green-tx: #2F402F; --green-bd: #D1E0D1;
}

* { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Plus Jakarta Sans', sans-serif; }
body { background: var(--sage-body); color: var(--sage-900); min-height: 100vh; padding: 24px 16px; }

.quiz-container { max-width: 900px; margin: 0 auto; }
.card-quiz { background: #FFFFFF; border-radius: var(--radius-lg); padding: 28px 32px; border: 1px solid var(--sage-100); box-shadow: var(--shadow-sm); margin-bottom: 24px; }

.qz-preview-hero {
    position: relative; overflow: hidden; margin-bottom: 20px; padding: 28px 30px;
    border-radius: var(--radius-lg); color: #fff;
    background: linear-gradient(135deg, #243424 0%, #3D553D 52%, #6D8C6D 100%);
    box-shadow: 0 18px 40px rgba(47, 64, 47, 0.16);
    display: flex; justify-content: space-between; align-items: center; gap: 24px; flex-wrap: wrap;
}
.qz-preview-hero::after {
    content: ''; position: absolute; right: -80px; top: -110px; width: 280px; height: 280px;
    border-radius: 50%; background: rgba(255, 248, 214, 0.13);
}
.qz-preview-copy { position: relative; z-index: 1; max-width: 540px; }
.qz-preview-kicker {
    display: inline-flex; align-items: center; gap: 6px; padding: 5px 11px; border-radius: 999px;
    background: rgba(255,255,255,.14); border: 1px solid rgba(255,255,255,.2);
    font-size: 9.5px; font-weight: 800; letter-spacing: .14em;
}
.qz-preview-hero h1 { margin: 12px 0 8px; font-size: 25px; line-height: 1.22; letter-spacing: -.02em; color: #fff; }
.qz-preview-meta { display: flex; gap: 7px; flex-wrap: wrap; }
.qz-preview-chip {
    display: inline-flex; align-items: center; gap: 5px; padding: 5px 10px; border-radius: 999px;
    background: rgba(255,255,255,.1); border: 1px solid rgba(255,255,255,.16);
    font-size: 10.5px; font-weight: 700; color: rgba(255,255,255,.85);
}
.qz-preview-chip svg { width: 12px; height: 12px; }
.qz-preview-status { position: relative; z-index: 1; display: grid; gap: 8px; justify-items: end; }
.qz-preview-live {
    display: inline-flex; align-items: center; gap: 7px; padding: 7px 13px; border-radius: 999px;
    background: rgba(228,87,46,.2); border: 1px solid rgba(255,143,119,.45); color: #FFC7B8;
    font-size: 10px; font-weight: 800; letter-spacing: .12em;
}
.qz-preview-live-dot {
    width: 7px; height: 7px; border-radius: 50%; background: #FF7A54;
    box-shadow: 0 0 0 0 rgba(255,122,84,.5); animation: qzPreviewPulse 1.7s infinite;
}
@keyframes qzPreviewPulse { 70% { box-shadow: 0 0 0 8px rgba(255,122,84,0); } 100% { box-shadow: 0 0 0 0 rgba(255,122,84,0); } }
.qz-preview-state {
    display: inline-flex; align-items: center; gap: 7px; padding: 6px 12px; border-radius: 999px;
    background: rgba(255,255,255,.12); border: 1px solid rgba(255,255,255,.18);
    font-size: 10px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase;
}
.qz-preview-state .dot { width: 6px; height: 6px; border-radius: 50%; background: #FFF8D6; }
.qz-preview-state.published { color: #DCEBDC; }
.qz-preview-state.draft { color: #FFE9A8; }

.preview-badge { display: inline-flex; align-items: center; gap: 7px; background: var(--nav-yellow); border: 1px solid var(--nav-yellow-dark); padding: 8px 16px; border-radius: 50px; font-size: 12px; font-weight: 800; color: var(--sage-800); }

/* TAMPILAN GAMBAR SOAL */
.soal-gambar-box {
    margin: 16px 0 20px 0;
    text-align: center;
    background: var(--sage-50);
    padding: 12px;
    border-radius: var(--radius-md);
    border: 1px solid var(--sage-100);
}
.soal-gambar {
    max-width: 100%;
    max-height: 380px;
    border-radius: 12px;
    object-fit: contain;
    box-shadow: var(--shadow-sm);
}

.soal-card { border-bottom: 1px solid var(--sage-100); padding-bottom: 24px; margin-bottom: 24px; }
.soal-card:last-child { border-bottom: none; margin-bottom: 0; padding-bottom: 0; }
.soal-title { font-size: 15.5px; font-weight: 700; color: var(--sage-900); line-height: 1.6; margin-bottom: 16px; }

.opsi-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.opsi-box { display: flex; align-items: center; gap: 7px; padding: 12px 16px; border-radius: var(--radius-md); border: 1px solid var(--sage-100); font-size: 13.5px; background: #F4F7F5; color: var(--sage-800); font-weight: 500; }
.opsi-box.kunci-benar { background: var(--green-bg); border-color: var(--green-bd); color: var(--green-tx); font-weight: 700; }

.btn-back { display: inline-flex; align-items: center; gap: 8px; background: var(--sage-800); color: #fff; padding: 12px 24px; border-radius: 50px; text-decoration: none; font-size: 13.5px; font-weight: 700; }
.btn-back:hover { background: var(--sage-900); }
.btn-back svg { width: 15px; height: 15px; }

@media (max-width: 640px) {
    body { padding: 16px 12px; }
    .qz-preview-hero { padding: 22px; }
    .qz-preview-hero h1 { font-size: 21px; }
    .qz-preview-status { justify-items: start; }
    .card-quiz { padding: 20px; }
    .opsi-grid { grid-template-columns: 1fr; }
}
</style>
<link rel="stylesheet" href="assets/css/slearning-responsive.css">
</head>
<body>

<div class="quiz-container">
  <div style="margin-bottom: 16px;">
    <a href="guru.php?page=quiz&kelola_quiz=<?= $quiz_id ?>" class="btn-back"><?= svg_icon('arrow-left', 15, 2) ?> Kembali ke Kelola Soal Guru</a>
  </div>

  <div class="qz-preview-hero">
    <div class="qz-preview-copy">
      <span class="qz-preview-kicker">PRATINJAU GURU</span>
      <h1><?= e($quiz['judul']) ?></h1>
      <div class="qz-preview-meta">
        <span class="qz-preview-chip"><?= svg_icon('map-pin', 12, 2) ?> <?= e($quiz['nama_kelas']) ?></span>
        <span class="qz-preview-chip"><?= svg_icon('file-text', 12, 2) ?> <?= count($list_soal) ?> soal</span>
        <span class="qz-preview-chip"><?= svg_icon('clock', 12, 2) ?> <?= (int)$quiz['durasi_menit'] ?> menit total</span>
        <span class="qz-preview-chip"><?= svg_icon('hourglass', 12, 2) ?> <?= e(quiz_format_durasi($durasiSoal)) ?>/soal</span>
        <span class="qz-preview-chip"><?= svg_icon('settings', 12, 2) ?> <?= e(quiz_mode_label($modeQuiz)) ?></span>
      </div>
    </div>
    <div class="qz-preview-status">
      <?php if ($liveState === 'live'): ?>
        <span class="qz-preview-live"><span class="qz-preview-live-dot"></span>LIVE BERLANGSUNG</span>
      <?php endif; ?>
      <span class="qz-preview-state <?= $sudahPublikasi ? 'published' : 'draft' ?>"><span class="dot"></span><?= $sudahPublikasi ? 'Dipublikasikan' : 'Draft' ?></span>
    </div>
  </div>

  <div class="card-quiz">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;border-bottom:2px dashed var(--sage-100);padding-bottom:16px;margin-bottom:22px">
      <div>
        <div style="font-size:15px;font-weight:800;color:var(--sage-900)">Daftar Soal</div>
        <div style="font-size:11.5px;color:var(--sage-600);margin-top:3px"><?= !empty($quiz['acak_soal']) ? 'Urutan soal diacak (sama untuk semua murid).' : 'Urutan soal sesuai nomor.' ?></div>
      </div>
      <span class="preview-badge"><?= svg_icon('search', 14, 2) ?> Hanya pratinjau</span>
    </div>

    <?php if (empty($list_soal)): ?>
      <div style="text-align:center; padding:40px; color:var(--sage-600);">Belum ada soal pada quiz ini.</div>
    <?php else: foreach ($list_soal as $idx => $soal): 
      $nomor = $idx + 1;
      $kunci = strtoupper(trim($soal['kunci']));
    ?>
      <div class="soal-card">
        <div style="font-size:12px; font-weight:800; color:var(--sage-500); margin-bottom:6px;">SOAL NOMOR <?= $nomor ?></div>
        <div class="soal-title"><?= nl2br(e($soal['pertanyaan'])) ?></div>

        <!-- FOTO SOAL JIKA TERSEDIA -->
        <?php if (!empty($soal['gambar_url'])): ?>
          <div class="soal-gambar-box">
            <img src="<?= e($soal['gambar_url']) ?>" alt="Foto Soal Nomor <?= $nomor ?>" class="soal-gambar">
          </div>
        <?php endif; ?>

        <!-- OPSI JAWABAN -->
        <div class="opsi-grid">
          <div class="opsi-box <?= $kunci === 'A' ? 'kunci-benar' : '' ?>">
            <strong>A.</strong> <?= e($soal['opsi_a']) ?> <?= $kunci === 'A' ? svg_icon('check', 13, 2).' (Kunci)' : '' ?>
          </div>
          <div class="opsi-box <?= $kunci === 'B' ? 'kunci-benar' : '' ?>">
            <strong>B.</strong> <?= e($soal['opsi_b']) ?> <?= $kunci === 'B' ? svg_icon('check', 13, 2).' (Kunci)' : '' ?>
          </div>
          <div class="opsi-box <?= $kunci === 'C' ? 'kunci-benar' : '' ?>">
            <strong>C.</strong> <?= e($soal['opsi_c']) ?> <?= $kunci === 'C' ? svg_icon('check', 13, 2).' (Kunci)' : '' ?>
          </div>
          <div class="opsi-box <?= $kunci === 'D' ? 'kunci-benar' : '' ?>">
            <strong>D.</strong> <?= e($soal['opsi_d']) ?> <?= $kunci === 'D' ? svg_icon('check', 13, 2).' (Kunci)' : '' ?>
          </div>
        </div>
      </div>
    <?php endforeach; endif; ?>
  </div>
</div>

</body>
</html>