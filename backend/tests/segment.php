<?php
require __DIR__.'/../src/Marketing/SegmentCriteria.php';
use App\Marketing\SegmentCriteria;
[$sql,$params]=SegmentCriteria::compile(['email_domain'=>'EXAMPLE.COM','has_won_deal'=>true]);
if ($params!==['example.com'] || !str_contains($sql,'d.tenant_id=c.tenant_id')) exit(1);
foreach ([['raw_sql'=>'1=1'],['email_domain'=>"x' OR 1=1"],['has_won_deal'=>'true']] as $bad) {
 try { SegmentCriteria::compile($bad); exit(1); } catch (InvalidArgumentException) {}
}
echo "Segment tests passed\n";
