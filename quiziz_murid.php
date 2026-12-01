<?php
// SLearning — Halaman Pengerjaan Quiz Murid (mode mandiri & live/serentak)
session_start();
require_once __DIR__ . '/config/koneksi.php';
require_once __DIR__ . '/config/helpers.php';
require_once __DIR__ . '/config/quiz_lib.php';

session_guard($koneksi);
if (($_SESSION['jenis'] ?? '') !== 'murid') {
    header('Location: login.php'); exit;
}

$uid = (int)$_SESSION['user_id'];
$qid = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($qid === 0) { header('Location: murid.php?page=quiz'); exit; }

function quiz_flash_murid(string $pesan, string $tipe = 'info', string $judul = 'Quiz'): void {
    $_SESSION['flash_murid'] = ['pesan' => $pesan, 'tipe' => $tipe, 'judul' => $judul];
}

/* =========================
   1. Ambil quiz + validasi akses
   ========================= */
$s = mysqli_prepare($koneksi, "SELECT q.*, k.nama_kelas,
        UNIX_TIMESTAMP(q.live_mulai) AS live_mulai_ts,
        UNIX_TIMESTAMP(q.live_selesai) AS live_selesai_ts,
        UNIX_TIMESTAMP(NOW()) AS now_ts
    FROM quiz q
    JOIN kelas k ON k.id=q.kelas_id
    JOIN anggota_kelas ak ON ak.kelas_id=q.kelas_id
    WHERE q.id=? AND ak.user_id=? AND q.published_at IS NOT NULL
    LIMIT 1");
mysqli_stmt_bind_param($s, 'ii', $qid, $uid);
mysqli_stmt_execute($s);
$quiz = mysqli_fetch_assoc(mysqli_stmt_get_result($s));
mysqli_stmt_close($s);

if (!$quiz) {
    quiz_flash_murid('Quiz tidak ditemukan atau belum dipublikasikan oleh gurumu.', 'error', 'Quiz Tidak Tersedia');
    header('Location: murid.php?page=quiz'); exit;
}

/* =========================
   2. Cegah pengerjaan ganda
   ========================= */
$s = mysqli_prepare($koneksi, "SELECT id, skor, benar, total FROM quiz_hasil WHERE quiz_id=? AND user_id=? LIMIT 1");
mysqli_stmt_bind_param($s, 'ii', $qid, $uid);
mysqli_stmt_execute($s);
$sudah = mysqli_fetch_assoc(mysqli_stmt_get_result($s));
mysqli_stmt_close($s);

if ($sudah) {
    quiz_flash_murid('Kamu sudah mengerjakan quiz "' . $quiz['judul'] . '" dengan skor ' . (int)$sudah['skor'] . ' / 100.', 'info', 'Quiz Sudah Dikerjakan');
    header('Location: murid.php?page=quiz'); exit;
}

/* =========================
   3. Status live & waktu mulai
   ========================= */
$mode = $quiz['mode'] ?? 'mandiri';
$liveState = quiz_sinkron_live($koneksi, $quiz);
$nowTs = (int)$quiz['now_ts'];

if ($mode === 'live') {
    if ($liveState === 'off') {
        quiz_flash_murid('Sesi live quiz ini belum dimulai. Tunggu gurumu menekan tombol Mulai Live.', 'info', 'Menunggu Sesi Live');
        header('Location: murid.php?page=quiz'); exit;
    }
    if ($liveState === 'ended') {
        quiz_flash_murid('Sesi live quiz ini sudah berakhir.', 'error', 'Live Berakhir');
        header('Location: murid.php?page=quiz'); exit;
    }
    $startTs = (int)$quiz['live_mulai_ts'];
} else {
    $sesiKey = 'quiz_mulai_' . $qid;
    if (empty($_SESSION[$sesiKey])) $_SESSION[$sesiKey] = $nowTs;
    $startTs = (int)$_SESSION[$sesiKey];
}

$totalDetik = max(60, ((int)$quiz['durasi_menit']) * 60);
$elapsed = max(0, $nowTs - $startTs);
$durasiSoal = max(0, (int)($quiz['durasi_soal'] ?? 0));
$graceDetik = 25;

$isPost = ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['kerjakan']));

