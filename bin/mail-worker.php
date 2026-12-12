<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/JobRuntime.php';
requireLocalJob();
require dirname(__DIR__).'/src/bootstrap.php';
$lock=fopen(dirname(__DIR__).'/var/mail-worker.lock','c');
if(!$lock || !flock($lock,LOCK_EX|LOCK_NB)) exit("Mail worker is already running.\n");
try {
    $count=processOutbox(25);
    query("INSERT INTO heartbeats VALUES('mail',?) ON CONFLICT(name) DO UPDATE SET checked_at=excluded.checked_at",[time()]);
    echo 'Processed: '.$count."\n";
}
catch(Throwable $e){error_log((string)$e);jobError('Mail worker failed; inspect the server error log.');exit(1);}
finally{flock($lock,LOCK_UN);fclose($lock);}
