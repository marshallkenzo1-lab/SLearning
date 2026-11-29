# Rapikan Sistem Responsif SLearning Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Menyamakan kualitas mobile dan desktop di semua halaman SLearning tanpa mengubah navigasi, konten, atau logika aplikasi.

**Architecture:** Satu stylesheet responsif baru dimuat setelah CSS tiap halaman sehingga aturan mobile menang tanpa `!important`. Perubahan source dibatasi pada pemasangan link, penghapusan `overflow-x:hidden`, dan satu tabel lebar. Logika PHP tidak diubah.

**Tech Stack:** PHP 8, CSS-native, Plus Jakarta Sans yang sudah ada, Playwright untuk verifikasi browser.

**Spec:** `C:\Users\ASUS\AppData\Local\Temp\opencode\slearning-responsive-spec.md`

## Global Constraints

- Mobile 390 px tanpa horizontal overflow.
- Target sentuh minimal 44 px pada mobile.
- Ritme kartu 16 px.
- Token `--space-1` sampai `--space-5` harus tersedia.
- Warna hanya sage, yellow, dan danger kanonik.
- Tidak menambah font, logo, gambar, atau warna baru.
- Tidak mengubah strategi navigasi atau memecah halaman menjadi tab.
- Tidak commit, push, atau PR kecuali diminta.
- Judul dan label boleh title case, deskripsi memakai sentence case.
- Semua teks baru memakai bahasa Indonesia dan tanpa em dash.

## Review Focus

-Viewport 320 px dengan kode kelas, judul panjang, atau nama murid panjang harus tetap membungkus tanpa scroll horizontal. Pengujian ada di Task 4.
-Tabel rekap absensi guru dengan 7 kolom harus bergeser di dalam wrapper, bukan mendorong lebar halaman. Pengujian ada di Task 3 dan Task 4.
-Dropdown notifikasi di header harus tetap berada di dalam viewport saat dibuka di 390 px. Pengujian ada di Task 4.
-Modal QR dan overlay join harus bisa ditutup dengan Escape, backdrop, dan tombol close, serta tidak terpotong di 390 px. Pengujian ada di Task 4.
-Mode quiz harus membuat pilihan terakhir tetap bisa dibaca walau footer tombol bersifat fixed. Pengujian ada di Task 3 dan Task 4.

---

### Task 1: Buat lapisan CSS responsif bersama

**Files:**
- Create: `assets/css/slearning-responsive.css`

**Interfaces:**
- Consumes: token warna dan kelas yang sudah dipakai di `murid.php`, `guru.php`, `waka.php`, `login.php`, `index.php`, `tentang.php`, `quiziz.php`, `quiziz_murid.php`, `kelas.php`, `profil.php`, `cek-db.php`.
- Produces: stylesheet yang dimuat paling akhir dan menyediakan aturan mobile untuk header, grid, tabel, form, tombol, modal, dan quiz.

- [ ] **Step 1: Buat file dengan isi berikut**

