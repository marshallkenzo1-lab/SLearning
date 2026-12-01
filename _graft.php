<?php
function crc32c($d) { return hexdec(hash('crc32c', $d)); }
function pageChecksum($pg) { return crc32c(substr($pg, 4, 22)) ^ crc32c(substr($pg, 38, 16384 - 38 - 8)); }
function be64($v) { return pack('J', $v); }

$basePath = $argv[1] ?? 'C:/Users/ASUS VIVOBOOK 14/AppData/Local/Temp/opencode/mysql_fresh_test/recovertest/quiz_recover.ibd';
$outPath  = $argv[2] ?? 'C:/Users/ASUS VIVOBOOK 14/AppData/Local/Temp/opencode/quiz_recover_grafted.ibd';
$srcPath  = 'C:/xampp/mysql/data/slearning_db/quiz.ibd';

$base = file_get_contents($basePath);
$src  = file_get_contents($srcPath);
if (strlen($base) !== 98304) { echo "base size unexpected: ", strlen($base), PHP_EOL; exit(1); }

$space   = unpack('N', substr($base, 34, 4))[1];
$baseLsn = substr($base, 16, 8);
$map = [];
foreach ([3, 4, 5] as $p) {
    $basePg = substr($base, $p * 16384, 16384);
    $map[$p] = unpack('J', substr($basePg, 66, 8))[1];
    printf("base page %d idx=%d seg_leaf_space=%d seg_top_space=%d\n", $p, $map[$p],
        unpack('N', substr($basePg, 74, 4))[1], unpack('N', substr($basePg, 84, 4))[1]);
}

echo "space=$space baseLsn=", bin2hex($baseLsn), PHP_EOL;
$out = $base;
foreach ($map as $p => $newIdx) {
    $pg = substr($src, $p * 16384, 16384);
    $origType  = unpack('n', substr($pg, 24, 2))[1];
    $origSpace = unpack('N', substr($pg, 34, 4))[1];
    $origIdx   = bin2hex(substr($pg, 66, 8));
    $origLevel = unpack('n', substr($pg, 64, 2))[1];
    $origN     = unpack('n', substr($pg, 54, 2))[1];
    $origPage  = unpack('N', substr($pg, 4, 4))[1];

    $pg = substr_replace($pg, pack('n', 17855), 24, 2);
    $pg = substr_replace($pg, pack('N', $space), 34, 4);
    $pg = substr_replace($pg, pack('N', $space), 74, 4);
    $pg = substr_replace($pg, pack('N', $space), 84, 4);
    $pg = substr_replace($pg, be64($newIdx), 66, 8);
    $pg = substr_replace($pg, $baseLsn, 16, 8);
    $pg = substr_replace($pg, substr($baseLsn, 4, 4), 16380, 4);
    $sum = pageChecksum($pg);
    $pg = substr_replace($pg, pack('N', $sum), 0, 4);

    $out = substr_replace($out, $pg, $p * 16384, 16384);
    printf("src page %d: pageNo=%d type=%d space=%d idx=%s level=%d nrecs=%d -> newIdx=%d sum=%08x\n",
        $p, $origPage, $origType, $origSpace, $origIdx, $origLevel, $origN, $newIdx, $sum);
}

file_put_contents($outPath, $out);
echo 'written ', $outPath, ' size=', strlen($out), PHP_EOL;

$bad = [];
for ($p = 0; $p < intdiv(strlen($out), 16384); $p++) {
    $pg = substr($out, $p * 16384, 16384);
    $stored = unpack('N', substr($pg, 0, 4))[1];
    if (pageChecksum($pg) !== $stored) $bad[] = $p;
}
echo 'checksum bad pages: ', $bad ? implode(',', $bad) : 'none', PHP_EOL;
