<?php
$d = file_get_contents('C:/Users/ASUS VIVOBOOK 14/AppData/Local/Temp/opencode/mysql_fresh_test/recovertest/quiz_recover.ibd');
$pg2 = substr($d, 2*16384, 16384);
foreach ([50,242,434,626,818,1010] as $off) {
  printf("inode @%d id=%s magic=%s\n", $off, bin2hex(substr($pg2,$off,8)), bin2hex(substr($pg2,$off+40,4)));
}
