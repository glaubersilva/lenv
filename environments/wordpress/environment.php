<?php
// The WordPress environment: Lando's wordpress recipe (Apache, Nginx, LiteSpeed) or a custom
// FrankenPHP appserver. See README.md in this folder.

require_once LENV_DIR . '/shared/php/php.php';

$templates = __DIR__ . '/templates';

// dunglas/frankenphp publishes images for PHP 8.2 and newer only.
$frankenphpPhp = ['8.3', '8.2'];

$printLitespeedWarning = function (): void {
    echo "\n⚠️  LiteSpeed warning\n";
    echo "   The Lando wordpress recipe advertises via: litespeed, but Lando 3.26.x\n";
    echo "   currently fails at lando rebuild with:\n";
    echo "   TypeError: Cannot read properties of undefined (reading 'version')\n";
    echo "   Use apache, nginx, or frankenphp unless you have confirmed LiteSpeed\n";
    echo "   works on your Lando version.\n\n";
};

return [
    'name'    => 'wordpress',
    'label'   => 'WordPress',
    'default' => true,

    'questions' => fn (array $answers) => [
        'php' => [
            'label'   => 'PHP version',
            'invalid' => 'PHP version',
            'summary' => 'PHP',
            'options' => ['8.3', '8.2', '8.1', '8.0', '7.4'],
            'default' => '8.3',
        ],
        'database' => [
            'label'   => 'Database',
            'invalid' => 'database',
            'summary' => 'Database',
            'options' => ['mysql:8.0', 'mysql:5.7', 'mariadb:11.4', 'mariadb:10.6'],
            'default' => 'mysql:8.0',
        ],
        'db-tool' => db_tool_question($answers['database'] ?? 'mysql:8.0'),
        'webserver' => [
            'label'   => 'Webserver',
            'invalid' => 'webserver',
            'summary' => 'Webserver',
            'options' => ['apache', 'nginx', 'litespeed', 'frankenphp'],
            'default' => 'apache',
            'note'    => fn (?array $current) => "  ⚠  litespeed may fail on Lando 3.26.x — you will be warned before proceeding\n"
                . (($current['webserver'] ?? null) === 'litespeed'
                    ? "  ⚠  Current webserver is litespeed, which is known to fail on Lando 3.26.x.\n"
                    : ''),
            'confirm' => [
                'when'     => fn (string $value) => $value === 'litespeed',
                'warning'  => $printLitespeedWarning,
                'question' => 'Continue with LiteSpeed anyway?',
                'default'  => 'n',
            ],
        ],
        'xdebug' => php_xdebug_question(),
    ],

    'rules' => [
        [
            'keys'  => ['php', 'webserver'],
            'check' => fn (array $v) => $v['webserver'] === 'frankenphp' && !in_array($v['php'], $frankenphpPhp, true)
                ? 'FrankenPHP requires PHP 8.2 or newer. Choose from: ' . implode(', ', $frankenphpPhp)
                : null,
        ],
    ],

    'template' => fn (array $v) => $templates . ($v['webserver'] === 'frankenphp' ? '/.lando.frankenphp.yml' : '/.lando.yml'),

    'fragments' => fn (array $v) => shared_service_fragments('mailpit', $v['db-tool']),

    // Substitutions in every file this environment fills: the recipe's config keys, or the
    // FrankenPHP build arguments and services.
    'apply' => function (string $content, array $v): string {
        if (str_contains($content, 'docker/frankenphp/Dockerfile') || $v['webserver'] === 'frankenphp') {
            $content = preg_replace("/# lenv-php: '.+'/", "# lenv-php: '{$v['php']}'", $content);
            $content = preg_replace('/# lenv-database: .+/', "# lenv-database: {$v['database']}", $content);
            $content = preg_replace('/# lenv-xdebug: .+/', "# lenv-xdebug: {$v['xdebug']}", $content);
            $content = preg_replace('/^        LENV_XDEBUG: .+$/m', "        LENV_XDEBUG: {$v['xdebug']}", $content);
            $content = preg_replace("/PHP_VERSION:\s*'.+'/", "PHP_VERSION: '{$v['php']}'", $content);

            return preg_replace('/^    type: (?:mysql|mariadb):[0-9.]+/m', "    type: {$v['database']}", $content);
        }

        $content = preg_replace("/php: '[0-9.]+'/", "php: '{$v['php']}'", $content);
        $content = preg_replace('/^  database: (?:mysql|mariadb):[0-9.]+/m', "  database: {$v['database']}", $content);
        $content = preg_replace('/^  via: .+$/m', "  via: {$v['webserver']}", $content);
        $content = preg_replace('/^  xdebug: .+$/m', "  xdebug: {$v['xdebug']}", $content);
        // With nginx the recipe serves HTTP from appserver_nginx; appserver only runs PHP-FPM.
        $proxyService = $v['webserver'] === 'nginx' ? 'appserver_nginx' : 'appserver';

        return preg_replace('/^proxy:\n  appserver(?:_nginx)?:$/m', "proxy:\n  {$proxyService}:", $content);
    },

    'files' => fn (array $v) => [
        'lando' => array_merge(
            [$v['webserver'] === 'frankenphp'
                ? ['dest' => 'docker', 'copy' => $templates . '/docker']
                : ['dest' => 'docker', 'remove' => true]],
            array_map(
                fn (string $script) => ['dest' => ".lando/{$script}", 'copy' => "{$templates}/.lando/{$script}"],
                ['install-wp-config-https.php', 'ensure-db-creds.sh', 'ensure-dev-extensions.sh', 'ensure-wp-rewrites.sh']
            ),
            php_lando_files($v)
        ),
        // lenv's own README and guides live in .lando/, so the project root stays the project's.
        'docs' => array_merge(
            [
                ['dest' => '.lando/README.md', 'template' => $templates . '/README.md'],
                ['dest' => '.lando/docs/environment.md', 'template' => $templates . '/docs/environment.md'],
                ['dest' => '.lando/docs/troubleshooting.md', 'template' => LENV_DIR . '/shared/templates/docs/troubleshooting.md'],
            ],
            php_doc_files('.lando/docs')
        ),
        // Diagnostic pages, served from the web root.
        'extras' => [
            ['dest' => 'lenv-phpinfo.php', 'copy' => $templates . '/lenv-phpinfo.php'],
            ['dest' => 'lenv-xdebuginfo.php', 'copy' => $templates . '/lenv-xdebuginfo.php'],
        ],
    ],

    // What lenv wrote in the project root before its files moved to .lando/.
    'legacy_files' => ['README.md', 'docs/environment.md', 'docs/troubleshooting.md', 'docs/xdebug.md'],

    'urls' => fn (array $v) => [
        'Site'     => "https://{$v['name']}.lndo.site",
        'WP Admin' => "https://{$v['name']}.lndo.site/wp-admin",
    ],

    'next_steps' => ['lando wp-install'],

    'update_warnings' => function (array $old, array $new): string {
        $out = '';
        if ($new['database'] !== $old['database']) {
            $out .= "⚠️  Changing the database will destroy existing data.\n";
            $out .= "   Export first:  lando wp db export backup.sql\n\n";
        }
        if ($new['webserver'] !== $old['webserver']) {
            $docker = $new['webserver'] === 'frankenphp' || $old['webserver'] === 'frankenphp';
            $out .= '⚠️  Changing the webserver replaces .lando.yml' . ($docker ? ' and docker/ files' : '') . ".\n\n";
        }

        return $out;
    },

    // A .lando.yml written before lenv saved its choices: read them from the recipe config, or
    // from the FrankenPHP comments.
    'legacy_values' => function (string $content): array {
        if (str_contains($content, 'docker/frankenphp/Dockerfile')) {
            preg_match("/# lenv-php: '(.+?)'/", $content, $php);
            preg_match('/# lenv-database: (.+)$/m', $content, $database);
            preg_match('/# lenv-xdebug: (.+)$/m', $content, $xdebug);

            return array_filter([
                'php'       => $php[1] ?? null,
                'database'  => isset($database[1]) ? trim($database[1]) : null,
                'webserver' => 'frankenphp',
                'xdebug'    => isset($xdebug[1]) ? trim($xdebug[1]) : null,
                'db-tool'   => str_contains($content, 'type: phpmyadmin') ? 'phpmyadmin' : 'none',
            ]);
        }

        preg_match("/php: '(.+?)'/", $content, $php);
        preg_match('/^  database: (.+)$/m', $content, $database);
        preg_match('/^  via: (.+)$/m', $content, $via);
        preg_match('/^  xdebug: (.+)$/m', $content, $xdebug);

        return array_filter([
            'php'       => $php[1] ?? null,
            'database'  => isset($database[1]) ? trim($database[1]) : null,
            'webserver' => isset($via[1]) ? trim($via[1]) : null,
            'xdebug'    => isset($xdebug[1]) ? trim($xdebug[1]) : null,
            // Before the choice existed every project had phpMyAdmin; a rebuild keeps it.
            'db-tool'   => str_contains($content, 'type: phpmyadmin') ? 'phpmyadmin' : 'none',
        ]);
    },

    'supports' => ['xdebug'],
];
