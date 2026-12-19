<?php
/** Run last on the disposable WP 7.2 site with the official Elementor plugin active. */
if (!defined('WP_CLI') || !WP_CLI || getenv('JAAM_DISPOSABLE')!=='1' || DB_NAME!=='jaam_tests' || !current_user_can('manage_options') || !defined('ELEMENTOR_VERSION')) {
    throw new RuntimeException('Expected disposable Elementor installation');
}
$id=wp_insert_post(['post_type'=>'page','post_title'=>'Builder test','post_status'=>'publish','page_template'=>'page-templates/template-builder.php'],true);
if (is_wp_error($id)) throw new RuntimeException($id->get_error_message());
$widget=['id'=>'f01ba12','elType'=>'widget','widgetType'=>'heading','settings'=>['title'=>'JaamElementorHeading'],'elements'=>[]];
$data=[['id'=>'af12345','elType'=>'container','settings'=>[],'elements'=>[$widget]]];
update_post_meta($id,'_elementor_edit_mode','builder');
update_post_meta($id,'_elementor_template_type','wp-page');
update_post_meta($id,'_elementor_version',ELEMENTOR_VERSION);
update_post_meta($id,'_elementor_data',wp_slash(wp_json_encode($data)));
update_option('page_on_front',$id);
update_option('show_on_front','page');
if (use_block_editor_for_post_type('page')) throw new RuntimeException('Classic editor required');
echo '::notice::Elementor '.ELEMENTOR_VERSION." active, static front page configured\n";