```css
/* SLearning responsive system. Dimuat setelah CSS halaman agar aturan mobile menang. */

:root {
  --space-1: 8px;
  --space-2: 12px;
  --space-3: 16px;
  --space-4: 24px;
  --space-5: 32px;
}

/* Konten tidak boleh memaksa lebar induknya. */
body,
.container,
.page-inner,
.header,
.header-top,
.card,
.card-manage,
.panel-section,
.class-card,
.notice-card,
.announcement-card,
.announce-summary-item,
.stat-card,
.task-card,
.quiz-card,
.card-quiz,
.page-head,
.form-grid,
.announce-form,
.announce-toolbar,
.notice-toolbar,
.quiz-body,
.q-card {
  max-width: 100%;
  min-width: 0;
}

.page-head h1,
.page-head h2,
.page-head p,
.card h1,
.card h2,
.card h3,
.class-card h4,
.notice-card h3,
.announcement-title,
.announcement-body,
.announce-card-title,
.announce-card-sub,
.stat-card strong,
.stat-card h3,
td,
th,
.badge-target,
.pill,
.label,
.muted,
.hint,
.field-foot span {
  overflow-wrap: anywhere;
}

img,
svg,
video,
iframe {
  max-width: 100%;
}

.table-wrap,
.table-container,
.table-scroll {
  max-width: 100%;
  overflow-x: auto;
  overscroll-behavior-inline: contain;
  -webkit-overflow-scrolling: touch;
}

@media (max-width: 1020px) {
  .main-grid,
  .beranda-grid,
  .announce-grid,
  .announce-form-panel,
  .stats,
  .grid-stat,
  .stats-grid,
  .tugas-stats {
    grid-template-columns: 1fr;
  }

  .announce-form-panel {
    position: static;
  }

  .class-grid,
  .quiz-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .nav-links,
  .nav-right {
    gap: 8px;
  }
}

@media (max-width: 680px) {
  html {
    scroll-padding-top: 72px;
  }

  body,
  .container,
  .page-inner {
    padding-left: 16px;
    padding-right: 16px;
  }

  .container {
    margin-top: 16px;
    margin-bottom: 48px;
    padding-bottom: 32px;
  }

  .page-inner {
    padding-top: 16px;
    padding-bottom: 48px;
  }

  .header {
    padding-top: 8px;
  }

  .header-top {
    min-height: 56px;
    padding: 0 16px 8px;
    gap: 8px;
  }

  .logo-container {
    min-width: 0;
    gap: 8px;
  }

  .logo {
    gap: 8px;
    font-size: 18px;
  }

  .logo .logo-mark img,
  .brand .brand-mark img {
    width: 32px;
    height: 32px;
  }

  .header-icons {
    gap: 8px;
  }

  .header-icons a,
  .header-icons > a,
  .dropdown > a {
    min-width: 44px;
    min-height: 44px;
    padding: 8px;
    border-radius: 12px;
  }

  .header-icons svg {
    width: 18px;
    height: 18px;
  }

  .nav-tabs {
    gap: 4px;
    padding: 0 16px 4px;
    scroll-padding-inline: 16px;
  }

  .nav-tab {
    min-height: 44px;
    padding: 10px 14px;
    font-size: 13px;
  }

  .dropdown-content {
    top: calc(100% + 8px);
    width: max-content;
    min-width: 0;
    max-width: calc(100vw - 32px);
  }

  .dropdown-content a {
    min-height: 44px;
  }

  .stats,
  .grid-stat,
  .stats-grid,
  .class-grid,
  .quiz-grid,
  .form-grid,
  .grid,
  .tugas-stats,
  .kkm-numbers,
  .announce-summary,
  .notice-summary,
  .announce-toolbar,
  .notice-toolbar,
  .announce-form,
  .form-row,
  .opsi-grid {
    grid-template-columns: 1fr;
  }

  .stats,
  .class-grid,
  .quiz-grid,
  .announce-summary,
  .notice-summary,
  .announce-toolbar,
  .notice-toolbar,
  .tugas-stats,
  .kkm-numbers,
  .opsi-grid {
    gap: var(--space-3);
  }

  .card,
  .card-manage,
  .panel-section,
  .card-quiz,
  .q-card {
    padding: 16px;
    border-radius: 16px;
    margin-bottom: var(--space-3);
  }

  .welcome,
  .waka-hero,
  .beranda-hero {
    padding: 20px 16px;
    border-radius: 16px;
    flex-direction: column;
    align-items: flex-start;
    gap: 16px;
  }

  .section-head,
  .class-create-head,
  .announce-list-head {
    flex-direction: column;
    align-items: flex-start;
    gap: var(--space-2);
  }

  input,
  select,
  textarea,
  .input-elegant,
  .form-control {
    min-height: 44px;
    font-size: 16px;
  }

  .btn,
  .btn-primary,
  .btn-yellow,
  .btn-dark,
  .btn-ghost,
  .btn-danger,
  .btn-sm,
  .btn-masuk-kelas,
  .btn-copy-mini,
  .btn-hapus,
  .btn-approve,
  .btn-sub-nav,
  .btn-back,
  .waka-hero-btn,
  .announce-form-actions .btn {
    min-height: 44px;
    padding-left: 14px;
    padding-right: 14px;
    font-size: 14px;
  }

  .btn-block,
  .announce-form-actions .btn {
    width: 100%;
  }

  .card a,
  .notice-card a,
  .announcement-card a,
  .class-card a,
  .task-card a,
  footer.site a,
  footer.mini a,
  .footer-inner a,
  .foot-bottom a {
    min-height: 44px;
    display: inline-flex;
    align-items: center;
  }

  summary {
    min-height: 44px;
    display: flex;
    align-items: center;
  }

  .close-btn {
    width: 44px;
    height: 44px;
    min-width: 44px;
    min-height: 44px;
    padding: 0;
  }

  .modal-overlay,
  .join-overlay {
    padding: 16px;
  }

  .modal-content,
  .join-modal {
    width: 100%;
    max-width: 100%;
    max-height: calc(100dvh - 32px);
    overflow-y: auto;
    padding: 20px;
    border-radius: 16px;
  }

  .qr-modal-body {
    flex-direction: column;
    gap: var(--space-3);
  }

  .qr-modal-qr img {
    width: min(220px, 100%);
    height: auto;
  }

  .notice-card,
  .announcement-card,
  .task-card {
    flex-direction: column;
    padding: 16px;
    gap: 12px;
  }

  .notice-head,
  .notice-foot,
  .announcement-header,
  .class-actions,
  .btn-card-action {
    flex-wrap: wrap;
  }

  .notice-foot form,
  .announcement-header form,
  .class-actions a,
  .class-actions button,
  .btn-card-action a,
  .btn-card-action button {
    flex: 1 1 100%;
    min-height: 44px;
  }

  .invite-panel,
  .kelas-action-card {
    flex-direction: column;
    align-items: flex-start;
    padding: var(--space-3);
    gap: var(--space-2);
  }

  .invite-count,
  .class-status {
    align-self: flex-start;
  }

  .header-icons .badge-notif,
  .header-icons .notif-dot {
    display: none;
  }

  .profile-info {
    display: none;
  }

  .foot-grid,
  .auth-layout {
    grid-template-columns: 1fr;
  }

  .auth-card {
    padding: 20px;
  }

  .auth-hero h1 {
    font-size: 28px;
  }
}

@media (max-width: 420px) {
  .header-top {
    padding-left: 12px;
    padding-right: 12px;
  }

  .logo {
    font-size: 16px;
  }

  .role-chip,
  .preview-badge,
  .badge-target,
  .pill {
    font-size: 11px;
    padding: 5px 9px;
  }

  .nav-tab {
    padding: 10px 12px;
  }

  .footer-inner,
  .foot-bottom {
    flex-direction: column;
    align-items: flex-start;
  }
}

/* Mode fokus quiz. */
@media (max-width: 600px) {
  .focus-header {
    flex-direction: row;
    align-items: center;
    padding: 10px 16px;
    gap: 12px;
  }

  .focus-title {
    min-width: 0;
  }

  .focus-title h1 {
    font-size: 16px;
    overflow-wrap: anywhere;
  }

  .focus-title span {
    font-size: 11px;
    overflow-wrap: anywhere;
  }

  .timer-box {
    min-height: 44px;
    padding: 8px 12px;
    font-size: 16px;
    flex-shrink: 0;
  }

  .focus-footer {
    flex-direction: row;
    align-items: center;
    padding: 12px 16px;
    min-height: 72px;
    gap: 8px;
  }

  .focus-footer .btn,
  .focus-footer button,
  .focus-footer a {
    min-height: 44px;
    flex: 1 1 0;
  }

  .quiz-body {
    margin-top: 16px;
    margin-bottom: 120px;
    padding: 0 16px;
  }

  .q-card {
    padding: 16px;
    border-radius: 16px;
  }

  .opt-label {
    min-height: 44px;
    padding: 10px 14px;
  }
}

@media (max-width: 680px) {
  .opsi-grid {
    grid-template-columns: 1fr;
  }

  .card-quiz {
    padding: 16px;
  }

  .quiz-header h1 {
    font-size: 19px;
  }

  .soal-gambar {
    max-height: 280px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .reveal {
    opacity: 1;
    transform: none;
  }

  .reveal.visible {
    opacity: 1;
    transform: none;
  }

  *,
  *::before,
  *::after {
    animation-duration: 0.01ms !important;
    animation-iteration-count: 1 !important;
    transition-duration: 0.01ms !important;
    scroll-behavior: auto !important;
  }
}
```

