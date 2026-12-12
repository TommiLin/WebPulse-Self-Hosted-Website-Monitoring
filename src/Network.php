<?php
declare(strict_types=1);
function publicIp(string $ip): bool {
    if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE)) return false;
    $packed=inet_pton($ip);
    if(strlen($packed)===4) {
        foreach(['0.0.0.0/8','10.0.0.0/8','100.64.0.0/10','127.0.0.0/8','169.254.0.0/16','172.16.0.0/12','192.0.0.0/24','192.0.2.0/24','192.88.99.0/24','192.168.0.0/16','198.18.0.0/15','198.51.100.0/24','203.0.113.0/24','224.0.0.0/4','240.0.0.0/4'] as $cidr) {
            [$base,$bits]=explode('/',$cidr); $mask=0xffffffff<<(32-(int)$bits);
            if((ip2long($ip)&$mask)===(ip2long($base)&$mask)) return false;
        }
    }
    // Accept only global-unicast IPv6; reject mapped IPv4, NAT64 and transition tunnels.
    if(strlen($packed)===16) {
        $hex=bin2hex($packed);
        if((ord($packed[0])&0xe0)!==0x20 || (str_starts_with($hex,'2001') && (ord($packed[2])&0xfe)===0) || str_starts_with($hex,'2002') || str_starts_with($hex,'20010db8') || str_starts_with($hex,'3ffe') || str_starts_with($hex,'3fff0')) return false;
    }
    return true;
}
function safeDestination(string $url, ?callable $resolver=null): array {
    if(strlen($url)>2048 || preg_match('/[\x00-\x20\x7f\\\\]/',$url) || !filter_var($url,FILTER_VALIDATE_URL)) throw new DomainException(t('Invalid URL.'));
    $p=parse_url($url);
    if(!$p || !in_array($p['scheme']??'',['http','https'],true) || isset($p['user']) || isset($p['pass']) || isset($p['fragment'])) throw new DomainException(t('Only HTTP/HTTPS URLs without credentials or fragments are allowed.'));
    $host=strtolower(trim($p['host']??'','[]')); $port=$p['port']??($p['scheme']==='https'?443:80);
    if(!in_array($port,[80,443],true)) throw new DomainException(t('Only ports 80 and 443 are allowed.'));
    if(filter_var($host,FILTER_VALIDATE_IP)) $ips=[$host];
    else {
        if(!preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/D',$host)) throw new DomainException(t('A public domain name is required.'));
        $records=$resolver ? $resolver($host) : dns_get_record($host,DNS_A|DNS_AAAA);
        $ips=[]; foreach($records?:[] as $r) { if(isset($r['ip'])) $ips[]=$r['ip']; if(isset($r['ipv6'])) $ips[]=$r['ipv6']; }
    }
    if(!$ips) throw new DomainException(t('DNS returned no destination address.'));
    foreach($ips as $ip) if(!publicIp($ip)) throw new DomainException(t('Access to private and reserved addresses is blocked.'));
    return ['host'=>$host,'port'=>$port,'ip'=>$ips[0],'scheme'=>$p['scheme']];
}
function probe(string $url): array {
    $d=safeDestination($url); $start=microtime(true); $bytes=0; $max=1048576;
    $ch=curl_init($url); $ip=str_contains($d['ip'],':')?'['.$d['ip'].']':$d['ip'];
    curl_setopt_array($ch,[CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTP|CURLPROTO_HTTPS,
        CURLOPT_PROXY=>'',CURLOPT_NOPROXY=>'*',CURLOPT_RESOLVE=>[$d['host'].':'.$d['port'].':'.$ip],
        CURLOPT_TIMEOUT=>10,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
        CURLOPT_CERTINFO=>true,CURLOPT_USERAGENT=>'WebPulse/2.0',CURLOPT_HEADERFUNCTION=>static function($ch,$line)use(&$bytes,$max){$bytes+=strlen($line);return $bytes>$max?0:strlen($line);},
        CURLOPT_WRITEFUNCTION=>static function($ch,$chunk)use(&$bytes,$max){$bytes+=strlen($chunk);return $bytes>$max?0:strlen($chunk);}
    ]);
    $ok=curl_exec($ch); $code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); $error=curl_error($ch);
    $certs=curl_getinfo($ch,CURLINFO_CERTINFO); $sslDays=null; $sslError=null;
    if($d['scheme']==='https') {
        $cert=$certs[0]['Cert']??null; $parsed=$cert?openssl_x509_parse($cert):false;
        if($ok!==false && $parsed && isset($parsed['validTo_time_t'])) $sslDays=(int)floor(($parsed['validTo_time_t']-time())/86400);
        else $sslError=t('Could not validate the certificate and retrieve its expiry date.');
    }
    curl_close($ch);
    return ['success'=>$ok!==false && $code>=200 && $code<400?1:0,'code'=>$code,'duration'=>(int)round((microtime(true)-$start)*1000),
        'error'=>$bytes>$max?t('Response exceeds the 1 MiB limit.'):($error!==''?$error:($code>=400?'HTTP '.$code:'')),
        'ssl_days'=>$sslDays,'ssl_error'=>$sslError];
}
