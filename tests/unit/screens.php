<?php
// How a Laravel app draws its screens: lando laravel-install --ui=<choice>, explained in
// .lando/ui/choices.txt and in the README, with lenv's php-react and spa examples.

function ui_choices(): array
{
    return ['inertia-react', 'inertia-vue', 'inertia-svelte', 'livewire', 'blade', 'php-react', 'spa'];
}

test('screens: every choice is explained in the laravel-install menu and in the Laravel README', function () {
    [, $dir] = new_laravel();
    $menu    = file_get_contents($dir . '/.lando/ui/choices.txt');
    $readme  = file_get_contents(LENV_ROOT . '/environments/laravel/README.md');
    $project = file_get_contents($dir . '/.lando/README.md');

    foreach (ui_choices() as $choice) {
        assert_true((bool) preg_match('/^  ' . preg_quote($choice, '/') . ' {2,}\S/m', $menu), "{$choice} is not explained in choices.txt");
        assert_contains("`{$choice}`", $readme, "{$choice} in environments/laravel/README.md");
        assert_contains("`{$choice}`", $project, "{$choice} in the project's .lando/README.md");
    }
});

test('screens: laravel-install takes --ui out of the installer options and maps the starter kits', function () {
    [, $dir] = new_laravel();
    $script  = file_get_contents($dir . '/.lando/laravel-install.sh');

    assert_contains('--ui=*) UI="${arg#--ui=}" ;;', $script);
    foreach (['inertia-react) set -- --react', 'inertia-vue) set -- --vue', 'inertia-svelte) set -- --svelte', 'livewire) set -- --livewire', 'blade|php-react|spa) set -- --no-interaction'] as $line) {
        assert_contains($line, $script);
    }
    // In a terminal without --ui, the menu is shown; a starter kit option skips it.
    assert_contains('cat /app/.lando/ui/choices.txt', $script);
    assert_contains('*" --react "*|*" --vue "*|*" --svelte "*|*" --livewire "*) UI="installer" ;;', $script);
});

test('screens: php-react and spa install the API with Sanctum and lenv\'s example', function () {
    [, $dir] = new_laravel();
    $script  = file_get_contents($dir . '/.lando/laravel-install.sh');

    assert_contains('php artisan install:api --no-interaction', $script);
    assert_contains('php /app/.lando/ui/apply.php "$UI"', $script);
    assert_contains('npm install --no-audit --no-fund --save-dev @vitejs/plugin-react', $script);
    assert_contains('php artisan db:seed --force', $script);
});

test('screens: the php-react example is a Blade page that mounts React with the page data, and an API route', function () {
    [, $dir] = new_laravel();
    $view    = file_get_contents($dir . '/.lando/ui/php-react/example.blade.php');

    assert_contains("@vite(['resources/css/app.css', 'resources/js/screens/example.jsx'])", $view);
    assert_contains('@viteReactRefresh', $view);
    assert_contains("<div id=\"lenv-example\" data-initial='@json(\$initial)'></div>", $view);
    assert_contains("Route::get('/example'", file_get_contents($dir . '/.lando/ui/php-react/routes-api.php'));
    assert_contains("createRoot(root)", file_get_contents($dir . '/.lando/ui/php-react/example.jsx'));
});

test('screens: the spa example points the React app at this project\'s API and logs in with a Sanctum token', function () {
    [, $dir] = new_laravel([], 'shop');
    $frontend = $dir . '/.lando/ui/spa/frontend';

    assert_contains('VITE_API_URL=https://shop.lndo.site/api', file_get_contents($frontend . '/.env'));
    assert_contains('"name": "shop-frontend"', file_get_contents($frontend . '/package.json'));
    assert_contains('port: Number(process.env.VITE_PORT ?? 5173)', file_get_contents($frontend . '/vite.config.js'));
    assert_contains("Authorization: `Bearer \${token}`", file_get_contents($frontend . '/src/api.js'));
    assert_contains("createToken('frontend')", file_get_contents($dir . '/.lando/ui/spa/routes-api.php'));
    assert_contains("node_modules\ndist\n", file_get_contents($frontend . '/.gitignore'));
});

/**
 * A Laravel skeleton as `laravel new` writes it without a starter kit, then install:api, reduced
 * to the files apply.php edits.
 */
function laravel_skeleton(string $root): void
{
    $files = [
        'app/Models/User.php'  => "<?php\n\nnamespace App\\Models;\n\nuse Illuminate\\Foundation\\Auth\\User as Authenticatable;\nuse Illuminate\\Notifications\\Notifiable;\n\nclass User extends Authenticatable\n{\n    use HasFactory, Notifiable;\n}\n",
        'bootstrap/app.php'    => "<?php\n\nreturn Application::configure(basePath: dirname(__DIR__))\n    ->withMiddleware(function (Middleware \$middleware): void {\n        //\n    })\n    ->create();\n",
        'vite.config.js'       => "import { defineConfig } from 'vite';\nimport laravel from 'laravel-vite-plugin';\nimport tailwindcss from '@tailwindcss/vite';\n\nexport default defineConfig({\n    plugins: [\n        laravel({\n            input: ['resources/css/app.css', 'resources/js/app.js'],\n            refresh: true,\n        }),\n        tailwindcss(),\n    ],\n});\n",
        'routes/web.php'       => "<?php\n\nuse Illuminate\\Support\\Facades\\Route;\n\nRoute::get('/', function () {\n    return view('welcome');\n});\n",
        'routes/api.php'       => "<?php\n\nuse Illuminate\\Http\\Request;\nuse Illuminate\\Support\\Facades\\Route;\n",
        'routes/console.php'   => "<?php\n\nuse Illuminate\\Foundation\\Inspiring;\nuse Illuminate\\Support\\Facades\\Artisan;\n",
    ];
    foreach ($files as $path => $content) {
        if (!is_dir(dirname($root . '/' . $path))) {
            mkdir(dirname($root . '/' . $path), 0755, true);
        }
        file_put_contents($root . '/' . $path, $content);
    }
}

