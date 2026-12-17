<?php
declare(strict_types=1);
// CLI-only rendering harness. No database, no imports, no live WooCommerce requests.
namespace JaamStore\Catalog {
    if (PHP_SAPI !== 'cli' || defined('ABSPATH')) exit;
    final class ProductAdapter {
        static function read($item) {
            $id=$item->get_id();
            return ['id'=>$id,'name'=>'مدل '.$id,'url'=>'/item/'.$id,'image'=>'/assets/images/store/air.webp',
                'fallback'=>'/assets/images/fallbacks/category-tech.png','canOrder'=>$id>2,'price'=>12340000,'regular'=>$id===3?13500000:0,
                'status'=>$id===1?'ناموجود':'استعلام قیمت','caption'=>'۲۵۶ گیگابایت','gallery'=>[2],
                'colors'=>array_fill_keys(['مشکی','قرمز','آبی','سبز','بنفش','سفید'],'#336699')];
        }
    }
}
namespace {
    use JaamStore\{Admin\Schema,Catalog\Storefront,Catalog\ProductAdapter};
    const THEME = __DIR__.'/../wp-content/themes/jaamstore/';
    spl_autoload_register(static function($class){
        if (str_starts_with($class,'JaamStore\\')) require THEME.'inc/'.str_replace('\\','/',substr($class,10)).'.php';
    });
    function check($value,$label){if (!$value) throw new RuntimeException($label);}
    function get_template_part($name,$variant=null,$args=[]){require THEME.$name.'.php';}
    function get_theme_file_uri($path){return '/'.$path;}
    function is_admin(){return true;}
    function get_option($name,$default=null){return $GLOBALS['config'][$name] ?? $default;}
    function get_header(){}
    function get_footer(){}
    function wp_parse_url($s,$part){return parse_url($s,$part);}
    function sanitize_hex_color($v){return preg_match('/^#[0-9a-f]{6}$/i',$v)?$v:'';}
    function sanitize_html_class($v){return $v;}
    function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES);}
    function esc_url($s){return esc_html($s);}
    function esc_attr($s){return esc_html($s);}
    function wp_json_encode($value,$flags=0){return json_encode($value,$flags);}
    function get_terms($args){return [];}
    function is_wp_error($v){return false;}
    function jaam_page_url($key){return '/'.$key;}
    function post_password_required($id){return false;}
    function get_posts($args){return [];}
    function get_woocommerce_currency(){return 'IRR';}
    function wp_get_attachment_image_url($id,$size){return '/assets/images/store/'.($id===1?'air':'phones').'.webp';}
    function checked($a,$b){if ($a==$b) echo 'checked';}
    function the_content(){echo '<p>محتوای کلاسیک</p>';}
    function wp_link_pages(){}
    function taxonomy_exists($value){return $value==='pa_type';}
    function absint($v){return abs((int)$v);}
    final class Item {
        public function __construct(private int $id){}
        function get_id(){return $this->id;}
        function get_status(){return $this->id===9?'draft':'publish';}
        function get_type(){return 'simple';}
        function is_purchasable(){return true;}
        function is_type($type){return $type==='simple';}
        function get_regular_price(){return 13500000;}
        function is_on_sale(){return $this->id===3;}
        function add_to_cart_url(){return '/?add-to-cart='.$this->id;}
    }
    function wc_get_products($args){return !empty($args['featured'])?array_map(fn($id)=>new Item($id),range(1,9)):[];}
    $config=['jaam_shop'=>['facets'=>[['attribute'=>'pa_type'],['attribute'=>'post_tag']]],'jaam_home'=>['second'=>['title'=>'مخفی','source'=>'manual','products'=>[]]]];
    check(Storefront::limit()===24,'shop default');
    check(Storefront::tax(['attr_pa_type'=>'8','attr_post_tag'=>'4'])===[['taxonomy'=>'pa_type','field'=>'term_id','terms'=>[8]]],'taxonomy allow list');
    ob_start();
    require THEME.'front-page.php';
    $html=ob_get_clean();
    check(substr_count($html,' data-slide ')===4,'slides');
    check(substr_count($html,'class="product-card"')===8,'draft or empty rail');
    check(substr_count($html,'class="rail-arrows"')===1,'rail controls');
    check(str_contains($html,'+۲') && substr_count($html,'<span title=')===32,'swatches');
    check(str_contains($html,'۱٬۲۳۴٬۰۰۰') && substr_count($html,'<del>')===1,'discount and IRR');
    check(str_contains($html,'استعلام قیمت') && str_contains($html,'ناموجود'),'statuses');
    check(!str_contains($html,'mag-tease') && str_contains($html,'benefits'),'empty journal');
    ob_start();
    get_template_part('template-parts/catalog/filters',null,['params'=>[],'base'=>'/shop','choices'=>['ram'=>[8=>'۸']], 'labels'=>Storefront::FILTERS]);
    get_template_part('template-parts/catalog/gallery',null,['featured'=>1,'data'=>ProductAdapter::read(new Item(3))]);
    get_template_part('template-parts/catalog/specs',null,['name'=>'محصول','groups'=>['گروه'=>['رم'=>'۸']],'about'=>['warranty'=>'گارانتی تست']]);
    $extra=ob_get_clean();
    check(substr_count($extra,'data-thumb=')===4,'synced gallery');
    check(str_contains($extra,'گارانتی تست'),'warranty');
    echo in_array('--html',$argv,true)?$html.'<div class="wrap">'.$extra.'</div>':"Storefront PHP: home, cards, prices, gallery, specs and taxonomy allowlist OK.\n";
}
