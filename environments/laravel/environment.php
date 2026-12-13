<?php
// The Laravel PHP environment: Lando's laravel recipe with Node in the PHP container for Vite,
// and `lando laravel-install` to create the app. See README.md in this folder.
//
// lenv sets up the environment (PHP, database, database tool, webserver, Xdebug); the Laravel
// installer owns the app's choices (starter kit, tests, Boost), passed to laravel-install.

require_once LENV_DIR . '/shared/php/php.php';

$templates = __DIR__ . '/templates';

// What the app's .env needs for each database engine of the recipe.
$databaseEnv = [
    'postgres' => ['connection' => 'pgsql', 'port' => '5432', 'username' => 'postgres', 'password' => ''],
    'mysql'    => ['connection' => 'mysql', 'port' => '3306', 'username' => 'laravel', 'password' => 'laravel'],
    'mariadb'  => ['connection' => 'mariadb', 'port' => '3306', 'username' => 'laravel', 'password' => 'laravel'],
];

return [
    'name'  => 'laravel',
    'label' => 'Laravel PHP',

    'questions' => fn (array $answers) => [
        'php' => [
            'label'   => 'PHP version',
            'invalid' => 'PHP version',
            'summary' => 'PHP',
            'options' => ['8.3', '8.4'],
            'default' => '8.3',
        ],
        'database' => [
            'label'   => 'Database',
            'invalid' => 'database',
            'summary' => 'Database',
            'options' => ['postgres:16', 'mysql:8.0', 'mariadb:11.4'],
            'default' => 'postgres:16',
        ],
        'db-tool' => db_tool_question($answers['database'] ?? 'postgres:16'),
        'webserver' => [
            'label'   => 'Webserver',
            'invalid' => 'webserver',
            'summary' => 'Webserver',
            'options' => ['apache', 'nginx'],
            'default' => 'apache',
        ],
        'xdebug' => php_xdebug_question(),
    ],

    'template' => fn (array $v) => $templates . '/.lando.yml',

    'fragments' => fn (array $v) => shared_service_fragments('mailpit', $v['db-tool']),

    'apply' => function (string $content, array $v) use ($databaseEnv): string {
        $db = $databaseEnv[strtok($v['database'], ':')];

        $content = preg_replace("/^  php: '[0-9.]+'/m", "  php: '{$v['php']}'", $content);
        $content = preg_replace('/^  database: .+$/m', "  database: {$v['database']}", $content);
        $content = preg_replace('/^  via: .+$/m', "  via: {$v['webserver']}", $content);
        $content = preg_replace('/^  xdebug: .+$/m', "  xdebug: {$v['xdebug']}", $content);
        // With nginx the recipe serves HTTP from appserver_nginx; appserver only runs PHP-FPM.
        $proxyService = $v['webserver'] === 'nginx' ? 'appserver_nginx' : 'appserver';
        $content      = preg_replace('/^proxy:\n  appserver(?:_nginx)?:$/m', "proxy:\n  {$proxyService}:", $content);

        return strtr($content, [
            '__DB_CONNECTION__' => $db['connection'],
            '__DB_PORT__'       => $db['port'],
            '__DB_USERNAME__'   => $db['username'],
            '__DB_PASSWORD__'   => $db['password'],
        ]);
    },

    'files' => fn (array $v) => [
        'lando' => array_merge(
            [
                ['dest' => '.lando/laravel-install.sh', 'template' => $templates . '/.lando/laravel-install.sh'],
                ['dest' => '.lando/compose.vite.yml', 'copy' => $templates . '/.lando/compose.vite.yml'],
            ],
            php_lando_files($v)
        ),
        'docs' => array_merge(
            [
                ['dest' => '.lando/README.md', 'template' => $templates . '/README.md'],
                ['dest' => '.lando/docs/troubleshooting.md', 'template' => LENV_DIR . '/shared/templates/docs/troubleshooting.md'],
            ],
            php_doc_files('.lando/docs')
        ),
    ],

    'urls' => fn (array $v) => [
        'Site' => "https://{$v['name']}.lndo.site",
        'Vite' => 'http://localhost:5173',
    ],

    'next_steps' => ['lando laravel-install --react --pest --npm   # options go to the Laravel installer'],

    'update_warnings' => function (array $old, array $new): string {
        if ($new['database'] === $old['database']) {
            return '';
        }

        return "⚠️  Changing the database will destroy existing data, and the app's .env still\n"
            . "   points at the old one. Export first, then update DB_* in .env.\n\n";
    },

    'supports' => ['xdebug'],
];