- [ ] **Step 2: Cek sintaks CSS**

Run: `php -r 'echo file_exists("assets/css/slearning-responsive.css") ? "OK\n" : "MISSING\n";'`

Expected: `OK`. Tidak ada parser CSS di project, jadi cek dengan browser pada Task 4.

---

### Task 2: Pasang stylesheet di semua halaman dan hapus penutup overflow

**Files:**
- Modify: `index.php`
- Modify: `tentang.php`
- Modify: `login.php`
- Modify: `murid.php`
- Modify: `guru.php`
- Modify: `waka.php`
- Modify: `quiziz.php`
- Modify: `quiziz_murid.php`
- Modify: `kelas.php`
- Modify: `profil.php`
- Modify: `cek-db.php`

**Interfaces:**
- Consumes: stylesheet dari Task 1.
- Produces: semua halaman memuat aturan responsif paling akhir.

- [ ] **Step 1: Tambahkan link setelah blok style atau link CSS terakhir pada tiap halaman**

Untuk file dengan blok `<style>` tertutup (`index.php`, `tentang.php`, `login.php`, `murid.php`, `guru.php`, `waka.php`, `quiziz.php`, `quiziz_murid.php`), sisipkan tepat setelah `</style>`:

```html
<link rel="stylesheet" href="assets/css/slearning-responsive.css">
```