/* =========================
   4. Ambil & urutkan soal
   ========================= */
$soal_list = [];
$s = mysqli_prepare($koneksi, "SELECT id, pertanyaan, opsi_a, opsi_b, opsi_c, opsi_d, kunci, gambar FROM quiz_soal WHERE quiz_id=? ORDER BY id ASC");
mysqli_stmt_bind_param($s, 'i', $qid);
mysqli_stmt_execute($s);
$rr = mysqli_stmt_get_result($s);
while ($r = mysqli_fetch_assoc($rr)) $soal_list[] = $r;
mysqli_stmt_close($s);

if (!$soal_list) {
    quiz_flash_murid('Guru belum menambahkan soal ke quiz ini. Coba lagi nanti.', 'info', 'Quiz Belum Siap');
    header('Location: murid.php?page=quiz'); exit;
}

$soal_list = quiz_urutkan_soal($soal_list, $qid, !empty($quiz['acak_soal']));
$totalSoal = count($soal_list);

/* Batas efektif: durasi total atau jadwal per soal, mana yang lebih dulu habis. */
$batasSoalDetik = $durasiSoal > 0 ? $totalSoal * $durasiSoal : 0;
$detikEfektif = ($batasSoalDetik > 0 && $batasSoalDetik < $totalDetik) ? $batasSoalDetik : $totalDetik;
$sisaTotal = max(0, $detikEfektif - $elapsed);

/* Validasi batas waktu saat submit (sebelum jawaban dinilai). */
if ($isPost) {
    $boleh = true;
    if ($mode === 'live' && $liveState === 'off') $boleh = false;
    if ($nowTs > ($startTs + $detikEfektif + $graceDetik)) $boleh = false;
    if (!$boleh) {
        unset($_SESSION['quiz_mulai_' . $qid]);
        quiz_flash_murid('Waktu pengerjaan sudah habis. Jawaban tidak dikirim karena melewati batas waktu.', 'error', 'Waktu Habis');
        header('Location: murid.php?page=quiz'); exit;
    }
}

/* =========================
   5. Proses jawaban
   ========================= */
if ($isPost) {
    $benar = 0;
    $jawaban = [];
    foreach ($soal_list as $so) {
        $pil = strtoupper(trim($_POST['jwb_' . (int)$so['id']] ?? ''));
        if (!in_array($pil, ['A', 'B', 'C', 'D'], true)) $pil = '-';
        $jawaban[(int)$so['id']] = $pil;
        if ($pil === strtoupper($so['kunci'])) $benar++;
    }

    $skor = $totalSoal > 0 ? (int)round($benar / $totalSoal * 100) : 0;
    $jawabanJson = json_encode($jawaban);
    $durasiDipakai = max(0, $nowTs - $startTs);

    $s = mysqli_prepare($koneksi, "INSERT INTO quiz_hasil (quiz_id, user_id, benar, total, skor, jawaban, durasi_detik, dikerjakan_at) VALUES (?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)");
    mysqli_stmt_bind_param($s, 'iiiiisi', $qid, $uid, $benar, $totalSoal, $skor, $jawabanJson, $durasiDipakai);
    if (mysqli_stmt_execute($s)) {
        mysqli_stmt_close($s);
        unset($_SESSION['quiz_mulai_' . $qid]);
        quiz_flash_murid('Jawaban berhasil dikumpulkan! Skor kamu: ' . $skor . ' / 100 (' . $benar . ' benar dari ' . $totalSoal . ' soal).', 'success', 'Quiz Selesai');
        header('Location: murid.php?page=quiz'); exit;
    }
    mysqli_stmt_close($s);
    quiz_flash_murid('Terjadi kesalahan saat menyimpan jawaban. Mungkin quiz ini sudah pernah kamu kumpulkan.', 'error', 'Gagal Menyimpan');
    header('Location: murid.php?page=quiz'); exit;
}

