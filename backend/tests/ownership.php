<?php
require __DIR__.'/../src/Security/CustomerOwnership.php';
$p = new App\Security\CustomerOwnership();
foreach ([['1','1','1','1',true],['1','1','1','2',false],['1','1','2','1',false],['','','','',false]] as [$a,$b,$c,$d,$expected]) {
    if ($p->allows($a,$b,$c,$d) !== $expected) { exit(1); }
}
echo "Ownership policy tests passed\n";