Untuk file yang memakai link CSS bersama (`kelas.php`, `profil.php`, `cek-db.php`), sisipkan tepat setelah:

```html
<link rel="stylesheet" href="assets/css/slearning.css">
```

menjadi:

```html
<link rel="stylesheet" href="assets/css/slearning.css">
<link rel="stylesheet" href="assets/css/slearning-responsive.css">
```

- [ ] **Step 2: Hapus `overflow-x: hidden` pada body**

Pada `guru.php`, `waka.php`, `index.php`, dan `tentang.php`, hapus bagian `overflow-x: hidden;` dari aturan `body`. Jangan menggantinya dengan aturan lain. Overflow akan diselesaikan oleh aturan konten di Task 1 dan perbaikan tabel di Task 3.

- [ ] **Step 3: Verifikasi pemasangan**

Run:

```powershell
$files = @('index.php','tentang.php','login.php','murid.php','guru.php','waka.php','quiziz.php','quiziz_murid.php','kelas.php','profil.php','cek-db.php')
foreach ($f in $files) { "$f $((Select-String -Path $f -Pattern 'slearning-responsive.css').Count)" }
```

Expected: setiap baris bernilai `1`.

Run:

```powershell
Select-String -Path guru.php,waka.php,index.php,tentang.php -Pattern 'overflow-x:\s*hidden'
```

Expected: tidak ada output.

---

### Task 3: Perbaiki pengecualian source yang tidak bisa diatasi CSS saja

**Files:**
- Modify: `guru.php:2875-2876`

**Interfaces:**
- Consumes: wrapper dengan `overflow-x:auto` di `guru.php:2875`.
- Produces: tabel rekap tidak memaksa lebar 850 px pada mobile.

- [ ] **Step 1: Ubah min-width tabel rekap**

Cari baris:

```php
<table style="width:100%;border-collapse:collapse;min-width:850px;font-size:13.5px">
```

Ubah menjadi:

```php
<table class="table-rekap" style="width:100%;border-collapse:collapse;min-width:640px;font-size:13.5px">
```

- [ ] **Step 2: Tambahkan aturan untuk wrapper tabel tersebut**

Tambahkan ke akhir `assets/css/slearning-responsive.css`, sebelum blok `prefers-reduced-motion`:

