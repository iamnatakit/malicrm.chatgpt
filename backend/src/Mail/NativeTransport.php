<?php
declare(strict_types=1);
namespace App\Mail;
final class NativeTransport {
 // Invoke only from a trusted worker after consent, suppression and quota checks.
 public function send(string $to,string $subject,string $body,string $from): bool {
  foreach ([$to,$from] as $address) {
   if (!filter_var($address,FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/',$address)) throw new \InvalidArgumentException('Invalid address');
  }
  if (trim($subject)==='' || preg_match('/[\r\n]/',$subject)) throw new \InvalidArgumentException('Invalid subject');
  return mail($to,'=?UTF-8?B?'.base64_encode($subject).'?=',$body,['From'=>$from,'MIME-Version'=>'1.0','Content-Type'=>'text/plain; charset=UTF-8']);
 }
}
