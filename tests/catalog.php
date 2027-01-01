<?php
// Standalone contract checks: php tests/catalog.php (no WordPress installation or database writes).
use JaamStore\Catalog\{Normalizer,AttributeMapper,ProductAdapter,ProductIndex,CollectionQuery};

if (PHP_SAPI !== 'cli' && !defined('JAAM_TEST')) { exit; }
require_once __DIR__.'/../wp-content/themes/jaamstore/inc/Meta.php';
require_once __DIR__.'/../wp-content/themes/jaamstore/inc/Wallet/Wallet.php';
require_once __DIR__.'/../wp-content/themes/jaamstore/inc/Admin/ThemeOptions/OptionsSchema.php';
foreach (['Normalizer','AttributeMapper','ProductImages','ProductAdapter','IndexStore','ProductIndex','CollectionQuery'] as $class) {
    require_once __DIR__.'/../wp-content/themes/jaamstore/inc/Catalog/'.$class.'.php';
}
function check($actual,$expected): void {
    if ($actual !== $expected) { throw new RuntimeException(var_export([$actual,$expected],true)); }
    $GLOBALS['checks']++;
}
$checks = 0;
foreach ([
    ['آی فون ١٧ پرو','iphone17 Pro'],['سامسونگ گلکسي ای ۵۶','Samsung Galaxy A56'],
    ['مک‌بوک ایر','macbook air'],['هندزفری','هدفون'],['هواووی','huawei'],['آنر','honor'],
    ['شیائومی ردمی نوت ۱۴ پلاس','Xiaomi Redmi Note14 Plus'],['ایکس ۶','X6'],['اس۲۶','S26'],
    ['ایر پاد پرو مکس','AirPods Pro Max'],['پاور بانک','powerbank'],['واچ','watch'],
] as [$a,$b]) { check(Normalizer::search($a),Normalizer::search($b)); }
check(Normalizer::fa('Galaxy ٢5'),'Galaxy ۲۵');
check(Normalizer::short_name('گوشی موبایل اپل مدل iPhone 17 Pro دو سیم کارت ظرفیت ۲۵۶ گیگابایت'),'آیفون ۱۷ پرو');
check(Normalizer::capacities('۱ ترابایت، ٢٥٦ GB، 1TB'),[1024,256]);
check(Normalizer::capacities('۸ گیگابایت'),[8]);
check(Normalizer::capacities('مدل 2025 با حافظه 256 گیگابایت'),[256]);
check(Normalizer::capacities('نسخه 2025'),[]);

class WC_Product_Attribute {
    public function __construct(private string $key) {}
    public function get_name(){ return $this->key; }
    public function get_visible(){ return true; }
}
class WC_Product {
    public array $values = ['pa_disk'=>'۲۵۶ گیگابایت','رم'=>'۸ گیگ','رنگ'=>'مشکی، طلایی','وزن'=>'۱۷۰ گرم'];
    public function __construct(public int $id,public float $price,public bool $stock=true,public string $type='simple') {}
    public function is_type($type){ return $type === $this->type; }
    public array $metadata = [];
    public function get_status(){ return 'publish'; }
    public function get_catalog_visibility(){ return 'visible'; }
    public function get_category_ids(){ return []; }
    public function get_id(){ return $this->id; }
    public function get_parent_id(){ return 1; }
    public function is_in_stock(){ return $this->stock; }
    public function get_regular_price(){ return $this->price; }
    public function get_price(){ return $this->price; }
    public function is_purchasable(){ return true; }
    public function get_children(){ return []; }
    public function get_variation_prices($display){ return ['price'=>[2=>100,3=>230,4=>280]]; }
    public function get_attributes(){ return array_map(fn($key)=>new WC_Product_Attribute($key),array_keys($this->values)); }
    public function get_attribute($key){ return $this->values[$key]; }
    public function get_meta($key){ return $this->metadata[$key] ?? ($key === '_jaam_custom_specs' ? [['group'=>'باتری','title'=>'توان','value'=>'۳۰ وات']] : ''); }
    public function get_name(){ return 'گوشی موبایل Apple iPhone17 Pro'; }
    public function get_sku(){ return 'ABC123'; }
    public function get_image_id(){ return 88; }
    public function get_slug(){ return 'test'; }
    public function get_permalink(){ return '/test'; }
}
function get_option($key){return false;}
function jaam_settings($s){ return ['brand'=>'auto','storage'=>'pa_disk','ram'=>'auto','color'=>'auto','groups'=>[
    ['title'=>'حافظه','attributes'=>['pa_disk','pa_قابلیت-شارژ','pa_second']],['title'=>'خالی','attributes'=>[]]]]; }
