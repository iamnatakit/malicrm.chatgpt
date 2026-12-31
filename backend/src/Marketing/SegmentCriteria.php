<?php
declare(strict_types=1);
namespace App\Marketing;
final class SegmentCriteria {
 public static function compile(array $criteria): array {
  $sql=[]; $params=[];
  foreach ($criteria as $key=>$value) {
   if ($key==='email_domain' && is_string($value) && preg_match('/^[a-z0-9.-]{1,253}$/Di',$value)) {
    $sql[]="LOWER(SUBSTRING_INDEX(c.email,'@',-1))=?"; $params[]=strtolower($value);
   } elseif ($key==='has_won_deal' && is_bool($value)) {
    $sql[]=($value?'':'NOT ')."EXISTS (SELECT 1 FROM deals d WHERE d.tenant_id=c.tenant_id AND d.customer_id=c.id AND d.stage='won')";
   } elseif ($key==='has_open_ticket' && is_bool($value)) {
    $sql[]=($value?'':'NOT ')."EXISTS (SELECT 1 FROM tickets t WHERE t.tenant_id=c.tenant_id AND t.customer_id=c.id AND t.status='open')";
   } else throw new \InvalidArgumentException('Unsupported segment criterion');
  }
  return [$sql?implode(' AND ',$sql):'1=1',$params];
 }
}
