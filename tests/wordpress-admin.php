<?php
/** Run only after wordpress-integration.php on the same disposable site. */
use JaamStore\Admin\Fields;
use JaamStore\Admin\MetaBoxes\{Manager, ProductMetaBox, CategoryTermMeta, ArticleMetaBox, ServicePagesMetaBox};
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
$send = static function ($op,$data,$revision,$tab='brand') {
    $_POST = $_REQUEST = ['op'=>$op,'nonce'=>wp_create_nonce('jaam_admin'),'tab'=>$tab,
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
if (getenv('JAAM_NAV_HTML')) {
    file_put_contents(getenv('JAAM_NAV_HTML').'.admin', $panel);
    file_put_contents(getenv('JAAM_NAV_HTML').'.choices', wp_json_encode([
        'colors'=>OptionsSchema::COLORS,
        'icons'=>JaamStore\UI\Icons::all_choices(),
        'images'=>JaamStore\Admin\ThemeOptions\StudioPresets::all(),
    ]));
}
$expect(substr_count($panel,'data-tab=') === 7,'rendered tab count');
// Exercise WordPress upload handling and attachment cleanup without remote media.
$tmp = wp_tempnam('jaam.png');
copy(get_theme_file_path('assets/images/fallbacks/product-xiaomi.png'), $tmp);
$attachment = media_handle_sideload(['name'=>'jaam.png','tmp_name'=>$tmp],0);
$expect(!is_wp_error($attachment) && wp_attachment_is_image($attachment), 'media library sideload');
$brandWithMedia = jaam_settings('brand');
$brandWithMedia['logo'] = (string)$attachment;
[, $result] = $send('save', $brandWithMedia, AjaxHandlers::revision());
$expect($result['success'] && JaamStore\Admin\ThemeOptions\StudioPresets::url(jaam_settings('brand')['logo']) === wp_get_attachment_url($attachment), 'attachment survives AJAX save');
wp_delete_attachment($attachment,true);
$expect(jaam_settings('brand')['logo']==='', 'deleted attachment does not produce broken URL');
$send('reset',[],AjaxHandlers::revision());
if (getenv('JAAM_NAV_HTML')) {
    ob_start();
    $boxes = ['product'=>ProductMetaBox::fields(),'category'=>CategoryTermMeta::fields(),'article'=>ArticleMetaBox::fields()];
    echo '<select id="page_template">';
    foreach (ServicePagesMetaBox::fields() as $name => [$title,$fields]) {
        $boxes[$name]=$fields;
        printf('<option value="page-templates/template-%s.php">%s</option>',esc_attr($name),esc_html($title));
    }
    echo '</select>';
    foreach ($boxes as $name=>$fields) {
        printf('<section id="jaam-%s">',esc_attr($name));
        Fields::render($name,$fields,Fields::clean($fields));
        echo '</section>';
    }
    file_put_contents(getenv('JAAM_NAV_HTML').'.boxes',ob_get_clean());
}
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
foreach (['contact','header','home','shop','orders'] as $section) {
    $values = jaam_settings($section);
    [, $result] = $send('save',$values,AjaxHandlers::revision(),$section);
    $expect($result['success'] && jaam_settings($section) === $values && jaam_settings('brand')['name'] === $brand['name'], 'round trip: '.$section);
}
$before = AjaxHandlers::revision();
$incomplete = $backup;
unset($incomplete['settings']['orders']);
[, $result] = $send('import',$incomplete,$before);
$expect(!$result['success'] && AjaxHandlers::revision() === $before,'incomplete import');
// CLI boots the front end; attach the actual editor hooks for these isolated submissions.
if (!is_admin()) Manager::register();
$submit = static function ($key, $fields, $data, $valid = true) {
    $_POST = [
        'jaam_nonce_'.$key => $valid ? wp_create_nonce('jaam_'.$key) : 'expired',
        'jaam'=>[$key=>wp_slash(wp_json_encode(Fields::clean($fields, $data)))],
        'page_template'=>"page-templates/template-$key.php",
    ];
};
$draft = wp_insert_post(['post_title'=>'Editor check','post_type'=>'product']);
$submit('product',ProductMetaBox::fields(),['price_mode'=>'inquiry'],false);
wp_update_post(['ID'=>$draft,'post_title'=>'Rejected']);
$expect(!metadata_exists('post',$draft,'_jaam_price_mode'),'reject invalid product nonce');
$submit('product',ProductMetaBox::fields(),['price_mode'=>'inquiry','colors'=>[['title'=>'آبی','color'=>'#0066aa']]]);
wp_update_post(['ID'=>$draft,'post_title'=>'Accepted']);
$expect(get_post_meta($draft,'_jaam_price_mode',true)==='inquiry' && get_post_meta($draft,'_jaam_colors',true)[0]['color']==='#0066aa','product fields');
$_POST=[];
wp_delete_post($draft,true);
$submit('category',CategoryTermMeta::fields(),['show_orb'=>true,'orb_order'=>8]);
$categoryId=wp_insert_term('Editor category','product_cat')['term_id'];
$expect(get_term_meta($categoryId,'_jaam_show_orb',true)==='1','category create');
$submit('category',CategoryTermMeta::fields(),['orb_order'=>9]);
wp_update_term($categoryId,'product_cat',['name'=>'Updated category']);
$expect(get_term_meta($categoryId,'_jaam_orb_order',true)==='9','category edit');
$_POST=[];
wp_delete_term($categoryId,'product_cat');
$submit('article',ArticleMetaBox::fields(),['enable_toc'=>false]);
$draft=wp_insert_post(['post_title'=>'Editor article']);
$expect(get_post_meta($draft,'_jaam_enable_toc',true)==='0','unchecked TOC persists');
$_POST=[];
wp_delete_post($draft,true);
$draft=wp_insert_post(['post_title'=>'Editor page','post_type'=>'page']);
$services=ServicePagesMetaBox::fields();
$submit('licenses',$services['licenses'][1],['license_icon'=>'file-badge']);
wp_update_post(['ID'=>$draft,'post_title'=>'License']);
$submit('terms',$services['terms'][1],['terms_notice'=>'Notice']);
wp_update_post(['ID'=>$draft,'post_title'=>'Terms']);
$expect(get_post_meta($draft,'_jaam_license_icon',true)==='file-badge' && get_post_meta($draft,'_jaam_terms_notice',true)==='Notice','service template switch');
$_POST=[];
wp_delete_post($draft,true);
set_current_screen('dashboard');
JaamStore\Admin\ThemeOptions\OptionsPage::assets('index.php');
$expect(!wp_script_is('jaam-panel','enqueued'),'dashboard assets isolated');
set_current_screen('page');
JaamStore\Admin\ThemeOptions\OptionsPage::assets('post.php');
$scriptData = wp_scripts()->get_data('jaam-panel','data');
$expect(is_string($scriptData) && str_contains($scriptData,'file-badge'),'license icon choices on page editor');
$admin = get_current_user_id();
$editor = wp_insert_user(['user_login'=>'jaam-fixture-editor','role'=>'editor','user_pass'=>wp_generate_password()]);
wp_set_current_user($editor);
[, $result] = $send('lookup',[],'');
$expect(!$result['success'],'editor catalog lookup');
wp_set_current_user($admin);
echo "$checks admin checks passed\n";
