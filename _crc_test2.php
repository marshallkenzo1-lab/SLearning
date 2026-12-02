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
        $calc = crc32c(substr($pg, 4, 22)) ^ crc32c(substr($pg, 38, 16384 - 38 - 8));
        printf("page %d stored=%08x calc=%08x %s\n", $p, $stored, $calc, $calc === $stored ? 'MATCH' : '');
    }
}
