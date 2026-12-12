<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/src/bootstrap.php';
try {
    $command=$argv[1]??'help';
    if($command==='key') {echo base64_encode(random_bytes(32))."\n";exit;}
    if($command==='backup') {
        $destination=$argv[2]??'';
        if($destination==='' || file_exists($destination) || !is_dir(dirname($destination))) throw new RuntimeException('Supply a new backup path outside public/.');
        $public=realpath(dirname(__DIR__).'/public'); $parent=realpath(dirname($destination));
        if($parent===$public || str_starts_with($parent.DIRECTORY_SEPARATOR,$public.DIRECTORY_SEPARATOR)) throw new RuntimeException('Backup must be outside public/.');
        db()->exec('VACUUM INTO '.db()->quote($destination)); chmod($destination,0600);echo "Backup created.\n";exit;
    }
    if($command==='migrate-legacy') {
        require dirname(__DIR__).'/src/Legacy.php';
        migrateLegacy($argv[2]??'',$argv[3]??'UTC'); echo "Legacy migration completed. Source database was not changed.\n";exit;
    }
    if($command==='check') {
        $checks=['integrity'=>query('PRAGMA integrity_check')->fetchColumn()==='ok','foreign_keys'=>query('PRAGMA foreign_key_check')->fetch()===false];
        foreach($checks as $name=>$ok){echo $name.': '.($ok?'OK':'FAILED')."\n";if(!$ok)exit(1);}exit;
    }
    echo "WebPulse CLI\n  php bin/console.php key\n  php bin/console.php check\n  php bin/console.php backup /private/backup.sqlite\n  php bin/console.php migrate-legacy /private/old.sqlite [old-timezone]\n  php bin/worker.php\n  php bin/mail-worker.php\n";
} catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}
