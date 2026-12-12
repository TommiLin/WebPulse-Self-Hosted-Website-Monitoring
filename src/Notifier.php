<?php
declare(strict_types=1);
function queueMessage(?int $org,?int $monitor,string $channel,string $recipient,string $subject,string $message,string $key): void {
    query('INSERT OR IGNORE INTO outbox(organization_id,monitor_id,channel,recipient,subject,message,dedupe_key,available_at,created_at) VALUES(?,?,?,?,?,?,?,?,?)',[$org,$monitor,$channel,$recipient,$subject,secret($message),$key,time(),time()]);
}
function queueMonitorAlert(array $mon,string $message,string $key): void {
    $org=(int)$mon['organization_id'];
    if(setting($org,'mail_enabled')==='1') {
        $to=setting($org,'mail_to');
        if($to!=='') queueMessage($org,(int)$mon['id'],'email',email($to),'WebPulse: '.preg_replace('/[\x00-\x1f\x7f]/',' ',$mon['name']),$message,$key.':email');
    }
    if(setting($org,'tg_enabled')==='1' && setting($org,'tg_bot_token')!=='' && setting($org,'tg_chat_id')!=='') {
        queueMessage($org,(int)$mon['id'],'telegram',setting($org,'tg_chat_id'),'WebPulse',$message,$key.':telegram');
    }
}
function defaultAlertTemplates(int $org): array {
    return withLanguage(setting($org,'notification_locale',defaultLanguage()),static fn()=>[
        'up'=>t('✅ Back up: {name}
{target}
HTTP {code}
{time}'),
        'down'=>t('🚨 Down: {name}
{target}
{error}
{time}'),
        'ssl'=>t('⚠️ Certificate for {name}: {days} days remaining.
{target}
{time}')
    ]);
}
function alertTemplate(array $mon,string $kind,array $values): string {
    $org=(int)$mon['organization_id'];
    $template=setting($org,'msg_'.$kind.'_template');
    if ($template === '') {
        $template=defaultAlertTemplates($org)[$kind];
    }
    $values=array_replace(['name'=>$mon['name'],'target'=>$mon['target'],'time'=>gmdate('c')],$values);
    $map=[];foreach($values as $key=>$value)$map['{'.$key.'}']=(string)$value;
    return strtr($template,$map);
}
function smtpRead($socket,array $expected): void {
    $code=0; $size=0;
    do {
        $line=fgets($socket,1024); $size+=strlen($line?:'');
        if($line===false || $size>16384) throw new RuntimeException(t('SMTP: server did not respond.'));
        $code=(int)substr($line,0,3);
    } while(isset($line[3]) && $line[3]==='-');
    if(!in_array($code,$expected,true)) throw new RuntimeException(t('SMTP: response ').$code);
}
function smtpWrite($socket,string $data): void {
    $offset=0;
    while($offset<strlen($data)) { $n=fwrite($socket,substr($data,$offset)); if($n===false || $n===0) throw new RuntimeException(t('SMTP: write failed.')); $offset+=$n; }
}
function smtpCommand($socket,string $command,array $codes): void { smtpWrite($socket,$command."\r\n"); smtpRead($socket,$codes); }
function sendEmail(string $recipient,string $subject,string $body): void {
    $recipient=email($recipient); $from=email((string)cfg('mail_from'));
    if(strpbrk($subject,"\r\n")!==false) throw new RuntimeException(t('Invalid email subject.'));
    $encoded='=?UTF-8?B?'.base64_encode($subject).'?=';
    $headers='From: WebPulse <'.$from.">\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64";
    $payload=chunk_split(base64_encode($body),76,"\r\n");
    $host=(string)cfg('smtp_host');
    if($host==='') {
        if(!mail($recipient,$encoded,$payload,$headers)) throw new RuntimeException(t('The mail server did not accept the message.'));
        return;
    }
    if(!preg_match('/^[a-zA-Z0-9.-]+$/D',$host)) throw new RuntimeException(t('Invalid SMTP host.'));
    $port=(int)cfg('smtp_port');
    if($port<1 || $port>65535) throw new RuntimeException(t('Invalid SMTP port.'));
    $context=stream_context_create(['ssl'=>['verify_peer'=>true,'verify_peer_name'=>true,'peer_name'=>$host]]);
    $socket=stream_socket_client('tcp://'.$host.':'.$port,$errno,$errstr,10,STREAM_CLIENT_CONNECT,$context);
    if(!$socket) throw new RuntimeException(t('SMTP: connection failed.'));
    stream_set_timeout($socket,10);
    try {
        smtpRead($socket,[220]); smtpCommand($socket,'EHLO webpulse',[250]); smtpCommand($socket,'STARTTLS',[220]);
        if(!stream_socket_enable_crypto($socket,true,STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT|STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) throw new RuntimeException(t('SMTP: could not establish TLS.'));
        smtpCommand($socket,'EHLO webpulse',[250]);
        if(cfg('smtp_username')!=='') {
            smtpCommand($socket,'AUTH LOGIN',[334]);
            smtpCommand($socket,base64_encode((string)cfg('smtp_username')),[334]);
            smtpCommand($socket,base64_encode((string)cfg('smtp_password')),[235]);
        }
        smtpCommand($socket,'MAIL FROM:<'.$from.'>',[250]); smtpCommand($socket,'RCPT TO:<'.$recipient.'>',[250,251]);
        smtpCommand($socket,'DATA',[354]);
        smtpWrite($socket,'To: '.$recipient."\r\nSubject: ".$encoded."\r\n".$headers."\r\n\r\n".$payload.".\r\n"); smtpRead($socket,[250]);
        // Acceptance is final even if the server closes before QUIT completes.
        @fwrite($socket,"QUIT\r\n");
    } finally { fclose($socket); }
}
function sendTelegram(array $job,string $message): void {
    $encrypted=setting((int)$job['organization_id'],'tg_bot_token');
    if($encrypted==='') throw new RuntimeException(t('Telegram is not configured.'));
    $token=unsecret($encrypted);
    if(!preg_match('/^[0-9]+:[a-zA-Z0-9_-]+$/D',$token)) throw new RuntimeException(t('Invalid Telegram token.'));
    $ch=curl_init('https://api.telegram.org/bot'.$token.'/sendMessage'); $response='';
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query(['chat_id'=>$job['recipient'],'text'=>mb_substr($message,0,4000)]),
        CURLOPT_TIMEOUT=>10,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
        CURLOPT_WRITEFUNCTION=>static function($ch,$chunk)use(&$response){if(strlen($response)+strlen($chunk)>65536)return 0;$response.=$chunk;return strlen($chunk);}]);
    $ok=curl_exec($ch); $status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch);
    $data=json_decode($response,true);
    if($ok===false || $status!==200 || ($data['ok']??false)!==true) throw new RuntimeException(t('Telegram rejected the request (HTTP ').$status.').');
}
function processOutbox(int $limit=25): int {
    $count=0;
    while($count<$limit) {
        $job=transaction(function() {
            query("UPDATE outbox SET state='pending',lease_token=NULL,lease_until=NULL WHERE state='processing' AND lease_until<?",[time()]);
            $job=query("SELECT * FROM outbox WHERE state='pending' AND available_at<=? ORDER BY id LIMIT 1",[time()])->fetch();
            if(!$job) return null;
            $job['lease_token']=bin2hex(random_bytes(16));
            query("UPDATE outbox SET state='processing',lease_token=?,lease_until=?,attempts=attempts+1 WHERE id=?",[$job['lease_token'],time()+300,$job['id']]);
            $job['attempts']++; return $job;
        });
        if(!$job) break;
        $error=null;
        try {
            // Old reset/verify links are never delivered after they expire or are invalidated.
            if(str_starts_with($job['dedupe_key'],'token:')) {
                $active=query('SELECT 1 FROM tokens WHERE token_hash=? AND used_at IS NULL AND expires_at>?',[substr($job['dedupe_key'],6),time()])->fetchColumn();
                if(!$active) throw new RuntimeException(t('The link has expired or has already been used.'));
            }
            $message=unsecret($job['message']);
            if($job['channel']==='telegram') sendTelegram($job,$message); else sendEmail($job['recipient'],$job['subject'],$message);
        } catch(Throwable $e) { $error=$e->getMessage(); error_log('Outbox #'.$job['id'].': '.$error); }
        transaction(function()use($job,$error){
            query('INSERT INTO notification_attempts(outbox_id,success,error,created_at) VALUES(?,?,?,?)',[$job['id'],$error===null?1:0,$error,time()]);
            $state=$error===null?'sent':($job['attempts']>=6?'failed':'pending');
            query('UPDATE outbox SET state=?,last_error=?,available_at=?,sent_at=?,lease_token=NULL,lease_until=NULL WHERE id=? AND lease_token=?',[$state,$error,time()+min(3600,30*(2**$job['attempts'])),$error===null?time():null,$job['id'],$job['lease_token']]);
            if($error===null && str_starts_with($job['dedupe_key'],'token:')) query('UPDATE outbox SET message=? WHERE id=?',[secret(t('Confirmation email sent.')),$job['id']]);
        });
        $count++;
    }
    return $count;
}
