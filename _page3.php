<?php
foreach (['quiz.ibd', 'quiz_soal.ibd'] as $f) {
    echo "=== $f ===", PHP_EOL;
    $data = file_get_contents('C:/xampp/mysql/data/slearning_db/' . $f);
    for ($o = 0; $o < 128; $o += 16) {
        $chunk = substr($data, $o, 16);
        $hex = '';
        foreach (str_split($chunk) as $c) $hex .= sprintf('%02x ', ord($c));
        printf("%4d  %s\n", $o, trim($hex));
    }
}
