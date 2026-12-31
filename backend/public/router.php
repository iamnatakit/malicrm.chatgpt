<?php
// PHP development server only; serve only known static consoles directly.
$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
if(in_array($path,['/workflows.html','/mail-monitoring.html','/crm.html','/crm.css','/crm.js','/portal.html','/portal.js','/admin.html','/admin.js','/marketing.html','/marketing.js','/sandbox.html','/sandbox.js','/ai.html','/ai.js','/saas.html','/saas.js','/enterprise.html','/enterprise.js','/workspace.html','/workspace.js','/workspace-home.js','/workspace.css','/workflows.js','/mail-monitoring.js'],true)) return false;
require __DIR__.'/index.php';
