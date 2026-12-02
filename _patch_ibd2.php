<?php
$path = 'C:/Users/ASUS VIVOBOOK 14/AppData/Local/Temp/opencode/mysql_recovery2_20261201/slearning_db/quiz.ibd';
$data = file_get_contents($path);
$pages = intdiv(strlen($data), 16384);
$be32 = fn($v) => pack('N', $v);
$patched = 0;
for ($p = 0; $p < $pages; $p++) {
    $o = $p * 16384;
    // space id field at 34 for every page
    if (substr($data, $o + 34, 4) !== $be32(32)) {
        $data = substr_replace($data, $be32(32), $o + 34, 4);
        $patched++;
    }
}
// page 0: FSP space id at 38, size at 46, free limit at 50
$data = substr_replace($data, $be32(32), 38, 4);
$data = substr_replace($data, $be32(132), 46, 4);
$data = substr_replace($data, $be32(132), 50, 4);
// page 3: make it a normal index page (it contains index records)
$data = substr_replace($data, pack('n', 17855), 3 * 16384 + 24, 2);
file_put_contents($path, $data);
echo "pages=$pages patched_space=$patched type32=", bin2hex(substr($data, 34, 4)), ' type38=', bin2hex(substr($data, 38, 4)), ' size=', bin2hex(substr($data, 46, 4)), ' p3type=', bin2hex(substr($data, 3 * 16384 + 24, 2)), PHP_EOL;
