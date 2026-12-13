<?php
/**
 * Inject HTTPS detection into wp-config.php for Lando's TLS-terminating proxy.
 * Run once during lando wp-install (and safe to re-run). It runs in the container, which may be
 * PHP 7.4: no PHP 8 functions here.
 */

$file = '/app/wp-config.php';

if (!is_readable($file)) {
    fwrite(STDERR, "[lenv] wp-config.php not found: the HTTPS snippet was not added. Run lando wp-install first.\n");
    exit(1);
}

$content = file_get_contents($file);

if (strpos($content, 'HTTP_X_FORWARDED_PROTO') !== false) {
    exit(0);
}

$snippet = <<<'PHP'


// lenv: HTTPS behind Lando proxy (appserver receives HTTP; Lando terminates TLS)
if (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strpos($_SERVER['HTTP_X_FORWARDED_PROTO'], 'https') !== false) {
    $_SERVER['HTTPS'] = 'on';
}

PHP;

// The snippet goes right after the opening tag, before WordPress reads anything.
if (strncmp($content, '<?php', 5) !== 0) {
    fwrite(STDERR, "[lenv] wp-config.php does not start with <?php: the HTTPS snippet was not added, and the site will load its assets over http://.\n");
    exit(1);
}

if (file_put_contents($file, '<?php' . $snippet . substr($content, 5)) === false) {
    fwrite(STDERR, "[lenv] wp-config.php could not be written: the HTTPS snippet was not added.\n");
    exit(1);
}

echo "[lenv] wp-config.php updated for HTTPS behind Lando proxy.\n";
