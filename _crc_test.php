<?php
function crc32c($data) {
    return hexdec(hash('crc32c', $data));
}
$files = [
    'quiz_soal' => 'C:/xampp/mysql/data/slearning_db/quiz_soal.ibd',
    'quiz' => 'C:/xampp/mysql/data/slearning_db/quiz.ibd',
];
foreach ($files as $name => $path) {
    $d = file_get_contents($path);
    $pages = intdiv(strlen($d), 16384);
    echo "===== $name =====", PHP_EOL;
    foreach ([0, 3, 4] as $p) {
        if ($p >= $pages) continue;
        $pg = substr($d, $p * 16384, 16384);
        $stored = unpack('N', substr($pg, 0, 4))[1];
        $zero = $pg; $zero[0] = $zero[1] = $zero[2] = $zero[3] = "\0";
        $cands = [
            'zero-all' => crc32c($zero),
            'skip4' => crc32c(substr($pg, 4)),
            'skip26' => crc32c(substr($pg, 26)),
            'skip4-26-38' => crc32c(substr($pg, 4, 22) . substr($pg, 38)),
            'zero-skip4' => crc32c(substr($zero, 4)),
            'zero-skip26' => crc32c(substr($zero, 26)),
        ];
        printf("page %d stored=%08x\n", $p, $stored);
        foreach ($cands as $k => $v) {
            printf("  %-14s %08x %s\n", $k, $v, $v === $stored ? 'MATCH' : '');
        }
    }
}