/**
 * Run .lando/ui/apply.php against a skeleton in a scratch folder (it works on /app; point it here).
 */
function run_apply(string $dir, string $choice): array
{
    $app   = scratch_dir();
    laravel_skeleton($app);
    $code  = str_replace("chdir('/app');", 'chdir(' . var_export($app, true) . ');', file_get_contents($dir . '/.lando/ui/apply.php'));
    $code  = str_replace('__DIR__', var_export($dir . '/.lando/ui', true), $code);
    $file  = $app . '/apply.php';
    file_put_contents($file, $code);
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' ' . escapeshellarg($choice) . ' 2>&1', $output, $exit);

    return [$app, $exit, implode("\n", $output)];
}

test('screens: apply.php php-react adds Sanctum tokens, the session API, React in Vite, the page and the routes', function () {
    [, $dir] = new_laravel();
    [$app, $exit, $output] = run_apply($dir, 'php-react');

    assert_same(0, $exit, $output);
    assert_contains('use HasApiTokens, HasFactory, Notifiable;', file_get_contents($app . '/app/Models/User.php'));
    assert_contains('$middleware->statefulApi();', file_get_contents($app . '/bootstrap/app.php'));
    $vite = file_get_contents($app . '/vite.config.js');
    assert_contains("import react from '@vitejs/plugin-react';", $vite);
    assert_contains("'resources/js/screens/example.jsx'", $vite);
    assert_contains("react(),\n        tailwindcss(),", $vite);
    assert_true(is_file($app . '/resources/views/screens/example.blade.php'), 'the view');
    assert_true(is_file($app . '/resources/js/screens/example.jsx'), 'the React screen');
    assert_contains("Route::get('/example'", file_get_contents($app . '/routes/web.php'));
    assert_contains("Route::get('/example'", file_get_contents($app . '/routes/api.php'));
    assert_true(!is_dir($app . '/frontend'), 'no frontend/ for php-react');
});

test('screens: apply.php spa adds Sanctum tokens, the login API and the frontend app, and leaves Vite and the session alone', function () {
    [, $dir] = new_laravel();
    [$app, $exit, $output] = run_apply($dir, 'spa');

    assert_same(0, $exit, $output);
    assert_contains("Route::post('/login'", file_get_contents($app . '/routes/api.php'));
    assert_true(is_file($app . '/frontend/src/App.jsx'), 'frontend/src/App.jsx');
    assert_true(is_file($app . '/frontend/.env'), 'frontend/.env');
    assert_not_contains('statefulApi', file_get_contents($app . '/bootstrap/app.php'));
    assert_not_contains('react', file_get_contents($app . '/vite.config.js'));
});

test('screens: apply.php stops with a clear message when the skeleton is not the one it knows', function () {
    [, $dir] = new_laravel();
    $app  = scratch_dir();
    laravel_skeleton($app);
    file_put_contents($app . '/app/Models/User.php', "<?php\nclass User {}\n");
    $code = str_replace(["chdir('/app');", '__DIR__'], ['chdir(' . var_export($app, true) . ');', var_export($dir . '/.lando/ui', true)], file_get_contents($dir . '/.lando/ui/apply.php'));
    file_put_contents($app . '/apply.php', $code);
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($app . '/apply.php') . ' spa 2>&1', $output, $exit);

    assert_same(1, $exit);
    assert_contains('does not have the expected text', implode("\n", $output));
});

test('screens: php-react is the default of the laravel-install menu, and listed first', function () {
    [, $dir] = new_laravel();
    $script  = file_get_contents($dir . '/.lando/laravel-install.sh');
    $menu    = file_get_contents($dir . '/.lando/ui/choices.txt');

    assert_contains('printf "Screens [php-react]: "', $script);
    assert_contains('UI="${UI:-php-react}"', $script);
    assert_true(strpos($menu, '  php-react ') < strpos($menu, '  inertia-react '), 'php-react comes first in choices.txt');
    assert_contains('`php-react` (default in the menu)', file_get_contents(LENV_ROOT . '/environments/laravel/README.md'));
});

test('screens: the php-react example has a private route for both doors: the session, or an API key with an ability', function () {
    [, $dir] = new_laravel();
    $api     = file_get_contents($dir . '/.lando/ui/php-react/routes-api.php');

    assert_contains("Route::get('/example/private'", $api);
    assert_contains("->middleware('auth:sanctum')", $api);
    assert_contains("tokenCan('example:read')", $api);
    assert_contains("Artisan::command('example:api-key", file_get_contents($dir . '/.lando/ui/php-react/routes-console.php'));
    // The session door is checked by a test that ships with the app (lando artisan test).
    $test = file_get_contents($dir . '/.lando/ui/php-react/ExampleApiTest.php');
    assert_contains('actingAs($user)', $test);
    assert_contains('createToken', $test);
});

test('screens: apply.php php-react adds the API key command and the app test of both doors', function () {
    [, $dir] = new_laravel();
    [$app, $exit, $output] = run_apply($dir, 'php-react');

    assert_same(0, $exit, $output);
    assert_contains("Artisan::command('example:api-key", file_get_contents($app . '/routes/console.php'));
    assert_true(is_file($app . '/tests/Feature/ExampleApiTest.php'), 'tests/Feature/ExampleApiTest.php');
});
