<?php
require __DIR__.'/../src/Marketing/FollowUpPolicy.php';
$p=new App\Marketing\FollowUpPolicy();
foreach ([[true,false,false,0,3,true],[false,false,false,0,3,false],[true,true,false,0,3,false],[true,false,true,0,3,false],[true,false,false,3,3,false]] as [$c,$s,$r,$a,$m,$expected]) { if ($p->eligible($c,$s,$r,$a,$m)!==$expected) exit(1); }
echo "Follow-up policy tests passed\n";
