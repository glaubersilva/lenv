<?php
// The Laravel PHP environment: Lando's laravel recipe with Node in the PHP container for Vite,
// and `lando laravel-install` to create the app. See README.md in this folder.
//
// Lenv sets up the environment (PHP, database, database tool, webserver, Xdebug); the Laravel
// installer owns the app's choices (starter kit, tests, Boost), passed to laravel-install.

require_once LENV_DIR . '/shared/php/php.php';

$templates = __DIR__ . '/templates';

// .lando/ui/: the screen choices of laravel-install and the php-react and spa examples, filled
// like any template (the project name goes into the frontend's .env and package.json).
$uiFiles = function () use ($templates): array {
    $entries = [];
    $items   = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($templates . '/.lando/ui', FilesystemIterator::SKIP_DOTS));
    foreach ($items as $item) {
        $relative  = substr($item->getPathname(), strlen($templates) + 1);
        $entries[] = ['dest' => $relative, 'template' => $item->getPathname()];
    }
    usort($entries, fn ($a, $b) => strcmp($a['dest'], $b['dest']));

    return $entries;
};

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
        'redis' => [
            'label'   => 'Redis (cache and queue)',
            'invalid' => 'Redis value',
            'summary' => 'Redis',
            'options' => ['no', 'yes'],
            'default' => 'no',
        ],
        'reverb' => [
            'label'   => 'Reverb (WebSockets)',
            'invalid' => 'Reverb value',
            'summary' => 'Reverb',
            'options' => ['no', 'yes'],
            'default' => 'no',
        ],
        // One port per machine: projects running at the same time (an agent per worktree, say)
        // each take their own.
        'vite-port' => [
            'label'   => 'Vite port (one per machine; pick another one to run several Laravel projects at once)',
            'invalid' => 'Vite port',
            'summary' => 'Vite port',
            'options' => array_map('strval', range(5173, 5182)),
            'default' => '5173',
        ],
        'xdebug' => php_xdebug_question(),
    ],

    'template' => fn (array $v) => $templates . '/.lando.yml',

    'fragments' => fn (array $v) => shared_service_fragments('mailpit', $v['db-tool']),

    // The edits to the Landofile template for these answers.
    'landofile' => function (string $content, array $v): string {
        $content = preg_replace("/^  php: '[0-9.]+'/m", "  php: '{$v['php']}'", $content);
        $content = preg_replace('/^  database: .+$/m', "  database: {$v['database']}", $content);
        // The recipe's Redis service is called `cache`.
        if ($v['redis'] === 'yes') {
            $content = preg_replace('/^(  database: .+\n)/m', "\$1  cache: redis\n", $content, 1);
        }
        $content = preg_replace('/^  via: .+$/m', "  via: {$v['webserver']}", $content);
        $content = preg_replace('/^  xdebug: .+$/m', "  xdebug: {$v['xdebug']}", $content);
        // With nginx the recipe serves HTTP from appserver_nginx; appserver only runs PHP-FPM.
        $proxyService = $v['webserver'] === 'nginx' ? 'appserver_nginx' : 'appserver';
        $content      = preg_replace('/^proxy:\n  appserver(?:_nginx)?:$/m', "proxy:\n  {$proxyService}:", $content);

        // Reverb runs in the PHP container on port 8080. The browser reaches it over HTTPS on
        // reverb.<name>.lndo.site, through the Lando proxy; `lando reverb` starts it.
        if ($v['reverb'] === 'yes') {
            $reverbHost = "reverb.{$v['name']}.lndo.site:8080";
            $content    = $v['webserver'] === 'nginx'
                ? preg_replace('/^(proxy:\n  appserver_nginx:\n    - .+\n)/m', "\$1  appserver:\n    - {$reverbHost}\n", $content, 1)
                : preg_replace('/^(proxy:\n  appserver:\n    - .+\n)/m', "\$1    - {$reverbHost}\n", $content, 1);
            $content = preg_replace('/^(  xdebug-on:\n)/m', "  # The Reverb WebSocket server (lando composer run dev does not start it)\n"
                . "  reverb:\n    service: appserver\n    description: Start Reverb on port 8080 (wss://reverb.{$v['name']}.lndo.site)\n"
                . "    cmd: php artisan reverb:start --host=0.0.0.0 --port=8080\n\n\$1", $content, 1);
        }

        return $content;
    },

    // Placeholders of every file this environment fills (the Landofile, the install script, the
    // README, the screen examples).
    'apply' => function (string $content, array $v) use ($databaseEnv): string {
        $db = $databaseEnv[strtok($v['database'], ':')];

        return strtr($content, [
            '__DB_CONNECTION__' => $db['connection'],
            '__DB_PORT__'       => $db['port'],
            '__DB_USERNAME__'   => $db['username'],
            '__DB_PASSWORD__'   => $db['password'],
            '__REDIS__'         => $v['redis'],
            '__REVERB__'        => $v['reverb'],
            '__VITE_PORT__'     => $v['vite-port'],
        ]);
    },

    'files' => fn (array $v) => [
        'lando' => array_merge(
            [
                ['dest' => '.lando/laravel-install.sh', 'template' => $templates . '/.lando/laravel-install.sh'],
                ['dest' => '.lando/compose.vite.yml', 'template' => $templates . '/.lando/compose.vite.yml'],
            ],
            $uiFiles(),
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
        'Vite' => "http://localhost:{$v['vite-port']}",
    ] + ($v['reverb'] === 'yes' ? ['Reverb' => "wss://reverb.{$v['name']}.lndo.site"] : []),

    'next_steps' => ['lando laravel-install      # asks how the app draws its screens; or: --ui=inertia-react --pest --npm'],

    'update_warnings' => function (array $old, array $new): string {
        if ($new['database'] === $old['database']) {
            return '';
        }

        return "⚠️  Changing the database will destroy existing data, and the app's .env still\n"
            . "   points at the old one. Export first, then update DB_* in .env.\n\n";
    },

    'supports' => ['xdebug'],
];
