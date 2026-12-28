<?php
declare(strict_types=1);
namespace App\Controller;
use PDO;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
final class MailTrackingController {
 private function db():PDO{return new PDO(getenv('DATABASE_DSN'),getenv('DATABASE_USER'),getenv('DATABASE_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);}
 #[Route('/mail/open/{token}',methods:['GET'])]
 public function open(string $token):Response {
  (new \App\Repository\EmailQueueRepository($this->db()))->recordSignal($token,'open');
  return new Response(base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'),200,['Content-Type'=>'image/gif','Cache-Control'=>'no-store, private','Referrer-Policy'=>'no-referrer']);
 }
 #[Route('/mail/click/{token}',methods:['GET'])]
 public function click(string $token):Response {
  $url=(new \App\Mail\TrackingService($this->db()))->click($token);
  return $url===null?new Response('Invalid link',404):new Response('',302,['Location'=>$url,'Cache-Control'=>'no-store','Referrer-Policy'=>'no-referrer']);
 }
}
