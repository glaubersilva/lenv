<?php
// php .lando/ui/apply.php <php-react|spa>
//
// Run by `lando laravel-install --ui=php-react|spa` inside the container, after `laravel new`
// (no starter kit) and `php artisan install:api`. Adds lenv's example to the app: the files of
// .lando/ui/<choice>/ and a few edits to the app's own files. Each edit checks that the text it
// expects is there, and stops with a message when the Laravel skeleton changed.

$choice = $argv[1] ?? '';
$source = __DIR__ . '/' . $choice;
if (!in_array($choice, ['php-react', 'spa'], true)) {
    fwrite(STDERR, "[lenv] Usage: php .lando/ui/apply.php php-react|spa\n");
    exit(1);
}

chdir('/app');

function lenv_edit(string $file, string $search, string $replace): void
{
    $content = file_get_contents($file);
    if (!str_contains($content, $search)) {
        fwrite(STDERR, "[lenv] {$file} does not have the expected text, so lenv cannot add its example:\n{$search}\n");
        exit(1);
    }
    file_put_contents($file, preg_replace('/' . preg_quote($search, '/') . '/', addcslashes($replace, '\\$'), $content, 1));
}

function lenv_append_routes(string $routesFile, string $snippetFile): void
{
    $snippet = preg_replace('/^<\?php\s*/', '', file_get_contents($snippetFile));
    file_put_contents($routesFile, rtrim(file_get_contents($routesFile)) . "\n\n" . $snippet);
}

function lenv_copy(string $from, string $to): void
{
    if (!is_dir(dirname($to))) {
        mkdir(dirname($to), 0755, true);
    }
    copy($from, $to);
}

// Sanctum tokens on the User model: install:api asks for the trait and leaves it to you.
lenv_edit('app/Models/User.php', "use Illuminate\\Notifications\\Notifiable;\n", "use Illuminate\\Notifications\\Notifiable;\nuse Laravel\\Sanctum\\HasApiTokens;\n");
lenv_edit('app/Models/User.php', '    use HasFactory, Notifiable;', '    use HasApiTokens, HasFactory, Notifiable;');

lenv_append_routes('routes/api.php', "{$source}/routes-api.php");

if ($choice === 'php-react') {
    // The API also accepts the browser's session cookie, so the screens need no token.
    lenv_edit('bootstrap/app.php', "    ->withMiddleware(function (Middleware \$middleware): void {\n", "    ->withMiddleware(function (Middleware \$middleware): void {\n        \$middleware->statefulApi();\n");

    // React in the app's own Vite build, with the example screen as an entry.
    lenv_edit('vite.config.js', "import laravel from 'laravel-vite-plugin';\n", "import laravel from 'laravel-vite-plugin';\nimport react from '@vitejs/plugin-react';\n");
    lenv_edit('vite.config.js', "input: ['resources/css/app.css', 'resources/js/app.js'],", "input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/screens/example.jsx'],");
    lenv_edit('vite.config.js', "        tailwindcss(),\n", "        react(),\n        tailwindcss(),\n");

    lenv_copy("{$source}/example.blade.php", 'resources/views/screens/example.blade.php');
    lenv_copy("{$source}/example.jsx", 'resources/js/screens/example.jsx');
    lenv_append_routes('routes/web.php', "{$source}/routes-web.php");

    // The second door: API keys (php artisan example:api-key), and an app test of both doors.
    lenv_append_routes('routes/console.php', "{$source}/routes-console.php");
    lenv_copy("{$source}/ExampleApiTest.php", 'tests/Feature/ExampleApiTest.php');
}

if ($choice === 'spa') {
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$source}/frontend", FilesystemIterator::SKIP_DOTS));
    foreach ($items as $item) {
        lenv_copy($item->getPathname(), 'frontend/' . substr($item->getPathname(), strlen("{$source}/frontend/")));
    }
}

echo "[lenv] Added the {$choice} example.\n";
