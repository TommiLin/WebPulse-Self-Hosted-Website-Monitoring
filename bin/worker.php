<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/JobRuntime.php';
requireLocalJob();
require dirname(__DIR__).'/src/bootstrap.php';
$lock=fopen(dirname(__DIR__).'/var/worker.lock','c');
if(!$lock || !flock($lock,LOCK_EX|LOCK_NB)) exit("Worker is already running.\n");
try {
    $start=time(); $count=0;
    query("INSERT INTO heartbeats VALUES('scheduler',?) ON CONFLICT(name) DO UPDATE SET checked_at=excluded.checked_at",[time()]);
    // Bounded batch with oldest due first; no transaction spans a network request.
    $due=query('SELECT id,organization_id FROM monitors WHERE paused=0 AND next_check<=? AND (lease_until IS NULL OR lease_until<=?) ORDER BY next_check,id LIMIT 200',[time(),time()])->fetchAll();
    foreach($due as $m) {
        if(time()-$start>45) break;
        try{if(checkMonitor((int)$m['id'],(int)$m['organization_id']))$count++;}
        catch(Throwable $e){error_log('Monitor #'.$m['id'].': '.$e->getMessage());}
        query("UPDATE heartbeats SET checked_at=? WHERE name='scheduler'",[time()]);
    }
    // Mail has its own worker so slow transports never block monitoring.
    $cutoff=time()-max(1,(int)cfg('retention_days'))*86400;
    query('DELETE FROM checks WHERE id IN (SELECT id FROM checks WHERE created_at<? LIMIT 10000)',[$cutoff]);
    query("DELETE FROM outbox WHERE id IN (SELECT id FROM outbox WHERE created_at<? AND state IN ('sent','failed') LIMIT 1000)",[$cutoff]);
    query('DELETE FROM audit_log WHERE id IN (SELECT id FROM audit_log WHERE created_at<? LIMIT 1000)',[$cutoff]);
    query('DELETE FROM tokens WHERE expires_at<?',[time()-86400]);
    query('DELETE FROM rate_limits WHERE reset_at<?',[time()-86400]);
    query("UPDATE heartbeats SET checked_at=? WHERE name='scheduler'",[time()]);
    $cache=dirname(__DIR__).'/var/release-cache.json';
    if (!is_file($cache) || filemtime($cache)<time()-86400) {
        try {latestRelease();} catch (Throwable $e) {error_log('Release check failed: '.$e->getMessage());}
    }
    echo 'Checked: ' .$count."\n";
} catch(Throwable $e){error_log((string)$e);jobError('Worker failed; inspect the server error log.');exit(1);}
finally{flock($lock,LOCK_UN);fclose($lock);}
