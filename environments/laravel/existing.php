<?php
// An existing Laravel app (lenv new --existing): is the folder an app, and what does it ask for.
// The suggestions come from the app's own files, in this order: its .lando.yml, composer.json
// and composer.lock, .env.example, .nvmrc (or package.json engines).

/**
 * The PHP versions each Laravel major version runs on (the support policy of the Laravel docs).
 */
const LARAVEL_PHP_SUPPORT = [
    '8'  => ['7.3', '8.1'],
    '9'  => ['8.0', '8.2'],
    '10' => ['8.1', '8.3'],
    '11' => ['8.2', '8.4'],
    '12' => ['8.2', '8.5'],
    '13' => ['8.3', '8.6'],
];

function laravel_existing_check(string $dir): ?string
{
    if (!is_file($dir . '/artisan') || !is_file($dir . '/composer.json')) {
        return basename($dir) . ' is not a Laravel app: it has no artisan or composer.json file.';
    }

    return null;
}

/**
 * Whether Lenv can add to the app's own .lando.yml: its additions extend the `appserver` of the
 * recipes built on LAMP and LEMP.
 */
function laravel_check_lando_file(string $team): ?string
{
    $recipe = preg_match('/^recipe:\s*[\'"]?([^\'"\s#]+)/m', $team, $m) ? $m[1] : null;
    if (in_array($recipe, ['laravel', 'lamp', 'lemp'], true)) {
        return null;
    }

    return "The app's .lando.yml " . ($recipe !== null ? "uses the {$recipe} recipe" : 'uses no recipe')
        . ": Lenv's additions need the laravel, lamp or lemp recipe.\n"
        . "  Use the app's own Lando setup as it is (lando start), or replace it with Lenv's: --replace-lando-file.";
}

/**
 * The offered database of the same engine as $database, the closest version: `mysql:8.4` gives
 * `mysql:8.0`, `mysql` the first MySQL offered. Null for an engine Lenv does not offer.
 */
function laravel_closest_database(string $database, array $offered): ?string
{
    [$engine, $version] = array_pad(explode(':', $database, 2), 2, null);
    $versions = [];
    foreach ($offered as $option) {
        [$optionEngine, $optionVersion] = explode(':', $option, 2);
        if ($optionEngine === $engine) {
            $versions[] = $optionVersion;
        }
    }
    if ($versions === []) {
        return null;
    }

    return $engine . ':' . ($version !== null && $version !== '' ? laravel_closest_option($version, $versions) : $versions[0]);
}

/**
 * What the app's own .lando.yml sets, from its `config:` section: ['values' => the answers Lenv
 * follows, 'suggest' => answers Lenv only suggests, 'notes' => where each came from].
 *
 * A PHP Lenv does not offer is only a suggestion (the closest): Lenv's .lando.local.yml leaves the
 * team's PHP running. A database Lenv does not offer maps to the closest one of the same engine,
 * which Lenv follows: the team's database keeps running, and Lenv's .env and database tool match
 * its engine.
 */
function laravel_team_values(string $team, array $offered): array
{
    $config  = lando_section($team, 'config');
    $values  = [];
    $suggest = [];
    $notes   = [];

    if (($config['php'] ?? '') !== '') {
        $php = implode('.', array_slice(explode('.', $config['php']), 0, 2));
        if (in_array($php, $offered['php'], true)) {
            $values['php'] = $php;
            $notes[]       = "PHP {$php}, from the app's own .lando.yml";
        } else {
            $suggest['php'] = laravel_closest_option($php, $offered['php']);
            $notes[]        = "PHP {$php}, from the app's own .lando.yml. Lenv does not offer it and answers {$suggest['php']}, the closest;"
                . " with .lando.local.yml the app still runs the team's PHP {$php}";
        }
    }
    $database = $config['database'] ?? '';
    if (in_array($database, $offered['database'], true)) {
        $values['database'] = $database;
        $notes[]            = "Database {$database}, from the app's own .lando.yml";
    } elseif ($database !== '' && ($closest = laravel_closest_database($database, $offered['database'])) !== null) {
        $values['database'] = $closest;
        $notes[]            = "Database {$database}, from the app's own .lando.yml. Lenv does not offer it and sets .env and the"
            . " database tool for {$closest}, the closest; with .lando.local.yml the app still runs the team's {$database}";
    } elseif ($database !== '') {
        $notes[] = "Database {$database}, from the app's own .lando.yml: Lenv does not know that engine. Pick the closest with --database";
    }
    if (in_array($config['via'] ?? '', $offered['webserver'], true)) {
        $values['webserver'] = $config['via'];
        $notes[]             = "Webserver {$config['via']}, from the app's own .lando.yml";
    }
    // Lando takes true for the debug mode.
    $xdebug = ['true' => 'debug', 'debug' => 'debug', 'false' => 'off', 'off' => 'off'][$config['xdebug'] ?? ''] ?? null;
    if ($xdebug !== null) {
        $values['xdebug'] = $xdebug;
    }
    // The recipe's Redis service is called `cache`.
    if (($config['cache'] ?? '') !== '') {
        $values['redis'] = str_starts_with($config['cache'], 'redis') ? 'yes' : 'no';
    }

    return ['values' => $values, 'suggest' => $suggest, 'notes' => $notes];
}

/**
 * The lowest `X.Y` a Composer constraint names (`^7.3|^8.0` gives 7.3).
 */
