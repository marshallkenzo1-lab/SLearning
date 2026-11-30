<?php
// SLearning — Tentang Kami (Kelompok 1, SMK Negeri 7 Batam)
// Halaman publik: profil kelompok + cerita singkat proyek.
// Foto anggota otomatis terpakai bila file tersedia di assets/img/anggota/.
date_default_timezone_set('Asia/Jakarta');
require_once __DIR__ . '/config/helpers.php';

$anggota = [
    ['nama' => 'Muhammad Firmansyah Kusuma', 'slug' => 'firmansyah', 'peran' => ''],
    ['nama' => 'Aqillata Rambu Muhammad',     'slug' => 'aqillata',   'peran' => ''],
    ['nama' => 'Kenzol Marshall D Suwarno',   'slug' => 'kenzol',     'peran' => ''],
    ['nama' => 'Andhini Pratama Putri',       'slug' => 'andhini',    'peran' => ''],
    ['nama' => 'Dion Rafel Wijaya',           'slug' => 'dion',       'peran' => ''],
];

/**
 * Cari foto anggota tanpa perlu mengubah kode.
 * Cukup simpan file sebagai: assets/img/anggota/{slug}.jpg (jpg/jpeg/png/webp).
 */
function foto_anggota(string $slug): ?string {
    foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
        $rel = 'assets/img/anggota/' . $slug . '.' . $ext;
        if (is_file(__DIR__ . '/' . $rel)) return $rel;
    }
    return null;
}

