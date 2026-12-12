<?php
declare(strict_types=1);

function appVersion(): string {
    $data=json_decode((string)file_get_contents(dirname(__DIR__).'/version.json'),true,16,JSON_THROW_ON_ERROR);
    return $data['version'];
}

function canUpdateApplication(?array $user): bool {
    return $user && (int)$user['id']===(int)(cfg('update_admin_user_id')??1);
}

function releaseRequest(string $url, int $limit=1048576): string {
    $host=parse_url($url,PHP_URL_HOST);
    if (parse_url($url,PHP_URL_SCHEME)!=='https' ||
        !in_array($host,['api.github.com','github.com','objects.githubusercontent.com','release-assets.githubusercontent.com'],true)) {
        throw new RuntimeException('Untrusted release URL.');
    }
    $body='';
    $location='';
    $ch=curl_init($url);
    curl_setopt_array($ch,[
        CURLOPT_RETURNTRANSFER=>false,CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>90,
        CURLOPT_USERAGENT=>'WebPulse/'.appVersion(),
        CURLOPT_HTTPHEADER=>['Accept: application/vnd.github+json'],
        CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk) use (&$body,$limit): int {
            if (strlen($body)+strlen($chunk)>$limit) return 0;
            $body.=$chunk;
            return strlen($chunk);
        },
        CURLOPT_HEADER=>false
    ]);
    curl_setopt($ch,CURLOPT_HEADERFUNCTION,static function($ch,string $line) use (&$location): int {
        if (stripos($line,'Location:')===0) $location=trim(substr($line,9));
        return strlen($line);
    });
    $result=curl_exec($ch);
    $code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($result===false) throw new RuntimeException('Release download failed.');
    if (in_array($code,[301,302,303,307,308],true)) {
        static $depth=0;
        if (++$depth>5) { $depth--; throw new RuntimeException('Too many release redirects.'); }
        try {return releaseRequest($location??'',$limit);} finally {$depth--;}
    }
    if ($code!==200) throw new RuntimeException('Release server returned HTTP '.$code.'.');
    return $body;
}

