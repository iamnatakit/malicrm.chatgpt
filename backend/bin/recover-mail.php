<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require __DIR__.'/../config/hosting.php';
require __DIR__.'/../vendor/autoload.php';
$db=App\Database\Connection::open();
// A stale claim is ambiguous: quarantine only. Operators reconcile against MTA logs.
// Run only after outbound workers have been stopped and no delivery is in flight.
if(($argv[1]??'')!=='--workers-stopped') {fwrite(STDERR,"Stop all mail workers first.\n");exit(2);}
$q=$db->prepare("UPDATE email_jobs SET state='uncertain',failure_code='stale_claim' WHERE state='sending' AND claimed_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 15 MINUTE)");
$q->execute();echo $q->rowCount()." jobs quarantined; no resend performed\n";
