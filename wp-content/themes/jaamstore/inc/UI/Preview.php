<?php
namespace JaamStore\UI;

final class Preview
{
    public static function boot(): void
    {
        add_action('template_redirect', static function (): void {
            if (!isset($_POST['jaam_preview']) || !current_user_can('manage_options')) return;
            if (!is_string($_POST['jaam_preview']) || !wp_verify_nonce($_POST['jaam_preview'], 'jaam_preview')) return;
            nocache_headers();
            header('X-Robots-Tag: noindex, nofollow');
            add_filter('pre_get_document_title', static fn() => 'راهنمای اجزای جم استور');
            wp_enqueue_style('jaam-guide', get_theme_file_uri('assets/css/guide.css'), ['jaam-classic'],
                \JaamStore\Setup\Enqueue::version('assets/css/guide.css'));
            get_template_part('template-parts/ui/guide');
            exit;
        }, 0);
    }
}