function get_woocommerce_currency(){ return $GLOBALS['currency']; }
function get_post_meta($id,$key,$single){ return $GLOBALS['meta'][$id][$key] ?? ''; }
function update_post_meta($id,$key,$value){ $GLOBALS['meta'][$id][$key] = $value; }
function wc_get_product($id){ return $GLOBALS['products'][$id]; }
function wc_attribute_label($name,$product){ return $name; }
function get_post_status($id){ return 'publish'; }
function get_the_terms($id,$name){ return $GLOBALS['terms'][$name] ?? false; }
function taxonomy_exists($name){ return isset($GLOBALS['terms'][$name]); }
function wp_get_attachment_image_url($id,$size){ return '/image.jpg'; }
function wp_strip_all_tags($s){ return strip_tags($s); }
function wp_slash($s){ return $s; }
function clean_post_cache($id){}
function sanitize_title($name){ return $name; }
function sanitize_text_field($text){ return trim($text); }
function wp_html_excerpt($s,$max,$suffix){ return $s; }
$currency = 'IRR';
$products = [1=>new WC_Product(1,0,true,'variable'),2=>new WC_Product(2,100,false,'variation'),
    3=>new WC_Product(3,230,true,'variation'),4=>new WC_Product(4,280,true,'variation')];
check(ProductAdapter::offer($products[1])['price'],23);
check(ProductAdapter::offer($products[2])['mode'],'unavailable');
check(ProductAdapter::offer(new WC_Product(5,0))['mode'],'inquiry');
$currency = 'IRT';
check(ProductAdapter::offer($products[1])['price'],230);
$meta[1]['_jaam_price_mode'] = 'inquiry';
check(ProductAdapter::offer($products[3])['canOrder'],false);
check(ProductAdapter::offer($products[1])['price'],0);
$meta[1]['_jaam_price_mode'] = 'auto';
$card = ProductAdapter::card($products[1]);
check($card['brand'],'اپل');
$brandFixture = clone $products[1];
foreach (['MacBook Air'=>'اپل','iPhone17'=>'اپل','Galaxy S26'=>'سامسونگ'] as $name=>$expected) {
    $named = new class(8,100) extends WC_Product {
        public string $name;
        public function get_name(){ return $this->name; }
    };
    $named->name=$name;
    check(ProductAdapter::card($named)['brand'],$expected);
}
foreach (['آیفون | Apple'=>'اپل','Galaxy / Samsung'=>'سامسونگ','Apple Tree'=>'Apple Tree','نوآور | Nova'=>'نوآور | Nova'] as $label=>$expected) {
    $brandFixture->values['برند']=$label;
    check(ProductAdapter::card($brandFixture)['brand'],$expected);
    $terms['product_brand']=[(object)['name'=>$label]];
    $brandFixture->values['برند']='ignored';
    check(ProductAdapter::card($brandFixture)['brand'],$expected);
    unset($terms);
}
$brandFixture->values['برند']='Attribute';
check(ProductAdapter::card($brandFixture)['brand'],'Attribute');
$terms['product_brand']=[(object)['name'=>'Taxonomy']];
check(ProductAdapter::card($brandFixture)['brand'],'Taxonomy');
$brandFixture->metadata['_jaam_manual_brand']='Manual';
check(ProductAdapter::card($brandFixture)['brand'],'Manual');
unset($terms);
check($card['storage_gb'],[256]);
check($card['ram_gb'],[8]);
check(count($card['colors']),2);
$shadeFixture = clone $products[1];
$shadeFixture->values['رنگ'] = 'آبی تیره، تیره';
$shadeColors = AttributeMapper::read($shadeFixture)['colors'];
check($shadeColors[0]['color'],'#89bde5');
check($shadeColors[1]['color'],'#455269');
check(isset($card['groups']['خالی']),false);
check($card['groups']['سایر مشخصات']['وزن'],'۱۷۰ گرم');
check($card['groups']['باتری']['توان'],'۳۰ وات');
// Persian percent-encoded taxonomy slugs match UTF-8 group definitions in configured order.
$orderedFixture = new WC_Product(9, 100);
$orderedFixture->values = [
    'pa_second' => 'مقدار دوم',
    'pa_%d9%82%d8%a7%d8%a8%d9%84%db%8c%d8%aa-%d8%b4%d8%a7%d8%b1%da%98' => 'شارژ سریع',
    'pa_disk' => '۱۲۸ گیگ',
];
$orderedFixture->metadata = ['_jaam_custom_specs' => []];
$orderedGroups = AttributeMapper::read($orderedFixture)['groups'];
check(array_keys($orderedGroups['حافظه']), ['pa_disk', 'pa_%d9%82%d8%a7%d8%a8%d9%84%db%8c%d8%aa-%d8%b4%d8%a7%d8%b1%da%98', 'pa_second']);
check(count($card['summary']) <= 6,true);
function get_post_field($field,$id){return '';}
function wp_generate_uuid4(){return 'version';}
function update_option(...$args){}
$wpdb = new class {
    public $prefix = '';
    public $hash = null;
    public $writes = 0;
    function prepare($sql,...$args){return $sql;}
    function get_var($sql){return $this->hash;}
    function delete(...$args){return 0;}
    function query($sql){return 1;}
    function replace($table,$row){$this->hash=$row['fingerprint'];return ++$this->writes;}
};
foreach (['broken',42,new stdClass(),[[],false,['title'=>[]],['title'=>'bad','value'=>[], 'group'=>'']]] as $bad) {
    $products[1]->metadata = array_fill_keys(['_jaam_custom_specs','_jaam_colors','_jaam_caption','_jaam_in_box','_jaam_short_name','_jaam_warranty'],$bad);
    $badCard = ProductAdapter::card($products[1]);
    check(isset($badCard['groups']['باتری']),false);
    check(count($badCard['colors']),2);
    ProductIndex::sync(1);
}
$products[1]->metadata = [];
ProductIndex::sync(1);
$writes = $wpdb->writes;
ProductIndex::sync(1);
check($wpdb->writes,$writes);
check($meta[1]['_jaam_can_order'],'1');
check($meta[1]['_jaam_price'],'230');
check(str_contains($meta[1]['_jaam_search_index'],'iphone 17 pro'),true);
check(str_contains($meta[1]['_jaam_search_index'],'abc 123'),true);
$products[3]->stock = false;
ProductIndex::sync(1);
check($meta[1]['_jaam_price'],'280');
$parse = new ReflectionMethod(CollectionQuery::class,'params');
$p = $parse->invoke(null,['q'=>'ایفون۱۷','min'=>'۵۰٬۰۰۰','storage'=>'۱ ترابایت','limit'=>999,'sort'=>'unknown']);
check($p['min'],50000);
$badRange = $parse->invoke(null, ['min'=>'12oops','max'=>'1e8','page'=>'4.5']);
check([$badRange['min'],$badRange['max'],$badRange['page']], [0,0,1]);
$category = new ReflectionMethod(CollectionQuery::class, 'category');
check($category->invoke(null,'۱۲٣')['terms'], [123]);
check($p['storage'],1024);
check($p['limit'],24);
check($p['sort'],'default');
check($p['q'],'iphone 17');
echo "$checks checks passed\n";

