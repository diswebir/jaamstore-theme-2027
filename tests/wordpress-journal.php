<?php
/** After wordpress-integration.php on a disposable site only. */
use JaamStore\Magazine\{ContentParser, Journal};
use JaamStore\Admin\MetaBoxes\ArticleMetaBox;
use JaamStore\Admin\ThemeOptions\OptionsSchema;
if (!defined('ABSPATH') || getenv('JAAM_DISPOSABLE') !== '1' || !current_user_can('manage_options')) {
    throw new RuntimeException('Disposable administrator required');
}
$n = 0;
$assert = static function ($ok, $name) use (&$n) {
    if (!$ok) {
        throw new RuntimeException($name);
    }
    $n++;
};
$assert(Journal::date('2025-03-21') === '۱ فروردین ۱۴۰۴', 'Nowruz');
$assert(Journal::date('2025-03-20') === '۳۰ اسفند ۱۴۰۳', 'leap day');
$sample =
    '<h2 id="anchor">عنوان <b>اول</b></h2><h3>دوم &amp; سوم</h3><h2 id="dup">چهارم</h2><h3 id="dup">پنجم</h3><p id="jaam-heading-1">متن</p><h4>خارج</h4>';
$parsed = ContentParser::parse($sample);
$links = array_column($parsed['toc'], 'id');
$assert(count(array_unique($links)) === 4 && !in_array('jaam-heading-1', $links, true), 'unique IDs');
$assert(
    $links[0] === 'anchor' && $parsed['toc'][0]['title'] === 'عنوان اول',
    'existing anchor and inline text',
);
$assert($parsed['toc'][1]['title'] === 'دوم & سوم', 'entity decoding');
$assert(ContentParser::parse($parsed['html']) === $parsed, 'idempotent parsing');
$assert(!ContentParser::parse('<p>short</p><!-- <h2>fake</h2> -->')['toc'], 'short text');
$mappedPages = get_option('jaam_pages');
$old = get_option(OptionsSchema::KEY, []);
$settings = $old;
$settings['brand']['journal_subtitle'] = 'زیرعنوان آزمایشی';
$settings['contact']['address'] = 'نشانی آزمایشی';
$settings['contact']['phone'] = '02100000000';
update_option(OptionsSchema::KEY, $settings);
$topic = wp_insert_term('موضوع آزمایشی مجله', 'category')['term_id'];
$fixtures = [];
foreach (range(1, 5) as $i) {
    $fixtures[] = wp_insert_post([
        'post_status' => 'publish',
        'post_type' => 'post',
        'post_title' => 'آزمون مجله ' . $i . ($i===4?' دوربین':''),
        'post_content' =>
            $i === 1
                ? $sample . '<blockquote>نقل قول</blockquote><table><tr><td>مشخصه</td></tr></table>'
                : 'متن آزمایشی',
        'post_category' => [$topic],
        'comment_status' => 'open',
    ]);
}
$feature = $fixtures[0];
update_post_meta($feature, '_jaam_is_featured_post', 1);
$protected = wp_insert_post([
    'post_status' => 'publish',
    'post_type' => 'post',
    'post_title' => 'عنوان محافظت شده',
    'post_content' => 'محتوای خصوصی',
    'post_password' => 'fixture',
    'post_category' => [$topic],
]);
$render = static function ($name, $query) {
    global $post, $wp_query;
    query_posts($query);
    ob_start();
    try {
        include get_theme_file_path($name . '.php');
        return ob_get_contents();
    } finally {
        ob_end_clean();
        wp_reset_query();
    }
};
$journal = $render('page', 'page_id=' . $mappedPages['blog']);
$assert(str_contains($journal, 'زیرعنوان آزمایشی'), 'editable subtitle');
$assert(str_contains($journal, 'موضوع آزمایشی مجله'), 'topic strip');
$assert(substr_count($journal, 'article-card article-feature') === 1, 'featured card');
$assert(substr_count($journal, 'آزمون مجله 1</h2>') === 1, 'feature not duplicated');
$assert(!str_contains($journal, 'عنوان محافظت شده'), 'protected post excluded');
$size = get_option('posts_per_page');
update_option('posts_per_page', 2);
$_GET['journal_page'] = '2';
    $_SERVER["QUERY_STRING"] = http_build_query($_GET);
