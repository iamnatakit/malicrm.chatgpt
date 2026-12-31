<?php
declare(strict_types=1);
namespace App\Security;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
final class WorkspaceSession {
    public const NAME='mali_workspace';
    public static function allowed(Request $r):bool {
        if($r->headers->get('X-Mali-Workspace')!=='1')return false;
        $site=$r->headers->get('Sec-Fetch-Site');
        if($site!==null&&!in_array($site,['same-origin','none'],true))return false;
        $origin=$r->headers->get('Origin');
        if($origin!==null&&$origin!==$r->getSchemeAndHttpHost())return false;
        return $r->isSecure()||in_array($r->getHost(),['localhost','127.0.0.1','[::1]'],true);
    }
    public static function bridge(Request $r):void {
        if(!str_starts_with($r->getPathInfo(),'/api/')||!self::allowed($r)||$r->headers->has('Authorization'))return;
        $token=$r->cookies->get(self::NAME);
        if(is_string($token)&&preg_match('/^[a-f0-9]{64}$/D',$token))$r->headers->set('Authorization','Bearer '.$token);
    }
    public static function cookie(Request $r,string $token,int $expires):Cookie {
        return new Cookie(self::NAME,$token,$expires,'/',null,$r->isSecure(),true,false,Cookie::SAMESITE_STRICT);
    }
}
