<?php
// Pembaca berkas soal quiz. Mengubah DOCX, TXT, MD, CSV, atau JSON menjadi soal pilihan ganda A-D.

if (!function_exists('quiz_import_bersihkan')) {
    function quiz_import_bersihkan($nilai) {
        $nilai = str_replace(["\xC2\xA0", "\t"], ' ', (string)($nilai ?? ''));
        if (function_exists('mb_convert_encoding')) {
            $nilai = mb_convert_encoding($nilai, 'UTF-8', 'UTF-8');
        } elseif (function_exists('iconv')) {
            $ubah = @iconv('UTF-8', 'UTF-8//IGNORE', $nilai);
            if ($ubah !== false) $nilai = $ubah;
        }
        $tanpaKontrol = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $nilai);
        $nilai = $tanpaKontrol === null ? preg_replace('/[\x00-\x1F\x7F]/', '', $nilai) : $tanpaKontrol;
        $rapi = preg_replace('/\s+/u', ' ', trim($nilai));
        return $rapi === null ? (string)preg_replace('/\s+/', ' ', trim($nilai)) : $rapi;
    }
}

if (!function_exists('quiz_import_potong')) {
    function quiz_import_potong($nilai, $panjang) {
        return function_exists('mb_substr') ? mb_substr($nilai, 0, $panjang) : substr($nilai, 0, $panjang);
    }
}

if (!function_exists('quiz_import_validasi_soal')) {
    function quiz_import_validasi_soal($pertanyaan, $opsi, $kunci, $nomor, &$errors) {
        $pertanyaan = quiz_import_bersihkan($pertanyaan);
        $opsi = array_values(array_map('quiz_import_bersihkan', (array)$opsi));
        $opsi = array_pad(array_slice($opsi, 0, 4), 4, '');

        if ($pertanyaan === '' || $opsi[0] === '' || $opsi[1] === '' || $opsi[2] === '' || $opsi[3] === '') {
            $errors[] = 'Soal ' . $nomor . ' tidak lengkap.';
            return null;
        }

        $kunci = strtoupper(quiz_import_bersihkan($kunci));
        if (!in_array($kunci, ['A', 'B', 'C', 'D'], true)) {
            foreach (['A', 'B', 'C', 'D'] as $huruf) {
                if (strcasecmp($kunci, $opsi[ord($huruf) - 65]) === 0) {
                    $kunci = $huruf;
                    break;
                }
            }
        }
        if (!in_array($kunci, ['A', 'B', 'C', 'D'], true)) {
            $errors[] = 'Soal ' . $nomor . ' belum punya kunci jawaban.';
            return null;
        }

        return [
            'pertanyaan' => quiz_import_potong($pertanyaan, 1000),
            'opsi_a' => quiz_import_potong($opsi[0], 255),
            'opsi_b' => quiz_import_potong($opsi[1], 255),
            'opsi_c' => quiz_import_potong($opsi[2], 255),
            'opsi_d' => quiz_import_potong($opsi[3], 255),
            'kunci' => $kunci,
        ];
    }
}

if (!function_exists('quiz_import_teks')) {
    function quiz_import_teks($teks) {
        $teks = str_replace(["\r\n", "\r"], "\n", (string)$teks);
        $teks = preg_replace('/^\xEF\xBB\xBF/', '', $teks);
        $baris = explode("\n", $teks);
        $soal = [];
        $errors = [];
        $aktif = null;
        $nomor = 0;

        $simpan = function () use (&$aktif, &$soal, &$errors, &$nomor) {
            if ($aktif === null) return;
            $nomor++;
            $hasil = quiz_import_validasi_soal($aktif['pertanyaan'], $aktif['opsi'], $aktif['kunci'], $nomor, $errors);
            if ($hasil) $soal[] = $hasil;
            $aktif = null;
        };

        foreach ($baris as $bar) {
            $bar = trim(quiz_import_bersihkan($bar));
            if ($bar === '') continue;

            if (preg_match('/^(?:jawaban|kunci|jwb|correct(?: answer)?|answer)\s*[:.=>-]?\s*(.+)$/iu', $bar, $m)) {
                if ($aktif !== null) $aktif['kunci'] = trim($m[1]);
                continue;
            }

            if (preg_match('/^(\*|✓|✔)?\s*(?:opsi\s*)?([a-d])[\.\):-]\s*(.+)$/iu', $bar, $m)) {
                if ($aktif === null) {
                    $errors[] = 'Baris pilihan tanpa pertanyaan dilewati.';
                    continue;
                }
                $indeks = ord(strtoupper($m[2])) - 65;
                $aktif['opsi'][$indeks] = trim($m[3]);
                if (!empty($m[1])) $aktif['kunci'] = strtoupper($m[2]);
                continue;
            }

            $adalahSoal = preg_match('/^(?:soal\s*)?(?:\d+[\.\):-]|[qQ]\d*[\.\):-]?|pertanyaan\s*[:.]?|question\s*[:.]?)\s*(.+)$/u', $bar, $m);
            if ($adalahSoal || preg_match('/\?$/u', $bar)) {
                $simpan();
                $aktif = ['pertanyaan' => $adalahSoal ? trim($m[1]) : $bar, 'opsi' => [], 'kunci' => ''];
                continue;
            }

            if ($aktif === null) {
                $aktif = ['pertanyaan' => $bar, 'opsi' => [], 'kunci' => ''];
            } elseif (!empty($aktif['opsi'])) {
                $terakhir = array_key_last($aktif['opsi']);
                $aktif['opsi'][$terakhir] .= ' ' . $bar;
            } else {
                $aktif['pertanyaan'] .= ' ' . $bar;
            }
        }
        $simpan();

        return ['soal' => $soal, 'errors' => $errors];
    }
}

