<?php
declare(strict_types=1);
function installed(): bool {
    // A database or config left by an interrupted setup must never reopen setup.
    return is_file(dirname(__DIR__).'/var/installed.lock') || is_file(cfg('database')) || is_file(dirname(__DIR__).'/config.local.php');
}
function requirements(): array {
    $checks=['PHP 8.2+' => PHP_VERSION_ID>=80200];
    foreach(['pdo_sqlite','curl','mbstring','openssl','sodium'] as $ext) $checks['PHP '.$ext]=extension_loaded($ext);
    $checks[t('Application directory is writable')]=is_writable(dirname(__DIR__));
    $checks[t('var/ directory is writable')]=is_writable(dirname(__DIR__).'/var');
    return $checks;
}
function performInstall(array $values): void {
    $root=dirname(__DIR__);
    $handle=fopen($root.'/var/setup.lock','c');
    if(!$handle || !flock($handle,LOCK_EX)) throw new RuntimeException(t('Could not lock the installation.'));
    $temporary=null;
    try {
        if(installed()) throw new DomainException(t('Installation has already completed or started. Reinstallation is blocked.'));
        foreach(requirements() as $ok) if(!$ok) throw new DomainException(t('Meet the installation requirements first.'));
        $address=email($values['email']);
        $url=rtrim($values['app_url'],'/');
        $p=parse_url($url);
        if(!$p || !filter_var($url,FILTER_VALIDATE_URL) || ($p['scheme']??'')!=='https' || isset($p['user']) || isset($p['pass']) || isset($p['query']) || isset($p['fragment'])) throw new DomainException(t('Enter the application\'s HTTPS URL without query parameters.'));
        if($values['organization']==='' || $values['username']==='') throw new DomainException(t('Enter an administrator username and organization name.'));
        $temporary=$root.'/var/setup-'.bin2hex(random_bytes(12)).'.sqlite';
        $pdo=new PDO('sqlite:'.$temporary,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA foreign_keys=ON');
        $pdo->beginTransaction();
        $pdo->exec(file_get_contents($root.'/database/schema.sql'));
        $q=$pdo->prepare('INSERT INTO users(username,email,password,email_verified_at,created_at) VALUES(?,?,?,?,?)');
        // The initial owner is trusted through installation; later signup requires email proof.
        $q->execute([$values['username'],$address,$values['password_hash'],time(),time()]);
        $uid=(int)$pdo->lastInsertId();
        $q=$pdo->prepare('INSERT INTO organizations(name,created_at) VALUES(?,?)'); $q->execute([$values['organization'],time()]);
        $oid=(int)$pdo->lastInsertId();
        $q=$pdo->prepare('INSERT INTO memberships VALUES(?,?,?)'); $q->execute([$uid,$oid,'owner']);
        $pdo->exec('INSERT INTO schema_migrations VALUES(1,'.time().')');
        $pdo->commit(); $q=null;
        $pdo->exec('PRAGMA journal_mode=WAL');
        $pdo=null;
        $local=array_replace(require $root.'/config.example.php',[
            'update_admin_user_id'=>$uid,'app_url'=>$url,'database'=>$root.'/var/database.sqlite','secure_cookie'=>true,
            'mail_from'=>$values['mail_from']!==''?email($values['mail_from']):$address,
            'encryption_key'=>base64_encode(random_bytes(32))
        ]);
        // Exclusive marker is written before publishing any state, closing the reinstall path on failures.
        $marker=fopen($root.'/var/installed.lock','x');
        if(!$marker) throw new RuntimeException(t('Could not create the installation marker.'));
        fwrite($marker,gmdate('c')); fclose($marker); chmod($root.'/var/installed.lock',0600);
        if(!rename($temporary,$local['database'])) throw new RuntimeException(t('Could not save the database.'));
        $temporary=null; chmod($local['database'],0600);
        $text="<?php\nreturn ".var_export($local,true).";\n";
        $file=fopen($root.'/config.local.php','x');
        if(!$file) throw new RuntimeException(t('Could not save the configuration.'));
        if(fwrite($file,$text)!==strlen($text)) { fclose($file); throw new RuntimeException(t('Could not write the complete configuration.')); }
        fclose($file); chmod($root.'/config.local.php',0600);
    } finally {
        if($temporary!==null && is_file($temporary)) unlink($temporary);
        flock($handle,LOCK_UN); fclose($handle);
    }
}
