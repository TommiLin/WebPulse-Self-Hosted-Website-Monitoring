<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/bootstrap.php';
require dirname(__DIR__).'/src/Installer.php';
require dirname(__DIR__).'/src/Web.php';
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'; object-src 'none'");
header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store'); header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
if(cfg('secure_cookie') && !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off') header('Strict-Transport-Security: max-age=31536000');
startSession();
initializeLanguage();
if (($_GET['page']??null)==='update_api') {
    require dirname(__DIR__).'/src/UpdateEndpoint.php';
    exit;
}
header('Content-Language: '.language());
if (in_array($_GET['layout']??null,['inline','side','minimal'],true)) {
    setcookie('wp_dashboard_layout',$_GET['layout'],['expires'=>time()+31536000,'path'=>'/','secure'=>(bool)cfg('secure_cookie'),'httponly'=>true,'samesite'=>'Lax']);
}
if (in_array($_GET['view']??null,['auto','table','cards','incidents'],true)) {
    setcookie('wp_dashboard_view',$_GET['view'],['expires'=>time()+31536000,'path'=>'/','secure'=>(bool)cfg('secure_cookie'),'httponly'=>true,'samesite'=>'Lax']);
}
$page=$_GET['page']??$_GET['route']??(installed()?'dashboard':'setup');
if(!is_string($page)) {http_response_code(400);exit(t('Invalid route.'));}
$error=null; $user=null; $membership=null; $token=null;
try {
    if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??null)==='set_language') {
        verifyCsrf();
        $locale=input('locale',32);
        useLanguage($locale);
        setcookie('wp_locale',$locale,['expires'=>time()+31536000,'path'=>'/','secure'=>(bool)cfg('secure_cookie'),'httponly'=>true,'samesite'=>'Lax']);
        $query=http_build_query($_GET,'','&',PHP_QUERY_RFC3986);
        header('Location: index.php'.($query!==''?'?'.$query:''),true,303);exit;
    }
    if(in_array($page,['setup','save_setup'],true)) {
        if(installed()) {http_response_code(403);exit(t('Reinstallation is blocked.'));}
        if($_SERVER['REQUEST_METHOD']==='POST') {
            verifyCsrf();
            performInstall(['email'=>input('email',254),'username'=>input('username',80),'organization'=>input('organization',120),'app_url'=>input('app_url',500),'mail_from'=>input('mail_from',254),'password_hash'=>newPassword()]);
            logoutSession();
            $_SESSION['show_cron_setup']=true;
            redirect('login',t('Installation complete. Sign in to your account.'));
        }
        $page='setup';
    } else {
        if(!installed()) redirect('setup');
        $user=currentUser();
        $public=['login','register','forgot','reset','verify','invite'];
        if(!$user && !in_array($page,$public,true)) redirect('login');
        if($user) {
            if(!in_array($page,['login','profile','verify','logout','forgot','reset','invite'],true) && !$user['email_verified_at']) redirect('profile',t('Verify your email to access monitoring.'));
            if($user['email_verified_at']) $membership=activeMembership($user);
            if(!$membership && $user['email_verified_at'] && in_array($page,['dashboard','monitor','settings','team','notifications'],true)) redirect('profile',t('Create an organization or accept an invitation.'));
        }
        if(in_array($page,['reset','verify','invite'],true)) {
            $raw=$_GET['token']??'';
            if(!is_string($raw)) throw new DomainException(t('Invalid link.'));
            $token=tokenRecord($raw,$page);
        }
        if($_SERVER['REQUEST_METHOD']==='POST') {
            verifyCsrf(); handlePost($page,$user,$membership,$token);
        }
        if(!in_array($page,['dashboard','monitor','settings','team','notifications','profile','login','register','forgot','reset','verify','invite'],true)) {http_response_code(404);$page='404';}
        if($user && $page==='login') redirect($user['email_verified_at']?'dashboard':'profile');
    }
} catch(DomainException $e) { $error=$e->getMessage(); }
catch(Throwable $e) { error_log((string)$e); http_response_code(500); $error=t('Could not complete the action. Check the server configuration and error log.'); $page='error'; }
require dirname(__DIR__).'/src/Views.php';