function latestRelease(): array {
    $release=json_decode(releaseRequest('https://api.github.com/repos/TommiLin/WebPulse-Self-Hosted-Website-Monitoring/releases/latest'),true,32,JSON_THROW_ON_ERROR);
    $version=ltrim((string)($release['tag_name']??''),'v');
    if (!preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/D',$version)) throw new RuntimeException('Invalid release version.');
    $assets=[];
    foreach ($release['assets']??[] as $asset) $assets[$asset['name']]=$asset['browser_download_url'];
    if (!isset($assets['webpulse-update.zip'],$assets['update-manifest.json'])) throw new RuntimeException('Release assets are incomplete.');
    $result=['version'=>$version,'assets'=>$assets,'checked_at'=>time()];
    $cache=dirname(__DIR__).'/var/release-cache.json';
    $temporary=$cache.'.'.bin2hex(random_bytes(6));
    if (file_put_contents($temporary,json_encode($result,JSON_THROW_ON_ERROR),LOCK_EX)===false || !rename($temporary,$cache)) throw new RuntimeException('Cannot cache release metadata.');
    return $result;
}

function applyApplicationUpdate(?callable $progress=null): void {
    $report=$progress??static function(int $percent,string $stage): void {};
    $report(2,'Checking release');
    if (!class_exists('ZipArchive')) throw new DomainException(t('Enable the PHP zip extension to install updates.'));
    $release=latestRelease();
    if (!version_compare($release['version'],appVersion(),'>')) throw new DomainException(t('You are running the latest version.'));
    $report(10,'Downloading update');
    $manifest=json_decode(releaseRequest($release['assets']['update-manifest.json']),true,32,JSON_THROW_ON_ERROR);
    if (($manifest['version']??null)!==$release['version'] || !is_array($manifest['files']??null) || !preg_match('/^[a-f0-9]{64}$/D',$manifest['sha256']??'')) throw new RuntimeException('Invalid update manifest.');
    if (version_compare(PHP_VERSION,$manifest['minimum_php']??'8.2','<')) throw new RuntimeException('This release requires a newer PHP version.');
    $schema=(int)query('SELECT MAX(version) FROM schema_migrations')->fetchColumn();
    if (!in_array($schema,$manifest['compatible_schemas']??[],true)) throw new RuntimeException('This release requires a manual database migration.');
    $root=dirname(__DIR__);
    $directory=$root.'/var/update-'.bin2hex(random_bytes(8));
    if (!mkdir($directory,0700)) throw new RuntimeException('Cannot create update directory.');
    $archive=releaseRequest($release['assets']['webpulse-update.zip'],16777216);
    $report(35,'Verifying files');
    if (!hash_equals($manifest['sha256'],hash('sha256',$archive))) throw new RuntimeException('Update checksum mismatch.');
    file_put_contents($directory.'/package.zip',$archive);
    $zip=new ZipArchive();
    if ($zip->open($directory.'/package.zip')!==true) throw new RuntimeException('Cannot read update archive.');
    $contents=[];
    try {
        if ($zip->numFiles!==count($manifest['files']) || $zip->numFiles>500) throw new RuntimeException('Unexpected archive entries.');
        $total=0;
        for ($i=0;$i<$zip->numFiles;$i++) {
            $entry=$zip->statIndex($i);
            $path=$entry['name'];
            if (!preg_match('~^(?:(?:src|bin|locales|public/assets|database)/[a-zA-Z0-9_.-]+|public/index\.php|index\.php|config\.example\.php|version\.json|README\.md|LANGUAGES\.md|CHANGELOG\.md|LICENSE|\.htaccess|(?:src|bin|locales|database|public|var)/\.htaccess)$~D',$path) ||
                !isset($manifest['files'][$path]) || isset($contents[$path]) || ($total+=$entry['size'])>33554432) {
                throw new RuntimeException('Unsafe update entry.');
            }
            $contents[$path]=$zip->getFromIndex($i);
            if (!is_string($contents[$path]) || !hash_equals($manifest['files'][$path],hash('sha256',$contents[$path]))) throw new RuntimeException('File checksum mismatch.');
            $target=$root.'/'.$path;
            if (is_link($target) || is_link(dirname($target))) throw new RuntimeException('Updates cannot replace symbolic links.');
            if (!is_writable(is_file($target)?$target:dirname($target))) throw new RuntimeException('Application files must be writable to install this update.');
        }
    } finally {$zip->close();}
    if (!isset($contents['version.json']) || json_decode($contents['version.json'],true,16,JSON_THROW_ON_ERROR)['version']!==$release['version']) throw new RuntimeException('Package version mismatch.');
    global $applicationLock;
    flock($applicationLock,LOCK_UN);
    if (!flock($applicationLock,LOCK_EX|LOCK_NB)) throw new DomainException(t('The application is busy. Try the update again shortly.'));
    $written=[];
    $originals=[];
    try {
        $report(55,'Creating backup');
        db()->exec('VACUUM INTO '.db()->quote($directory.'/database.sqlite'));
        if (!mkdir($directory.'/files',0700)) throw new RuntimeException('Cannot create file backup.');
        foreach ($contents as $path=>$content) {
            $target=$root.'/'.$path;
            $originals[$path]=is_file($target)?file_get_contents($target):null;
            if ($originals[$path]!==null) {
                $backup=$directory.'/files/'.$path;
                if (!is_dir(dirname($backup))) mkdir(dirname($backup),0700,true);
                if (file_put_contents($backup,$originals[$path])===false) throw new RuntimeException('Cannot back up application files.');
            }
        }
        $installed=0;
        foreach ($contents as $path=>$content) {
            $report(70+(int)floor(29*$installed/count($contents)),'Installing files');
            $target=$root.'/'.$path;
            $temporary=$directory.'/stage-'.bin2hex(random_bytes(6));
            if (file_put_contents($temporary,$content,LOCK_EX)!==strlen($content) || !rename($temporary,$target)) {
                @unlink($temporary);
                throw new RuntimeException('Could not replace an application file.');
            }
            $written[]=$path;
            $installed++;
            if (function_exists('opcache_invalidate')) opcache_invalidate($target,true);
        }
    } catch (Throwable $error) {
        $report(0,'Restoring files');
        foreach (array_reverse($written) as $path) {
            $target=$root.'/'.$path;
            if ($originals[$path]===null) @unlink($target);
            else file_put_contents($target,$originals[$path],LOCK_EX);
            if (function_exists('opcache_invalidate')) opcache_invalidate($target,true);
        }
        throw $error;
    } finally {flock($applicationLock,LOCK_UN);}
    $report(100,'Update complete');
}
