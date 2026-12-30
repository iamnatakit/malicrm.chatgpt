<?php
declare(strict_types=1);
namespace App\Security;
final class Totp {
    public static function base32(string $bytes):string {
        $alphabet='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';$bits=0;$buffer=0;$out='';
        foreach(str_split($bytes) as $byte){$buffer=($buffer<<8)|ord($byte);$bits+=8;while($bits>=5){$bits-=5;$out.=$alphabet[($buffer>>$bits)&31];}$buffer&=(1<<$bits)-1;}
        if($bits)$out.=$alphabet[($buffer<<(5-$bits))&31];return $out;
    }
    private static function key():string {
        $s=getenv('APP_SECRET');if(!is_string($s)||strlen($s)<32||str_starts_with($s,'REPLACE_'))throw new \RuntimeException('Configure a strong APP_SECRET');
        return hash_hmac('sha256','malicrm-totp-v1',$s,true);
    }
    public static function seal(string $secret):string {
        $iv=random_bytes(12);$cipher=openssl_encrypt($secret,'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,$iv,$tag,'malicrm-totp-v1',16);
        if($cipher===false)throw new \RuntimeException('MFA encryption failed');return base64_encode($iv.$tag.$cipher);
    }
    public static function open(string $box):string {
        $raw=base64_decode($box,true);if($raw===false||strlen($raw)!==48)throw new \RuntimeException('Invalid MFA ciphertext');
        $secret=openssl_decrypt(substr($raw,28),'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),'malicrm-totp-v1');
        if($secret===false)throw new \RuntimeException('MFA decryption failed');return $secret;
    }
    public static function code(string $secret,int $step):string {
        $hash=hash_hmac('sha1',pack('N2',intdiv($step,4294967296),$step%4294967296),$secret,true);
        $offset=ord($hash[19])&15;$n=unpack('N',substr($hash,$offset,4))[1]&0x7fffffff;
        return str_pad((string)($n%1000000),6,'0',STR_PAD_LEFT);
    }
    public static function match(string $secret,string $otp,int $last=-1,?int $now=null):?int {
        if(!preg_match('/^[0-9]{6}$/D',$otp))return null;$step=intdiv($now??time(),30);
        foreach([$step,$step-1,$step+1] as $candidate)if($candidate>$last&&$candidate>=0&&hash_equals(self::code($secret,$candidate),$otp))return $candidate;
        return null;
    }
}
