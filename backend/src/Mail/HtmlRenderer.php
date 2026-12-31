<?php
declare(strict_types=1);
namespace App\Mail;
final class HtmlRenderer {
 public function render(string $body,string $unsubscribe,?string $pixel=null):string {
  $e=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  return '<!doctype html><html><body><div>'.nl2br($e($body)).'</div><p><a href="'.$e($unsubscribe).'">Unsubscribe</a></p>'.($pixel?'<img src="'.$e($pixel).'" width="1" height="1" alt="">':'').'</body></html>';
 }
}