function laravel_lowest_version(string $constraint): ?string
{
    preg_match_all('/(\d+)\.(\d+)/', $constraint, $m, PREG_SET_ORDER);
    $versions = array_map(fn ($v) => $v[1] . '.' . $v[2], $m);
    usort($versions, 'version_compare');

    return $versions[0] ?? null;
}

/**
 * The offered option closest to $wanted: the same one, or the nearest older or newer one.
 */
function laravel_closest_option(string $wanted, array $options): string
{
    usort($options, 'version_compare');
    if (version_compare($wanted, $options[0], '<')) {
        return $options[0];
    }
    $closest = $options[0];
    foreach ($options as $option) {
        if (version_compare($option, $wanted, '<=')) {
            $closest = $option;
        }
    }

    return $closest;
}

/**
 * What the app asks for: ['values' => suggested answers, 'notes' => where each came from].
 * $offered holds the options of each question for an existing app.
 */
function laravel_existing_suggest(string $dir, array $offered): array
{
    $team     = laravel_team_values((string) @file_get_contents($dir . '/.lando.yml'), $offered);
    $composer = json_decode((string) @file_get_contents($dir . '/composer.json'), true) ?: [];
    $lock     = json_decode((string) @file_get_contents($dir . '/composer.lock'), true) ?: [];
    $envFile  = (string) @file_get_contents($dir . '/.env.example');
    $env      = fn (string $key) => preg_match('/^' . $key . '=["\']?([^"\'\s#]*)/m', $envFile, $m) ? $m[1] : null;

    // The team's Lando file first; the app's other files for what it does not set.
    [$values, $notes] = [$team['values'] + $team['suggest'], $team['notes']];

    // PHP: the platform Composer resolves for, then the lowest version composer.json allows.
    $php = null;
    if (isset($values['php'])) {
        // Set by the team's file.
    } elseif (isset($composer['config']['platform']['php'])) {
        [$php, $from] = [laravel_lowest_version($composer['config']['platform']['php']), 'config.platform.php in composer.json'];
    } elseif (isset($composer['require']['php']) && ($lowest = laravel_lowest_version($composer['require']['php'])) !== null) {
        [$php, $from] = [$lowest, "require.php ({$composer['require']['php']}) in composer.json"];
    }
    if ($php !== null) {
        $php = implode('.', array_slice(explode('.', $php), 0, 2));
        if (in_array($php, $offered['php'], true)) {
            $values['php'] = $php;
            $notes[]       = "PHP {$php}, from {$from}";
        } else {
            $values['php'] = laravel_closest_option($php, $offered['php']);
            $notes[]       = "PHP {$php}, from {$from}. Lenv offers " . implode(', ', $offered['php']) . ": using {$values['php']}";
        }
    }

    foreach ($lock['packages'] ?? [] as $package) {
        if (($package['name'] ?? '') === 'laravel/framework') {
            $major = explode('.', ltrim($package['version'], 'v'))[0];
            if (isset(LARAVEL_PHP_SUPPORT[$major])) {
                [$min, $max] = LARAVEL_PHP_SUPPORT[$major];
                $notes[] = "Laravel {$major} (composer.lock), which runs on PHP {$min} to {$max}";
            }
        }
    }

    // The database: the connection of .env.example.
    $byConnection = ['mysql' => 'mysql:8.0', 'mariadb' => 'mariadb:11.4', 'pgsql' => 'postgres:16'];
    if (!isset($values['database']) && ($connection = $env('DB_CONNECTION')) !== null) {
        if (isset($byConnection[$connection])) {
            $values['database'] = $byConnection[$connection];
            $notes[]            = "Database {$values['database']}, from DB_CONNECTION={$connection} in .env.example (check the version production runs)";
        } else {
            $notes[] = "DB_CONNECTION={$connection} in .env.example: pick the database production runs with --database";
        }
    }

    // Node: .nvmrc or .node-version, then package.json engines.
    $node = null;
    foreach (['.nvmrc', '.node-version'] as $file) {
        if ($node === null && is_file($dir . '/' . $file) && preg_match('/(\d+)/', file_get_contents($dir . '/' . $file), $m)) {
            [$node, $from] = [$m[1], $file];
        }
    }
    $package = json_decode((string) @file_get_contents($dir . '/package.json'), true) ?: [];
    if ($node === null && isset($package['engines']['node']) && preg_match('/(\d+)/', $package['engines']['node'], $m)) {
        [$node, $from] = [$m[1], 'engines.node in package.json'];
    }
    if ($node !== null) {
        if (in_array($node, $offered['node'], true)) {
            $values['node'] = $node;
            $notes[]        = "Node {$node}, from {$from}";
        } else {
            $values['node'] = laravel_closest_option($node, $offered['node']);
            $notes[]        = "Node {$node}, from {$from}. Lenv offers " . implode(', ', $offered['node']) . ": using {$values['node']}";
        }
    }

    foreach (['CACHE_STORE', 'CACHE_DRIVER', 'QUEUE_CONNECTION', 'SESSION_DRIVER'] as $key) {
        if (!isset($values['redis']) && $env($key) === 'redis') {
            $values['redis'] = 'yes';
            $notes[]         = "Redis, from {$key}=redis in .env.example";
        }
    }

    if (isset($composer['require']['laravel/reverb'])) {
        $values['reverb'] = 'yes';
        $notes[]          = 'Reverb, from laravel/reverb in composer.json';
    }

    return ['values' => $values, 'notes' => $notes];
}
