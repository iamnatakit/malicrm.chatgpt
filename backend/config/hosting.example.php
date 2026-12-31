<?php
// Copy as hosting.local.php on the server OUTSIDE the public document root.
// Replace placeholders before use. Never commit hosting.local.php.
return [
    'APP_SECRET'=>'REPLACE_WITH_RANDOM_64_HEX_CHARACTERS',
    'DATABASE_DSN'=>'mysql:host=localhost;dbname=REPLACE_DB;charset=utf8mb4',
    'DATABASE_USER'=>'REPLACE_USER',
    'DATABASE_PASSWORD'=>'REPLACE_PASSWORD',
    'MAIL_DELIVERY_ENABLED'=>'0',
    'MAIL_OPEN_TRACKING_ENABLED'=>'0',
    'MALI_SANDBOX_WEBHOOK_ENABLED'=>'0',
    'AI_MOCK_DRIVER'=>'php',
    'MALI_REQUIRE_PRIVILEGED_MFA'=>'1', // Enroll privileged operators before enabling.
];
