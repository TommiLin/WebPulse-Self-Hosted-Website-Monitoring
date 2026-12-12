<?php
declare(strict_types=1);
function startSession(): void {
    ini_set('session.use_strict_mode','1'); ini_set('session.use_only_cookies','1');
    session_name('webpulse');
    session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>(bool)cfg('secure_cookie'),'httponly'=>true,'samesite'=>'Lax']);
    session_start();
    $now = time();
    if (isset($_SESSION['user_id']) && ($now-($_SESSION['seen_at']??0)>1800 || $now-($_SESSION['born_at']??0)>43200)) logoutSession();
    $_SESSION['seen_at']=$now;
}
function logoutSession(): void { $_SESSION=[]; session_regenerate_id(true); }
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function csrfField(): string { return '<input type="hidden" name="csrf" value="'.h(csrf()).'">'; }
function verifyCsrf(): void { if (!is_string($_POST['csrf']??null) || !hash_equals(csrf(),$_POST['csrf'])) throw new DomainException(t('This form has expired. Refresh the page.')); }
function input(string $key, int $max=200, bool $multiline=false): string {
    $v=$_POST[$key]??'';
    if (!is_string($v) || mb_strlen($v)>$max || preg_match($multiline?'/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/':'/[\x00-\x1f\x7f]/',$v)) throw new DomainException(t('Invalid field value: ').$key);
    return trim($v);
}
function email(string $value): string {
    $value=strtolower(trim($value));
    if (strlen($value)>254 || strpbrk($value,"\r\n")!==false || !filter_var($value,FILTER_VALIDATE_EMAIL)) throw new DomainException(t('Enter a valid email address.'));
    return $value;
}
function newPassword(string $key='password'): string {
    $value=$_POST[$key]??'';
    if (!is_string($value) || mb_strlen($value)<12 || strlen($value)>72) throw new DomainException(t('Use at least 12 characters and no more than 72 bytes for your password.'));
    if ($value!==($_POST['password_confirm']??null)) throw new DomainException(t('Passwords do not match.'));
    return password_hash($value,PASSWORD_DEFAULT);
}
function rateLimit(string $key, int $limit, int $seconds): void {
    $allowed=transaction(function() use($key,$limit,$seconds) {
        $key=hash('sha256',$key); $now=time();
        query('INSERT INTO rate_limits VALUES(?,1,?) ON CONFLICT(key) DO UPDATE SET hits=CASE WHEN reset_at<=? THEN 1 ELSE hits+1 END, reset_at=CASE WHEN reset_at<=? THEN excluded.reset_at ELSE reset_at END',[$key,$now+$seconds,$now,$now]);
        return (int)query('SELECT hits FROM rate_limits WHERE key=?',[$key])->fetchColumn()<=$limit;
    });
    if (!$allowed) throw new DomainException(t('Too many attempts. Try again later.'));
}
function remoteAddress(): string { return $_SERVER['REMOTE_ADDR']??'cli'; }
function currentUser(): ?array {
    if (!isset($_SESSION['user_id'])) return null;
    $u=query('SELECT * FROM users WHERE id=?',[$_SESSION['user_id']])->fetch();
    if (!$u || (int)$u['session_version']!==(int)($_SESSION['version']??0)) { logoutSession(); return null; }
    return $u;
}
function loginUser(array $u): void {
    logoutSession(); $_SESSION['user_id']=(int)$u['id']; $_SESSION['version']=(int)$u['session_version'];
    $_SESSION['born_at']=time(); $_SESSION['seen_at']=time(); csrf();
}
function activeMembership(array $u): ?array {
    $rows=query('SELECT m.*,o.name FROM memberships m JOIN organizations o ON o.id=m.organization_id WHERE user_id=? ORDER BY o.id',[$u['id']])->fetchAll();
    foreach($rows as $m) if ((int)$m['organization_id']===(int)($_SESSION['org']??0)) return $m;
    if (!$rows) return null;
    $_SESSION['org']=(int)$rows[0]['organization_id']; return $rows[0];
}
function allowed(string $role,string $action): bool {
    return match($action) {
        'read'=>in_array($role,['owner','admin','operator','viewer'],true),
        'monitor'=>in_array($role,['owner','admin','operator'],true),
        'settings','invite'=>in_array($role,['owner','admin'],true),
        'members','delete_all'=> $role==='owner',
        default=>false
    };
}
function authorize(array $m,string $action): void { if(!allowed($m['role'],$action)) throw new DomainException(t('You do not have permission to perform this action.')); }
function tokenRecord(string $raw,string $purpose): array {
    if(!preg_match('/^[a-f0-9]{64}$/D',$raw)) throw new DomainException(t('This link is invalid or has expired.'));
    $r=query('SELECT * FROM tokens WHERE token_hash=? AND purpose=? AND used_at IS NULL AND expires_at>?',[hash('sha256',$raw),$purpose,time()])->fetch();
    if(!$r) throw new DomainException(t('This link is invalid or has expired.'));
    return $r;
}
function appLink(string $page,string $token): string {
    $url=rtrim((string)cfg('app_url'),'/');
    if(!filter_var($url,FILTER_VALIDATE_URL) || parse_url($url,PHP_URL_SCHEME)!=='https' || parse_url($url,PHP_URL_QUERY) || parse_url($url,PHP_URL_FRAGMENT)) throw new RuntimeException('app_url must be a canonical HTTPS URL.');
    return $url.'/index.php?page='.$page.'&token='.$token;
}
function issueToken(?int $user,string $purpose,string $address,?int $org=null,?string $role=null): void {
    $raw=bin2hex(random_bytes(32)); $now=time();
    if($user!==null) query('UPDATE tokens SET used_at=? WHERE user_id=? AND purpose=? AND used_at IS NULL',[$now,$user,$purpose]);
    query('INSERT INTO tokens(user_id,organization_id,purpose,token_hash,email,role,expires_at,created_at) VALUES(?,?,?,?,?,?,?,?)',[$user,$org,$purpose,hash('sha256',$raw),$address,$role,$now+($purpose==='reset'?1800:86400),$now]);
    queueMessage(null,null,'email',$address,t('WebPulse: confirm your request'),t('Open this link to confirm your request:
').appLink($purpose,$raw).t('
If you did not request this, ignore this email.'),'token:'.hash('sha256',$raw));
}
