<?php
$path = 'C:/Users/ASUS VIVOBOOK 14/AppData/Local/Temp/opencode/mysql_data_full_backup_20261201/slearning_db/quiz.ibd';
$data = file_get_contents($path);
$pages = intdiv(strlen($data), 16384);
$patched = 0;
for ($p = 0; $p < $pages; $p++) {
    $off = $p * 16384 + 34;
    $old = substr($data, $off, 4);
    if ($old !== "\x00\x00\x00\x20") {
        $data[$off] = "\x00";
        $data[$off + 1] = "\x00";
        $data[$off + 2] = "\x00";
        $data[$off + 3] = "\x20";
        $patched++;
    }
}
// FSP header space id at page 0 offset 38 too.
$data[38] = "\x00"; $data[39] = "\x00"; $data[40] = "\x00"; $data[41] = "\x20";
file_put_contents($path, $data);
echo "pages=$pages patched=$patched", PHP_EOL;
