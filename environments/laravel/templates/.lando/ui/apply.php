<?php
// php .lando/ui/apply.php <php-react|spa>
//
// Run by `lando laravel-install --ui=php-react|spa` inside the container, after `laravel new`
// (no starter kit) and `php artisan install:api`. Adds Lenv's example to the app: the files of
// .lando/ui/<choice>/ and a few edits to the app's own files.
//
// It checks everything first and writes nothing until every edit can be made, so a Laravel
// skeleton that changed leaves the app as it was. It is safe to run again: an edit that is
// already there is skipped, and an example file that exists is kept.

$choice = $argv[1] ?? '';
$source = __DIR__ . '/' . $choice;
if (!in_array($choice, ['php-react', 'spa'], true)) {
    fwrite(STDERR, "[lenv] Usage: php .lando/ui/apply.php php-react|spa\n");
    exit(1);
}

chdir('/app');

// What to do, by kind: [file, text expected, text that replaces it], [routes file, snippet file]
// and [example file, where it goes].
$edits  = [];
$routes = [];
$copies = [];

// Sanctum tokens on the User model: install:api asks for the trait and leaves it to you.
$edits[] = ['app/Models/User.php', "use Illuminate\\Notifications\\Notifiable;\n", "use Illuminate\\Notifications\\Notifiable;\nuse Laravel\\Sanctum\\HasApiTokens;\n"];
$edits[] = ['app/Models/User.php', '    use HasFactory, Notifiable;', '    use HasApiTokens, HasFactory, Notifiable;'];

$routes[] = ['routes/api.php', "{$source}/routes-api.php"];

if ($choice === 'php-react') {
    // The API also accepts the browser's session cookie, so the screens need no token.
    $edits[] = ['bootstrap/app.php', "    ->withMiddleware(function (Middleware \$middleware): void {\n", "    ->withMiddleware(function (Middleware \$middleware): void {\n        \$middleware->statefulApi();\n"];

    // React in the app's own Vite build, with the example screen as an entry.
    $edits[] = ['vite.config.js', "import laravel from 'laravel-vite-plugin';\n", "import laravel from 'laravel-vite-plugin';\nimport react from '@vitejs/plugin-react';\n"];
    $edits[] = ['vite.config.js', "input: ['resources/css/app.css', 'resources/js/app.js'],", "input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/screens/example.jsx'],"];
    $edits[] = ['vite.config.js', "        tailwindcss(),\n", "        react(),\n        tailwindcss(),\n"];

    $copies[] = ["{$source}/example.blade.php", 'resources/views/screens/example.blade.php'];
    $copies[] = ["{$source}/example.jsx", 'resources/js/screens/example.jsx'];
    $routes[] = ['routes/web.php', "{$source}/routes-web.php"];

    // The second door: API keys (php artisan example:api-key), and an app test of both doors.
    $routes[] = ['routes/console.php', "{$source}/routes-console.php"];
    $copies[] = ["{$source}/ExampleApiTest.php", 'tests/Feature/ExampleApiTest.php'];
}

if ($choice === 'spa') {
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$source}/frontend", FilesystemIterator::SKIP_DOTS));
    foreach ($items as $item) {
        $copies[] = [$item->getPathname(), 'frontend/' . substr($item->getPathname(), strlen("{$source}/frontend/"))];
    }
}

// The routes of a snippet file, without its opening tag.
$snippet = fn (string $file): string => trim(preg_replace('/^<\?php\s*/', '', (string) file_get_contents($file)));

// First pass: every edit must be possible (or already made). Nothing is written yet.
$problems = [];
foreach ($edits as [$file, $search, $replace]) {
    if (!is_file($file)) {
        $problems[$file] = "{$file} is missing";
    } elseif (!str_contains(file_get_contents($file), $replace) && !str_contains(file_get_contents($file), $search)) {
        $problems[] = "{$file} does not have the expected text:\n{$search}";
    }
}
foreach ($routes as [$file]) {
    if (!is_file($file)) {
        $problems[$file] = "{$file} is missing";
    }
}
if ($problems !== []) {
    fwrite(STDERR, "[lenv] The Laravel skeleton is not the one Lenv knows, so the {$choice} example was not added. Nothing was changed.\n");
    foreach ($problems as $problem) {
        fwrite(STDERR, "[lenv] - " . rtrim($problem) . "\n");
    }
    exit(1);
}

function lenv_write(string $file, string $content): void
{
    if (!is_dir(dirname($file)) && !mkdir(dirname($file), 0755, true)) {
        fwrite(STDERR, "[lenv] Could not create " . dirname($file) . ".\n");
        exit(1);
    }
    if (file_put_contents($file, $content) === false) {
        fwrite(STDERR, "[lenv] Could not write {$file}.\n");
        exit(1);
    }
}

// Second pass: make the edits that are not there yet.
foreach ($edits as [$file, $search, $replace]) {
    $content = file_get_contents($file);
    if (!str_contains($content, $replace)) {
        $at = strpos($content, $search);
        lenv_write($file, substr($content, 0, $at) . $replace . substr($content, $at + strlen($search)));
    }
}
foreach ($routes as [$file, $snippetFile]) {
    $content = file_get_contents($file);
    if (!str_contains($content, $snippet($snippetFile))) {
        lenv_write($file, rtrim($content) . "\n\n" . $snippet($snippetFile) . "\n");
    }
}
foreach ($copies as [$from, $to]) {
    if (!file_exists($to)) {
        lenv_write($to, (string) file_get_contents($from));
    }
}

echo "[lenv] Added the {$choice} example.\n";
