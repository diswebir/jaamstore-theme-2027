<?php
/** Two independent WP-CLI processes, one disposable MySQL database. Run last. */
use JaamStore\Admin\ThemeOptions\{AjaxHandlers, OptionsSchema};

$dir = getenv('JAAM_RACE_DIR');
$role = getenv('JAAM_RACE_ROLE');
if (!defined('WP_CLI') || !WP_CLI || getenv('JAAM_DISPOSABLE') !== '1' || !current_user_can('manage_options')
    || !$dir || !is_dir($dir) || !in_array($role, ['writer', 'contender'], true)) {
    throw new RuntimeException('Expected the isolated admin race harness');
}
$waitFor = static function ($marker) use ($dir) {
    $deadline = microtime(true) + 30;
    while (!is_file("$dir/$marker")) {
        if (microtime(true) > $deadline) throw new RuntimeException("Timed out waiting for $marker");
        usleep(20000);
    }
};
$signal = static function ($marker) use ($dir) {
    if (!touch("$dir/$marker")) throw new RuntimeException("Cannot signal $marker");
};
$revision = AjaxHandlers::revision();
$brand = jaam_settings('brand');
$brand['name'] = 'Race '.$role;
$save = static function () use ($revision, $brand) {
    $_REQUEST = $_POST = ['op'=>'save', 'tab'=>'brand', 'nonce'=>wp_create_nonce('jaam_admin'),
        'revision'=>$revision, 'json'=>wp_slash(wp_json_encode($brand))];
    add_filter('wp_doing_ajax', '__return_true');
    $stop = static fn() => static function () { throw new UnexpectedValueException('end-json'); };
    add_filter('wp_die_ajax_handler', $stop, 1000);
    ob_start();
    try {
        AjaxHandlers::handle();
    } catch (UnexpectedValueException $e) {
        if ($e->getMessage() !== 'end-json') throw $e;
    } finally {
        $raw = ob_get_clean();
        remove_filter('wp_die_ajax_handler', $stop, 1000);
        remove_filter('wp_doing_ajax', '__return_true');
        $_REQUEST = $_POST = [];
    }
    return json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
};
if ($role === 'writer') {
    // Pause only after AjaxHandlers acquired its lease, before MySQL changes the option.
    add_filter('pre_update_option_'.OptionsSchema::KEY, static function ($value) use ($signal, $waitFor) {
        $signal('locked');
        $waitFor('blocked');
        return $value;
    });
    $result = $save();
    if (!$result['success'] || $result['data']['revision'] !== AjaxHandlers::revision()) {
        throw new RuntimeException('Writer did not commit its own snapshot');
    }
    $signal('committed');
} else {
    $waitFor('locked');
    $busy = $save();
    $signal('blocked');
    $waitFor('committed');
    $stale = $save();
    if ($busy['success'] || $stale['success'] || $busy['data'] === $stale['data']
        || get_option(OptionsSchema::KEY)['brand']['name'] !== 'Race writer'
        || false !== get_option('jaam_options_write_lock')) {
        throw new RuntimeException('Overlapping or stale admin write escaped conflict handling');
    }
}
echo "Concurrent settings $role passed\n";
