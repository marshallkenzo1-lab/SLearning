<?php
/**
 * SLearning — Helper modul Quiziz.
 * Berisi logika status live, sisa waktu, format durasi, dan pengurutan soal.
 */

if (!function_exists('quiz_live_state')) {
    /**
     * Status live efektif: off | live | ended.
     * Kolom live_selesai_ts (hasil UNIX_TIMESTAMP) dipakai bila tersedia agar
     * perhitungan waktu konsisten dengan jam database.
     */
    function quiz_live_state(array $quiz, ?int $now = null): string {
        $mode = $quiz['mode'] ?? 'mandiri';
        if ($mode !== 'live') return 'off';

        $status = $quiz['live_status'] ?? 'off';
        if ($status === 'ended') return 'ended';
        if ($status !== 'live') return 'off';

        $now = $now ?? time();
        $selesai = null;
        if (isset($quiz['live_selesai_ts'])) {
            $selesai = (int)$quiz['live_selesai_ts'];
        } elseif (!empty($quiz['live_selesai'])) {
            $selesai = strtotime((string)$quiz['live_selesai']);
        }

        if ($selesai !== null && $selesai > 0 && $now >= $selesai) return 'ended';
        return 'live';
    }
}

if (!function_exists('quiz_sinkron_live')) {
    /** Simpan status ended bila sesi live sudah melewati batas waktu. */
    function quiz_sinkron_live(mysqli $koneksi, array $quiz): string {
        $state = quiz_live_state($quiz);
        if ($state === 'ended' && ($quiz['live_status'] ?? '') === 'live') {
            $id = (int)($quiz['id'] ?? 0);
            if ($id > 0) {
                @mysqli_query($koneksi, "UPDATE quiz SET live_status='ended' WHERE id=$id AND live_status='live'");
            }
        }
        return $state;
    }
}

if (!function_exists('quiz_live_sisa')) {
    /** Sisa detik sesi live; 0 bila tidak live. */
    function quiz_live_sisa(array $quiz, ?int $now = null): int {
        if (quiz_live_state($quiz, $now) !== 'live') return 0;
        $now = $now ?? time();
        if (isset($quiz['live_selesai_ts'])) {
            return max(0, (int)$quiz['live_selesai_ts'] - $now);
        }
        if (!empty($quiz['live_selesai'])) {
            return max(0, strtotime((string)$quiz['live_selesai']) - $now);
        }
        return 0;
    }
}

if (!function_exists('quiz_format_durasi')) {
    /** Format durasi ramah dibaca: 0 → Tanpa batas, 45 → 45 detik, 90 → 1 mnt 30 dtk. */
    function quiz_format_durasi(int $detik): string {
        $detik = max(0, $detik);
        if ($detik === 0) return 'Tanpa batas';
        if ($detik < 60) return $detik . ' detik';
        $menit = intdiv($detik, 60);
        $sisa = $detik % 60;
        return $sisa > 0 ? $menit . ' mnt ' . $sisa . ' dtk' : $menit . ' menit';
    }
}

if (!function_exists('quiz_format_menit')) {
    function quiz_format_menit(int $menit): string {
        return max(1, $menit) . ' menit';
    }
}

if (!function_exists('quiz_mode_label')) {
    function quiz_mode_label(string $mode): string {
        return $mode === 'live' ? 'Live / Serentak' : 'Mandiri';
    }
}

if (!function_exists('quiz_urutkan_soal')) {
    /**
     * Acak soal secara deterministik: semua murid (dan guru) melihat urutan
     * yang sama untuk quiz yang sama, sehingga tetap adil saat mode live.
     */
    function quiz_urutkan_soal(array $soal, int $quizId, bool $acak): array {
        if (!$acak || count($soal) < 2) return $soal;
        usort($soal, function ($a, $b) use ($quizId) {
            $ha = md5($quizId . '-soal-' . (int)($a['id'] ?? 0));
            $hb = md5($quizId . '-soal-' . (int)($b['id'] ?? 0));
            return strcmp($ha, $hb);
        });
        return $soal;
    }
}

if (!function_exists('quiz_live_badge')) {
    /** HTML badge status live yang dipakai di guru.php dan murid.php. */
    function quiz_live_badge(string $state): string {
        if ($state === 'live') {
            return '<span class="qz-live-badge"><span class="qz-live-dot"></span>LIVE</span>';
        }
        if ($state === 'ended') {
            return '<span class="qz-live-badge is-ended">Live selesai</span>';
        }
        return '';
    }
}
