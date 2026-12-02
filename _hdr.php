<?php
foreach (['quiz', 'quiz_soal'] as $name) {
    $d = file_get_contents('C:/xampp/mysql/data/slearning_db/' . $name . '.ibd');
    echo "===== $name page 3 header =====\n";
    $p = substr($d, 3 * 16384, 16384);
    for ($off = 0; $off < 112; $off += 16) {
        $chunk = substr($p, $off, 16);
        printf("%3d  %-47s  %s\n", $off, implode(' ', str_split(bin2hex($chunk), 2)), preg_replace('/[^\x20-\x7e]/', '.', $chunk));
    }
    echo 'page_no=', unpack('N', substr($p, 4, 4))[1],
        ' prev=', unpack('N', substr($p, 8, 4))[1],
        ' next=', unpack('N', substr($p, 12, 4))[1],
        ' type=', unpack('n', substr($p, 24, 2))[1],
        ' space=', unpack('N', substr($p, 34, 4))[1], PHP_EOL;
    echo 'n_slots=', unpack('n', substr($p, 38, 2))[1],
        ' heap_top=', unpack('n', substr($p, 40, 2))[1],
        ' n_heap=', unpack('n', substr($p, 42, 2))[1],
        ' free=', unpack('n', substr($p, 44, 2))[1],
        ' garbage=', unpack('n', substr($p, 46, 2))[1],
        ' last_insert=', unpack('n', substr($p, 48, 2))[1],
        ' direction=', unpack('n', substr($p, 50, 2))[1],
        ' n_direction=', unpack('n', substr($p, 52, 2))[1],
        ' n_recs=', unpack('n', substr($p, 54, 2))[1],
        ' level=', unpack('n', substr($p, 64, 2))[1],
        ' index_id=', bin2hex(substr($p, 66, 8)), PHP_EOL;
    echo 'dir slots: ';
    for ($i = 0; $i < 8; $i++) {
        $v = unpack('n', substr($p, 16384 - 8 * ($i + 1), 2))[1];
        echo $v, ' ';
    }
    echo PHP_EOL;
}
