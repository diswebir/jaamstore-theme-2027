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
$send = static function ($op,$data,$revision,$tab='brand',$extra=[]) {
    $_POST = $_REQUEST = $extra + ['op'=>$op,'nonce'=>wp_create_nonce('jaam_admin'),'tab'=>$tab,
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
        $_POST = $_REQUEST = $extra + [];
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
$expect(substr_count($panel,'data-tab=') === 15,'rendered tab count');
$import = new WP_HTML_Tag_Processor($panel);
$foundImport = false;
while ($import->next_tag('input')) {
    if ('file' === $import->get_attribute('type')) {
        $foundImport = true;
        break;
    }
}
$expect(
    $foundImport && 'درون‌ریزی JSON' === $import->get_attribute('aria-label') && null === $import->get_attribute('hidden'),
    'JSON import input is labelled and keyboard-accessible',
);
ob_start();
JaamStore\Admin\ThemeOptions\OptionsPage::render_studio();
$studio = ob_get_clean();
$expect(
    str_contains($studio, 'jaam-studio') && str_contains($studio, 'استودیو تنظیمات جم استور') &&
    str_contains($studio, 'page=jaamstore') && substr_count($studio, 'data-tab=') === 15,
    'separate studio keeps the complete settings schema',
);
if (getenv('JAAM_NAV_HTML')) {
    file_put_contents(getenv('JAAM_NAV_HTML').'.studio.admin', $studio);
    file_put_contents(getenv('JAAM_NAV_HTML').'.studio.choices', wp_json_encode([
        'colors'=>OptionsSchema::COLORS,
        'icons'=>JaamStore\UI\Icons::all_choices(),
        'images'=>JaamStore\Admin\ThemeOptions\StudioPresets::all(),
    ]));
}
// Exercise WordPress upload handling and attachment cleanup without remote media.
$tmp = wp_tempnam('jaam.png');
copy(get_theme_file_path('assets/images/fallbacks/product-xiaomi.png'), $tmp);
$attachment = media_handle_sideload(['name'=>'jaam.png','tmp_name'=>$tmp],0);
$expect(!is_wp_error($attachment) && wp_attachment_is_image($attachment), 'media library sideload');
$brandWithMedia = jaam_settings('brand');
$brandWithMedia['logo'] = (string)$attachment;
[, $result] = $send('save', $brandWithMedia, AjaxHandlers::revision());
$expect($result['success'] && JaamStore\Admin\ThemeOptions\StudioPresets::url(jaam_settings('brand')['logo']) === wp_get_attachment_url($attachment), 'attachment survives AJAX save');
$owner=get_current_user_id();
$author=wp_insert_user(['user_login'=>'jaam-media-author','role'=>'author','user_pass'=>wp_generate_password()]);
wp_set_current_user($author);
[, $result]=$send('lookup',[],'','brand',['kind'=>'image','id'=>$attachment]);
$expect($result['success'] && isset($result['data'][$attachment]),'media preview for uploader without store access');
wp_set_current_user($owner);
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
ob_start();
Fields::render('probe',[],['text'=>'&quot; &amp; &#34;']);
$probe = new WP_HTML_Tag_Processor(ob_get_clean());
$probe->next_tag('input');
$expect(json_decode($probe->get_attribute('value'),true)['text']==='&quot; &amp; &#34;', 'HTML entity round trip');
foreach (['post','page','product','category','product_cat'] as $kind) {
    $schema = ['id'=>['type'=>$kind]];
    foreach (['-12','12oops','1.5'] as $badId) {
        $expect(!Fields::valid($schema,['id'=>$badId]) && Fields::clean($schema,['id'=>$badId])['id'] === 0,
            'never coerce malformed '.$kind.' reference '.$badId);
    }
    $expect(Fields::valid($schema,['id'=>'۱۲']), 'localized numeric reference '.$kind);
}
foreach (['number','product','page','category'] as $kind) {
    $schema = ['id'=>['type'=>$kind]];
    $expect(!Fields::valid($schema,['id'=>PHP_INT_MAX.'0']), 'reject numeric overflow '.$kind);
    $expect(Fields::valid($schema,['id'=>'۰۰۱۲']), 'allow localized leading zeroes '.$kind);
}
foreach ([-1,'12oops',[1]] as $invalidId) {
    [, $lookup] = $send('lookup', [], '', 'brand', ['kind'=>'page','id'=>$invalidId]);
    $expect($lookup['success'] && $lookup['data'] === [], 'malformed lookup cannot resolve to another page');
}
$initial = AjaxHandlers::revision();
$brand = jaam_settings('brand');
$brand['name'] = 'تست ذخیره';
[$status,$result] = $send('save',$brand,$initial);
$expect($result['success'] && jaam_settings('brand')['name'] === $brand['name'],'settings write');
$revision = $result['data']['revision'];
$expect($revision !== $initial,'revision did not advance');
$expect($revision === hash('sha256', serialize($result['data']['settings'])), 'revision matches returned snapshot');
$lockName = 'jaam_options_write_lock';
$lease = time().':'.wp_generate_uuid4();
add_option($lockName, $lease, '', false);
try {
    [$status,$busy] = $send('reset', [], $revision);
    $expect(!$busy['success'] && AjaxHandlers::revision() === $revision && get_option($lockName) === $lease,
        'busy editor cannot overwrite or release another editor lease');
} finally {
    delete_option($lockName);
}
// The first read sees a stale option; the read under lock sees the current database state.
$reads = 0;
$staleRead = static function ($value) use (&$reads) {
    return ++$reads === 1 ? ['shop'=>['page_size'=>7]] : $value;
};
add_filter('pre_option_'.OptionsSchema::KEY, $staleRead);
try {
    [, $conflict] = $send('reset', [], $revision);
} finally {
    remove_filter('pre_option_'.OptionsSchema::KEY, $staleRead);
}
$expect(!$conflict['success'] && AjaxHandlers::revision() === $revision, 'stale base rejected even with current client revision');
add_option($lockName, (time()-120).':'.wp_generate_uuid4(), '', false);
[, $repeat] = $send('save', $brand, $revision);
$expect($repeat['success'] && $repeat['data']['revision'] === $revision, 'expired lease recovered for idempotent save');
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
$legacy=$backup;
$legacy['version']=1;
unset($legacy['settings']['labels'],$legacy['settings']['appearance'],$legacy['settings']['placements']);
[, $result]=$send('import',$legacy,AjaxHandlers::revision());
$expect($result['success'] && jaam_dimension('columns')===4 && $backup['version']===8,'legacy import retains current design');
$older=$backup;
$older['version']=2;
unset($older['settings']['masthead'],$older['settings']['footbuilder']);
[, $result]=$send('import',$older,AjaxHandlers::revision());
$expect($result['success'] && !jaam_settings('masthead')['enabled'],'version two import');
$type=jaam_settings('typography');
$type['base']['family']='naskh';
$type['base']['desktop']='v18';
$type['card']['mobile']='v14';
$type['article']['leading']='v220';
$type['price']['weight']='v700';
$contact=jaam_settings('contact');
$contact['email']='bulk@example.org';
[, $result]=$send('bulk',['typography'=>$type,'contact'=>$contact],AjaxHandlers::revision());
$expect($result['success'] && jaam_settings('contact')['email']==='bulk@example.org','bulk sections');
$css=JaamStore\Setup\Enqueue::design();
$expect(str_contains($css,'font-family:JaamNaskh') && str_contains($css,'line-height:2.2') && str_contains($css,'font-weight:700') && str_contains($css,'@media(max-width:959px){body .product-card .card-data h3{font-size:14px}}'),'scoped typography');
$invalidType=$type;
$invalidType['base']['family']='bad;}body{display:none';
$prior=AjaxHandlers::revision();
[, $result]=$send('bulk',['contact'=>$backup['settings']['contact'],'typography'=>$invalidType],$prior);
$expect(!$result['success'] && AjaxHandlers::revision()===$prior,'reject entire invalid batch');
$v5=$backup;
$v5['version']=5;
unset($v5['settings']['variants']);
[, $result]=$send('import',$v5,AjaxHandlers::revision());
$expect($result['success'] && jaam_settings('variants')['default']==='auto','version five variation migration');
[, $result]=$send('bulk',['typography'=>$type,'contact'=>$contact],AjaxHandlers::revision());
$v4=$backup;
$v4['version']=4;
unset($v4['settings']['typography']);
[, $result]=$send('import',$v4,AjaxHandlers::revision());
$expect($result['success'] && jaam_settings('typography')===$type,'legacy import keeps fonts');
[, $result]=$send('import',$backup,AjaxHandlers::revision());
$v3=$backup;
$v3['version']=3;
foreach (['masthead','footbuilder'] as $section) {
    unset($v3['settings'][$section]['alternate'],$v3['settings'][$section]['campaign']);
}
[, $result]=$send('import',$v3,AjaxHandlers::revision());
$expect($result['success'] && isset(jaam_settings('footbuilder')['campaign']['layout']['desktop']),'upgrade version three boards');
$v6=$backup;
$v6['version']=6;
$legacyHead=jaam_settings('masthead');
$legacyHead['desktop']=['top'=>['links'],'main'=>['brand','search','account','wishlist','cart'],'bottom'=>[],'off'=>['menu','cta','content','compare','phone']];
$legacyHead['mobile']=['top'=>[],'main'=>['menu','brand','wishlist','cart'],'bottom'=>['search'],'off'=>['links','cta','content','account','compare','phone']];
unset($legacyHead['layout']);
$v6['settings']['masthead']=$legacyHead;
$legacyFoot=jaam_settings('footbuilder');
$legacyFoot['desktop']=['top'=>['brand','back'],'main'=>['about','quick','service','channels'],'bottom'=>['copyright'],'off'=>['cta','content','badges','links']];
$legacyFoot['mobile']=$legacyFoot['desktop'];
unset($legacyFoot['layout']);
$v6['settings']['footbuilder']=$legacyFoot;
[, $result]=$send('import',$v6,AjaxHandlers::revision());
$expect($result['success'] && jaam_settings('masthead')['layout']['desktop'][1]['areas'][0]===['brand','search'] && jaam_settings('footbuilder')['layout']['desktop'][1]['layout']==='columns' && count(jaam_settings('footbuilder')['layout']['desktop'][1]['areas'])===4,'legacy lane boards migrate to rows');
$v7=$backup;
$v7['version']=7;
unset($v7['settings']['wallet']);
[, $result]=$send('import',$v7,AjaxHandlers::revision());
$expect($result['success'] && isset(jaam_settings('wallet')['cards']),'upgrade version seven backup adds wallet defaults');
foreach (['masthead','footbuilder'] as $section) {
    $config=jaam_settings($section);
    $invalid=$config;
    $invalid['layout']['desktop'][0]['areas'][0][]='brand';
    [, $result]=$send('save',$invalid,AjaxHandlers::revision(),$section);
    $expect(!$result['success'],'reject duplicate component '.$section);
    $config['layout']=OptionsSchema::fields()[$section]['layout']['templates']['extended'];
    $config['enabled']=true;
    $config['cta_text']='FrameAction';
    $config['cta_url']='/frame/';
    [, $result]=$send('save',$config,AjaxHandlers::revision(),$section);
    $expect($result['success'] && jaam_settings($section)===$config,'custom rows save '.$section);
    ob_start();
    JaamStore\Navigation\Frame::render($config,$section==='masthead');
    $html=ob_get_clean();
    $expect(substr_count($html,'FrameAction')===1 && str_contains($html,'frame-row-break'),'responsive rows '.$section);
    $expect($section==='masthead' ? substr_count($html,'id="search-results"')===1 : str_contains($html,'frame-column'),'builder markup '.$section);
}
[, $result]=$send('import',$backup,AjaxHandlers::revision());
$before = AjaxHandlers::revision();
$incomplete = $backup;
unset($incomplete['settings']['orders']);
[, $result] = $send('import',$incomplete,$before);
$expect(!$result['success'] && AjaxHandlers::revision() === $before,'incomplete import');
foreach ([['shop','page_size',0],['shop','page_size',501],['shop','page_size','2.5'],
    ['contact','email','not-an-email'],['contact','instagram','javascript:bad'],
    ['brand','name',false],['shop','filters',['unknown_tax']],['shop','color','missing']] as [$tab,$field,$bad]) {
    $invalid=$backup;
    $invalid['settings'][$tab][$field]=$bad;
    [, $result]=$send('import',$invalid,$before);
    $expect(!$result['success'] && AjaxHandlers::revision()===$before, 'atomic invalid import: '.$field);
}
$localized = $backup['settings']['shop'];
$localized['page_size']='۲٤';
[, $result]=$send('save',$localized,$before,'shop');
$expect($result['success'] && jaam_settings('shop')['page_size']===24,'mixed digit page size');
$localized = $backup['settings']['contact'];
$localized['mobile']='۰۹۱۲٣٤٥٦٧٨٩';
[, $result]=$send('save',$localized,AjaxHandlers::revision(),'contact');
$expect($result['success'] && jaam_settings('contact')['mobile']==='09123456789','localized phone keeps leading zero');
$links=$backup['settings']['header'];
$links['desktop']=[array_replace($links['desktop'][0],['title'=>'مقصد آزمایش','route'=>'compare'])];
[, $result]=$send('save',$links,AjaxHandlers::revision(),'header');
ob_start();
JaamStore\Navigation\Shell::menu('desktop_bar');
$menu=ob_get_clean();
$expect($result['success'] && str_contains($menu,'مقصد آزمایش') && str_contains($menu,esc_url(jaam_page_url('compare'))),'panel route reaches front end');
$links['desktop'][0]['route']='';
$links['desktop'][0]['url']='/new-destination';
[, $result]=$send('save',$links,AjaxHandlers::revision(),'header');
ob_start();
JaamStore\Navigation\Shell::menu('desktop_bar');
$menu=ob_get_clean();
$expect($result['success'] && str_contains($menu,'href="/new-destination"') && !str_contains($menu,'compare-nav'),'custom destination replaces route');
// Exercise every schema path, including repeaters with no default rows.
$exercise = static function (array $schema,array $values,string $path) use (&$exercise,$expect) {
    foreach ($schema as $key=>$field) {
        $type=$field['type'] ?? 'text';
        $rules=$field['rules'] ?? [];
        $name=$path.'.'.$key;
        $value=match ($type) {
            'rows'=>[$exercise($rules,Fields::clean($rules),$name)],
            'group','section'=>$exercise($rules,$values[$key],$name),
            'toggle'=>!$values[$key],
            'count'=>37,
            'select'=>array_key_last($rules),
            'multi'=>array_keys($rules),
            'color'=>'#abcdef',
            'url'=>'https://example.org/?a=1&b=2',
            'email'=>'panel@example.org',
            'tel'=>'09123456789',
            'image'=>'store/studio.webp',
            'icon'=>'file-badge',
            'text','area'=>'آزمون '.$key,
            default=>$values[$key],
        };
        $expect(Fields::clean([$key=>$field],[$key=>$value])[$key]===$value,'clean path '.$name);
        $values[$key]=$value;
    }
    return $values;
};
foreach (OptionsSchema::fields() as $tab=>$schema) {
    $edited=$exercise($schema,jaam_settings($tab),$tab);
    if ($tab==='home') $edited=array_reverse($edited,true);
    [, $result]=$send('save',$edited,AjaxHandlers::revision(),$tab);
    $expect($result['success'] && jaam_settings($tab)===$edited,'edited AJAX round trip '.$tab);
    [, $result]=$send('export',[],AjaxHandlers::revision());
    $expect($result['data']['settings'][$tab]===$edited,'edited export '.$tab);
}
[, $result]=$send('import',$backup,AjaxHandlers::revision());
$expect($result['success'] && AjaxHandlers::revision()===$before,'restore original settings after path sweep');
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
$submit('product',ProductMetaBox::fields(),['price_mode'=>'auto']);
$_POST['post_ID']=$draft+1;
wp_update_post(['ID'=>$draft,'post_title'=>'Secondary save']);
$expect(get_post_meta($draft,'_jaam_price_mode',true)==='inquiry','ignore secondary product update');
foreach ([-$draft, $draft.'oops', [$draft]] as $badTarget) {
    $_POST['post_ID'] = $badTarget;
    wp_update_post(['ID'=>$draft,'post_title'=>'Malformed target']);
    $expect(get_post_meta($draft,'_jaam_price_mode',true)==='inquiry','invalid target cannot match current product');
}
unset($_POST['post_ID']);
$broken=Fields::clean(ProductMetaBox::fields());
$broken['colors']=[['title'=>'partial']];
$_POST['jaam']['product']=wp_slash(wp_json_encode($broken));
wp_update_post(['ID'=>$draft,'post_title'=>'Partial']);
$expect(get_post_meta($draft,'_jaam_price_mode',true)==='inquiry','reject partial nested product data');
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
$submit('frame',JaamStore\Admin\ThemeOptions\FrameSchema::overrides(),['masthead_mode'=>'hidden','footbuilder_mode'=>'builder']);
$_POST['page_template']='default';
wp_update_post(['ID'=>$draft,'post_title'=>'Frame']);
$expect(get_post_meta($draft,'_jaam_masthead_mode',true)==='hidden' && get_post_meta($draft,'_jaam_footbuilder_mode',true)==='builder','page frame overrides');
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
JaamStore\Admin\ThemeOptions\OptionsPage::register();
do_action('admin_menu');
$studioHook = get_plugin_page_hookname('jaamstore-studio','jaamstore');
$expect($studioHook !== '' && $studioHook !== 'jaamstore_page_jaamstore-studio','studio submenu hook reflects registered parent title');
set_current_screen($studioHook);
JaamStore\Admin\ThemeOptions\OptionsPage::assets($studioHook);
$expect(wp_script_is('jaam-panel','enqueued') && wp_style_is('jaam-panel','enqueued'),'studio screen loads settings assets');
wp_dequeue_script('jaam-panel');
wp_dequeue_style('jaam-panel');
set_current_screen('toplevel_page_jaamstore');
JaamStore\Admin\ThemeOptions\OptionsPage::assets('toplevel_page_jaamstore');
$expect(wp_script_is('jaam-panel','enqueued') && wp_style_is('jaam-panel','enqueued'),'dashboard screen loads settings assets');
set_current_screen('page');
JaamStore\Admin\ThemeOptions\OptionsPage::assets('post.php');
$scriptData = wp_scripts()->get_data('jaam-panel','data');
$expect(is_string($scriptData) && str_contains($scriptData,'file-badge'),'license icon choices on page editor');
$locale = static fn() => 'fa_IR';
add_filter('determine_locale',$locale);
$jed = json_decode(load_script_textdomain('jaam-panel','jaamstore',get_template_directory().'/languages'),true);
remove_filter('determine_locale',$locale);
$expect(($jed['source']??'')==='assets/js/admin-panel.js' && !empty($jed['locale_data']['messages']['+ افزودن'][0]),'WordPress loads Persian admin JS translations');
$tax='pa_jaam_test';
register_taxonomy($tax,'product');
JaamStore\Admin\ThemeOptions\Swatches::bind($tax);
$sample=Fields::clean(JaamStore\Admin\ThemeOptions\Swatches::decoration(),['color'=>'#001122','second'=>'#ff0066','caption'=>'Two tones']);
$_POST=['jaam_swatch_nonce'=>wp_create_nonce('jaam_swatch_'.$tax.'_0'),'jaam'=>['swatch'=>wp_slash(wp_json_encode($sample))]];
$termId=wp_insert_term('Ocean Tone',$tax,['slug'=>'ocean-tone'])['term_id'];
$expect(get_term_meta($termId,'_jaam_swatch',true)===$sample,'global color and second color');
$sample['color']='#336688';
$_POST['jaam']['swatch']=wp_slash(wp_json_encode($sample));
$_POST['tag_ID']=$termId;
wp_update_term($termId,$tax,['name'=>'Ocean 2']);
$expect(get_term_meta($termId,'_jaam_swatch',true)['color']==='#001122','reject create nonce on edit');
$_POST['jaam_swatch_nonce']=wp_create_nonce('jaam_swatch_'.$tax.'_'.$termId);
wp_update_term($termId,$tax,['name'=>'Ocean 3']);
$expect(get_term_meta($termId,'_jaam_swatch',true)===$sample,'update swatch');
$_POST=[];
$testProduct = new WC_Product_Variable();
$testProduct->set_name('Swatch test');
$testProduct->set_status('draft');
$testId=$testProduct->save();
wp_set_object_terms($testId,[$termId],$tax);
$testAttr = new WC_Product_Attribute();
$testAttr->set_id(77);
$testAttr->set_name($tax);
$testAttr->set_options([$termId]);
$testAttr->set_variation(true);
$testProduct->set_attributes([$testAttr]);
$readSwatch=static fn()=>JaamStore\Catalog\VariationOptions::config($testProduct)['attributes']['attribute_'.$tax]['options']['ocean-tone'];
$expect($readSwatch()['color']==='#336688','native term slug maps after rename');
$testProduct->update_meta_data('_jaam_option_samples',[['attribute'=>$tax,'title'=>'ocean-tone','color'=>'#abc123']]);
$expect($readSwatch()['color']==='#abc123','product sample overrides term');
wp_delete_post($testId,true);
wp_delete_term($termId,$tax);
unregister_taxonomy($tax);
$admin = get_current_user_id();
$editor = wp_insert_user(['user_login'=>'jaam-fixture-editor','role'=>'editor','user_pass'=>wp_generate_password()]);
wp_set_current_user($editor);
[, $result] = $send('lookup',[],'');
$expect(!$result['success'],'editor catalog lookup');
wp_set_current_user($admin);
// Staff audit and delivery tests: all HTTP is intercepted before transport.
global $wpdb;
$expect((bool)wp_next_scheduled('jaam_staff_tick'),'staff schedule');
$worker=wp_insert_user(['user_login'=>'audit-worker','role'=>'shop_manager','user_pass'=>wp_generate_password()]);
wp_set_current_user($worker);
$auditProduct=new WC_Product_Simple();
$auditProduct->set_name('Audit fixture');
$auditProduct->set_status('draft');
$auditProduct->set_regular_price('120');
$pid=$auditProduct->save();
$auditProduct->set_regular_price('150');
$auditProduct->save();
$expect((int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}jaam_staff WHERE actor=%d AND target=%d AND kind='product' AND detail LIKE '%%regular_price%%'",$worker,$pid))>0,'staff changes attributed to shop manager');
ob_start();
JaamStore\Staff\Panel::render();
$expect(ob_get_clean()==='','shop manager cannot read staff reports');
wp_set_current_user($admin);
$expect(str_contains(JaamStore\Staff\Audit::digest(wp_date('Y-m-d')),'#'.$worker.' '),'daily actor summary');
$previousStaffSettings = get_option('jaam_staff_settings',null);
try {
    update_option('jaam_staff_settings',['daily'=>'false','purchase'=>'1','pending'=>'on','ids'=>'123,456','hour'=>99,'days'=>31],false);
    $expect(
        JaamStore\Staff\Bale::settings() === ['daily'=>false,'purchase'=>true,'pending'=>false,'ids'=>[],'hour'=>23,'days'=>90],
        'malformed staff options are normalized safely',
    );
    update_option('jaam_staff_settings',['ids'=>['111','0','-222','111',[],'invalid']],false);
    $expect(JaamStore\Staff\Bale::settings()['ids'] === ['111','-222'],'staff recipient IDs are validated and deduplicated');
} finally {
    if (null === $previousStaffSettings) {
        delete_option('jaam_staff_settings');
    } else {
        update_option('jaam_staff_settings',$previousStaffSettings,false);
    }
}
$previousBaleSecret = get_option('jaam_bale_secret',null);
try {
    update_option('jaam_bale_secret',['malformed'],false);
    ob_start();
    JaamStore\Staff\Panel::render();
    $invalidTokenPanel = ob_get_clean();
    $expect(str_contains($invalidTokenPanel,'<strong class="is-missing">نامعتبر</strong>'),'staff panel reports malformed stored token');
} finally {
    if (null === $previousBaleSecret) {
        delete_option('jaam_bale_secret');
    } else {
        update_option('jaam_bale_secret',$previousBaleSecret,false);
    }
}
$messages=[];
$offline=false;
$mock=static function($pre,$args,$url) use (&$messages,&$offline){
    if (!str_starts_with($url,'https://tapi.bale.ai/') || str_ends_with($url,'/getUpdates')) return $pre;
    if ($offline) return new WP_Error('fixture','offline');
    $messages[]=json_decode($args['body'],true);
    return ['response'=>['code'=>200,'message'=>'OK'],'body'=>'{"ok":true}','headers'=>[],'cookies'=>[]];
};
add_filter('pre_http_request',$mock,10,3);
update_option('jaam_bale_secret','fixture:offlinetest',false);
update_option('jaam_staff_settings',['daily'=>true,'purchase'=>true,'hour'=>0,'ids'=>['111','222']],false);
$order=wc_create_order();
$order->set_billing_email('private@example.org');
$order->add_product($auditProduct,1);
$order->calculate_totals();
$order->update_status('processing');
$order->update_status('completed');
$expect(!$messages,'no synchronous checkout transport');
JaamStore\Staff\Bale::flush();
$expect(count($messages)===2 && !str_contains(wp_json_encode($messages),'private@example.org') && str_contains($messages[0]['text'],'Audit fixture'),'one purchase per chat, no customer contact');
JaamStore\Staff\Bale::tick();
JaamStore\Staff\Bale::tick();
$expect(count($messages)===4,'one digest per recipient');
JaamStore\Staff\Panel::assets('toplevel_page_jaam-staff');
$expect(wp_style_is('jaam-staff-admin','enqueued'),'staff screen loads its scoped admin styling');
ob_start();
JaamStore\Staff\Panel::render();
$staffPage=ob_get_clean();
$expect(
    str_contains($staffPage,'مدیریت کارمندان') && str_contains($staffPage,'jaam-staff-filter') &&
    str_contains($staffPage,'name="test"') && !str_contains($staffPage,'fixture:offlinetest'),
    'staff interface is enhanced without exposing the secret',
);
$offline=true;
JaamStore\Staff\Bale::queue('daily:2020-01-01');
JaamStore\Staff\Bale::flush();
$expect((int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}jaam_delivery WHERE sent=0 AND tries=1 AND due>UNIX_TIMESTAMP()")===2,'failed sends queued with backoff');
$offline=false;
$wpdb->query("UPDATE {$wpdb->prefix}jaam_delivery SET due=1 WHERE sent=0");
JaamStore\Staff\Bale::flush();
$expect(count($messages)===6,'failed chats delivered on retry');
$messages=[];
$priv=wp_insert_user(['user_login'=>'guard-probe','role'=>'administrator','user_pass'=>wp_generate_password()]);
$expect(!is_wp_error($priv) && count($messages)===2,'one admin creation alert per chat');
$messages=[];
$probePassword=wp_generate_password();
wp_update_user(['ID'=>$priv,'user_pass'=>$probePassword]);
$expect(count($messages)===2 && !str_contains(wp_json_encode($messages),$probePassword),'privileged password preflight without password');
$offline=true;
$abortGuard=static fn()=>static function(){throw new RuntimeException('guard-stopped');};
add_filter('wp_die_handler',$abortGuard,PHP_INT_MAX);
$blocked=static function($callback) use ($expect){
    try { $callback(); $expect(false,'expected failed security notification to stop write'); }
    catch(RuntimeException $e){$expect($e->getMessage()==='guard-stopped','blocked before write');}
};
$beforeHash=get_userdata($priv)->user_pass;
$blocked(static fn()=>wp_update_user(['ID'=>$priv,'user_pass'=>wp_generate_password()]));
$blocked(static fn()=>reset_password(get_userdata($priv),wp_generate_password()));
$expect(get_userdata($priv)->user_pass===$beforeHash,'old password retained');
$blocked(static fn()=>wp_insert_user(['user_login'=>'guard-blocked','role'=>'administrator','user_pass'=>wp_generate_password()]));
$expect(!username_exists('guard-blocked'),'no partial admin creation');
$blocked(static fn()=>get_userdata($editor)->set_role('administrator'));
$expect(!user_can($editor,'manage_options'),'promotion denied');
$_POST=$_REQUEST=['_wpnonce'=>wp_create_nonce('jaam_staff'),'ids'=>'333','token'=>'replacement:offline'];
$blocked(static fn()=>JaamStore\Staff\Panel::save());
$expect(JaamStore\Staff\Bale::token()==='fixture:offlinetest' && JaamStore\Staff\Bale::settings()['ids']===['111','222'],'old token and recipients retained');
$_POST=$_REQUEST=[];
$offline=false;
define('JAAM_OWNER_ID',$admin);
define('JAAM_OWNER_CHAT','111');
JaamStore\Staff\Owner::register();
$expect(!user_can($priv,'edit_user',$admin) && !user_can($priv,'delete_user',$admin),'owner protected from another admin');
wp_set_current_user($priv);
$expect(!JaamStore\Staff\Approval::allowed(),'nonowner cannot administer journal');
$denied=apply_filters('rest_pre_dispatch',null,rest_get_server(),new WP_REST_Request('POST','/wc/v3/payment_gateways/bacs'));
$expect(is_wp_error($denied) && $denied->get_error_code()==='jaam_owner_only','restrict REST payment writes');
$deniedFuture=apply_filters('rest_pre_dispatch',null,rest_get_server(),new WP_REST_Request('POST','/wc/v10/payment_gateways/bacs'));
$expect(is_wp_error($deniedFuture) && $deniedFuture->get_error_code()==='jaam_owner_only','restrict multi-digit WooCommerce REST payment namespaces');
$blocked(static fn()=>do_action('wp_ajax_woocommerce_toggle_gateway_enabled'));
$blocked(static fn()=>delete_option('jaam_staff_settings'));
wp_set_current_user($admin);
$messages=[];
$reply=[];
$decide=static function($pre,$args,$url) use (&$reply){
    if (!str_ends_with($url,'/getUpdates')) return $pre;
    return ['response'=>['code'=>200,'message'=>'OK'],'body'=>wp_json_encode(['ok'=>true,'result'=>$reply]),'headers'=>[],'cookies'=>[]];
};
add_filter('pre_http_request',$decide,20,3);
$before=get_option('woocommerce_bacs_accounts');
$change=static fn()=>update_option('woocommerce_bacs_accounts',[['account_number'=>'fixture-only-987654']]);
$blocked($change);
$expect(get_option('woocommerce_bacs_accounts')===$before && !str_contains($messages[0]['text'],'fixture-only-987654'),'bank change stopped without leaking account');
preg_match('~/approve ([a-f0-9]{24})~',$messages[0]['text'],$match);
$reply=[['update_id'=>100,'message'=>['from'=>['id'=>999],'chat'=>['id'=>111],'text'=>'/approve '.$match[1]]]];
$blocked($change);
$reply[0]['message']['from']['id']=111;
$reply[0]['update_id']=101;
$expect($change(),'owner accepted one bank change');
$blocked(static fn()=>JaamStore\Staff\Approval::check('تغییر تنظیمات مالی: woocommerce_bacs_accounts',serialize([$before,[['account_number'=>'fixture-only-987654']]])));
$blocked(static fn()=>do_action('pre_uninstall_plugin','sample/plugin.php',[]));
$blocked(static fn()=>apply_filters('upgrader_package_options',['hook_extra'=>['type'=>'plugin','action'=>'install'],'package'=>ABSPATH.'wp-load.php']));
$blocked(static fn()=>wp_update_user(['ID'=>$priv,'user_pass'=>wp_generate_password()]));
remove_filter('pre_http_request',$decide,20);
remove_filter('wp_die_handler',$abortGuard,PHP_INT_MAX);
wp_delete_user($priv);
remove_filter('pre_http_request',$mock,10);
delete_option('jaam_staff_settings');
delete_option('jaam_bale_secret');
$order->delete(true);
wp_delete_post($pid,true);
echo "$checks admin checks passed\n";
