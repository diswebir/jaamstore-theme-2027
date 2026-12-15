<div class="page-head">
    <div>
        <h1><?php echo esc_html($args['title'] ?? get_the_title()); ?></h1>
        <?php if (!empty($args['description'])) : ?>
            <p><?php echo esc_html($args['description']); ?></p>
        <?php endif; ?>
    </div>
    <?php if (($args['actions'] ?? null) instanceof Closure) { $args['actions'](); } ?>
</div>
