<?php
require __DIR__.'/../src/Mail/HtmlRenderer.php';
$r=new App\Mail\HtmlRenderer();
$html=$r->render('<script>alert(1)</script>','https://example.com/unsubscribe?a=1&b=2');
if(str_contains($html,'<script>')||!str_contains($html,'&lt;script&gt;')||str_contains($html,'<img'))exit(1);
echo "Mail rendering checks passed\n";
