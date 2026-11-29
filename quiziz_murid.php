<?php
// SLearning — Halaman Pengerjaan Quiz Khusus Murid (Focus Mode)
session_start();
require_once __DIR__ . '/config/koneksi.php';
require_once __DIR__ . '/config/helpers.php';

// Validasi sesi + hanya murid yang boleh mengerjakan quiz
session_guard($koneksi);
if (($_SESSION['jenis'] ?? '') !== 'murid') { 
    header("Location: login.php"); exit; 
}

$uid = (int)$_SESSION['user_id'];
$qid = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($qid === 0) { header("Location: murid.php?page=quiz"); exit; }

// 1. Cek Akses Murid ke Quiz Ini (Apakah dia anggota kelas dan quiz sudah dipublikasikan?)
$s = mysqli_prepare($koneksi, "SELECT q.*, k.nama_kelas FROM quiz q JOIN kelas k ON k.id=q.kelas_id JOIN anggota_kelas ak ON ak.kelas_id=q.kelas_id WHERE q.id=? AND ak.user_id=? AND q.published_at IS NOT NULL LIMIT 1");
mysqli_stmt_bind_param($s, 'ii', $qid, $uid); mysqli_stmt_execute($s);
$quiz = mysqli_fetch_assoc(mysqli_stmt_get_result($s)); mysqli_stmt_close($s);

if (!$quiz) { 
    $_SESSION['flash_murid'] = ['pesan'=>'Quiz tidak ditemukan atau belum dipublikasikan oleh gurumu.', 'tipe'=>'error', 'judul'=>'Quiz Tidak Tersedia'];
    header("Location: murid.php?page=quiz"); exit; // Ditolak
}

// 2. Cek apakah murid sudah mengerjakan quiz ini (Cegah kerja 2 kali)
$s = mysqli_prepare($koneksi, "SELECT id, skor FROM quiz_hasil WHERE quiz_id=? AND user_id=? LIMIT 1");
mysqli_stmt_bind_param($s, 'ii', $qid, $uid); mysqli_stmt_execute($s);
$done = mysqli_fetch_assoc(mysqli_stmt_get_result($s)); mysqli_stmt_close($s);

if ($done) { 
    $_SESSION['flash_murid'] = ['pesan'=>'Kamu sudah mengerjakan quiz "'.$quiz['judul'].'" dengan skor '.(int)$done['skor'].' / 100.', 'tipe'=>'info', 'judul'=>'Quiz Sudah Dikerjakan'];
    header("Location: murid.php?page=quiz"); exit; 
}

// 3. Proses Pengumpulan Jawaban
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['kerjakan'])) {
    $s = mysqli_prepare($koneksi, "SELECT id, kunci FROM quiz_soal WHERE quiz_id=? ORDER BY id ASC");
    mysqli_stmt_bind_param($s,'i',$qid); mysqli_stmt_execute($s);
    $rr = mysqli_stmt_get_result($s); 
    
    $soal = []; 
    while($r = mysqli_fetch_assoc($rr)) $soal[] = $r; 
    mysqli_stmt_close($s);
    
    $total = count($soal); 
    $benar = 0; 
    $jw = [];
    
    foreach ($soal as $so) {
        $pil = strtoupper(trim($_POST['jwb_'.$so['id']] ?? ''));
        if (!in_array($pil, ['A','B','C','D'], true)) $pil = '-'; // Kosong/Tidak dijawab
        $jw[$so['id']] = $pil;
        if ($pil === $so['kunci']) $benar++;
    }
    
    $skor = $total > 0 ? (int)round($benar/$total*100) : 0;
    $jw_json = json_encode($jw);
    
    $s = mysqli_prepare($koneksi, "INSERT INTO quiz_hasil (quiz_id, user_id, benar, total, skor, jawaban, dikerjakan_at) VALUES (?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)");
    mysqli_stmt_bind_param($s, 'iiiiss', $qid, $uid, $benar, $total, $skor, $jw_json);
    
    if (mysqli_stmt_execute($s)) { 
        $_SESSION['flash_murid'] = ['pesan'=>'Jawaban berhasil dikumpulkan! Skor kamu: '.$skor.' / 100 ('.$benar.' benar dari '.$total.' soal).', 'tipe'=>'success', 'judul'=>'Quiz Selesai'];
        header("Location: murid.php?page=quiz"); exit; 
    } else { 
        $_SESSION['flash_murid'] = ['pesan'=>'Terjadi kesalahan sistem saat menyimpan nilai. Silakan coba lagi.', 'tipe'=>'error', 'judul'=>'Gagal Menyimpan'];
        header("Location: murid.php?page=quiz"); exit;
    }
}

