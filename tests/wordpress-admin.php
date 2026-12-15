<?php
/** Run only after wordpress-integration.php on the same disposable site. */
use JaamStore\Admin\Fields;
use JaamStore\Admin\ThemeOptions\AjaxHandlers;
use JaamStore\Admin\ThemeOptions\OptionsSchema;

if (!defined('ABSPATH') || getenv('JAAM_DISPOSABLE') !== '1' || !current_user_can('manage_options')) {
    throw new RuntimeException('Expected a disposable site and administrator');
}
require_once ABSPATH . "wp-admin/includes/admin.php";
$checks = 0;
$expect = static function ($condition,$name) use (&$checks) {
    if (!$condition) { throw new RuntimeException($name); }
    $checks++;
};
$send = static function ($op,$data,$revision) {
    $_POST = $_REQUEST = ['op'=>$op,'nonce'=>wp_create_nonce('jaam_admin'),'tab'=>'brand',
        'revision'=>$revision,'json'=>wp_slash(wp_json_encode($data))];
    $status = 200;
    $capture = static function ($line,$code) use (&$status) { $status = $code; return $line; };
    $stop = static fn()=>static function () { throw new UnexpectedValueException('end-json'); };
    add_filter('wp_doing_ajax','__return_true');
    add_filter('wp_die_ajax_handler',$stop,1000);
    add_filter('status_header',$capture,10,2);
    ob_start();
    try {
        AjaxHandlers::handle();
    } catch (UnexpectedValueException $e) {
        if ($e->getMessage() !== 'end-json') { throw $e; }
    } finally {
        $raw = ob_get_clean();
        remove_filter('status_header',$capture,10);
        remove_filter('wp_die_ajax_handler',$stop,1000);
        remove_filter('wp_doing_ajax','__return_true');
        $_POST = $_REQUEST = [];
    }
    return [$status,json_decode($raw,true,32,JSON_THROW_ON_ERROR)];
};
ob_start();
JaamStore\Admin\ThemeOptions\OptionsPage::render();
$panel = ob_get_clean();
$expect(substr_count($panel,'data-tab=') === 7,'rendered tab count');
$initial = AjaxHandlers::revision();
$brand = jaam_settings('brand');
$brand['name'] = 'تست ذخیره';
[$status,$result] = $send('save',$brand,$initial);
$expect($result['success'] && jaam_settings('brand')['name'] === $brand['name'],'settings write');
$revision = $result['data']['revision'];
$expect($revision !== $initial,'revision did not advance');
[$status,$result] = $send('reset',[],$initial);
$expect(!$result['success'] && AjaxHandlers::revision() === $revision,'stale revision');
[, $result] = $send('import',str_repeat('x',AjaxHandlers::MAX_BYTES+1),$revision);
$expect(!$result['success'] && AjaxHandlers::revision() === $revision,'oversized JSON');
[, $result] = $send('export',[],$revision);
$backup = $result['data'];
$expect(count($backup['settings']) === count(OptionsSchema::TABS)-1,'export sections');
[, $result] = $send('reset',[],$revision);
$expect($result['success'],'reset');
[, $result] = $send('import',$backup,$result['data']['revision']);
$expect($result['success'] && jaam_settings('brand')['name'] === $brand['name'],'import');
$badge = Fields::clean(['html'=>['type'=>'badge']],['html'=>'<a id="tag"><img id="picture" alt="test"></a>']);
$expect(!str_contains($badge['html'],'id='),'badge IDs');
$admin = get_current_user_id();
$editor = wp_insert_user(['user_login'=>'jaam-fixture-editor','role'=>'editor','user_pass'=>wp_generate_password()]);
wp_set_current_user($editor);
[, $result] = $send('lookup',[],'');
$expect(!$result['success'],'editor catalog lookup');
wp_set_current_user($admin);
echo "$checks admin checks passed\n";