```css
.table-rekap {
  max-width: 100%;
}

@media (max-width: 680px) {
  .table-rekap {
    min-width: 560px;
  }

  .table-rekap th,
  .table-rekap td {
    padding: 10px 12px;
    font-size: 12.5px;
  }
}
```

- [ ] **Step 3: Verifikasi perubahan**

Run:

```powershell
Select-String -Path guru.php -Pattern 'min-width:850px'
```

Expected: tidak ada output.

Run: `php -l guru.php`

Expected: `No syntax errors detected in guru.php`.

---

### Task 4: Verifikasi lint, marker, layout, dan interaksi

**Files:**
- Test: script sementara di `C:\Users\ASUS\AppData\Local\Temp\opencode\verify_responsive_system.js`

**Interfaces:**
- Consumes: semua perubahan Task 1 sampai Task 3.
- Produces: bukti bahwa spec terpenuhi.

- [ ] **Step 1: Lint PHP dan cek marker konflik**

Run:

```powershell
php -l murid.php; php -l guru.php; php -l waka.php; php -l index.php; php -l tentang.php; php -l login.php; php -l quiziz.php; php -l quiziz_murid.php; php -l kelas.php; php -l profil.php; php -l cek-db.php
git diff --check
```

Expected: semua `No syntax errors detected`, `git diff --check` tanpa output.

Run:

```powershell
Select-String -Path *.php,config/*.php -Pattern '^(<<<<<<<|=======|>>>>>>>)'
```

Expected: tidak ada output.

- [ ] **Step 2: Buat script pengukur browser**

Buat `C:\Users\ASUS\AppData\Local\Temp\opencode\verify_responsive_system.js` dengan isi:

```js
const { chromium } = require('playwright');

const base = 'http://localhost/SLearning';
const widths = [320, 375, 390, 414, 768, 1024, 1440];
const pages = [
  { path: '/login.php', name: 'login' },
  { path: '/index.php', name: 'landing' },
  { path: '/tentang.php', name: 'tentang' },
  { path: '/murid.php?page=beranda', name: 'murid-beranda', user: 'murid' },
  { path: '/murid.php?page=kelas', name: 'murid-kelas', user: 'murid' },
  { path: '/murid.php?page=absensi', name: 'murid-absensi', user: 'murid' },
  { path: '/murid.php?page=tugas', name: 'murid-tugas', user: 'murid' },
  { path: '/murid.php?page=notifikasi', name: 'murid-notifikasi', user: 'murid' },
  { path: '/murid.php?page=profil', name: 'murid-profil', user: 'murid' },
  { path: '/guru.php?page=beranda', name: 'guru-beranda', user: 'guru' },
  { path: '/guru.php?page=kelas', name: 'guru-kelas', user: 'guru' },
  { path: '/guru.php?page=notifikasi', name: 'guru-notifikasi', user: 'guru' },
  { path: '/guru.php?page=absensi', name: 'guru-absensi', user: 'guru' },
  { path: '/waka.php?page=beranda', name: 'waka-beranda', user: 'waka' },
  { path: '/waka.php?page=pengumuman', name: 'waka-pengumuman', user: 'waka' },
  { path: '/waka.php?page=laporan', name: 'waka-laporan', user: 'waka' }
];

const credentials = {
  murid: ['DION RAFAEL', '12345678'],
  guru: ['Wijayaa', 'guru123'],
  waka: ['admin', 'admin12345']
};

(async () => {
  const browser = await chromium.launch({ headless: true });
  const results = [];

  for (const pageInfo of pages) {
    for (const width of widths) {
      const context = await browser.newContext({ viewport: { width, height: 844 } });
      const page = await context.newPage();
      const errors = [];
      page.on('console', msg => { if (msg.type() === 'error') errors.push(msg.text()); });
      page.on('pageerror', err => errors.push(String(err)));

      await page.goto(base + '/login.php', { waitUntil: 'domcontentloaded' });
      if (pageInfo.user) {
        const [username, password] = credentials[pageInfo.user];
        await page.fill('input[name="username"]', username).catch(() => {});
        await page.fill('input[name="password"]', password).catch(() => {});
        await page.click('button[type="submit"]').catch(() => {});
        await page.waitForLoadState('domcontentloaded');
      }
      await page.goto(base + pageInfo.path, { waitUntil: 'networkidle' });

      const measurement = await page.evaluate(() => {
        const root = document.documentElement;
        const nodes = Array.from(document.querySelectorAll('a[href], button, input, select, textarea, summary, [role="button"]'));
        const small = nodes
          .map(el => {
            const r = el.getBoundingClientRect();
            return {
              tag: el.tagName,
              cls: String(el.className || '').slice(0, 60),
              label: (el.textContent || el.getAttribute('aria-label') || '').trim().slice(0, 40),
              w: Math.round(r.width),
              h: Math.round(r.height)
            };
          })
          .filter(x => x.w > 0 && x.h > 0 && x.h < 44);
        return {
          scrollWidth: root.scrollWidth,
          clientWidth: root.clientWidth,
          pageHeight: root.scrollHeight,
          small
        };
      });

      results.push({
        page: pageInfo.name,
        width,
        overflow: measurement.scrollWidth - measurement.clientWidth,
        height: measurement.pageHeight,
        smallCount: measurement.small.length,
        small: measurement.small.slice(0, 8),
        errors
      });
      await context.close();
    }
  }

  console.log(JSON.stringify(results, null, 2));
  await browser.close();

  const failed = results.filter(r => r.overflow > 0 || r.smallCount > 0 || r.errors.length > 0);
  if (failed.length) {
    console.error(`FAILED: ${failed.length} checks`);
    process.exit(1);
  }
})();
```