// 4. Ambil Daftar Soal
$soal_list = [];
$s = mysqli_prepare($koneksi, "SELECT * FROM quiz_soal WHERE quiz_id=? ORDER BY id ASC");
mysqli_stmt_bind_param($s, 'i', $qid); mysqli_stmt_execute($s);
$rr = mysqli_stmt_get_result($s); 
while($r = mysqli_fetch_assoc($rr)) $soal_list[] = $r; 
mysqli_stmt_close($s);

if(empty($soal_list)) {
    $_SESSION['flash_murid'] = ['pesan'=>'Guru belum menambahkan soal ke quiz ini. Coba lagi nanti.', 'tipe'=>'info', 'judul'=>'Quiz Belum Siap'];
    header("Location: murid.php?page=quiz"); exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Mengerjakan Quiz: <?= e($quiz['judul']) ?> — SLearning</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="icon" type="image/png" href="assets/img/logo-slearning.png">
<link rel="stylesheet" href="assets/css/slearning.css">
<style>
    /* DESAIN FOCUS MODE — memakai token sage/kuning yang sama dengan halaman lain */
    body { background: var(--bg-soft); margin: 0; padding: 0; }
    
    .focus-header { background: var(--dark); color: #fff; padding: 15px 30px; display: flex; justify-content: space-between; align-items: center; position: sticky; top: 0; z-index: 100; box-shadow: var(--shadow-sm); }
    .focus-title h1 { margin: 0; font-size: 18px; font-weight: 700; }
    .focus-title span { font-size: 12px; color: var(--muted-dark); }
    
    .timer-box { background: var(--red-tx); color: #fff; padding: 8px 16px; border-radius: 10px; font-weight: 700; font-size: 18px; display: flex; align-items: center; gap: 8px; box-shadow: var(--shadow-sm); }
    .timer-box.warning { background: var(--yellow); color: var(--dark); outline: 2px solid var(--red-tx); animation: blink 1s infinite; }
    @keyframes blink { 50% { opacity: 0.5; } }
    @media (prefers-reduced-motion: reduce) { .timer-box.warning { animation: none; outline-width: 3px; } }

    .quiz-body { max-width: 800px; margin: 40px auto 100px; padding: 0 20px; }
    
    .q-card { background: #fff; border-radius: var(--radius); padding: 30px; margin-bottom: 24px; box-shadow: var(--shadow-sm); border: 1px solid var(--border); }
    .q-title { font-size: 17px; font-weight: 600; margin-bottom: 24px; color: var(--text); line-height: 1.6; }
    
    /* Styling Pilihan Ganda Interaktif */
    .opt-radio { display: none; }
    .opt-label { display: flex; align-items: center; padding: 12px 20px; border: 2px solid var(--border); border-radius: 12px; margin-bottom: 12px; cursor: pointer; transition: all 0.2s; background: #fff; }
    .opt-label:hover { border-color: var(--sage-300, #9fba9f); background: var(--bg-soft); }
    .opt-char { width: 30px; height: 30px; background: #e8f0e8; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 700; margin-right: 16px; color: var(--sage-600, #577357); flex-shrink: 0; }
    
    /* Kondisi jika radio button dipilih */
    .opt-radio:checked + .opt-label { border-color: var(--yellow-hover); background: var(--yellow); box-shadow: var(--shadow-sm); }
    .opt-radio:checked + .opt-label .opt-char { background: var(--yellow-hover); color: var(--dark); }
    .opt-radio:checked + .opt-label .opt-text { font-weight: 600; color: var(--dark); }
    
    .focus-footer { position: fixed; bottom: 0; left: 0; right: 0; background: #fff; padding: 16px 30px; border-top: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; z-index: 100; box-shadow: var(--shadow-sm); }
    
    @media(max-width: 600px) {
        .focus-header { flex-direction: column; gap: 10px; text-align: center; }
        .focus-footer { flex-direction: column; gap: 15px; text-align: center; }
    }
</style>
<link rel="stylesheet" href="assets/css/slearning-responsive.css">
</head>
<body>

<div class="focus-header">
    <div class="focus-title">
        <h1><?= e($quiz['judul']) ?></h1>
        <span><?= e($quiz['nama_kelas']) ?> • <?= count($soal_list) ?> Soal</span>
    </div>
    <div class="timer-box" id="timerBox">
        <?= svg_icon('clock', 20) ?> <span id="countdown">--:--</span>
    </div>
</div>

<form method="POST" id="quizForm">
    <!-- WAJIB: input hidden ini agar PHP mendeteksi form disubmit meski lewat JavaScript -->
    <input type="hidden" name="kerjakan" value="1">
    
    <div class="quiz-body">
        <?php foreach($soal_list as $i => $so): ?>
        <div class="q-card">
            <div class="q-title"><?= ($i+1) ?>. <?= e($so['pertanyaan']) ?></div>
            
            <div class="q-options">
                <?php foreach(['A'=>$so['opsi_a'], 'B'=>$so['opsi_b'], 'C'=>$so['opsi_c'], 'D'=>$so['opsi_d']] as $huruf => $teks): ?>
                
                <!-- Radio diletakkan SEBELUM label agar CSS Selectors bekerja -->
                <input type="radio" name="jwb_<?= (int)$so['id'] ?>" id="opt_<?= $so['id'] ?>_<?= $huruf ?>" value="<?= e($huruf) ?>" class="opt-radio">
                
                <label for="opt_<?= $so['id'] ?>_<?= $huruf ?>" class="opt-label">
                    <span class="opt-char"><?= e($huruf) ?></span>
                    <span class="opt-text"><?= e($teks) ?></span>
                </label>
                
                <?php endforeach; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    
    <div class="focus-footer">
        <div>
            <strong id="progressText" style="color:var(--dark)">0</strong> dari <?= count($soal_list) ?> soal terjawab
        </div>
        <button type="submit" class="btn btn-yellow" style="padding: 12px 24px; font-size: 16px;" onclick="return confirm('Kumpulkan jawaban sekarang? Anda tidak bisa mengulangi lagi.')">
            <?= svg_icon('check-circle', 18) ?> Kumpulkan Jawaban
        </button>
    </div>
</form>

<script>
(function(){
    // Logika Timer
    const totalDetikAwal = <?= (int)$quiz['durasi_menit'] ?> * 60;
    let sisaDetik = totalDetikAwal;
    const elCountdown = document.getElementById('countdown');
    const elTimerBox = document.getElementById('timerBox');
    const form = document.getElementById('quizForm');
    
    function formatWaktu(s) {
        const m = Math.floor(s/60), ss = s%60;
        return (m<10?'0':'')+m+':'+(ss<10?'0':'')+ss;
    }
    
    const interval = setInterval(function() {
        elCountdown.textContent = formatWaktu(sisaDetik);
        
        // Peringatan merah berkedip di 60 detik terakhir
        if(sisaDetik <= 60 && !elTimerBox.classList.contains('warning')) {
            elTimerBox.classList.add('warning');
        }
        
        if (sisaDetik <= 0) {
            clearInterval(interval);
            elCountdown.textContent = "00:00";
            (window.SLDialog ? SLDialog.alert('Waktu habis! Jawaban Anda sedang dikumpulkan otomatis.', {title:'Waktu Habis', icon:'clock', auto:2500, okText:'Lanjut'}) : Promise.resolve()).then(function(){ form.submit(); });
        }
        sisaDetik--;
    }, 1000);
    
    elCountdown.textContent = formatWaktu(sisaDetik);

    // Logika Hitung Progress Terjawab
    const progText = document.getElementById('progressText');
    const totalSoal = <?= count($soal_list) ?>;
    
    form.addEventListener('change', function() {
        let terjawab = new Set();
        form.querySelectorAll('input[type=radio]:checked').forEach(function(r){
            terjawab.add(r.name);
        });
        progText.textContent = terjawab.size;
        
        // Beri warna hijau ke teks progress jika semua terjawab
        if(terjawab.size === totalSoal) {
            progText.style.color = "var(--green-tx)";
        }
    });
})();
</script>
<script src="assets/js/sl-dialog.js"></script>
</body>
</html>