if (!function_exists('quiz_import_csv')) {
    function quiz_import_csv($teks) {
        $baris = preg_split('/\R/u', trim((string)$teks));
        $baris = array_values(array_filter($baris, function ($b) {
            return trim($b) !== '';
        }));
        if (!$baris) return ['soal' => [], 'errors' => ['File CSV kosong.']];

        $pemisah = ',';
        foreach ([',', ';', "\t"] as $p) {
            $jumlahP = count(str_getcsv($baris[0], $p, '"', '\\'));
            $jumlahAwal = count(str_getcsv($baris[0], $pemisah, '"', '\\'));
            if ($jumlahP > $jumlahAwal) $pemisah = $p;
        }

        $barisData = [];
        foreach ($baris as $b) $barisData[] = str_getcsv($b, $pemisah, '"', '\\');
        $kepala = array_map(function ($v) {
            return strtolower(quiz_import_bersihkan($v));
        }, $barisData[0]);

        $adaKepala = (bool)array_intersect($kepala, ['pertanyaan', 'question', 'soal', 'opsi_a', 'opsi a', 'answer', 'kunci']);
        $kolom = ['pertanyaan' => 0, 'a' => 1, 'b' => 2, 'c' => 3, 'd' => 4, 'kunci' => 5];
        if ($adaKepala) {
            $cari = function ($nama) use ($kepala) {
                $indeks = array_search($nama, $kepala, true);
                return $indeks === false ? null : (int)$indeks;
            };
            $kolom = [
                'pertanyaan' => $cari('pertanyaan') ?? $cari('question') ?? $cari('soal') ?? 0,
                'a' => $cari('opsi_a') ?? $cari('opsi a') ?? $cari('a') ?? 1,
                'b' => $cari('opsi_b') ?? $cari('opsi b') ?? $cari('b') ?? 2,
                'c' => $cari('opsi_c') ?? $cari('opsi c') ?? $cari('c') ?? 3,
                'd' => $cari('opsi_d') ?? $cari('opsi d') ?? $cari('d') ?? 4,
                'kunci' => $cari('kunci') ?? $cari('jawaban') ?? $cari('answer') ?? 5,
            ];
            array_shift($barisData);
        }

        $teksSoal = [];
        $nomor = 0;
        foreach ($barisData as $barisArr) {
            $nomor++;
            $ambil = function ($kunci) use ($barisArr, $kolom) {
                return $barisArr[$kolom[$kunci]] ?? '';
            };
            $teksSoal[] = $nomor . '. ' . $ambil('pertanyaan');
            foreach (['a', 'b', 'c', 'd'] as $huruf) $teksSoal[] = strtoupper($huruf) . '. ' . $ambil($huruf);
            $teksSoal[] = 'Jawaban: ' . $ambil('kunci');
        }

        return quiz_import_teks(implode("\n", $teksSoal));
    }
}

if (!function_exists('quiz_import_json')) {
    function quiz_import_json($teks) {
        $data = json_decode((string)$teks, true);
        if (!is_array($data)) return ['soal' => [], 'errors' => ['Isi JSON tidak dikenali.']];
        if (isset($data['questions']) && is_array($data['questions'])) $data = $data['questions'];
        elseif (isset($data['data']['questions']) && is_array($data['data']['questions'])) $data = $data['data']['questions'];
        elseif (isset($data['soal']) && is_array($data['soal'])) $data = $data['soal'];
        elseif (isset($data['pertanyaan']) || isset($data['question']) || isset($data['prompt'])) $data = [$data];

        $teksSoal = [];
        $nomor = 0;
        foreach ($data as $item) {
            if (!is_array($item)) continue;
            $nomor++;
            $pertanyaan = $item['pertanyaan'] ?? $item['question'] ?? $item['soal'] ?? $item['prompt'] ?? '';
            $opsi = $item['opsi'] ?? $item['options'] ?? $item['answers'] ?? $item['choices'] ?? $item['pilihan'] ?? [];
            $kunci = $item['kunci'] ?? $item['jawaban'] ?? $item['correct'] ?? $item['answer'] ?? $item['correctAnswer'] ?? '';
            if (is_array($kunci)) {
                $kunci = !empty($kunci['huruf']) ? $kunci['huruf'] : (string)key($kunci);
            }
            if (is_int($kunci) || (is_string($kunci) && ctype_digit($kunci))) {
                $kunciHuruf = ['A', 'B', 'C', 'D'][(int)$kunci] ?? '';
                if ($kunciHuruf !== '') $kunci = $kunciHuruf;
            }
            if (!is_array($opsi)) continue;

            $huruf = ['A', 'B', 'C', 'D'];
            $nilaiOpsi = array_values($opsi);
            $teksSoal[] = $nomor . '. ' . (string)$pertanyaan;
            foreach ($huruf as $i => $label) {
                $nilai = $nilaiOpsi[$i] ?? '';
                if (is_array($nilai)) $nilai = $nilai['teks'] ?? $nilai['text'] ?? '';
                $teksSoal[] = $label . '. ' . (string)$nilai;
            }
            $teksSoal[] = 'Jawaban: ' . (string)$kunci;
        }

        return quiz_import_teks(implode("\n", $teksSoal));
    }
}