/* =========================
   6. Posisi soal untuk mode per-soal
   ========================= */
$currentIndex = 0;
$sisaSoal = 0;
if ($durasiSoal > 0) {
    if ($elapsed >= $detikEfektif) {
        $currentIndex = $totalSoal - 1;
        $sisaSoal = 0;
    } else {
        $currentIndex = min($totalSoal - 1, (int)floor($elapsed / $durasiSoal));
        $sisaSoal = $durasiSoal - ($elapsed % $durasiSoal);
        if ($sisaSoal <= 0) $sisaSoal = $durasiSoal;
        if ($currentIndex === $totalSoal - 1) $sisaSoal = min($sisaSoal, $sisaTotal);
    }
}

if ($sisaTotal <= 0) {
    unset($_SESSION['quiz_mulai_' . $qid]);
    quiz_flash_murid('Waktu pengerjaan quiz ini sudah habis.', 'error', 'Waktu Habis');
    header('Location: murid.php?page=quiz'); exit;
}

$jsonConfig = json_encode([
    'perSoal' => $durasiSoal,
    'totalDetik' => $detikEfektif,
    'sisaTotal' => $sisaTotal,
    'elapsedAwal' => $elapsed,
    'serverNow' => $nowTs,
    'mulaiIndex' => $currentIndex,
    'totalSoal' => $totalSoal,
    'live' => $mode === 'live',
], JSON_UNESCAPED_UNICODE);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Mengerjakan Quiz: <?= e($quiz['judul']) ?> — SLearning</title>
<link rel="icon" type="image/png" href="assets/img/logo-slearning.png">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/slearning-responsive.css">
<style>
:root {
    --qz-ink: #1D261D; --qz-deep: #243424; --qz-sage: #577357; --qz-mid: #6D8C6D;
    --qz-soft: #F4F7F5; --qz-line: #D1E0D1; --qz-yellow: #FFF8D6; --qz-yellow-line: #F2E7B5;
    --qz-red: #B42318; --qz-red-soft: #FDECEA; --qz-red-line: #F5C2BC;
    --qz-white: #FFFFFF; --qz-shadow: 0 16px 40px rgba(47, 64, 47, .1);
}
* { box-sizing: border-box; }
html { scroll-behavior: smooth; }
body {
    margin: 0; min-height: 100vh; background: var(--qz-soft); color: var(--qz-ink);
    font-family: 'Plus Jakarta Sans', system-ui, sans-serif;
    padding-bottom: 96px;
}
a { color: inherit; text-decoration: none; }
button { font: inherit; }