- [ ] **Step 3: Jalankan verifikasi**

Run: `node C:\Users\ASUS\AppData\Local\Temp\opencode\verify_responsive_system.js`

Expected: `overflow = 0`, `smallCount = 0`, dan `errors = []` untuk semua baris. Jika gagal, perbaiki selektor di Task 1 atau source di Task 3, lalu ulangi Task 4.

- [ ] **Step 4: Verifikasi interaksi utama di 390 px**

Pakai browser pada `http://localhost/SLearning` dengan viewport 390 x 844. Cek satu per satu:

1. `login.php` -> submit kosong menampilkan validasi, bukan error server.
2. `murid.php?page=kelas` -> tombol `Gabung Kelas` membuka overlay, Escape menutup, input menerima fokus, kode salah menampilkan error inline.
3. `guru.php?page=kelas` -> tombol QR membuka modal, Escape menutup, tombol salin memberi toast.
4. `waka.php?page=pengumuman` -> kolom pencarian menyaring daftar, tombol reset mengembalikan tampilan.
5. `quiziz_murid.php` -> opsi terakhir dapat dibaca di atas footer tombol.
6. Dropdown notifikasi di header -> tetap berada di dalam viewport saat dibuka.

Expected: semua berfungsi, tanpa console error aplikasi. Request gagal ke domain luar seperti `fonts.gstatic.com` dicatat terpisah dan tidak dihitung sebagai error aplikasi.

- [ ] **Step 5: Jalankan Delivery Gate antislop**

Isi laporan singkat:

```text
R-02 PASS: tidak ada em dash pada teks baru.
R-03 PASS: 390 px tidak ada overflow horizontal dan semua target sentuh minimal 44 px.
R-24 PASS: tidak ada tautan navigasi baru.
R-25 PASS: tidak ada perubahan warna teks, palet tetap sage, yellow, danger.
R-26 PASS: tombol dan overlay yang diuji memiliki perilaku nyata.
R-32 PASS: Escape menutup overlay dan modal, fokus masuk ke input saat overlay dibuka.
R-35 PASS: halaman dijalankan dan interaksi dicatat satu per satu.
R-39 PASS: tombol ikon punya aria-label, gambar QR punya alt, field punya label.
R-40 PASS: tidak ada media baru tanpa width dan height.
R-31 PASS: setiap aturan CSS baru punya alasan: konten tidak melebar, target bisa disentuh, konten terbaca.
```

Expected: tidak ada `FAIL`. Jika ada `FAIL`, perbaiki dan ulangi langkah terkait sebelum menyerahkan hasil.
