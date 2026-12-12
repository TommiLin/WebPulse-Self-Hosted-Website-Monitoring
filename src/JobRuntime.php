<?php
declare(strict_types=1);

/** CGI binaries can run local cron scripts too. Never accept an HTTP context. */
function localJobContext(string $sapi, array $server, array $environment): bool {
    if ($sapi === 'cli') return true;
    if (!in_array($sapi, ['cgi', 'cgi-fcgi'], true)) return false;
    foreach (['REQUEST_METHOD','REQUEST_URI','HTTP_HOST','SERVER_PROTOCOL','GATEWAY_INTERFACE','REMOTE_ADDR','FCGI_ROLE'] as $key) {
        if ((isset($server[$key]) && $server[$key] !== '') || (isset($environment[$key]) && $environment[$key] !== '' && $environment[$key] !== false)) return false;
    }
    return true;
}

function requireLocalJob(): void {
    $environment=[];
    foreach (['REQUEST_METHOD','REQUEST_URI','HTTP_HOST','SERVER_PROTOCOL','GATEWAY_INTERFACE','REMOTE_ADDR','FCGI_ROLE'] as $key) $environment[$key]=getenv($key);
    if (!localJobContext(PHP_SAPI,$_SERVER,$environment)) { http_response_code(404); exit; }
    // CGI defines no STDERR constant. php://stderr works for both local SAPIs.
}

function jobError(string $message): void { file_put_contents('php://stderr',$message."\n"); }
