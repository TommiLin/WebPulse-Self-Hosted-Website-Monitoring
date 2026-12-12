<?php
declare(strict_types=1);
function legacyTime(mixed $value,DateTimeZone $zone): ?int {
    if($value===null || $value==='') return null;
    if(is_int($value)) return $value;
    return (new DateTimeImmutable((string)$value,$zone))->getTimestamp();
}
function migrateLegacy(string $path,string $timezone): void {
    $path=realpath($path)?:''; $zone=new DateTimeZone($timezone);
    if($path==='' || !is_file($path)) throw new RuntimeException('Legacy database not found.');
    if(realpath(cfg('database'))===$path) throw new RuntimeException('Source and destination must differ.');
    $source=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::SQLITE_ATTR_OPEN_FLAGS=>PDO::SQLITE_OPEN_READONLY]);
    if($source->query('PRAGMA integrity_check')->fetchColumn()!=='ok') throw new RuntimeException('Legacy integrity check failed.');
    $lock=fopen(dirname(__DIR__).'/var/setup.lock','c');
    if(!$lock || !flock($lock,LOCK_EX)) throw new RuntimeException('Cannot acquire migration lock.');
    try {
        transaction(function()use($source,$zone){
            if(query("SELECT 1 FROM schema_migrations WHERE version=2")->fetchColumn()) throw new RuntimeException('Legacy data was already imported.');
            if((int)query('SELECT COUNT(*) FROM monitors')->fetchColumn()!==0 || (int)query('SELECT COUNT(*) FROM users')->fetchColumn()!==1 || (int)query('SELECT COUNT(*) FROM organizations')->fetchColumn()!==1) throw new RuntimeException('Import requires a fresh web installation with one owner and no monitors.');
            $org=(int)query('SELECT id FROM organizations')->fetchColumn();
            $users=$source->query('SELECT * FROM users')->fetchAll();
            foreach($users as $old){
                $username=strtolower(trim((string)$old['username']));
                if($username==='' || !password_get_info($old['password'])['algo']) throw new RuntimeException('Legacy user has invalid username/password hash.');
                // A name collision must not silently grant an old account access to the new owner.
                if(query('SELECT 1 FROM users WHERE lower(username)=? OR email=?',[$username,$username])->fetchColumn()) throw new RuntimeException('Username collision: use a different initial owner name/email before importing.');
                query('INSERT INTO users(username,password,created_at) VALUES(?,?,?)',[$username,$old['password'],time()]);$uid=(int)db()->lastInsertId();
                query('INSERT INTO memberships VALUES(?,?,?)',[$uid,$org,'admin']);
            }
            $map=[];
            foreach($source->query('SELECT * FROM monitors') as $old){
                $interval=max(1,min(1440,(int)$old['interval_min']));
                query('INSERT INTO monitors(organization_id,name,target,interval_min,next_check) VALUES(?,?,?,?,?)',[$org,mb_substr($old['name'],0,120),$old['target'],$interval,time()]);
                $map[$old['id']]=(int)db()->lastInsertId();
            }
            $insert=db()->prepare('INSERT INTO checks(monitor_id,status_code,response_time,is_success,error,source,created_at) VALUES(?,?,?,?,?,?,?)');
            foreach($source->query('SELECT * FROM checks ORDER BY id') as $old){
                if(!isset($map[$old['monitor_id']])) continue;
                // Legacy data cannot distinguish manual/scheduled checks; preserve as manual.
                $insert->execute([$map[$old['monitor_id']],(int)$old['status_code'],max(0,(int)$old['response_time']),(int)(bool)$old['is_success'],t('Imported legacy history'),'manual',legacyTime($old['created_at'],$zone)??time()]);
            }
            $allowed=['mail_enabled','mail_to','tg_enabled','tg_chat_id','ssl_warning_days','msg_up_template','msg_down_template','msg_ssl_template'];
            foreach($source->query('SELECT key,value FROM settings') as $old){
                if($old['key']==='tg_bot_token' && $old['value']!=='') setSetting($org,'tg_bot_token',secret($old['value']));
                elseif(in_array($old['key'],$allowed,true)) {
                    $value=(string)$old['value'];
                    if($old['key']==='mail_to' && $value!=='')$value=email($value);
                    if(in_array($old['key'],['mail_enabled','tg_enabled'],true))$value=$value==='1'?'1':'0';
                    if($old['key']==='ssl_warning_days')$value=(string)max(1,min(90,(int)$value));
                    setSetting($org,$old['key'],$value);
                }
            }
            query('INSERT INTO schema_migrations VALUES(2,?)',[time()]);
        });
    } finally{flock($lock,LOCK_UN);fclose($lock);}
}
