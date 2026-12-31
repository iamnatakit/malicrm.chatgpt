<?php
declare(strict_types=1);
namespace App\Mail;
final class NativeTransport {
 public function send(string $to,string $subject,string $body,string $from,?string $html=null,?string $messageId=null):bool {
  foreach([$to,$from] as $address)if(!filter_var($address,FILTER_VALIDATE_EMAIL)||preg_match('/[\r\n]/',$address))throw new \InvalidArgumentException('Invalid address');
  if(trim($subject)===''||preg_match('/[\r\n]/',$subject))throw new \InvalidArgumentException('Invalid subject');
  $headers=['From'=>$from,'MIME-Version'=>'1.0','Content-Type'=>'text/plain; charset=UTF-8','Content-Transfer-Encoding'=>'base64'];
  $payload=chunk_split(base64_encode($body));
  if($messageId!==null){if(!preg_match('/^<[a-f0-9]{64}@[a-z0-9.-]+>$/D',$messageId))throw new \InvalidArgumentException('Invalid message ID');$headers['Message-ID']=$messageId;}
  if($html!==null){$boundary=bin2hex(random_bytes(24));$headers['Content-Type']='multipart/alternative; boundary="'.$boundary.'"';unset($headers['Content-Transfer-Encoding']);$payload="--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".$payload."--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($html))."--$boundary--\r\n";}
  return mail($to,'=?UTF-8?B?'.base64_encode($subject).'?=',$payload,$headers);
 }
}