// Exercise the actual WHERE and ORDER BY fragments on an in-memory fixture.
class WP_Query {
    public function __construct(private array $filters) {}
    public function get($key){ return $key === 'jaam_filters' ? $this->filters : false; }
}
if (class_exists('SQLite3')) {
    $db = new SQLite3(':memory:');
    $db->enableExceptions(true);
    $db->exec('CREATE TABLE posts(ID INTEGER PRIMARY KEY,post_date INTEGER);
        CREATE TABLE jaam_catalog(post_id INTEGER PRIMARY KEY,brand TEXT,brand_key INTEGER,price INTEGER,can_order INTEGER,available INTEGER,rank_score INTEGER);
        CREATE TABLE jaam_tokens(post_id INTEGER,token TEXT,PRIMARY KEY(token,post_id));
        CREATE TABLE jaam_capacities(post_id INTEGER,kind TEXT,gb INTEGER,PRIMARY KEY(kind,gb,post_id))');
    $wpdb = new class {
        public $posts = 'posts';
        public $prefix = '';
        function esc_like($s){ return $s; }
        function prepare($format,...$values){
            return preg_replace_callback('/%[sdi]/',static function ($match) use (&$values) {
                $value = array_shift($values);
                if ($match[0] === '%i') { return '`'.str_replace('`','``',$value).'`'; }
                return $match[0] === '%d' ? (string)(int)$value : "'".SQLite3::escapeString((string)$value)."'";
            },$format);
        }
    };
    foreach ([
        [1,'iphone 17 pro','اپل','256,512,1024',8,100,1,7],
        [2,'iphone 17','اپل','128',6,0,1,3],
        [3,'galaxy s 56','سامسونگ','256',8,200,1,6],
        [4,'galaxy a 56','سامسونگ','256',12,150,1,7],
        [5,'iphone 17 air','اپل','256',8,0,0,1],
    ] as [$id,$search_index,$brand,$storage,$ram,$price,$available,$rank]) {
        $db->exec("INSERT INTO posts VALUES ($id,$id)");
        $can_order = (int)($price > 0 && $available > 0);
        $brandKey = JaamStore\Catalog\IndexStore::brand_key($brand);
        $db->exec("INSERT INTO jaam_catalog VALUES ($id,'$brand',$brandKey,$price,$can_order,$available,$rank)");
        foreach (JaamStore\Catalog\IndexStore::tokens($search_index) as $token) {
            $db->exec("INSERT INTO jaam_tokens VALUES ($id,'$token')");
        }
        foreach (explode(',',$storage) as $gb) { $db->exec("INSERT INTO jaam_capacities VALUES ($id,'storage',$gb)"); }
        $db->exec("INSERT INTO jaam_capacities VALUES ($id,'ram',$ram)");
    }
    $results = static function ($filters) use ($db,$parse) {
        $query = new WP_Query($parse->invoke(null,$filters));
        $sql = CollectionQuery::clauses(['join'=>'','where'=>''],$query);
        $rows = $db->query("SELECT posts.ID FROM posts {$sql['join']} WHERE 1=1 {$sql['where']} ORDER BY {$sql['orderby']}");
        $ids = [];
        while ($row = $rows->fetchArray(SQLITE3_NUM)) { $ids[] = $row[0]; }
        return $ids;
    };
    check($results([]),[4,1,3,2,5]);
    check($results(['sort'=>'new']),[4,3,1,2,5]);
    check($results(['sort'=>'cheap']),[1,4,3,2,5]);
    check($results(['sort'=>'expensive']),[3,4,1,2,5]);
    check($results(['q'=>'گلکسی ای ۵۶']),[4]);
    check($results(['q'=>'آیفون ۱۷','available'=>'1','brand'=>'اپل','storage'=>512,'ram'=>8,'min'=>99,'max'=>100]),[1]);
    check($results(['available'=>'1']),[4,1,3]);
    check($results(['max'=>99]),[]);
    check($results(['storage'=>25]),[]);
    check($results(['storage'=>'۱ ترابایت']),[1]);
    check($results(['storage'=>256,'ram'=>'۸']),[1,3,5]);
    check($results(['q'=>'iphone17','sort'=>'new']),[1,2,5]);
    check($results(['q'=>'iph']),[1,2,5]);
    check($results(['q'=>'phone']),[]);
    echo "$checks checks including SQL passed\n";
}
