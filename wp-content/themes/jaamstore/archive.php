<?php
if ( is_category() || is_tag() || is_author() || is_date() || is_post_type_archive( 'post' ) ) {
	get_template_part( 'template-parts/magazine/archive' );
} else {
	get_template_part( 'index' );
}
