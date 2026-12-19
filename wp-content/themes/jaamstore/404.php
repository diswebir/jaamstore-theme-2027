<?php
status_header( 404 );
nocache_headers();
get_header(); ?>
<main class="wrap inner-page" id="main">
<?php
get_template_part(
	'template-parts/ui/empty-state',
	null,
	array(
		'icon'  => 'search-x',
		'title' => __( 'صفحه پیدا نشد', 'jaamstore' ),
		'label' => __( 'بازگشت به خانه', 'jaamstore' ),
		'url'   => home_url( '/' ),
	)
);
?>
</main>
<?php get_footer(); ?>
