<?php
$files = [
    'quiz' => 'C:/xampp/mysql/data/slearning_db/quiz.ibd',
    'quiz_soal' => 'C:/xampp/mysql/data/slearning_db/quiz_soal.ibd',
];
foreach ($files as $name => $path) {
    echo "===== $name =====", PHP_EOL;
    $data = file_get_contents($path);
    $pages = intdiv(strlen($data), 16384);
    echo "size=", strlen($data), " pages=$pages", PHP_EOL;
    $hist = [];
    for ($p = 0; $p < $pages; $p++) {
        $o = $p * 16384;
        $type = unpack('n', substr($data, $o + 24, 2))[1];
        $space = unpack('N', substr($data, $o + 34, 4))[1];
        $pgno = unpack('N', substr($data, $o + 4, 4))[1];
        $hist[$type] = ($hist[$type] ?? 0) + 1;
        if ($p < 12 || $space === 32) {
            printf("page=%d off=%d pgno=%d type=%d(0x%x) space=%d\n", $p, $o, $pgno, $type, $type, $space);
        }
    }
    ksort($hist);
    echo "type histogram: ";
    foreach ($hist as $t => $c) echo "$t:$c ";
    echo PHP_EOL;
    if ($name === 'quiz') {
        foreach ([0, 3, 4, 5] as $p) {
            echo "--- page $p first 120 bytes ---", PHP_EOL;
            $o = $p * 16384;
            for ($i = 0; $i < 120; $i += 12) {
                $chunk = substr($data, $o + $i, 12);
                $hex = '';
                $asc = '';
                foreach (str_split($chunk) as $c) {
                    $hex .= sprintf('%02x ', ord($c));
                    $b = ord($c);
                    $asc .= ($b >= 32 && $b <= 126) ? $c : '.';
                }
                printf("%4d  %-35s  %s\n", $i, trim($hex), $asc);
            }
        }
        echo "--- page 0 space ids ---", PHP_EOL;
        echo 'off34=', bin2hex(substr($data, 34, 4)), ' off38=', bin2hex(substr($data, 38, 4)), PHP_EOL;
    }
}
