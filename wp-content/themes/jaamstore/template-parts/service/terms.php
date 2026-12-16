<?php
$notice = JaamStore\Meta::page('terms_notice');
$clauses = JaamStore\Meta::rows(get_post_meta(get_the_ID(),'_jaam_clauses',true),['title', 'body']) ?: [];
$clauses=array_values(array_filter($clauses,static fn($item)=>trim($item['title'])!=='' && trim($item['body'])!==''));
if ($notice) : ?>
    <div class="notice"><?php echo JaamStore\UI\Icons::get('shield-check'),esc_html($notice); ?></div>
<?php endif;
if (!$clauses) {
    $parts = preg_split('~<h[23]\b[^>]*>(.*?)</h[23]>~is',get_the_content(),-1,PREG_SPLIT_DELIM_CAPTURE);
    if (!is_array($parts) || count($parts) === 1) { the_content(); return; }
    echo wp_kses_post(wpautop($parts[0]));
    for ($i=1; $i<count($parts); $i+=2) {
        $clauses[] = ['title'=>wp_strip_all_tags($parts[$i]),'body'=>$parts[$i+1]];
    }
}
?>
<div class="faq-list jaam-entry">
    <?php foreach ($clauses as $index=>$clause) : ?>
        <details <?php if ($index === 0) { echo 'open'; } ?>>
            <summary><?php echo esc_html($clause['title']); ?></summary>
            <?php echo wp_kses_post(wpautop($clause['body'])); ?>
        </details>
    <?php endforeach; ?>
</div>
