<?php
declare(strict_types=1);
require __DIR__.'/../src/Repository/CustomerProfileRepository.php';
require __DIR__.'/../src/Repository/LeadRepository.php';
$db=new PDO(getenv('TEST_DSN'),getenv('TEST_DB_USER'),getenv('TEST_DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$db->beginTransaction();
try {
 $db->exec("INSERT INTO tenants(name) VALUES ('Test A')");
 $a=$db->lastInsertId();
 $db->exec("INSERT INTO tenants(name) VALUES ('Test B')");
 $b=$db->lastInsertId();
 $q=$db->prepare("INSERT INTO customers(tenant_id,email) VALUES (?,?)");
 $q->execute([$a,'a@example.invalid']); $ca=$db->lastInsertId();
 $q->execute([$b,'b@example.invalid']); $cb=$db->lastInsertId();
 $q=$db->prepare("INSERT INTO customer_profiles(tenant_id,customer_id,full_name) VALUES (?,?,?)");
 $q->execute([$a,$ca,'A']); $q->execute([$b,$cb,'B']);
 $r=new App\Repository\CustomerProfileRepository($db);
 if ($r->findOwn($a,$cb)!==null || $r->findOwn($a,$ca)['full_name']!=='A') throw new RuntimeException('Isolation failed');
 $r->renameOwn($a,$cb,'Wrong');
 if ($r->findOwn($b,$cb)['full_name']!=='B') throw new RuntimeException('Cross tenant write');
 $l=new App\Repository\LeadRepository($db);
 $l->create($a,'Test lead',null);
 if(count($l->list($a))!==1 || count($l->list($b))!==0) throw new RuntimeException('Lead scope failed');
 echo "CRM repository tests passed\n";
} finally { $db->rollBack(); }
