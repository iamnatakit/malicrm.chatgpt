<?php
declare(strict_types=1);
// Optional operator-owned config outside the document root. Environment takes precedence.
$local=__DIR__.'/hosting.local.php';
if(is_file($local)){
    $values=require $local;
    $allowed=['APP_SECRET','DATABASE_DSN','DATABASE_USER','DATABASE_PASSWORD','MIGRATION_DIR','MAIL_DELIVERY_ENABLED','MAIL_OPEN_TRACKING_ENABLED','MAIL_PUBLIC_BASE_URL','MALI_SANDBOX_WEBHOOK_ENABLED','MALI_SANDBOX_WEBHOOK_KEYS','AI_MOCK_DRIVER','MALI_REQUIRE_PRIVILEGED_MFA'];
    if(!is_array($values)||array_diff(array_keys($values),$allowed))throw new RuntimeException('Invalid local hosting configuration');
    foreach($values as $key=>$value){
        if(!is_string($value)||str_contains($value,"\0"))throw new RuntimeException('Invalid local hosting configuration');
        if(getenv($key)===false&&!putenv($key.'='.$value))throw new RuntimeException('Hosting environment setup failed');
    }
    unset($values,$allowed,$key,$value);
}
unset($local);
