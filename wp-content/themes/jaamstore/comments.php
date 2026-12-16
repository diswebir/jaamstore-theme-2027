<?php if(post_password_required())return; ?>
<section id="comments" class="journal-comments">
<?php if(have_comments()): ?>
<h2>دیدگاه‌ها</h2>
<ol><?php wp_list_comments(['style'=>'ol','avatar_size'=>40,'short_ping'=>true]); ?></ol>
<?php the_comments_pagination(); endif;
if(comments_open())comment_form(['title_reply'=>'دیدگاه شما','label_submit'=>'ارسال دیدگاه','class_submit'=>'button yellow']); ?>
</section>
