<?php
declare(strict_types=1);
// Strict-review prepend: turns any PHP warning/notice/deprecation that comes
// from THEME code into a failing exception so the regression suites surface
// latent bugs instead of printing them into the log. Warnings originating in
// the test harness itself are recorded separately and do not fail the run.
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    $normalized = str_replace('\\', '/', $file);
    if (str_contains($normalized, '/wp-content/themes/')) {
        throw new ErrorException(
            sprintf('THEME ISSUE [%d]: %s @ %s:%d', $severity, $message, $file, $line),
            0,
            $severity,
            $file,
            $line,
        );
    }
    $log = getenv('STRICT_REVIEW_LOG');
    if (is_string($log) && $log !== '') {
        file_put_contents($log, sprintf("[%d] %s @ %s:%d\n", $severity, $message, $file, $line), FILE_APPEND);
    }
    return true;
});
