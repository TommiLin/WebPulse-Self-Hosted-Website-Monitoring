<?php
// The web installer creates config.local.php automatically. Do not copy this
// file before a fresh installation. Keep configuration and var/ private.
return [
    'app_url' => 'https://monitor.example.com',
    'database' => __DIR__ . '/var/database.sqlite',
    'registration' => false,
    // Account allowed to install application-wide updates.
    'update_admin_user_id' => 1,
    'secure_cookie' => true,
    'mail_from' => 'monitor@example.com',
    // Configure the host MTA for PHP mail(), or use SMTP below (STARTTLS).
    'smtp_host' => '', 'smtp_port' => 587, 'smtp_username' => '', 'smtp_password' => '',
    // Exactly 32 random bytes, base64 encoded. Generate using bin/console.php key.
    'encryption_key' => '',
    'retention_days' => 90,
    'scheduler_interval_min' => 5,
    'cron_manager_user_id' => 0,
    'cron_php_binary' => '/usr/bin/php',
    'default_locale' => 'en',
];
