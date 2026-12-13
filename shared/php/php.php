<?php
// What any PHP environment shares: the Xdebug question, php.ini, the Xdebug toggle scripts and
// the Xdebug guide. An environment's definition requires this file and merges these in.

/**
 * The Xdebug question. `off` keeps the extension disabled; `debug` starts a step-debug session
 * on every request. `lenv xdebug on|off` toggles it at runtime without a rebuild.
 */
function php_xdebug_question(): array
{
    return [
        'label'     => 'Xdebug',
        'invalid'   => 'Xdebug value',
        'summary'   => 'Xdebug',
        'in_status' => false,
        'options'   => ['off', 'debug'],
        'default'   => 'off',
    ];
}

/**
 * The project's .lando/php.ini: the common header, the environment's own settings ($extra), plus
 * the Xdebug settings when the project is configured with `debug`.
 */
function php_ini_content(string $xdebug, string $extra = ''): string
{
    $ini = rtrim(file_get_contents(__DIR__ . '/php.ini')) . "\n";

    if ($extra !== '') {
        $ini .= rtrim($extra) . "\n";
    }

    if ($xdebug === 'debug') {
        $ini .= "\n" . file_get_contents(__DIR__ . '/php-xdebug.ini');
    }

    return $ini;
}

/**
 * The PHP files of the `lando` group (rewritten by new, update and rebuild). $ini holds the
 * environment's own php.ini settings.
 */
function php_lando_files(array $values, string $ini = ''): array
{
    return [
        ['dest' => '.lando/xdebug-on.sh', 'copy' => __DIR__ . '/xdebug-on.sh'],
        ['dest' => '.lando/xdebug-off.sh', 'copy' => __DIR__ . '/xdebug-off.sh'],
        ['dest' => '.lando/php.ini', 'content' => php_ini_content($values['xdebug'], $ini)],
    ];
}

/**
 * The diagnostic pages (phpinfo() and xdebug_info()), written into $dir: the web root, or a folder
 * an environment copies them from. They answer only inside Lando.
 */
function php_diagnostic_files(string $dir = ''): array
{
    return array_map(
        fn (string $page) => ['dest' => ltrim($dir . '/' . $page, '/'), 'copy' => __DIR__ . '/' . $page],
        ['lenv-phpinfo.php', 'lenv-xdebuginfo.php']
    );
}

/**
 * The Xdebug guide, for an environment's `docs` group.
 */
function php_doc_files(string $docsDir): array
{
    return [
        ['dest' => $docsDir . '/xdebug.md', 'template' => __DIR__ . '/docs/xdebug.md'],
    ];
}
