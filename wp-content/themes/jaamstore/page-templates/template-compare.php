<?php
/* Template Name: مقایسه پیشرفته محصولات */
use JaamStore\UI\Icons;
get_header(); ?>
<main class="wrap inner-page comparison-page" id="main">
	<?php get_template_part( 'template-parts/ui/crumbs' ); ?>
	<div class="page-head">
		<div>
			<h1><?php the_title(); ?></h1>
			<p><?php esc_html_e( 'حداکثر ۴ محصول را انتخاب کنید و مشخصات آن‌ها را کنار هم ببینید.', 'jaamstore' ); ?></p>
		</div>
	</div>
	<div id="comparison" aria-live="polite">
		<div class="compare-loading" role="status">
			<div class="compare-spinner" aria-hidden="true">
				<span></span>
				<?php echo wp_kses( Icons::get( 'arrow-right-left', 22 ), Icons::allowed() ); ?>
			</div>
			<strong><?php esc_html_e( 'در حال آماده‌سازی مقایسه هوشمند…', 'jaamstore' ); ?></strong>
			<small><?php esc_html_e( 'لطفاً چند لحظه صبر کنید تا مشخصات محصولات بررسی شود.', 'jaamstore' ); ?></small>
		</div>
	</div>
	<dialog class="modal compare-picker" id="picker" aria-label="<?php esc_attr_e( 'انتخاب محصول', 'jaamstore' ); ?>">
		<div class="modal-inside">
			<div class="modal-title">
				<h2><?php esc_html_e( 'انتخاب محصول', 'jaamstore' ); ?></h2>
				<button type="button" class="icon-button" data-modal-close aria-label="<?php esc_attr_e( 'بستن', 'jaamstore' ); ?>"><?php echo wp_kses( Icons::get( 'x', 20 ), Icons::allowed() ); ?></button>
			</div>
			<div class="picker-form">
				<label class="input-search">
					<?php echo wp_kses( Icons::get( 'search', 18 ), Icons::allowed() ); ?>
					<input aria-label="<?php esc_attr_e( 'جستجوی محصول', 'jaamstore' ); ?>" data-initial-focus placeholder="<?php esc_attr_e( 'جستجوی محصول', 'jaamstore' ); ?>" maxlength="120" type="search">
				</label>
				<select aria-label="<?php esc_attr_e( 'دسته', 'jaamstore' ); ?>">
					<option value=""><?php echo esc_html( jaam_label( 'general', 'categories' ) ); ?></option>
					<?php
					$terms = get_terms(
						array(
							'taxonomy'   => 'product_cat',
							'parent'     => 0,
							'hide_empty' => false,
						)
					);
					if ( is_array( $terms ) ) {
						foreach ( $terms as $term ) :
							?>
						<option value="<?php echo (int) $term->term_id; ?>"><?php echo esc_html( $term->name ); ?></option>
							<?php
						endforeach;
					}
					?>
				</select>
			</div>
			<div class="picker-items" aria-live="polite"></div>
			<div class="picker-end"></div>
		</div>
	</dialog>
	<div data-suggestions hidden>
	<?php
	get_template_part(
		'template-parts/catalog/product-rail',
		null,
		array(
			'title'    => esc_html( jaam_label( 'catalog', 'compare' ) ),
			'category' => 0,
			'source'   => 'latest',
			'count'    => 8,
		)
	);
	?>
	</div>
</main><?php get_footer(); ?>
