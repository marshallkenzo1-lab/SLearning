<?php
$files = [
  'base' => 'C:/Users/ASUS VIVOBOOK 14/AppData/Local/Temp/opencode/mysql_fresh_test/recovertest/quiz_recover.ibd',
  'graft' => 'C:/Users/ASUS VIVOBOOK 14/AppData/Local/Temp/opencode/quiz_recover_grafted.ibd',
  'src' => 'C:/xampp/mysql/data/slearning_db/quiz.ibd',
];
foreach ($files as $name => $f) {
  $d = file_get_contents($f);
  echo "== $name ==\n";
  foreach ([3,4,5] as $p) {
    $pg = substr($d, $p*16384, 16384);
    printf("page %d: seg_leaf space=%u pageno=%u off=%u | seg_top space=%u pageno=%u off=%u | idxid=%d\n",
      $p,
      unpack('N', substr($pg, 74, 4))[1], unpack('N', substr($pg, 78, 4))[1], unpack('n', substr($pg, 82, 2))[1],
      unpack('N', substr($pg, 84, 4))[1], unpack('N', substr($pg, 88, 4))[1], unpack('n', substr($pg, 92, 2))[1],
      unpack('J', substr($pg, 66, 8))[1]);
  }
  $pg2 = substr($d, 2*16384, 16384);
  echo "page 2 fseg hdrs: ";
  for ($off = 38; $off < 38+26*4; $off += 4) {
    $v = unpack('N', substr($pg2, $off, 4))[1];
    if ($v) echo "$off=$v ";
  }
  echo "\n";
}
