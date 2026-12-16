<?php
declare(strict_types=1);
namespace JaamStore\Catalog;
use JaamStore\Bootstrap;

final class Storefront
{
    public const SORT = ['default'=>'پیشنهادی','new'=>'جدیدترین','cheap'=>'ارزان‌ترین','expensive'=>'گران‌ترین'];
    public const FILTERS = ['brand'=>'برند','storage'=>'حافظه داخلی','ram'=>'رم'];

    public static function limit(): int
    {
        return min(100,max(1,(int)(Bootstrap::settings('shop')['per_page'] ?? 24)));
    }

    public static function attributes(): array
    {
        $out = [];
        foreach (Bootstrap::settings('shop')['facets'] ?? [] as $row) {
            $name = $row['attribute'] ?? '';
            if (str_starts_with($name,'pa_') && taxonomy_exists($name)) $out['attr_'.$name]=$name;
        }
        return $out;
    }

    public static function tax(array $params): array
    {
        $tax = [];
        foreach (self::attributes() as $key=>$name) {
            if (!empty($params[$key]) && is_scalar($params[$key])) {
                $tax[] = ['taxonomy'=>$name,'field'=>'term_id','terms'=>[absint($params[$key])]];
            }
        }
        return $tax;
    }

    public static function params(bool $daily=false): array
    {
        $allowed = ['q','brand','sort'];
        if (!$daily) $allowed = array_merge($allowed,['view','available','min','max','storage','ram','category'],array_keys(self::attributes()));
        $out = [];
        foreach ($allowed as $key) {
            if (!isset($_GET[$key]) || !is_string($_GET[$key])) continue;
            $value = sanitize_text_field(wp_unslash($_GET[$key]));
            if ($value !== '') $out[$key]=$value;
        }
        return $out;
    }

    public static function url(string $base,array $params): string
    {
        return add_query_arg(array_map('rawurlencode',array_map('strval',$params)),$base);
    }

    public static function hidden(string $base,array $values): void
    {
        parse_str((string)wp_parse_url($base,PHP_URL_QUERY),$query);
        foreach ($query+$values as $key=>$value) {
            if (is_scalar($value)) echo '<input type="hidden" name="',esc_attr($key),'" value="',esc_attr($value),'">';
        }
    }

    public static function pages(string $base,array $params,int $page,int $total,string $key='paged'): void
    {
        if ($total<2) return;
        $links = paginate_links(['base'=>str_replace('999999999','%#%',self::url($base,[$key=>999999999]+$params)),
            'format'=>'','current'=>$page,'total'=>$total,'type'=>'array','prev_text'=>'قبلی','next_text'=>'بعدی']);
        echo '<nav class="pages-links" aria-label="صفحه‌بندی">';
        foreach ($links ?: [] as $link) echo wp_kses_post(preg_replace_callback('/>([0-9]+)</',static fn($m)=>'>'.Normalizer::fa($m[1]).'<',$link));
        echo '</nav>';
    }

    public static function phone(): string
    {
        $contact = Bootstrap::settings('contact');
        return preg_replace('/[^0-9+]/','',Normalizer::digits($contact['mobile'] ?: $contact['phone']));
    }
}
