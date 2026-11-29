# SDD ledger: docs/superpowers/plans/2026-11-29-slearning-responsive-system.md

Base: 9ff0afd on main. User chose native execution in this session and asked for updates in the working app, so in-place work on main is treated as explicit consent.

Pre-flight: Task 2 consumes `assets/css/slearning-responsive.css` produced by Task 1. Task 3 appends to that same file and edits `guru.php`. Task 4 consumes both. No interface conflict found.

## Task 1: Buat lapisan CSS responsif bersama (DONE)

Ruling: TDD-first. `test_task1.py` dijalankan lebih dulu dan gagal dengan `responsive stylesheet is missing` (RED), lalu lolos setelah `assets/css/slearning-responsive.css` dibuat (GREEN). Helper `sdd-workspace` tidak tersedia di mesin ini, jadi baris penyelesaian ditulis manual alih-alih memakai `task-done`.

Bukti: `python .superpowers\sdd\2026-11-29-slearning-responsive-system\test_task1.py` -> `task1 structure: PASS`.
Base saat task dimulai: 9ff0afd. Working tree tidak dicommit sesuai instruksi user.

## Task 2: Pasang stylesheet dan hapus penutup overflow (DONE)

Ruling: TDD-first. `test_task2.py` gagal lebih dulu pada `index.php: expected exactly one responsive link` (RED), lalu lolos (GREEN).

Perubahan: link `slearning-responsive.css` dipasang setelah blok CSS terakhir di 11 halaman. `overflow-x: hidden` dihapus dari `body` pada `guru.php`, `waka.php`, `index.php`, dan `tentang.php`.

Bukti: `python .superpowers\sdd\2026-11-29-slearning-responsive-system\test_task2.py` -> `task2 structure: PASS`.

## Task 3: Perbaiki tabel rekap guru (DONE)

Ruling: TDD-first. `test_task3.py` gagal lebih dulu pada `guru.php still forces an 850px table` (RED), lalu lolos (GREEN).

Perubahan: tabel rekap memakai kelas `table-rekap`. Lebar dasar `min-width:640px`, lebar mobile `min-width:560px`, dan padding sel dipindahkan ke stylesheet sebelum blok `prefers-reduced-motion`. Tidak ada `min-width` atau `padding` inline pada tabel tersebut.

Bukti: `python .superpowers\sdd\2026-11-29-slearning-responsive-system\test_task3.py` -> `task3 structure: PASS`; `php -l guru.php` -> `No syntax errors detected in guru.php`.

## Task 4: Verifikasi lint, layout, dan interaksi (DONE)

Ruling: verifikasi browser dipakai sebagai pengganti test struktural karena plan tidak menyediakan test runner CSS. Skrip plan berbasis Node diadaptasi ke Python karena `playwright` Python dan Chromium sudah terpasang, sedangkan paket Node `playwright` tidak ada. Cakupan ditambah dengan `murid.php?page=quiz` dan `quiziz.php?id=1` setelah ditemukan saat verifikasi.

Perbaikan yang muncul dari pengukuran, bukan dari dugaan:
- `murid.php?page=profil` overflow 244 px di 320 px dan 174 px di 390 px. Root cause: file input `width:auto` di dalam flex tanpa `min-width:0`. Diberi kelas `profile-photo-row` dan `profile-photo-field`, lalu aturan mobile ditambahkan.
- Target di bawah 44 px pada ikon header, `.password-toggle`, `.kelas-back`, tautan panel, tautan footer, `.forgot`, dan `#footerButton`. Semua diberi aturan mobile.
- Aturan yang menyembunyikan badge dan dot notifikasi di mobile dihapus karena bertentangan dengan requirement badge.
- Enam tautan ikon header diberi `aria-label` di `murid.php`, `guru.php`, dan `waka.php`.

Bukti lint:
- `php -l` lolos untuk 11 file PHP yang diubah.
- `git diff --check` bersih. Dua warning hanya soal konversi LF ke CRLF pada `login.php` dan `tentang.php`, bukan error whitespace.
- Pencarian marker konflik pada `*.php` dan `config/*.php` tidak menemukan hasil.

