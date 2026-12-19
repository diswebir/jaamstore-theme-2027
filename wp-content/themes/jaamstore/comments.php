<?php
use JaamStore\UI\{Icons, Jalali};
// Standard WordPress comments with the Jaam reading typography. Flat list —
// the magazine is read, not debated in threads.
if (post_password_required()) {
    return;
}
$comments = get_comments(['post_id' => get_the_ID(), 'status' => 'approve']);
?>
<div id="comments" class="comments-area">
    <?php if ($comments): ?>
        <h2 class="comments-title"><?php echo Icons::get('info', 20), esc_html(count($comments) === 1 ? '۱ دیدگاه' : \JaamStore\Catalog\Normalizer::fa(count($comments)) . ' دیدگاه'); ?></h2>
        <ol class="comment-list">
            <?php foreach ($comments as $comment): ?>
                <li <?php comment_class('comment-body', $comment); ?> id="comment-<?php echo (int) $comment->comment_ID; ?>">
                    <div class="comment-meta">
                        <b class="comment-author"><?php echo esc_html($comment->comment_author ?: 'مهمان'); ?></b>
                        <time datetime="<?php echo esc_attr($comment->comment_date_gmt); ?>">
                            <?php echo esc_html(Jalali::date((int) strtotime($comment->comment_date_gmt))); ?>
                        </time>
                    </div>
                    <div class="comment-content"><?php echo wp_kses_post($comment->comment_content); ?></div>
                </li>
            <?php endforeach; ?>
        </ol>
    <?php endif; ?>
    <?php
    comment_form([
        'title_reply' => 'دیدگاه خود را بنویسید',
        'title_reply_before' => '<div id="respond" class="comment-respond"><h3 id="reply-title" class="comment-reply-title">',
        'title_reply_after' => '</h3>',
        'comment_notes_before' => '<p class="comment-notes">نشانی ایمیل شما منتشر نخواهد شد. بخش‌های موردنیاز علامت‌گذاری شده‌اند.</p>',
        'label_submit' => 'ثبت دیدگاه',
        'class_submit' => 'button yellow',
        'cancel_reply_link' => 'لغو پاسخ',
        'format' => 'html5',
    ]);
    ?>
</div>
