<?php
$path = 'C:/xampp/mysql/data/slearning_db/quiz_soal.ibd';
$d = file_get_contents($path);
$p = substr($d, 3 * 16384, 16384);
function hexline($p, $start, $len) {
    for ($off = $start; $off < $start + $len; $off += 16) {
        $chunk = substr($p, $off, 16);
        printf("%5d  %-47s  %s\n", $off, implode(' ', str_split(bin2hex($chunk), 2)), preg_replace('/[^\x20-\x7e]/', '.', $chunk));
    }
}
echo "== quiz_soal page 3 bytes 90..250 ==\n";
hexline($p, 90, 160);
$n = unpack('n', substr($p, 54, 2))[1];
$heapTop = unpack('n', substr($p, 40, 2))[1];
$level = unpack('n', substr($p, 64, 2))[1];
echo "n_recs=$n heap_top=$heapTop level=$level\n\n";
$r = 99;
for ($i = 0; $i < 20; $i++) {
    $hdr = substr($p, $r - 5, 5);
    if (strlen($hdr) < 5) break;
    $info = ord($hdr[0]);
    $heap = unpack('n', substr($hdr, 1, 2))[1];
    $nextRaw = unpack('n', substr($hdr, 3, 2))[1];
    $next = $nextRaw >= 32768 ? $nextRaw - 65536 : $nextRaw;
    printf("rec %2d origin=%4d info=%02x heap=%3d nextRaw=%5d next=%6d\n", $i, $r, $info, $heap, $nextRaw, $next);
    printf("  pre24: %s\n", implode(' ', str_split(bin2hex(substr($p, max(0, $r - 24), 24)), 2)));
    printf("  post48: %s\n", implode(' ', str_split(bin2hex(substr($p, $r, 48)), 2)));
    printf("  ascii: %s\n", preg_replace('/[^\x20-\x7e]/', '.', substr($p, $r, 100)));
    if ($next === 0) break;
    $r += $next;
}