.qz-topbar {
    position: sticky; top: 0; z-index: 50; display: flex; justify-content: space-between; align-items: center;
    gap: 18px; flex-wrap: wrap; padding: 16px 28px; color: #fff;
    background: linear-gradient(120deg, #1D261D 0%, #2F402F 55%, #466046 100%);
    box-shadow: 0 10px 30px rgba(29, 38, 29, .2);
}
.qz-top-left { display: flex; align-items: center; gap: 16px; min-width: 0; }
.qz-exit {
    display: inline-flex; align-items: center; gap: 6px; padding: 8px 12px; border-radius: 9px;
    background: rgba(255,255,255,.1); border: 1px solid rgba(255,255,255,.16);
    font-size: 11px; font-weight: 800; color: #fff; flex-shrink: 0; transition: .2s ease;
}
.qz-exit:hover { background: rgba(255,255,255,.18); }
.qz-topbar h1 { margin: 0; font-size: 17px; font-weight: 800; line-height: 1.3; letter-spacing: -.01em; }
.qz-topbar p { margin: 4px 0 0; font-size: 11px; font-weight: 600; color: rgba(255,255,255,.66); display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.qz-top-right { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
.qz-live-pill {
    display: inline-flex; align-items: center; gap: 7px; padding: 7px 12px; border-radius: 999px;
    background: rgba(228,87,46,.18); border: 1px solid rgba(255,143,119,.4); color: #FFC7B8;
    font-size: 10px; font-weight: 800; letter-spacing: .12em;
}
.qz-live-dot {
    width: 7px; height: 7px; border-radius: 50%; background: #FF7A54;
    box-shadow: 0 0 0 0 rgba(255,122,84,.5); animation: qzPulse 1.7s infinite;
}
@keyframes qzPulse { 70% { box-shadow: 0 0 0 8px rgba(255,122,84,0); } 100% { box-shadow: 0 0 0 0 rgba(255,122,84,0); } }
.qz-timer {
    display: flex; align-items: center; gap: 10px; padding: 8px 14px; border-radius: 12px;
    background: rgba(255,255,255,.1); border: 1px solid rgba(255,255,255,.18);
}
.qz-timer small { display: block; font-size: 8.5px; font-weight: 800; letter-spacing: .12em; color: rgba(255,255,255,.6); text-transform: uppercase; }
.qz-timer strong { display: block; font-size: 20px; font-weight: 800; line-height: 1.05; font-variant-numeric: tabular-nums; }
.qz-timer.is-warning { background: var(--qz-red-soft); border-color: var(--qz-red-line); color: var(--qz-red); }
.qz-timer.is-warning small { color: rgba(180,35,24,.6); }

.qz-stage { max-width: 860px; margin: 0 auto; padding: 24px 20px 40px; }
.qz-progress-wrap { margin-bottom: 18px; }
.qz-progress-info { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 8px; }
.qz-progress-info span { font-size: 11px; font-weight: 800; color: var(--qz-sage); letter-spacing: .03em; }
.qz-progress-info b { font-weight: 800; color: var(--qz-ink); }
.qz-progress-bar { height: 9px; border-radius: 999px; background: #E3ECE3; overflow: hidden; }
.qz-progress-bar span { display: block; height: 100%; width: 0; border-radius: inherit; background: linear-gradient(90deg, #6D8C6D, #2F402F); transition: width .35s ease; }
.qz-question-timer { display: flex; align-items: center; gap: 9px; margin-top: 10px; }
.qz-question-timer .bar { flex: 1; height: 5px; border-radius: 999px; background: #E3ECE3; overflow: hidden; }
.qz-question-timer .bar span { display: block; height: 100%; width: 100%; border-radius: inherit; background: #E4572E; transition: width .35s linear; }
.qz-question-timer small { font-size: 10px; font-weight: 800; color: var(--qz-sage); white-space: nowrap; }

.qz-slide { display: none; }
.qz-slide.active { display: block; animation: qzSlideIn .28s ease-out; }
@keyframes qzSlideIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: translateY(0); } }
.qz-question-card {
    background: var(--qz-white); border: 1px solid var(--qz-line); border-radius: 22px;
    padding: 28px; box-shadow: var(--qz-shadow);
}
.qz-q-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 18px; }
.qz-q-number {
    display: inline-flex; align-items: center; gap: 7px; padding: 6px 11px; border-radius: 999px;
    background: var(--qz-yellow); border: 1px solid var(--qz-yellow-line);
    font-size: 10px; font-weight: 800; letter-spacing: .08em; color: #7A5A12;
}
.qz-question-card h2 {
    margin: 0 0 20px; font-size: 19px; line-height: 1.55; font-weight: 800;
    color: var(--qz-ink); letter-spacing: -.01em;
}
.qz-question-image {
    display: block; max-width: 100%; max-height: 380px; margin: 0 auto 22px;
    border-radius: 14px; border: 1px solid var(--qz-line); object-fit: contain; background: var(--qz-soft);
}
.qz-options { display: grid; gap: 10px; }
.qz-option {
    position: relative; display: flex; align-items: center; gap: 14px; padding: 14px 16px;
    border: 2px solid var(--qz-line); border-radius: 14px; background: #fff;
    cursor: pointer; transition: border-color .2s ease, background .2s ease, transform .15s ease;
}
.qz-option:hover { border-color: var(--qz-mid); background: #F8FBF8; transform: translateX(2px); }
.qz-option input { position: absolute; opacity: 0; pointer-events: none; }
.qz-letter {
    display: flex; align-items: center; justify-content: center; flex-shrink: 0;
    width: 34px; height: 34px; border-radius: 10px; background: var(--qz-soft); border: 1px solid var(--qz-line);
    color: var(--qz-sage); font-size: 13px; font-weight: 800; transition: .2s ease;
}
.qz-option-text { flex: 1; font-size: 13.5px; font-weight: 600; line-height: 1.5; color: var(--qz-ink); }
.qz-tick { display: none; width: 22px; height: 22px; border-radius: 50%; background: var(--qz-sage); color: #fff; align-items: center; justify-content: center; font-size: 12px; flex-shrink: 0; }
.qz-option.is-checked { border-color: var(--qz-sage); background: #F1F7F1; box-shadow: 0 0 0 3px rgba(87,115,87,.08); }
.qz-option.is-checked .qz-letter { background: var(--qz-sage); border-color: var(--qz-sage); color: #fff; }
.qz-option.is-checked .qz-tick { display: flex; }

.qz-all-mode .qz-slide { display: block; margin-bottom: 18px; }
.qz-all-mode .qz-question-card { box-shadow: 0 8px 22px rgba(47,64,47,.06); }

.qz-footer {
    position: fixed; left: 0; right: 0; bottom: 0; z-index: 40;
    display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap;
    padding: 14px 28px; background: rgba(255,255,255,.96); border-top: 1px solid var(--qz-line);
    box-shadow: 0 -10px 30px rgba(47,64,47,.08); backdrop-filter: blur(8px);
}
.qz-footer-left { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
.qz-answered { font-size: 11px; font-weight: 800; color: var(--qz-sage); }
.qz-answered b { font-size: 14px; color: var(--qz-ink); }
.qz-dots { display: flex; align-items: center; gap: 5px; flex-wrap: wrap; max-width: 360px; }
.qz-dot { width: 9px; height: 9px; border-radius: 50%; background: #DCE7DC; border: 1px solid #C6D8C6; }
.qz-dot.is-done { background: var(--qz-sage); border-color: var(--qz-sage); }
.qz-dot.is-current { outline: 2px solid rgba(87,115,87,.3); outline-offset: 2px; }
.qz-footer-right { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
.qz-submit {
    display: inline-flex; align-items: center; justify-content: center; gap: 8px;
    padding: 12px 24px; border: 0; border-radius: 12px; background: var(--qz-deep); color: #fff;
    font-size: 13px; font-weight: 800; cursor: pointer; transition: .2s ease;
}
.qz-submit:hover { background: #111711; transform: translateY(-1px); }
.qz-hint { font-size: 10.5px; font-weight: 700; color: var(--qz-sage); max-width: 220px; text-align: right; }
.qz-hint.is-warning { color: var(--qz-red); }

.qz-wait { max-width: 640px; margin: 40px auto; padding: 30px; text-align: center; background: #fff; border: 1px solid var(--qz-line); border-radius: 20px; }

@media (max-width: 720px) {
    .qz-topbar { padding: 14px 16px; }
    .qz-top-left { width: 100%; }
    .qz-topbar h1 { font-size: 15px; }
    .qz-stage { padding: 18px 14px 30px; }
    .qz-question-card { padding: 20px; border-radius: 18px; }
    .qz-question-card h2 { font-size: 16.5px; }
    .qz-footer { padding: 12px 14px; }
    .qz-footer-left { width: 100%; }
    .qz-footer-right { width: 100%; justify-content: space-between; }
    .qz-hint { text-align: left; max-width: none; flex: 1; }
    .qz-submit { padding: 11px 18px; }
    .qz-dots { max-width: 100%; }
}
@media (prefers-reduced-motion: reduce) {
    .qz-live-dot { animation: none; }
    .qz-slide.active { animation: none; }
    .qz-option:hover { transform: none; }
}
</style>
</head>
<body>

<header class="qz-topbar">
    <div class="qz-top-left">
        <a class="qz-exit" href="murid.php?page=quiz"><?= svg_icon('arrow-left', 13, 2) ?> Keluar</a>
        <div>
            <h1><?= e($quiz['judul']) ?></h1>
            <p>
                <span><?= e($quiz['nama_kelas']) ?></span>
                <span>•</span>
                <span><?= $totalSoal ?> soal</span>
                <span>•</span>
                <span><?= e(quiz_format_durasi($durasiSoal)) ?>/soal</span>
                <span>•</span>
                <span><?= (int)$quiz['durasi_menit'] ?> menit total</span>
            </p>
        </div>
    </div>
    <div class="qz-top-right">
        <?php if ($mode === 'live'): ?><span class="qz-live-pill"><span class="qz-live-dot"></span>LIVE</span><?php endif; ?>
        <div class="qz-timer" id="timerBox">
            <div><small>Sisa waktu</small><strong id="countdown">--:--</strong></div>
        </div>
    </div>
</header>

<main class="qz-stage">
    <div class="qz-progress-wrap">
        <div class="qz-progress-info">
            <span id="questionLabel"><?= $durasiSoal > 0 ? 'Soal ' . ($currentIndex + 1) . ' dari ' . $totalSoal : 'Semua soal' ?></span>
            <span id="progressLabel">0 dari <?= $totalSoal ?> terjawab</span>
        </div>
        <div class="qz-progress-bar"><span id="progressBar"></span></div>
        <div class="qz-question-timer" id="questionTimer" style="<?= $durasiSoal > 0 ? '' : 'display:none' ?>">
            <small>Soal ini</small>
            <div class="bar"><span id="questionBar"></span></div>
            <small id="questionCountdown"><?= $durasiSoal > 0 ? gmdate('i:s', $sisaSoal) : '--:--' ?></small>
        </div>
    </div>

    <form method="POST" id="quizForm" class="<?= $durasiSoal > 0 ? '' : 'qz-all-mode' ?>">
        <input type="hidden" name="kerjakan" value="1">
        <?php foreach($soal_list as $i => $so): ?>
            <section class="qz-slide <?= $i === $currentIndex ? 'active' : '' ?>" data-index="<?= $i ?>" data-soal-id="<?= (int)$so['id'] ?>">
                <div class="qz-question-card">
                    <div class="qz-q-head">
                        <span class="qz-q-number">SOAL <?= $i + 1 ?> / <?= $totalSoal ?></span>
                        <span style="font-size:10px;font-weight:800;color:var(--qz-sage);letter-spacing:.05em;text-transform:uppercase">Pilih satu jawaban</span>
                    </div>
                    <h2><?= nl2br(e($so['pertanyaan'])) ?></h2>
                    <?php
                      $gambarSoal = trim((string)($so['gambar'] ?? ''));
                      if ($gambarSoal !== '' && is_file(__DIR__ . '/' . ltrim($gambarSoal, '/'))) :
                    ?>
                        <img src="<?= e(ltrim($gambarSoal, '/')) ?>" alt="Foto soal <?= $i + 1 ?>" class="qz-question-image">
                    <?php endif; ?>
                    <div class="qz-options">
                        <?php foreach(['A' => $so['opsi_a'], 'B' => $so['opsi_b'], 'C' => $so['opsi_c'], 'D' => $so['opsi_d']] as $huruf => $teks): ?>
                            <label class="qz-option">
                                <input type="radio" name="jwb_<?= (int)$so['id'] ?>" value="<?= e($huruf) ?>" class="qz-radio">
                                <span class="qz-letter"><?= e($huruf) ?></span>
                                <span class="qz-option-text"><?= e($teks) ?></span>
                                <span class="qz-tick">✓</span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
        <?php endforeach; ?>
    </form>
</main>

<footer class="qz-footer">
    <div class="qz-footer-left">
        <span class="qz-answered"><b id="answeredCount">0</b> / <?= $totalSoal ?> terjawab</span>
        <div class="qz-dots" id="dots">
            <?php for($i = 0; $i < $totalSoal; $i++): ?><span class="qz-dot" data-dot="<?= $i ?>"></span><?php endfor; ?>
        </div>
    </div>
    <div class="qz-footer-right">
        <span class="qz-hint" id="submitHint"><?= $durasiSoal > 0 ? 'Soal berganti otomatis saat waktunya habis.' : 'Periksa kembali jawabanmu sebelum mengumpulkan.' ?></span>
        <button type="submit" form="quizForm" class="qz-submit" id="submitBtn"><?= svg_icon('check-circle', 16, 2) ?> Kumpulkan Jawaban</button>
    </div>
</footer>

<script>
(function(){
    var cfg = <?= $jsonConfig ?>;
    var form = document.getElementById('quizForm');
    var slides = Array.prototype.slice.call(document.querySelectorAll('.qz-slide'));
    var dots = Array.prototype.slice.call(document.querySelectorAll('.qz-dot'));
    var countdown = document.getElementById('countdown');
    var timerBox = document.getElementById('timerBox');
    var questionTimer = document.getElementById('questionTimer');
    var questionBar = document.getElementById('questionBar');
    var questionCountdown = document.getElementById('questionCountdown');
    var questionLabel = document.getElementById('questionLabel');
    var progressLabel = document.getElementById('progressLabel');
    var progressBar = document.getElementById('progressBar');
    var answeredCount = document.getElementById('answeredCount');
    var submitHint = document.getElementById('submitHint');
    var submitBtn = document.getElementById('submitBtn');
    var submitted = false;

    if (!slides.length) return;

    var offset = cfg.serverNow * 1000 - Date.now();
    var startMs = cfg.serverNow * 1000 - cfg.elapsedAwal * 1000;
    var totalMs = cfg.totalDetik * 1000;
    var perSoalMs = cfg.perSoal > 0 ? cfg.perSoal * 1000 : 0;
    var lastIndex = -1;

    function serverNow() { return Date.now() + offset; }
    function format(s) {
        s = Math.max(0, Math.ceil(s));
        var m = Math.floor(s / 60), d = s % 60;
        return (m < 10 ? '0' : '') + m + ':' + (d < 10 ? '0' : '') + d;
    }
    function answeredNames() {
        var set = new Set();
        form.querySelectorAll('.qz-radio:checked').forEach(function(r){ set.add(r.name); });
        return set;
    }
    function updateProgress() {
        var set = answeredNames();
        answeredCount.textContent = set.size;
        progressLabel.textContent = set.size + ' dari ' + cfg.totalSoal + ' terjawab';
        dots.forEach(function(dot, i){
            var slide = slides[i];
            var checked = slide ? slide.querySelector('.qz-radio:checked') : null;
            dot.classList.toggle('is-done', !!checked);
        });
        if (cfg.perSoal <= 0) {
            progressBar.style.width = (cfg.totalSoal ? (set.size / cfg.totalSoal * 100) : 0) + '%';
        }
        submitHint.classList.toggle('is-warning', set.size < cfg.totalSoal);
        submitHint.textContent = set.size >= cfg.totalSoal
            ? 'Semua soal sudah dijawab. Siap dikumpulkan.'
            : 'Masih ada ' + (cfg.totalSoal - set.size) + ' soal yang belum dijawab.';
    }
    function showSlide(index) {
        if (index < 0 || index >= slides.length) return;
        slides.forEach(function(s, i){ s.classList.toggle('active', i === index); });
        dots.forEach(function(d, i){
            d.classList.toggle('is-current', i === index);
        });
        questionLabel.textContent = 'Soal ' + (index + 1) + ' dari ' + cfg.totalSoal;
        if (cfg.perSoal <= 0) progressBar.style.width = (answeredNames().size / cfg.totalSoal * 100) + '%';
        else progressBar.style.width = ((index + 1) / cfg.totalSoal * 100) + '%';
        if (lastIndex !== index) {
            window.scrollTo({ top: 0, behavior: 'smooth' });
            lastIndex = index;
        }
    }
    function submitForm(auto) {
        if (submitted) return;
        submitted = true;
        if (auto) {
            submitBtn.disabled = true;
            submitBtn.textContent = 'Mengumpulkan...';
        }
        form.submit();
    }

    var tick = function(){
        var elapsed = Math.max(0, (serverNow() - startMs) / 1000);
        var sisa = Math.max(0, cfg.totalDetik - elapsed);
        countdown.textContent = format(sisa);
        timerBox.classList.toggle('is-warning', sisa <= 60);

        if (cfg.perSoal > 0) {
            var idx = Math.min(cfg.totalSoal - 1, Math.floor(elapsed / cfg.perSoal));
            var sisaSoal = cfg.perSoal - (elapsed % cfg.perSoal);
            if (idx === cfg.totalSoal - 1) sisaSoal = Math.min(sisaSoal, sisa);
            if (sisaSoal <= 0) sisaSoal = cfg.perSoal;
            questionCountdown.textContent = format(sisaSoal);
            questionBar.style.width = Math.max(0, Math.min(100, (sisaSoal / cfg.perSoal) * 100)) + '%';
            if (idx !== lastIndex || lastIndex === -1) showSlide(idx);
        } else {
            questionTimer.style.display = 'none';
        }

        if (sisa <= 0) {
            submitForm(true);
        }
    };

    form.addEventListener('change', function(e){
        var label = e.target.closest ? e.target.closest('.qz-option') : null;
        if (label && e.target.classList.contains('qz-radio')) {
            label.parentElement.querySelectorAll('.qz-option').forEach(function(opt){ opt.classList.remove('is-checked'); });
            label.classList.add('is-checked');
        }
        updateProgress();
    });

    submitBtn.addEventListener('click', function(e){
        e.preventDefault();
        var set = answeredNames();
        if (set.size < cfg.totalSoal) {
            var pesan = 'Masih ada ' + (cfg.totalSoal - set.size) + ' soal yang belum dijawab. Tetap kumpulkan?';
            if (window.SLDialog && typeof window.SLDialog.confirm === 'function') {
                window.SLDialog.confirm(pesan, { title: 'Kumpulkan Jawaban', okText: 'Ya, kumpulkan', cancelText: 'Periksa lagi' }).then(function(ok){ if (ok) submitForm(false); });
            } else if (confirm(pesan)) {
                submitForm(false);
            }
            return;
        }
        submitForm(false);
    });

    document.addEventListener('keydown', function(e){
        if (document.activeElement && ['INPUT','TEXTAREA','SELECT'].indexOf(document.activeElement.tagName) !== -1) return;
        var map = { '1':'A', '2':'B', '3':'C', '4':'D', 'a':'A', 'b':'B', 'c':'C', 'd':'D' };
        var huruf = map[(e.key || '').toLowerCase()];
        if (!huruf) return;
        var slide = slides[lastIndex];
        if (!slide) return;
        var radio = slide.querySelector('.qz-radio[value="' + huruf + '"]');
        if (radio) { radio.checked = true; radio.dispatchEvent(new Event('change', { bubbles: true })); }
    });

    // Inisialisasi tampilan.
    if (cfg.perSoal > 0) {
        showSlide(cfg.mulaiIndex);
    } else {
        slides.forEach(function(s){ s.classList.add('active'); });
        progressBar.style.width = '0%';
    }
    if (cfg.perSoal > 0) {
        questionTimer.style.display = '';
        questionBar.style.width = (Math.max(1, cfg.sisaTotal) ? 100 : 0) + '%';
        if (cfg.mulaiIndex === cfg.totalSoal - 1) {
            questionCountdown.textContent = format(Math.min(cfg.perSoal, cfg.sisaTotal));
        }
    }
    updateProgress();
    tick();
    setInterval(tick, 1000);
})();
</script>
<script src="assets/js/sl-dialog.js"></script>
</body>
</html>
