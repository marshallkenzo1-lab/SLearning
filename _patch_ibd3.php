<?php
function crc32c($data) {
    return hexdec(hash('crc32c', $data));
}
function pageChecksum($pg) {
    return crc32c(substr($pg, 4, 22)) ^ crc32c(substr($pg, 38, 16384 - 38 - 8));
}
$path = 'C:/Users/ASUS VIVOBOOK 14/AppData/Local/Temp/opencode/mysql_recovery3_20261201/slearning_db/quiz.ibd';
$data = file_get_contents($path);
$pages = intdiv(strlen($data), 16384);
$be32 = fn($v) => pack('N', $v);
// Set space id on all pages, without touching any other header byte at 38+.
for ($p = 0; $p < $pages; $p++) {
    $o = $p * 16384;
    $data = substr_replace($data, $be32(32), $o + 34, 4);
}
// Page 0: FSP header: space id at 38, size at 46, free limit at 50, flags at 54.
$data = substr_replace($data, $be32(32), 38, 4);
$data = substr_replace($data, $be32($pages), 46, 4);
$data = substr_replace($data, $be32($pages), 50, 4);
$data = substr_replace($data, $be32(33), 54, 4);
// Page 3 is an index page; correct the page type so InnoDB reads it as one.
$data = substr_replace($data, pack('n', 17855), 3 * 16384 + 24, 2);
// Recompute checksums for pages we modified in checksummed regions.
foreach ([0, 3] as $p) {
    $o = $p * 16384;
    $pg = substr($data, $o, 16384);
    $sum = pageChecksum($pg);
    $data = substr_replace($data, $be32($sum), $o, 4);
}
file_put_contents($path, $data);
echo "pages=$pages size=", bin2hex(substr($data, 46, 4)), ' flags=', bin2hex(substr($data, 54, 4)), ' page0sum=', bin2hex(substr($data, 0, 4)), ' page3type=', bin2hex(substr($data, 3 * 16384 + 24, 2)), ' page3sum=', bin2hex(substr($data, 3 * 16384, 4)), PHP_EOL;
$bad = [];
for ($p = 0; $p < $pages; $p++) {
    $pg = substr($data, $p * 16384, 16384);
    $stored = unpack('N', substr($pg, 0, 4))[1];
    if ($stored !== 0 && pageChecksum($pg) !== $stored) $bad[] = $p;
}
echo 'bad checksums: ', $bad ? implode(',', $bad) : 'none', PHP_EOL;
