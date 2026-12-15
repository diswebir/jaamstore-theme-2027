<?php
namespace JaamStore\Admin\MetaBoxes;

final class ArticleMetaBox {
    public static function fields(): array {
        return [
            'is_featured_post'=>['مقاله ویژه مجله','toggle'], 'menu_short_title'=>['عنوان کوتاه در مگامنو'],
            'reading_time'=>['زمان مطالعه (دقیقه) • خالی برای محاسبه خودکار','number'], 'enable_toc'=>['فهرست مطالب خودکار','toggle',true],
        ];
    }

    public static function minutes(int $id): int {
        $manual = (int)get_post_meta($id,'_jaam_reading_time',true);
        $text = wp_strip_all_tags(get_post_field('post_content',$id));
        return $manual ?: max(1,(int)ceil(count(preg_split('/\s+/u',$text,-1,PREG_SPLIT_NO_EMPTY))/200));
    }
}
