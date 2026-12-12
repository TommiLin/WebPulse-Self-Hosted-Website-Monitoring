<?php
declare(strict_types=1);
// Compatibility entry point for Apache shared hosting. Never execute POST actions
// here: the real application verifies session and CSRF in public/index.php.
$query=http_build_query($_GET,'','&',PHP_QUERY_RFC3986);
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('Location: public/index.php'.($query!==''?'?'.$query:''),true,303);
exit;
