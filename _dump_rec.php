<?php
$path = 'C:/xampp/mysql/data/slearning_db/quiz.ibd';
$d = file_get_contents($path);
$p = substr($d, 3 * 16384, 16384);

function hexline($p, $start, $len) {
    for ($off = $start; $off < $start + $len; $off += 16) {
        $chunk = substr($p, $off, 16);
        printf("%5d  %-47s  %s\n", $off, implode(' ', str_split(bin2hex($chunk), 2)), preg_replace('/[^\x20-\x7e]/', '.', $chunk));
    }
}
echo "== page 3 bytes 90..220 ==\n";
hexline($p, 90, 140);

$n = unpack('n', substr($p, 54, 2))[1];
$heapTop = unpack('n', substr($p, 40, 2))[1];
$level = unpack('n', substr($p, 64, 2))[1];
$idx = unpack('P', substr($p, 66, 8))[1];
echo "n_recs=$n heap_top=$heapTop level=$level index_id=$idx\n\n";

$r = 99;
for ($i = 0; $i < 20; $i++) {
    $hdr = substr($p, $r - 5, 5);
    $info = ord($hdr[0]);
    $heap = unpack('n', substr($hdr, 1, 2))[1];
    $next = unpack('n', substr($hdr, 3, 2))[1];
    printf("rec %2d origin=%4d info=%02x heap=%3d next=%3d\n", $i, $r, $info, $heap, $next);
    printf("  pre20: %s\n", implode(' ', str_split(bin2hex(substr($p, max(0, $r - 20), 20)), 2)));
    printf("  post32: %s\n", implode(' ', str_split(bin2hex(substr($p, $r, 32)), 2)));
    printf("  ascii: %s\n", preg_replace('/[^\x20-\x7e]/', '.', substr($p, $r, 60)));
    if ($next === 0) break;
    $r += $next;
}
