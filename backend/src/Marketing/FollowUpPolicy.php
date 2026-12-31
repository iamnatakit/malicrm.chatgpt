<?php
declare(strict_types=1);
namespace App\Marketing;
final class FollowUpPolicy {
 public function eligible(bool $consented,bool $suppressed,bool $replied,int $attempts,int $maxAttempts): bool {
  return $consented && !$suppressed && !$replied && $attempts>=0 && $maxAttempts>0 && $attempts<$maxAttempts;
 }
}
