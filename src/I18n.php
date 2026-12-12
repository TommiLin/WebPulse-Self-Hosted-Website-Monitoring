<?php
declare(strict_types=1);

function languageCatalogs(): array {
    static $catalogs;
    if ($catalogs !== null) return $catalogs;
    $catalogs=[];
    foreach (glob(dirname(__DIR__).'/locales/*.json') ?: [] as $file) {
        $code=basename($file,'.json');
        if (!preg_match('/^[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})*$/D',$code)) continue;
        try { $catalog=json_decode(file_get_contents($file),true,64,JSON_THROW_ON_ERROR); }
        catch (JsonException $e) { error_log('Invalid language catalog: '.$code); continue; }
        if (!is_array($catalog) || !is_array($catalog['messages']??null) || !is_array($catalog['meta']??null)) continue;
        if (!is_string($catalog['meta']['native_name']??null) || !is_string($catalog['meta']['locale']??null)) continue;
        $catalog['messages']=array_filter($catalog['messages'],'is_string');
        $catalogs[$code]=$catalog;
    }
    if (!isset($catalogs['en'])) throw new RuntimeException('English language catalog is missing or invalid.');
    ksort($catalogs); return $catalogs;
}

function defaultLanguage(): string {
    $default=cfg('default_locale')??'en';
    return is_string($default) && isset(languageCatalogs()[$default]) ? $default : 'en';
}
function language(): string {
    global $webpulseLanguage;
    return isset($webpulseLanguage) ? $webpulseLanguage : defaultLanguage();
}
function useLanguage(string $code): void {
    global $webpulseLanguage;
    if (!isset(languageCatalogs()[$code])) throw new DomainException(t('Invalid language.'));
    $webpulseLanguage=$code;
}
function initializeLanguage(): void {
    $cookie=$_COOKIE['wp_locale']??null;
    useLanguage(is_string($cookie) && isset(languageCatalogs()[$cookie]) ? $cookie : defaultLanguage());
}
function withLanguage(string $code, callable $callback): mixed {
    $previous=language();
    useLanguage(isset(languageCatalogs()[$code])?$code:defaultLanguage());
    try {return $callback();} finally {useLanguage($previous);}
}
function t(string $key,array $values=[]): string {
    $catalogs=languageCatalogs();
    $message=$catalogs[language()]['messages'][$key]??$catalogs['en']['messages'][$key]??$key;
    $replace=[];
    foreach($values as $name=>$value)$replace['{'.$name.'}']=(string)$value;
    return strtr($message,$replace);
}
function ht(string $key,array $values=[]): string {return h(t($key,$values));}
function tp(string $key,int $count): string {
    $code=language();$number=abs($count);
    $category=($number===1?'one':'other');
    if(in_array(explode('-',$code)[0],['ru','uk'],true)) $category=$number%10===1&&$number%100!==11?'one':($number%10>=2&&$number%10<=4&&($number%100<12||$number%100>14)?'few':'many');
    $catalogs=languageCatalogs();$forms=$catalogs[$code]['plurals'][$key]??$catalogs['en']['plurals'][$key]??[];
    $message=$forms[$category]??$forms['other']??$catalogs['en']['plurals'][$key]['other']??$key;
    return strtr($message,['{count}'=>(string)$count]);
}
function intlLanguage(): string {return languageCatalogs()[language()]['meta']['locale'];}
function languageDirection(): string {return (languageCatalogs()[language()]['meta']['direction']??'ltr')==='rtl'?'rtl':'ltr';}
function clientTranslations(): array {
    return ['locale'=>intlLanguage(),'messages'=>array_replace(languageCatalogs()['en']['messages'],languageCatalogs()[language()]['messages'])];
}
function languagePicker(): void {
    static $number=0;$id='language-'.++$number;
    echo '<form method="post" class="language-picker" data-auto-language>'.csrfField().'<input type="hidden" name="action" value="set_language"><label class="sr-only" for="'.$id.'">'.ht('Language').'</label><select id="'.$id.'" name="locale" aria-label="'.ht('Language').'">';
    foreach(languageCatalogs() as $code=>$catalog) echo '<option value="'.h($code).'"'.($code===language()?' selected':'').'>'.h($catalog['meta']['native_name']).'</option>';
    echo '</select><noscript><button class="quiet" aria-label="'.ht('Switch language').'">'.ht('Set').'</button></noscript></form>';
}
function dashboardLayout(): string {
    $layout=$_GET['layout']??$_COOKIE['wp_dashboard_layout']??'inline';
    return in_array($layout,['inline','side','minimal'],true)?$layout:'inline';
}
function dashboardView(): string {
    $views = ['auto','table','cards','incidents'];
    $view = $_GET['view'] ?? $_COOKIE['wp_dashboard_view'] ?? 'auto';
    return in_array($view,$views,true) ? $view : 'auto';
}
function dashboardDisplayPicker(string $view,string $layout): void {
    echo '<form method="get" class="dashboard-display-picker" data-auto-submit><input type="hidden" name="page" value="dashboard">';
    foreach (['period','q','state','monitor','list_page'] as $key) {
        if (isset($_GET[$key]) && is_string($_GET[$key])) echo '<input type="hidden" name="'.$key.'" value="'.h($_GET[$key]).'">';
    }
    $menus=[
        'view'=>['Dashboard view',$view,['auto'=>'Auto','table'=>'Table','cards'=>'Cards','incidents'=>'Incidents']],
        'layout'=>['Layout',$layout,['inline'=>'Inline filters','side'=>'Side diagnostics','minimal'=>'Minimal']],
    ];
    foreach ($menus as $name=>[$title,$selected,$options]) {
        echo '<label class="sr-only" for="dashboard-'.$name.'">'.ht($title).'</label><select id="dashboard-'.$name.'" name="'.$name.'" title="'.ht($title).'">';
        foreach ($options as $value=>$label) {
            echo '<option value="'.$value.'"'.($selected===$value?' selected':'').'>'.ht($label).'</option>';
        }
        echo '</select>';
    }
    echo '<noscript><button class="quiet">'.ht('Apply').'</button></noscript></form>';
}
function selectedTheme(): string {return ($_COOKIE['wp_theme']??'light')==='dark'?'dark':'light';}
function themeToggle(): void {
    $dark=selectedTheme()==='dark';
    echo '<button type="button" class="theme-toggle quiet" data-theme-toggle aria-pressed="'.($dark?'true':'false').'" aria-label="'.ht($dark?'Switch to light theme':'Switch to dark theme').'"><span data-theme-icon aria-hidden="true">'.($dark?'☀':'☾').'</span></button>';
}