Bukti pengukuran (`C:\Users\ASUS\AppData\Local\Temp\opencode\verify_responsive_system.py`):
- 126 pemeriksaan, 320/375/390/414/768/1024/1440 px.
- overflow failures: 0.
- console failures: 0.
- halaman dengan target di bawah 44 px pada 390 px: 0.

Bukti klik-through 390 px (`C:\Users\ASUS\AppData\Local\Temp\opencode\clickthrough_390.py`): 17 dari 17 lulus.
- Login kosong menampilkan validasi native dan tetap di `login.php`.
- Overlay gabung kelas terbuka, fokus masuk ke `kodeGabungModal`, modal berada di dalam viewport, Escape menutup, kode salah memunculkan error inline tanpa mengubah data.
- Dropdown notifikasi terlihat dan berada di dalam viewport.
- Modal QR guru terbuka, gambar punya alt, Escape menutup, tombol salin memunculkan toast.
- Filter pengumuman waka menyaring 3 menjadi 0 dan reset memulihkan 3.
- Mode fokus quiz tidak diuji langsung karena semua quiz milik akun uji sudah dikerjakan. Membuka `quiziz_murid.php?id=...` akan menolak dan mengubah session flash. Pratinjau `quiziz.php?id=1` diukur di semua breakpoint dan lolos. Aturan `.focus-footer`, `.quiz-body`, `.opt-label`, dan `.opsi-grid` tetap diverifikasi lewat stylesheet dan tidak mengubah data.

## Delivery Gate

R-02 PASS: tidak ada em dash pada teks dan komentar baru yang ditambahkan di sesi ini.
R-03 PASS: 390 px tanpa overflow horizontal dan semua target interaktif minimal 44 px pada 126 pemeriksaan.
R-24 PASS: tidak ada tautan navigasi baru. Kelas dan atribut ditambahkan pada elemen yang sudah ada.
R-25 PASS: tidak ada perubahan palet warna. Sage, yellow, dan danger tetap dipakai.
R-26 PASS: overlay gabung, modal QR, tombol salin, dropdown, dan filter memiliki perilaku nyata yang diuji.
R-32 PASS: Escape menutup overlay gabung dan modal QR, fokus masuk ke input saat overlay dibuka.
R-35 PASS: halaman dijalankan di browser dan interaksi dicatat satu per satu.
R-39 PASS: enam tautan ikon header punya `aria-label`, gambar QR punya alt, field form punya label.
R-40 PASS: tidak ada media baru. Gambar yang disentuh sudah punya `width` dan `height`.
R-31 PASS: setiap aturan CSS baru punya alasan, yaitu konten tidak melebar, target bisa disentuh, atau konten tetap terbaca.

## Review akhir dengan konteks segar

Review menemukan dua masalah nyata dan keduanya sudah diperbaiki:
- `.container` di grup `max-width:100%` global menimpa `max-width:1200px` di desktop. `.container` dikeluarkan dari grup global dan `max-width:100%` dipindahkan ke blok mobile. Terukur 1200 px pada viewport 1440 px.
- `min-width:640px` dan padding sel tabel rekap masih ditulis inline di `guru.php`, sehingga aturan CSS mobile tidak pernah dipakai. Keduanya dipindahkan ke stylesheet. Terukur `min-width:560px` dan padding `10px 12px` pada 390 px.

`test_task3.py` diperbarui supaya menolak kembali `min-width` dan `padding` inline. Semua test struktural, `php -l`, `git diff --check`, 126 pemeriksaan browser, dan 17 klik-through dijalankan ulang setelah perbaikan dengan hasil sama.

Catatan review yang tidak diubah: `assets/css/slearning.css:18` masih memiliki `overflow-x:hidden` untuk halaman yang memakai stylesheet bersama. Pengukuran dengan overflow dipaksa visible menunjukkan tidak ada konten yang tersembunyi di `cek-db.php` dan `profil.php`. Id ganda pada halaman notifikasi berasal dari sisi HEAD dan berada di cabang yang saling eksklusif.

Tidak ada commit, push, atau pull request sesuai instruksi user. Working tree berisi perubahan yang belum dicommit.