/** Inisial dua huruf depan: "Muhammad Firmansyah Kusuma" -> "MF". */
function inisial_dua(string $nama): string {
    $parts = preg_split('/\s+/', trim($nama));
    $ini = strtoupper(substr($parts[0] ?? '', 0, 1));
    if (count($parts) > 1) $ini .= strtoupper(substr($parts[1], 0, 1));
    return $ini !== '' ? $ini : 'K1';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Tentang Kami — Kelompok 1 | SLearning</title>
<meta name="description" content="Kelompok 1 SMK Negeri 7 Batam: lima siswa di balik SLearning, platform quiz dan pengumpulan tugas dalam satu halaman.">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="icon" type="image/png" href="assets/img/logo-slearning.png">
<style>
:root{
  --nav-yellow:#FFF8D6;
  --nav-yellow-dark:#F2E7B5;
  --sage-body:#F4F7F5;
  --sage-50:#E8F0E8;
  --sage-100:#D1E0D1;
  --sage-500:#6D8C6D;
  --sage-600:#577357;
  --sage-800:#2F402F;
  --sage-900:#1D261D;
  --radius-sm:12px;
  --radius-md:16px;
  --radius-lg:24px;
  --max:1200px;
  --shadow-sm:0 4px 12px rgba(109,140,109,.05);
  --shadow-md:0 8px 24px rgba(109,140,109,.08);
  --shadow-lg:0 16px 40px rgba(109,140,109,.12);
  --font:'Plus Jakarta Sans',sans-serif;
  --mono:ui-monospace,SFMono-Regular,Consolas,monospace;
}
*{margin:0;padding:0;box-sizing:border-box}
html{scroll-behavior:smooth}
body{font-family:var(--font);font-size:16px;line-height:1.6;color:var(--sage-900);background:var(--sage-body);-webkit-font-smoothing:antialiased}
body::before{content:'';position:fixed;top:-12%;right:-8%;width:52vw;height:52vw;background:radial-gradient(circle,rgba(255,248,214,.75) 0%,rgba(255,248,214,0) 70%);border-radius:50%;pointer-events:none;z-index:-1}
h1,h2,h3,h4{line-height:1.15;letter-spacing:-.02em;color:var(--sage-800)}
a{text-decoration:none;color:inherit}
img{max-width:100%;display:block}
.container{max-width:var(--max);margin:0 auto;padding:0 32px}
:focus-visible{outline:3px solid var(--sage-500);outline-offset:3px}
.skip{position:absolute;left:16px;top:-60px;z-index:100;background:var(--sage-900);color:#fff;padding:10px 16px;border-radius:10px;font-size:13px;font-weight:700;transition:top .2s}
.skip:focus{top:12px}

/* ===== NAVBAR (senada beranda) ===== */
.navbar{position:sticky;top:0;z-index:50;background:linear-gradient(180deg,var(--nav-yellow) 0%,#FFF8D6 100%);border-bottom:1px solid var(--nav-yellow-dark);box-shadow:var(--shadow-sm)}
.nav-inner{max-width:var(--max);margin:0 auto;padding:14px 32px;display:flex;align-items:center;gap:20px}
.brand{display:flex;align-items:center;gap:12px;color:var(--sage-800);min-height:44px}
.brand img{width:44px;height:44px;object-fit:contain}
.brand .brand-mark{display:flex;align-items:center;flex-shrink:0}
.brand .brand-mark img{width:40px;height:40px;object-fit:contain}
.brand-text{line-height:1.2}
.brand-text strong{font-size:20px;font-weight:800;letter-spacing:-.5px;display:block;color:var(--sage-800)}
.brand-text span{font-size:11px;font-weight:600;color:var(--sage-600)}
.nav-menu{display:flex;align-items:center;gap:6px;margin-left:auto}
.nav-links{display:flex;gap:6px}
.nav-links a{color:var(--sage-600);font-size:13px;font-weight:700;padding:10px 16px;border-radius:10px;transition:.25s;min-height:44px;display:inline-flex;align-items:center}
.nav-links a:hover,.nav-links a.active{color:var(--sage-900);background:#fff;box-shadow:var(--shadow-sm)}
.nav-cta{display:flex;gap:10px;align-items:center;margin-left:12px;padding-left:18px;border-left:1px solid var(--nav-yellow-dark)}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;font-family:var(--font);font-weight:800;font-size:13px;padding:11px 22px;border-radius:50px;min-height:44px;cursor:pointer;border:1px solid transparent;transition:transform .2s,box-shadow .2s,background .2s,border-color .2s}
.btn:active{transform:scale(.98)}
.btn-yellow{background:var(--sage-500);color:#fff;box-shadow:0 4px 12px rgba(109,140,109,.3)}
.btn-yellow:hover{background:var(--sage-600);transform:translateY(-2px);box-shadow:0 6px 16px rgba(109,140,109,.4)}
.btn-ghost{background:#fff;border-color:var(--sage-100);color:var(--sage-800)}
.btn-ghost:hover{background:var(--sage-50);border-color:var(--sage-500);transform:translateY(-2px)}
.btn-cream{background:var(--nav-yellow);color:var(--sage-900)}
.btn-cream:hover{background:#FFF8D6;transform:translateY(-2px)}
.btn-outline{background:transparent;border-color:rgba(255,255,255,.28);color:#fff}
.btn-outline:hover{background:rgba(255,255,255,.08);border-color:rgba(255,255,255,.5);transform:translateY(-2px)}
.burger{display:none;margin-left:auto;background:#fff;border:1px solid var(--sage-50);color:var(--sage-600);width:44px;height:44px;border-radius:50%;cursor:pointer;box-shadow:var(--shadow-sm)}

/* ===== HERO ===== */
.hero{padding:56px 0 0}
.hero-inner{display:grid;grid-template-columns:1.12fr .88fr;gap:56px;align-items:center;padding-bottom:52px}
.badge{display:inline-flex;align-items:center;gap:8px;background:var(--sage-50);border:1px solid var(--sage-100);color:var(--sage-600);font-size:11.5px;font-weight:800;text-transform:uppercase;letter-spacing:1px;padding:8px 14px;border-radius:50px;margin-bottom:22px}
.badge-dot{width:8px;height:8px;border-radius:50%;background:var(--sage-500);box-shadow:0 0 0 5px rgba(109,140,109,.18)}
.hero h1{font-size:clamp(33px,4.7vw,54px);font-weight:800;letter-spacing:-.035em;line-height:1.06}
.hero h1 .hl{background:linear-gradient(transparent 60%,var(--nav-yellow-dark) 60%)}
.hero .lead{color:var(--sage-600);font-size:16.5px;font-weight:500;max-width:50ch;margin-top:22px}
.hero-mark{background:var(--nav-yellow);border:1px solid var(--nav-yellow-dark);border-radius:28px;padding:22px 26px 20px;box-shadow:var(--shadow-md);position:relative;overflow:hidden}
.hero-mark::after{content:'';position:absolute;right:-70px;top:-70px;width:200px;height:200px;border-radius:50%;border:1px solid rgba(87,115,87,.16);pointer-events:none}
.mark-top{display:flex;justify-content:space-between;align-items:center;font-family:var(--mono);font-size:10.5px;letter-spacing:.14em;text-transform:uppercase;color:#577357;position:relative;z-index:1}
.mark-num{font-size:clamp(96px,12.5vw,148px);font-weight:800;line-height:.78;letter-spacing:-.07em;color:var(--sage-900);margin:26px 0 18px;position:relative;z-index:1}
.mark-foot{display:flex;justify-content:space-between;align-items:flex-end;gap:16px;border-top:1px solid var(--nav-yellow-dark);padding-top:14px;position:relative;z-index:1}
.mark-foot p{font-size:12px;font-weight:700;line-height:1.45;color:var(--sage-600)}
.mark-count{font-family:var(--mono);font-size:10.5px;letter-spacing:.12em;text-transform:uppercase;color:var(--sage-800);text-align:right;white-space:nowrap}

/* ===== FACT BAR ===== */
.factbar{display:grid;grid-template-columns:repeat(5,1fr);border-top:1px solid var(--sage-100);border-bottom:1px solid var(--sage-100)}
.fact{padding:16px 22px 18px 0}
.fact + .fact{padding-left:22px;border-left:1px solid var(--sage-100)}
.fact dt{font-family:var(--mono);font-size:10px;letter-spacing:.14em;text-transform:uppercase;color:var(--sage-600);margin-bottom:5px}
.fact dd{font-size:13.5px;font-weight:700;color:var(--sage-800);line-height:1.4}

/* ===== SECTION ===== */
.section{padding:68px 0}
.section-head{display:grid;grid-template-columns:200px 1fr;gap:36px;align-items:start;margin-bottom:36px}
.kicker{font-family:var(--mono);font-size:11px;letter-spacing:.13em;text-transform:uppercase;color:var(--sage-600);padding-top:7px}
.kicker b{color:var(--sage-900);font-weight:700}
.section h2{font-size:clamp(24px,3vw,34px);font-weight:800;letter-spacing:-.03em;max-width:26ch}
.section-head .sub{color:var(--sage-600);font-size:14.5px;font-weight:500;max-width:56ch;margin-top:12px}
.project-grid{display:grid;grid-template-columns:1.05fr .95fr;gap:56px;align-items:start}
.prose p{color:var(--sage-600);font-size:15px;font-weight:500;margin-bottom:16px;max-width:56ch}
.prose p.lead{font-size:17px;color:var(--sage-800);font-weight:600;line-height:1.55}
.prose .sign{display:flex;align-items:center;gap:10px;margin-top:22px;font-family:var(--mono);font-size:10.5px;letter-spacing:.12em;text-transform:uppercase;color:var(--sage-600)}
.prose .sign i{display:block;width:34px;height:1px;background:var(--sage-100);flex-shrink:0}
.feature-list{list-style:none;border-top:1px solid var(--sage-100)}
.feature-list li{display:flex;gap:14px;align-items:flex-start;padding:16px 0;border-bottom:1px solid var(--sage-100)}
.feature-ic{width:38px;height:38px;border-radius:11px;background:var(--nav-yellow);border:1px solid var(--nav-yellow-dark);color:var(--sage-800);display:flex;align-items:center;justify-content:center;flex-shrink:0}
.feature-list h3{font-size:14.5px;font-weight:800;margin-bottom:2px}
.feature-list p{font-size:13px;font-weight:500;color:var(--sage-600);max-width:40ch}

/* ===== ROSTER ===== */
.roster-section{background:linear-gradient(180deg,rgba(232,240,232,.6),rgba(232,240,232,0) 70%);border-top:1px solid rgba(209,224,209,.55)}
.roster-note{display:inline-flex;align-items:center;gap:8px;background:#fff;border:1px solid var(--sage-100);color:var(--sage-600);font-size:12px;font-weight:600;padding:8px 14px;border-radius:999px;box-shadow:var(--shadow-sm)}
.roster-note svg{flex-shrink:0;color:var(--sage-500)}
.roster{list-style:none;background:#fff;border:1px solid var(--sage-100);border-radius:24px;overflow:hidden;box-shadow:var(--shadow-sm)}
.member{display:grid;grid-template-columns:52px 84px 1fr;gap:22px;align-items:center;padding:17px 26px 17px 20px;border-bottom:1px solid #F4F7F5;transition:background .22s}
.member:last-child{border-bottom:0}
.member:hover{background:#F4F7F5}
.member-no{font-family:var(--mono);font-size:11.5px;letter-spacing:.08em;color:var(--sage-600)}
.member-media{width:84px;height:84px;border-radius:20px;background:var(--nav-yellow);border:1px solid var(--nav-yellow-dark);display:flex;align-items:center;justify-content:center;overflow:hidden;transition:background .22s,border-color .22s,transform .22s}
.member-initials{font-size:26px;font-weight:800;letter-spacing:-.04em;color:var(--sage-800);transition:color .22s;line-height:1}
.member-media.has-photo{border-color:var(--sage-100);background:var(--sage-50)}
.member-media img{width:100%;height:100%;object-fit:cover}
.member:hover .member-media{background:var(--sage-900);border-color:var(--sage-900);transform:translateY(-2px)}
.member:hover .member-initials{color:var(--nav-yellow)}
.member-body{min-width:0}
.member-body h3{font-size:clamp(17px,2.3vw,24px);font-weight:800;letter-spacing:-.03em;line-height:1.2}
.member-role{font-family:var(--mono);font-size:10.5px;letter-spacing:.1em;text-transform:uppercase;color:var(--sage-600);margin-top:5px}

/* ===== CLOSING ===== */
.closing-wrap{padding:8px 0 76px}
.closing{background:var(--sage-900);border-radius:28px;padding:42px 44px;display:flex;align-items:center;justify-content:space-between;gap:40px;position:relative;overflow:hidden;box-shadow:var(--shadow-md)}
.closing::after{content:'';position:absolute;right:-60px;bottom:-110px;width:300px;height:300px;border-radius:50%;border:1px solid rgba(255,248,214,.16);pointer-events:none}
.closing .eyebrow{display:inline-block;font-family:var(--mono);font-size:10.5px;letter-spacing:.14em;text-transform:uppercase;color:var(--nav-yellow);margin-bottom:12px}
.closing h2{color:#fff;font-size:clamp(22px,2.6vw,30px);font-weight:800;letter-spacing:-.03em;margin-bottom:10px;max-width:22ch}
.closing p{color:#D1E0D1;font-size:14px;font-weight:500;max-width:54ch}
.closing .actions{display:flex;gap:10px;flex-wrap:wrap;flex-shrink:0;position:relative;z-index:1}

/* ===== FOOTER ===== */
footer{background:linear-gradient(0deg,var(--nav-yellow) 0%,#FFF8D6 100%);border-top:1px solid var(--nav-yellow-dark);padding:40px 0 24px}
.foot-top{display:flex;justify-content:space-between;align-items:flex-start;gap:32px;flex-wrap:wrap;padding-bottom:26px;border-bottom:1px solid var(--nav-yellow-dark)}
.foot-brand{display:flex;gap:12px;align-items:center;color:var(--sage-800)}
.foot-brand img{width:44px;height:44px;object-fit:contain}
.foot-brand .foot-mark{display:flex;align-items:center;flex-shrink:0}
.foot-brand .foot-mark img{width:40px;height:40px;object-fit:contain}
.foot-school-mark{width:38px;height:38px;object-fit:contain;background:#fff;border:1px solid var(--sage-100);border-radius:8px;padding:3px;flex-shrink:0}
.foot-attribution{display:flex;align-items:center;gap:10px}
.foot-brand strong{display:block;font-size:15px;font-weight:800;letter-spacing:-.02em}
.foot-brand small{display:block;font-size:12px;color:var(--sage-600);font-weight:600}
.foot-links{display:flex;gap:22px;flex-wrap:wrap;font-size:13px;font-weight:700;color:var(--sage-600);padding-top:6px}
.foot-links a:hover{color:var(--sage-900);text-decoration:underline}
.foot-bottom{display:flex;justify-content:space-between;align-items:center;gap:10px 24px;flex-wrap:wrap;padding-top:16px;font-size:12px;font-weight:500;color:var(--sage-600)}
.foot-bottom strong{color:var(--sage-800);font-weight:800}
.foot-mentor{display:inline-block;background:#fff;border:1px solid var(--sage-100);border-radius:8px;padding:2px 9px;color:var(--sage-800);font-weight:700}

/* ===== MASUK ===== */
.rise{animation:rise .6s cubic-bezier(.22,1,.36,1) both}
.rise.d1{animation-delay:.08s}.rise.d2{animation-delay:.16s}
@keyframes rise{from{opacity:0;transform:translateY(14px)}to{opacity:1;transform:none}}

@media(max-width:1020px){
  .hero-inner{grid-template-columns:1fr;gap:34px;padding-bottom:40px}
  .hero-mark{max-width:440px}
  .factbar{grid-template-columns:1fr 1fr 1fr}
  .fact:nth-child(4){border-left:0;padding-left:0}
  .fact{border-top:1px solid var(--sage-100)}
  .fact:nth-child(-n+3){border-top:0}
  .section-head{grid-template-columns:1fr;gap:12px}
  .project-grid{grid-template-columns:1fr;gap:32px}
  .nav-menu{display:none;position:absolute;top:72px;left:12px;right:12px;background:#fff;border:1px solid var(--sage-50);box-shadow:var(--shadow-md);border-radius:var(--radius-md);padding:12px;flex-direction:column;align-items:stretch;gap:4px;z-index:60}
  .nav-menu.open{display:flex}
  .nav-links{flex-direction:column;gap:2px}
  .nav-cta{margin-left:0;padding:10px 0 0;border-left:0;border-top:1px solid var(--sage-50)}
  .burger{display:inline-flex}
  .closing{flex-direction:column;align-items:flex-start;gap:26px;padding:34px 30px}
}
@media(max-width:680px){
  .container{padding:0 18px}
  .nav-inner{padding:12px 18px}
  .hero{padding-top:36px}
  .hero .lead{font-size:15.5px}
  .hero-mark{padding:20px 22px 18px;border-radius:22px}
  .factbar{grid-template-columns:1fr 1fr}
  .fact{padding:13px 14px 14px 0}
  .fact + .fact{padding-left:14px}
  .fact:nth-child(3){border-left:0;padding-left:0}
  .fact:nth-child(3),.fact:nth-child(5){border-top:1px solid var(--sage-100)}
  .fact:nth-child(4){border-left:1px solid var(--sage-100);padding-left:14px}
  .fact:last-child{grid-column:1 / -1;border-left:0;padding-left:0}
  .section{padding:48px 0}
  .member{grid-template-columns:34px 64px 1fr;gap:14px;padding:14px 16px 14px 14px}
  .member-media{width:64px;height:64px;border-radius:16px}
  .member-initials{font-size:21px}
  .member-no{font-size:10.5px}
  .member-body h3{font-size:16.5px}
  .closing{padding:30px 24px;border-radius:22px}
  .closing .actions{width:100%}
  .closing .actions .btn{flex:1}
  .closing-wrap{padding-bottom:56px}
}
@media (prefers-reduced-motion:reduce){
  html{scroll-behavior:auto}
  *,*::before,*::after{animation:none!important;transition:none!important}
}
</style>
<link rel="stylesheet" href="assets/css/slearning-responsive.css">
</head>
<body>
<a class="skip" href="#konten">Lewati ke konten</a>

<header class="navbar">
  <div class="nav-inner">
    <a class="brand" href="index.php">
      <span class="brand-mark">
        <img src="assets/img/logo-slearning.png" alt="Logo SLearning" width="40" height="40">
      </span>
      <span class="brand-text"><strong>SLearning</strong><span>SMK Negeri 7 Batam</span></span>
    </a>
    <button class="burger" id="burger" aria-label="Buka menu" aria-expanded="false" aria-controls="navMenu">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
    </button>
    <div class="nav-menu" id="navMenu">
      <nav class="nav-links" aria-label="Navigasi utama">
        <a href="index.php">Beranda</a>
        <a href="#proyek">Proyek</a>
        <a href="#anggota" class="active" aria-current="page">Anggota</a>
      </nav>
      <div class="nav-cta">
        <a class="btn btn-ghost" href="index.php#fitur">Lihat Fitur</a>
        <a class="btn btn-yellow" href="login.php">Masuk</a>
      </div>
    </div>
  </div>
</header>

<main id="konten">
  <!-- HERO -->
  <section class="hero">
    <div class="container hero-inner">
      <div class="rise">
        <span class="badge"><span class="badge-dot"></span> Tentang kami • Kelompok 1</span>
        <h1>Lima siswa, satu<br>ruang belajar yang <span class="hl">lebih rapi.</span></h1>
        <p class="lead">SLearning adalah proyek kelompok 1 untuk SMK Negeri 7 Batam. Kami menggabungkan quiz dan pengumpulan tugas ke dalam satu halaman, supaya tidak ada lagi tautan yang hilang di grup chat.</p>
      </div>
      <div class="hero-mark rise d1" aria-hidden="true">
        <div class="mark-top"><span>Kelompok</span><span><?= date('Y') ?></span></div>
        <div class="mark-num">01</div>
        <div class="mark-foot">
          <p>SMK Negeri 7 Batam<br>Batam • Kepulauan Riau</p>
          <span class="mark-count">5 Anggota</span>
        </div>
      </div>
    </div>
    <div class="container">
      <dl class="factbar rise d2">
        <div class="fact"><dt>Proyek</dt><dd>SLearning</dd></div>
        <div class="fact"><dt>Kelompok</dt><dd>01</dd></div>
        <div class="fact"><dt>Anggota</dt><dd>5 orang</dd></div>
        <div class="fact"><dt>Sekolah</dt><dd>SMK Negeri 7 Batam</dd></div>
        <div class="fact"><dt>Tahun</dt><dd><?= date('Y') ?></dd></div>
      </dl>
    </div>
  </section>

  <!-- PROYEK -->
  <section class="section" id="proyek">
    <div class="container">
      <div class="section-head">
        <p class="kicker"><b>01</b> / Proyek</p>
        <div>
          <h2>Dua hal yang sering tercecer, kami satukan.</h2>
          <p class="sub">Quiz dan tugas sudah jadi rutinitas mingguan. Masalahnya bukan materi, tapi tempat menyimpannya.</p>
        </div>
      </div>
      <div class="project-grid">
        <div class="prose">
          <p class="lead">Tautan quiz berpindah dari grup chat ke catatan, lalu hilang saat paling dibutuhkan. Tugas menumpuk di tempat berbeda dengan tenggat yang mudah terlewat.</p>
          <p>SLearning menempatkan keduanya di satu alur: guru menyiapkan kelas, quiz, dan tugas; murid mengerjakan, mengumpulkan, lalu melihat hasilnya di halaman yang sama. Tidak perlu berpindah aplikasi atau menanyakan ulang tautan di grup.</p>
          <p>Halaman ini kami buat sebagai penutup tugas kelompok: siapa yang mengerjakan, dan apa yang sebenarnya ingin kami selesaikan.</p>
          <span class="sign"><i></i> Kelompok 1 • SMK Negeri 7 Batam</span>
        </div>
        <ul class="feature-list">
          <li>
            <span class="feature-ic"><?= svg_icon('help', 18) ?></span>
            <div><h3>Quiziz</h3><p>Kerjakan quiz kelas dan lihat hasilnya tanpa menunggu rekap manual.</p></div>
          </li>
          <li>
            <span class="feature-ic"><?= svg_icon('clipboard', 18) ?></span>
            <div><h3>Tugas</h3><p>Kumpulkan berkas sebelum tenggat, lengkap dengan status pengumpulan.</p></div>
          </li>
          <li>
            <span class="feature-ic"><?= svg_icon('users', 18) ?></span>
            <div><h3>Satu akun</h3><p>Guru dan murid memakai sistem yang sama, jadi tidak ada data yang dobel.</p></div>
          </li>
        </ul>
      </div>
    </div>
  </section>

  <!-- ANGGOTA -->
  <section class="section roster-section" id="anggota">
    <div class="container">
      <div class="section-head">
        <p class="kicker"><b>02</b> / Anggota</p>
        <div>
          <h2>Yang mengerjakan proyek ini.</h2>
          <p class="roster-note" style="margin-top:14px">
            <?= svg_icon('info', 15) ?>
            Foto menyusul — untuk sementara setiap anggota ditandai inisial namanya.
          </p>
        </div>
      </div>
      <ul class="roster">
        <?php foreach ($anggota as $i => $a): $foto = foto_anggota($a['slug']); ?>
        <li class="member">
          <span class="member-no" aria-hidden="true"><?= str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT) ?></span>
          <span class="member-media<?= $foto ? ' has-photo' : '' ?>" aria-hidden="true">
            <?php if ($foto): ?>
              <img src="<?= e($foto) ?>" alt="" width="84" height="84" loading="lazy">
            <?php else: ?>
              <span class="member-initials"><?= e(inisial_dua($a['nama'])) ?></span>
            <?php endif; ?>
          </span>
          <div class="member-body">
            <h3><?= e($a['nama']) ?></h3>
            <?php if (!empty($a['peran'])): ?><p class="member-role"><?= e($a['peran']) ?></p><?php endif; ?>
          </div>
        </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </section>

  <!-- PENUTUP -->
  <div class="closing-wrap">
    <div class="container">
      <div class="closing">
        <div>
          <span class="eyebrow">Terima kasih</span>
          <h2>Belajar lebih rapi dimulai dari satu halaman.</h2>
          <p>Dikembangkan oleh kelompok 1 SMK Negeri 7 Batam, dengan bimbingan guru pembimbing Debby Fransurya.</p>
        </div>
        <div class="actions">
          <a class="btn btn-cream" href="login.php">Coba SLearning</a>
          <a class="btn btn-outline" href="index.php">Kembali ke beranda</a>
        </div>
      </div>
    </div>
  </div>
</main>

<footer>
  <div class="container">
    <div class="foot-top">
      <div class="foot-brand">
        <span class="foot-mark">
          <img src="assets/img/logo-slearning.png" alt="Logo SLearning" width="40" height="40">
        </span>
        <div><strong>SLearning</strong><small>SMK Negeri 7 Batam, Kelompok 1</small></div>
      </div>
      <nav class="foot-links" aria-label="Navigasi footer">
        <a href="index.php">Beranda</a>
        <a href="index.php#fitur">Fitur</a>
        <a href="#proyek">Proyek</a>
        <a href="#anggota">Anggota</a>
        <a href="login.php">Masuk</a>
      </nav>
    </div>
    <div class="foot-bottom">
      <span class="foot-attribution">
        <img class="foot-school-mark" src="assets/img/logo-smkn7-transparent.png" alt="Logo SKAJU SMK Negeri 7 Batam" width="38" height="38">
        <span>© <?= date('Y') ?> <strong>SLearning</strong>, SMK Negeri 7 Batam</span>
      </span>
      <span>Dibimbing oleh <span class="foot-mentor">Debby Fransurya</span></span>
    </div>
  </div>
</footer>

<script>
(function(){
  var burger = document.getElementById('burger'),
      menu = document.getElementById('navMenu');
  if (burger && menu) {
    burger.addEventListener('click', function(){
      var open = menu.classList.toggle('open');
      burger.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    menu.addEventListener('click', function(e){
      if (e.target.tagName === 'A') {
        menu.classList.remove('open');
        burger.setAttribute('aria-expanded', 'false');
      }
    });
  }
})();
</script>
</body>
</html>
