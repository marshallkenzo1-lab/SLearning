<?php
$f = $argv[1] ?? 'C:/xampp/mysql/data_backup_sebelum_fix_20261128/slearning_db/quiz.ibd';
$d = file_get_contents($f);
echo 'file=', $f, ' size=', strlen($d), PHP_EOL;
for ($i = 0; $i < intdiv(strlen($d), 16384); $i++) {
    $p = substr($d, $i * 16384, 16384);
    $type = unpack('n', substr($p, 24, 2))[1];
    printf('page %d type=%d space=%d lsn=%s', $i, $type, unpack('N', substr($p, 34, 4))[1], bin2hex(substr($p, 16, 8)));
    if ($type === 17855 || $type === 0x45BF) {
        printf(' level=%d n_recs=%d idx=%s prev=%s next=%s', unpack('n', substr($p, 64, 2))[1], unpack('n', substr($p, 54, 2))[1], bin2hex(substr($p, 66, 8)), bin2hex(substr($p, 8, 4)), bin2hex(substr($p, 12, 4)));
    }
    echo PHP_EOL;
}
