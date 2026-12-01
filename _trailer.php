<?php
$files = [
    'backup_quiz' => 'C:/xampp/mysql/data_backup_sebelum_fix_20261128/slearning_db/quiz.ibd',
    'grafted' => 'C:/Users/ASUS VIVOBOOK 14/AppData/Local/Temp/opencode/quiz_recover_grafted.ibd',
    'quiz_old_a' => 'C:/Users/ASUS VIVOBOOK 14/AppData/Local/Temp/opencode/mysql_fresh_test/recovertest/quiz_old_a.ibd',
    'quiz_soal' => 'C:/xampp/mysql/data/slearning_db/quiz_soal.ibd',
];
foreach ($files as $name => $f) {
    if (!is_file($f)) { echo "$name missing\n"; continue; }
    $d = file_get_contents($f);
    echo "===== $name size=", strlen($d), " =====\n";
    foreach ([3, 4] as $p) {
        if (strlen($d) < ($p + 1) * 16384) continue;
        $pg = substr($d, $p * 16384, 16384);
        printf("page %d stored=%s lsn=%s type=%d space=%d tail16=%s tail4=%s\n",
            $p,
            bin2hex(substr($pg, 0, 4)),
            bin2hex(substr($pg, 16, 8)),
            unpack('n', substr($pg, 24, 2))[1],
            unpack('N', substr($pg, 34, 4))[1],
            bin2hex(substr($pg, 16368, 16)),
            bin2hex(substr($pg, 16380, 4))
        );
    }
}
