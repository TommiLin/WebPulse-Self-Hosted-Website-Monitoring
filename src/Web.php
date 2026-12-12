<?php
declare(strict_types=1);
function redirect(string $page,string $message=''): never {
    if($message!=='') $_SESSION['flash']=$message;
    header('Location: index.php?page='.rawurlencode($page),true,303); exit;
}
function ownMonitor(int $org,int $id,array $member): array {
    [$filter,$params]=monitorAccessFilter($member,'id');
    $m=query('SELECT * FROM monitors WHERE id=? AND organization_id=?'.$filter,[$id,$org,...$params])->fetch();
    if(!$m) throw new DomainException(t('Monitor not found.'));
    return $m;
}
function handlePost(string $page,?array $u,?array $membership,?array $token): void {
    $action=input('action',40);
    if($action==='login' && $page==='login') {
        $name=strtolower(input('username',254));
        rateLimit('login:ip:'.remoteAddress(),30,900); rateLimit('login:account:'.$name,10,900);
        $account=query('SELECT * FROM users WHERE lower(username)=? OR email=?',[$name,$name])->fetch();
        $password=$_POST['password']??'';
        if(!is_string($password) || strlen($password)>1024) throw new DomainException(t('Incorrect username or password.'));
        $hash=$account['password']??'$2y$12$58Vb67J2lkY.CJ9EeL2PJuVmPePDifEboGblE6UeBBrg2c493uioW';
        if(!password_verify($password,$hash) || !$account) throw new DomainException(t('Incorrect username or password.'));
        if(password_needs_rehash($account['password'],PASSWORD_DEFAULT)) query('UPDATE users SET password=? WHERE id=?',[password_hash($password,PASSWORD_DEFAULT),$account['id']]);
        loginUser($account); redirect($account['email_verified_at']?'dashboard':'profile');
    }
    if($action==='register' && $page==='register') {
        if(!cfg('registration')) throw new DomainException(t('Registration is closed. Ask a workspace owner for an invitation.'));
        rateLimit('signup:'.remoteAddress(),5,3600);
        $address=email(input('email',254)); $hash=newPassword(); $org=input('organization',120);
        if($org==='') throw new DomainException(t('Enter an organization name.'));
        transaction(function()use($address,$hash,$org){
            if(query('SELECT 1 FROM users WHERE email=? OR lower(username)=?',[$address,$address])->fetchColumn()) return;
            query('INSERT INTO users(username,email,password,created_at) VALUES(?,?,?,?)',[$address,$address,$hash,time()]); $id=(int)db()->lastInsertId();
            query('INSERT INTO organizations(name,created_at) VALUES(?,?)',[$org,time()]); $oid=(int)db()->lastInsertId();
            query('INSERT INTO memberships VALUES(?,?,?)',[$id,$oid,'owner']); issueToken($id,'verify',$address);
        });
        redirect('login',t('If this address is available for registration, a verification email has been queued.'));
    }
    if($action==='forgot' && $page==='forgot') {
        rateLimit('forgot:ip:'.remoteAddress(),10,3600);
        $address=email(input('email',254)); rateLimit('forgot:email:'.$address,3,3600);
        $account=query('SELECT * FROM users WHERE email=? AND email_verified_at IS NOT NULL',[$address])->fetch();
        if($account) transaction(fn()=>issueToken((int)$account['id'],'reset',$address));
        redirect('forgot',t('If a verified account exists for this address, a recovery email has been queued.'));
    }
    if($action==='reset' && $page==='reset' && $token) {
        rateLimit('reset:'.remoteAddress(),10,900); $hash=newPassword();
        transaction(function()use($token,$hash){
            $q=query('UPDATE tokens SET used_at=? WHERE id=? AND used_at IS NULL AND expires_at>?',[time(),$token['id'],time()]);
            if($q->rowCount()!==1) throw new DomainException(t('This link has already been used or has expired.'));
            query('UPDATE users SET password=?,session_version=session_version+1 WHERE id=?',[$hash,$token['user_id']]);
            query("UPDATE tokens SET used_at=? WHERE user_id=? AND purpose='reset' AND used_at IS NULL",[time(),$token['user_id']]);
        }); logoutSession(); redirect('login',t('Password changed. All previous sessions have been revoked.'));
    }
    if($action==='verify' && $page==='verify' && $token) {
        transaction(function()use($token){
            $q=query('UPDATE tokens SET used_at=? WHERE id=? AND used_at IS NULL AND expires_at>?',[time(),$token['id'],time()]);
            if($q->rowCount()!==1) throw new DomainException(t('This link has already been used or has expired.'));
            query('UPDATE users SET email_verified_at=? WHERE id=? AND email=?',[time(),$token['user_id'],$token['email']]);
        }); redirect($u?'dashboard':'login',t('Email verified.'));
    }
    if($action==='accept_invite' && $page==='invite' && $token) {
        rateLimit('invite:'.remoteAddress(),10,900);
        $existing=query('SELECT * FROM users WHERE email=?',[$token['email']])->fetch();
        if($existing && (!$u || (int)$u['id']!==(int)$existing['id'])) throw new DomainException(t('Sign in with the invited email address, then reopen the link.'));
        $hash=$existing?null:newPassword();
        $id=transaction(function()use($token,$existing,$hash){
            $q=query('UPDATE tokens SET used_at=? WHERE id=? AND used_at IS NULL AND expires_at>?',[time(),$token['id'],time()]);
            if($q->rowCount()!==1) throw new DomainException(t('This invitation has expired or has already been used.'));
            if(!$existing) {
                if(query('SELECT 1 FROM users WHERE lower(username)=?',[$token['email']])->fetchColumn()) throw new DomainException(t('This address is already in use. Contact the workspace owner.'));
                query('INSERT INTO users(username,email,password,email_verified_at,created_at) VALUES(?,?,?,?,?)',[$token['email'],$token['email'],$hash,time(),time()]); $id=(int)db()->lastInsertId();
            } else { $id=(int)$existing['id']; query('UPDATE users SET email_verified_at=? WHERE id=?',[time(),$id]); }
            query('INSERT OR IGNORE INTO memberships VALUES(?,?,?)',[$id,$token['organization_id'],$token['role']]); return $id;
        }); loginUser(query('SELECT * FROM users WHERE id=?',[$id])->fetch()); $_SESSION['org']=(int)$token['organization_id']; redirect('dashboard',t('Invitation accepted.'));
    }
    if (in_array($action,['check_updates','apply_update'],true)) {
        if (!canUpdateApplication($u)) throw new DomainException(t('You do not have permission to perform this action.'));
        rateLimit('updates:'.$u['id'],10,3600);
        if ($action==='apply_update') {
            applyApplicationUpdate();
            redirect('profile',t('Update installed. Reload the page.'));
        }
        latestRelease();
        redirect('profile',t('Update check completed.'));
    }
    if(!$u) throw new DomainException(t('Sign in to your account.'));
    if($action==='logout') {logoutSession();redirect('login');}
    if($action==='profile_email') {
        rateLimit('email:user:'.$u['id'],3,3600);
        $address=email(input('email',254));
        $password=$_POST['current_password']??'';
        if(!is_string($password) || !password_verify($password,$u['password'])) throw new DomainException(t('Your current password is incorrect.'));
        transaction(function()use($u,$address){
            if(query('SELECT 1 FROM users WHERE (email=? OR lower(username)=?) AND id<>?',[$address,$address,$u['id']])->fetchColumn()) throw new DomainException(t('This address is not available.'));
            if($address!==$u['email']) {
                query('UPDATE users SET email=?,email_verified_at=NULL,session_version=session_version+1 WHERE id=?',[$address,$u['id']]);
                query('UPDATE tokens SET used_at=? WHERE user_id=? AND used_at IS NULL',[time(),$u['id']]);
                $_SESSION['version']=(int)$u['session_version']+1;
            }
            issueToken((int)$u['id'],'verify',$address);
        }); redirect('profile',t('Verification email queued.'));
    }
    if($action==='profile_password') {
        rateLimit('password:user:'.$u['id'],5,900);
        $password=$_POST['current_password']??'';
        if(!is_string($password) || !password_verify($password,$u['password'])) throw new DomainException(t('Your current password is incorrect.'));
        $hash=newPassword();
        transaction(function()use($hash,$u){
            query('UPDATE users SET password=?,session_version=session_version+1 WHERE id=?',[$hash,$u['id']]);
            query("UPDATE tokens SET used_at=? WHERE user_id=? AND purpose='reset' AND used_at IS NULL",[time(),$u['id']]);
        }); logoutSession(); redirect('login',t('Password updated. Sign in again.'));
    }
    if(!$u['email_verified_at']) throw new DomainException(t('Verify your email first.'));
    if($action==='switch_org') {
        $id=(int)input('organization_id',12);
        if(!query('SELECT 1 FROM memberships WHERE user_id=? AND organization_id=?',[$u['id'],$id])->fetchColumn()) throw new DomainException(t('Organization unavailable.'));
        $_SESSION['org']=$id; redirect($page==='team' && input('return_to',12)==='team'?'team':'dashboard');
    }
    if($action==='create_org') {
        rateLimit('org:user:'.$u['id'],3,86400); $name=input('name',120);
        if($name==='') throw new DomainException(t('Enter an organization name.'));
        $id=transaction(function()use($u,$name){
            if((int)query("SELECT COUNT(*) FROM memberships WHERE user_id=? AND role='owner'",[$u['id']])->fetchColumn()>=10) throw new DomainException(t('Organization limit reached.'));
            query('INSERT INTO organizations(name,created_at) VALUES(?,?)',[$name,time()]); $id=(int)db()->lastInsertId();
            query('INSERT INTO memberships VALUES(?,?,?)',[$u['id'],$id,'owner']); return $id;
        }); $_SESSION['org']=$id; redirect('dashboard');
    }
    if(!$membership) throw new DomainException(t('Select an organization first.'));
    $org=(int)$membership['organization_id'];
    if(in_array($action,['save_monitor','delete_monitor','check_monitor','pause_monitor'],true)) {
        $id=(int)input('id',12);
        if (!canManageMonitor($membership,$id) || ($action==='delete_monitor' && restrictedMember($membership))) {
            throw new DomainException(t('You do not have permission to perform this action.'));
        }
        $mon=$id?ownMonitor($org,$id,$membership):null;
        if($action==='save_monitor') {
            $name=input('name',120); $target=input('target',2048); $interval=filter_var(input('interval_min',4),FILTER_VALIDATE_INT);
            if($name==='' || $interval===false || $interval<max(1,(int)cfg('scheduler_interval_min')) || $interval>1440) throw new DomainException(t('Choose an interval no shorter than the scheduler interval.'));
            safeDestination($target);
            transaction(function()use($id,$org,$name,$target,$interval,$u,$membership){
                if($id) {
                    $current=ownMonitor($org,$id,$membership);
                    if($current['target']!==$target) {
                        query('UPDATE monitors SET status=NULL,last_check=NULL,response_time=NULL,status_code=NULL,error=NULL,ssl_days_left=NULL,ssl_checked_at=NULL,ssl_error=NULL,ssl_last_notified_at=NULL WHERE id=?',[$id]);
                    }
                    query('UPDATE monitors SET name=?,target=?,interval_min=?,next_check=?,lease_token=NULL,lease_until=NULL WHERE id=? AND organization_id=?',[$name,$target,$interval,time(),$id,$org]);
                }
                else {
                    if((int)query('SELECT COUNT(*) FROM monitors WHERE organization_id=?',[$org])->fetchColumn()>=500) throw new DomainException(t('Monitor limit reached: 500.'));
                    query('INSERT INTO monitors(organization_id,name,target,interval_min,next_check) VALUES(?,?,?,?,?)',[$org,$name,$target,$interval,time()]);
                }
                audit($org,(int)$u['id'],$id?'monitor.update:'.$id:'monitor.create');
            });
        } elseif($action==='delete_monitor' && $mon) {
            transaction(function()use($id,$org,$u){query('DELETE FROM monitors WHERE id=? AND organization_id=?',[$id,$org]);audit($org,(int)$u['id'],'monitor.delete:'.$id);});
        } elseif($action==='check_monitor' && $mon) {
            rateLimit('manual:user:'.$u['id'],20,60);
            // Release the PHP session lock while performing network I/O.
            session_write_close(); $ran=checkMonitor($id,$org,'manual'); session_start();
            redirect('dashboard',$ran?t('Check complete.'):t('This monitor is paused or already being checked.'));
        } elseif($action==='pause_monitor' && $mon) {
            query('UPDATE monitors SET paused=1-paused,next_check=?,lease_token=NULL,lease_until=NULL WHERE id=? AND organization_id=?',[time(),$id,$org]);
            audit($org,(int)$u['id'],'monitor.pause_toggle:'.$id);
        } else throw new DomainException(t('Monitor not found.'));
        redirect('dashboard',t('Changes saved.'));
    }
    if($action==='install_cron' && $page==='settings') {
        authorize($membership,'settings');
        if ((int)cfg('cron_manager_user_id') !== (int)$u['id']) throw new DomainException(t('Automatic setup is unavailable. Use the manual instructions below.'));
        rateLimit('cron-install:'.$u['id'],4,900);
        require_once __DIR__.'/CronInstall.php';
        installLocalCron();
        redirect('settings',t('Cron commands are configured. Check the first run on the dashboard.'));
    }
    if($action==='test_channel'  && $page==='settings') {
        authorize($membership,'settings');
        rateLimit('channel-test:org:'.$org,6,3600);
        $channel=input('channel',16);
        $recipient=match($channel) {
            'email'=>setting($org,'mail_to'),
            'telegram'=>setting($org,'tg_bot_token')!==''?setting($org,'tg_chat_id'):'',
            default=>''
        };
        if($recipient==='') throw new DomainException(t('Save the channel settings first.'));
        queueMessage($org,null,$channel,$recipient,'WebPulse',t('Test notification from WebPulse.'),'test:'.bin2hex(random_bytes(16)));
        redirect('settings',t('Test notification queued.'));
    }
    if($action==='settings') {
        authorize($membership,'settings');
        $notificationLocale=input('notification_locale',32)?:defaultLanguage();
        if(!isset(languageCatalogs()[$notificationLocale]))throw new DomainException(t('Invalid language.'));
        $to=input('mail_to',254); if($to!=='') $to=email($to);
        $chat=input('tg_chat_id',100); if($chat!=='' && !preg_match('/^(?:-?[0-9]+|@[a-zA-Z0-9_]+)$/D',$chat)) throw new DomainException(t('Invalid Telegram Chat ID.'));
        $bot=input('tg_bot_token',200); if($bot!=='' && !preg_match('/^[0-9]+:[a-zA-Z0-9_-]+$/D',$bot)) throw new DomainException(t('Invalid Telegram token.'));
        $days=filter_var(input('ssl_warning_days',2),FILTER_VALIDATE_INT); if($days===false || $days<1 || $days>90) throw new DomainException(t('Warning period must be between 1 and 90 days.'));
        $mailOn=isset($_POST['mail_enabled'])?'1':'0'; $tgOn=isset($_POST['tg_enabled'])?'1':'0';
        $templates=[];
        foreach (['up','down','ssl'] as $kind) {
            $templates[$kind]=str_replace(["\r\n", "\r"], "\n", input('msg_'.$kind.'_template',2000,true));
        }
        if($mailOn==='1' && $to==='') throw new DomainException(t('Enter a recipient email address.'));
        if($tgOn==='1' && ($chat==='' || ($bot==='' && setting($org,'tg_bot_token')===''))) throw new DomainException(t('Complete the Telegram settings.'));
        transaction(function()use($org,$to,$chat,$bot,$days,$mailOn,$tgOn,$u,$templates,$notificationLocale){
            $previousDefaults=defaultAlertTemplates($org);
            setSetting($org,'notification_locale',$notificationLocale);
            foreach(['mail_to'=>$to,'tg_chat_id'=>$chat,'ssl_warning_days'=>(string)$days,'mail_enabled'=>$mailOn,'tg_enabled'=>$tgOn] as $k=>$v) setSetting($org,$k,$v);
            if($bot!=='') setSetting($org,'tg_bot_token',secret($bot));
            foreach ($templates as $kind=>$value) {
                $key='msg_'.$kind.'_template';
                $defaultValue=trim(str_replace(["\r\n", "\r"], "\n", $previousDefaults[$kind]));
                $isUnchangedDefault=$value===$defaultValue && setting($org,$key)==='';
                if ($value==='' || $isUnchangedDefault) {
                    query('DELETE FROM settings WHERE organization_id=? AND key=?',[$org,$key]);
                } else {
                    setSetting($org,$key,$value);
                }
            }
            audit($org,(int)$u['id'],'settings.update');
        }); redirect('settings',t('Settings saved.'));
    }
    if($action==='invite') {
        authorize($membership,'invite'); rateLimit('invite:user:'.$u['id'],20,3600);
        $address=email(input('email',254)); $role=input('role',20);
        $roles=$membership['role']==='owner'?['admin','operator','viewer']:['operator','viewer'];
        if(!in_array($role,$roles,true)) throw new DomainException(t('Invalid role.'));
        transaction(function()use($org,$address,$role,$u){
            query("UPDATE tokens SET used_at=? WHERE organization_id=? AND email=? AND purpose='invite' AND used_at IS NULL",[time(),$org,$address]);
            issueToken(null,'invite',$address,$org,$role); audit($org,(int)$u['id'],'member.invite');
        }); redirect('team',t('Invitation email queued.'));
    }
    if(in_array($action,['member_role','member_access','member_remove','cancel_invite'],true)) {
        authorize($membership,'members');
        if ($action==='member_access' && (int)input('access_org',12)!==$org) throw new DomainException(t('Organization unavailable.'));
        $id=(int)input('id',12);
        transaction(function()use($action,$id,$org,$u){
            if (query('SELECT role FROM memberships WHERE user_id=? AND organization_id=?',[$u['id'],$org])->fetchColumn()!=='owner') {
                throw new DomainException(t('You do not have permission to perform this action.'));
            }
            if($action==='cancel_invite') {query("UPDATE tokens SET used_at=? WHERE id=? AND organization_id=? AND purpose='invite'",[time(),$id,$org]);return;}
            $member=query('SELECT * FROM memberships WHERE user_id=? AND organization_id=?',[$id,$org])->fetch();
            if(!$member) throw new DomainException(t('Member not found.'));
            $role=$action==='member_remove'?null:input('role',20);
            if($role!==null && !in_array($role,['owner','admin','operator','viewer'],true)) throw new DomainException(t('Invalid role.'));
            if($member['role']==='owner' && $role!=='owner' && (int)query("SELECT COUNT(*) FROM memberships WHERE organization_id=? AND role='owner'",[$org])->fetchColumn()<=1) throw new DomainException(t('The last owner cannot be removed or demoted.'));
            if ($action==='member_access') {
                $mode=input('access_mode',12);
                if (!in_array($mode,['all','selected'],true)) throw new DomainException(t('Invalid access selection.'));
                query('DELETE FROM monitor_access_scopes WHERE user_id=? AND organization_id=?',[$id,$org]);
                if ($mode==='selected' && $role!=='owner') {
                    query('INSERT INTO monitor_access_scopes VALUES(?,?)',[$id,$org]);
                    $grants=$_POST['sites']??[];
                    if (!is_array($grants)) throw new DomainException(t('Invalid access selection.'));
                    $owned=array_flip(array_column(query('SELECT id FROM monitors WHERE organization_id=?',[$org])->fetchAll(),'id'));
                    foreach ($grants as $monitorId=>$permission) {
                        if ($permission==='none') continue;
                        if (!isset($owned[$monitorId]) || !in_array($permission,['view','manage'],true)) throw new DomainException(t('Invalid access selection.'));
                        query('INSERT INTO monitor_access_grants VALUES(?,?,?,?)',[$id,$org,$monitorId,$permission]);
                    }
                }
            }
            if($role===null) query('DELETE FROM memberships WHERE user_id=? AND organization_id=?',[$id,$org]);
            else query('UPDATE memberships SET role=? WHERE user_id=? AND organization_id=?',[$role,$id,$org]);
            audit($org,(int)$u['id'],$action.':'.$id);
        }); redirect('team',t('Team membership updated.'));
    }
    throw new DomainException(t('Unknown action.'));
}
