<?php
require dirname(__DIR__).'/config/hosting.php';
require dirname(__DIR__).'/vendor/autoload.php';
$kernel = new App\Kernel($_SERVER['APP_ENV'] ?? 'prod', false);
$request = Symfony\Component\HttpFoundation\Request::createFromGlobals();
\App\Security\WorkspaceSession::bridge($request);
$response = $kernel->handle($request);
$response->headers->set('X-Content-Type-Options','nosniff');
$response->headers->set('X-Frame-Options','DENY');
if(!$response->headers->has('Referrer-Policy'))$response->headers->set('Referrer-Policy','no-referrer');
if(!$response->headers->has('Content-Security-Policy'))$response->headers->set('Content-Security-Policy',"frame-ancestors 'none'; object-src 'none'; base-uri 'self'");
if(str_starts_with($request->getPathInfo(),'/api/'))$response->headers->set('Cache-Control','no-store, private');
$response->send();
$kernel->terminate($request, $response);