$second = $render('page', 'page_id=' . $mappedPages['blog']);
unset($_GET['journal_page']);
    $_SERVER["QUERY_STRING"] = http_build_query($_GET);
$assert(!str_contains($second, 'article-feature') && str_contains($second, 'journal_page=3'), 'pagination');
update_option('posts_per_page', $size);
$_GET['article_q'] = 'آزمون مجله 4 دوربین';
    $_SERVER["QUERY_STRING"] = http_build_query($_GET);
$search = $render('page', 'page_id=' . $mappedPages['blog']);
unset($_GET['article_q']);
    $_SERVER["QUERY_STRING"] = http_build_query($_GET);
$assert(
    substr_count($search, 'class="article-card"') === 1 &&
        str_contains($search, 'آزمون مجله 4 دوربین</h2>') &&
        !str_contains($search, 'article-feature'),
    'query and featured visibility',
);
$archive = $render('archive', 'cat=' . $topic);
$assert(str_contains($archive, 'class="article-grid"'), 'category archive');
$assert(ArticleMetaBox::minutes($feature) === 1, 'automatic minutes');
update_post_meta($feature, '_jaam_reading_time', '9');
$_SERVER['REMOTE_ADDR'] ??= '127.0.0.1';
add_filter('pre_wp_mail', '__return_true');
$comment = wp_handle_comment_submission(['comment_post_ID'=>$feature,'comment'=>'دیدگاه آزمایشی مجله']);
$assert($comment instanceof WP_Comment, 'standard comment submission');
$reply = wp_handle_comment_submission(['comment_post_ID'=>$feature,'comment_parent'=>$comment->comment_ID,'comment'=>'پاسخ آزمایشی مجله']);
$assert($reply instanceof WP_Comment && (int)$reply->comment_parent === (int)$comment->comment_ID, 'threaded reply');
remove_filter('pre_wp_mail', '__return_true');
$single = $render('single', 'p=' . $feature);
$assert(str_contains($single,'دیدگاه آزمایشی مجله') && str_contains($single,'پاسخ آزمایشی مجله'), 'render replies');
wp_update_post(['ID'=>$feature,'comment_status'=>'closed']);
$closed = $render('single','p='.$feature);
$assert(str_contains($closed,'دیدگاه آزمایشی مجله') && !str_contains($closed,'id="commentform"'), 'closed article keeps history only');
$assert(str_contains($single, '۹ دقیقه مطالعه'), 'manual minutes');
$assert(
    str_contains($single, 'class="toc-mobile"') && substr_count($single, 'href="#anchor"') === 2,
    'two TOCs',
);
$assert(str_contains($single, '<blockquote>') && str_contains($single, '<table>'), 'classic HTML');
$assert(str_contains($single, 'id="comments"'), 'comments');
$assert(substr_count($single, 'class="article-card"') === 3, 'related cap');
update_post_meta($feature, '_jaam_enable_toc', 0);
$assert(!str_contains($render('single', 'p=' . $feature), 'toc-mobile'), 'disabled TOC');
$assert(!str_contains($render('single', 'p=' . $fixtures[1]), 'toc-mobile'), 'empty TOC');
$assert(!str_contains($render('single', 'p=' . $protected), 'محتوای خصوصی'), 'password');
$service = static fn($key) => $render('page-templates/template-' . $key, 'page_id=' . $mappedPages[$key]);
$original = get_post_field('post_content', $mappedPages['faq']);
wp_update_post(['ID' => $mappedPages['faq'], 'post_content' => 'fallback-faq']);
update_post_meta($mappedPages['faq'], '_jaam_faq_sections', [
    ['title' => 'موضوع', 'questions' => [['title' => '', 'answer' => '']]],
]);
$assert(str_contains($service('faq'), 'fallback-faq'), 'invalid FAQ fallback');
update_post_meta($mappedPages['faq'], '_jaam_faq_sections', [
    [
        'title' => 'پرسش‌ها',
        'questions' => [
            ['title' => 'نحوه ارسال', 'answer' => 'پست پیشتاز'],
            ['title' => 'نحوه تحویل', 'answer' => 'حضوری'],
        ],
    ],
]);
$faq = $service('faq');
$assert(str_contains($faq, 'FAQPage') && !str_contains($faq, 'fallback-faq'), 'FAQ precedence');
$assert(
    str_contains($faq, 'service-navigation') && str_contains($faq, 'نیاز به راهنمایی دارید؟'),
    'shared layout',
);
$before = get_post_field('post_content', $mappedPages['terms']);
wp_update_post(['ID' => $mappedPages['terms'], 'post_content' => '<h2>ماده اول</h2>یک<h3>ماده دوم</h3>دو']);
update_post_meta($mappedPages['terms'], '_jaam_terms_notice', 'هشدار آزمایشی');
$terms = $service('terms');
$assert(substr_count($terms, '<details') === 2 && str_contains($terms, 'هشدار آزمایشی'), 'terms headings');
update_post_meta($mappedPages['licenses'], '_jaam_badges', [
    [
        'title' => 'نماد نمونه',
        'image' => '',
        'html' => '<script>bad()</script><a href="https://example.test">نماد</a>',
    ],
]);
$license = $service('licenses');
$assert(str_contains($license, 'نماد نمونه') && !str_contains($license, '<script>bad()'), 'badge safety');
update_post_meta(
    $mappedPages['contact'],
    '_jaam_map_embed',
    '<iframe src="https://maps.google.com/embed"></iframe>',
);
$contact = $service('contact');
$assert(
    str_contains($contact, 'نشانی آزمایشی') &&
        str_contains($contact, 'tel:02100000000') &&
        str_contains($contact, 'gear.webp'),
    'contact data',
);
$assert(str_contains($contact, 'maps.google.com/embed'), 'map');
update_post_meta(
    $mappedPages['contact'],
    '_jaam_map_embed',
    '<iframe src="https://example.test/embed"></iframe>',
);
$assert(!str_contains($service('contact'), '<iframe'), 'map allowlist');
update_post_meta($mappedPages['terms'], '_jaam_clauses', [
    ['title' => 'قانون انتخابی', 'body' => 'متن آزمایشی'],
]);
$manualTerms = $service('terms');
$assert(
    str_contains($manualTerms, 'قانون انتخابی') && !str_contains($manualTerms, 'ماده اول'),
    'manual terms precedence',
);
delete_post_meta($mappedPages['terms'], '_jaam_clauses');
$assert(str_contains($render('page', 'page_id=' . $mappedPages['terms']), 'classic-page'), 'ordinary page');
$missing = $render('404', 'p=9999999');
$assert(str_contains($missing, 'صفحه پیدا نشد') && str_contains($missing, 'بازگشت به خانه'), '404');
if (getenv('JAAM_NAV_HTML')) {
    file_put_contents(getenv('JAAM_NAV_HTML') . '.journal', $journal . $single . $faq);
}
foreach (array_merge($fixtures, [$protected]) as $fixture) {
    wp_delete_post($fixture, true);
}
wp_delete_term($topic, 'category');
foreach (
    ['faq' => 'faq_sections', 'contact' => 'map_embed', 'licenses' => 'badges', 'terms' => 'terms_notice']
    as $kind => $key
) {
    delete_post_meta($mappedPages[$kind], '_jaam_' . $key);
}
wp_update_post(['ID' => $mappedPages['faq'], 'post_content' => $original]);
wp_update_post(['ID' => $mappedPages['terms'], 'post_content' => $before]);
update_option(OptionsSchema::KEY, $old);
echo "$n journal checks passed\n";
