<?php
declare(strict_types=1);
namespace JaamStore\Admin\MetaBoxes;

/** Define journal overrides and estimate reading duration. */
final class ArticleMetaBox {

    /**
     * Describe editor fields, choices and defaults.
     *
     * @return array<string,mixed>
     */
    public static function fields(): array {
        return array(
            'is_featured_post' => array(
                'label' => __( 'مقاله ویژه مجله', 'jaamstore' ),
                'type'  => 'toggle',
            ),
            'menu_short_title' => array( 'label' => __( 'عنوان کوتاه در مگامنو', 'jaamstore' ) ),
            'reading_time'     => array(
                'label' => __( 'زمان مطالعه (دقیقه) • خالی برای محاسبه خودکار', 'jaamstore' ),
                'type'  => 'number',
            ),
            'enable_toc'       => array(
                'label'   => __( 'فهرست مطالب خودکار', 'jaamstore' ),
                'type'    => 'toggle',
                'initial' => true,
            ),
        );
    }

    /** Use a manual duration when present, otherwise estimate from article text. */
    public static function minutes( int $id ): int {
        $manual = absint( \JaamStore\Meta::text( get_post_meta( $id, '_jaam_reading_time', true ) ) );
        $text   = wp_strip_all_tags( get_post_field( 'post_content', $id ) );
        return $manual ?:
            max( 1, (int) ceil( count( preg_split( '/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY ) ) / 200 ) );
        }
}