if (!function_exists('quiz_import_u16')) {
    function quiz_import_u16($data, $offset) {
        $nilai = unpack('v', substr($data, $offset, 2));
        return $nilai ? (int)$nilai[1] : 0;
    }
}

if (!function_exists('quiz_import_u32')) {
    function quiz_import_u32($data, $offset) {
        $nilai = unpack('V', substr($data, $offset, 4));
        return $nilai ? (int)$nilai[1] : 0;
    }
}

if (!function_exists('quiz_import_docx_teks')) {
    function quiz_import_docx_teks($path) {
        $xml = false;
        if (class_exists('ZipArchive')) {
            $zip = new ZipArchive();
            if ($zip->open($path) === true) {
                $xml = $zip->getFromName('word/document.xml');
                $zip->close();
            }
        }

        if (!is_string($xml) || $xml === '') {
            $data = @file_get_contents((string)$path);
            if ($data === false) return [false, 'File DOCX tidak bisa dibaca. Coba unggah ulang.'];

            $tanda = "PK\x01\x02";
            $posisi = 0;
            while (($posisi = strpos($data, $tanda, $posisi)) !== false) {
                $panjangNama = quiz_import_u16($data, $posisi + 28);
                $panjangEkstra = quiz_import_u16($data, $posisi + 30);
                $panjangKomentar = quiz_import_u16($data, $posisi + 32);
                $nama = str_replace('\\', '/', substr($data, $posisi + 46, $panjangNama));
                if ($nama === 'word/document.xml') {
                    $metode = quiz_import_u16($data, $posisi + 10);
                    $ukuranKompresi = quiz_import_u32($data, $posisi + 20);
                    $lokasiLokal = quiz_import_u32($data, $posisi + 42);
                    $namaLokal = quiz_import_u16($data, $lokasiLokal + 26);
                    $ekstraLokal = quiz_import_u16($data, $lokasiLokal + 28);
                    $mulai = $lokasiLokal + 30 + $namaLokal + $ekstraLokal;
                    $potongan = substr($data, $mulai, $ukuranKompresi);
                    if ($metode === 0) $xml = $potongan;
                    elseif ($metode === 8) $xml = @gzinflate($potongan);
                    break;
                }
                $posisi += 46 + $panjangNama + $panjangEkstra + $panjangKomentar;
            }
        }

        if (!is_string($xml) || $xml === '') return [false, 'Isi DOCX tidak ditemukan. Simpan ulang sebagai .docx.'];
        $xml = preg_replace('#</w:p>#', "\n", $xml);
        $xml = preg_replace('#<w:tab[^>]*/>#', ' ', $xml);
        $xml = preg_replace('#<w:br[^>]*/>#', "\n", $xml);
        $teks = strip_tags($xml);
        return [true, html_entity_decode($teks, ENT_QUOTES | ENT_HTML5, 'UTF-8')];
    }
}

if (!function_exists('quiz_import_baca_file')) {
    function quiz_import_baca_file($path, $namaFile) {
        $ekstensi = strtolower(pathinfo((string)$namaFile, PATHINFO_EXTENSION));
        $didukung = ['docx', 'txt', 'md', 'csv', 'json'];
        if (!in_array($ekstensi, $didukung, true)) {
            return [false, 'Format tidak didukung. Gunakan DOCX, TXT, MD, CSV, atau JSON.'];
        }
        if ($ekstensi === 'docx') {
            [$okTeks, $teks] = quiz_import_docx_teks($path);
            if (!$okTeks) return [false, $teks];
        } else {
            if (!is_readable($path)) return [false, 'File tidak bisa dibaca. Coba unggah ulang.'];
            $teks = @file_get_contents($path);
            if ($teks === false) return [false, 'File tidak bisa dibaca. Coba unggah ulang.'];
            if ($ekstensi === 'csv') return [true, quiz_import_csv($teks)];
            if ($ekstensi === 'json') return [true, quiz_import_json($teks)];
        }

        return [true, quiz_import_teks($teks)];
    }
}
