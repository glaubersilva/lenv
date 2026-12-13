<?php
// Finding and loading environments. Each folder in environments/ with an environment.php is one
// environment; the definition says what it asks, which files it writes and what it shows.

if (!defined('LENV_DIR')) {
    define('LENV_DIR', dirname(__DIR__));
}

/**
 * Environment names, the default one first, then alphabetically.
 */
function environment_names(): array
{
    $names = [];
    foreach (glob(LENV_DIR . '/environments/*/environment.php') as $file) {
        $names[] = basename(dirname($file));
    }
    sort($names);

    $default = default_environment_name($names);
    usort($names, fn ($a, $b) => ($b === $default) <=> ($a === $default));

    return $names;
}

function load_environment(string $name): array
{
    static $loaded = [];

    if (!isset($loaded[$name])) {
        $file = LENV_DIR . '/environments/' . $name . '/environment.php';
        if (!preg_match('/^[a-z0-9-]+$/', $name) || !is_file($file)) {
            abort("Unknown project type: {$name}");
        }
        $loaded[$name] = require $file;
    }

    return $loaded[$name];
}

/**
 * The environment that declares itself the default. It is what `lenv new` offers first, and
 * the environment of a .lando.yml written before Lenv saved the project type.
 */
function default_environment_name(?array $names = null): string
{
    $names ??= array_map(fn ($file) => basename(dirname($file)), glob(LENV_DIR . '/environments/*/environment.php'));

    foreach ($names as $name) {
        if (!empty(load_environment($name)['default'])) {
            return $name;
        }
    }

    return $names[0];
}

/**
 * The questions of an environment, keyed by option name. Option lists may depend on $answers.
 */
function environment_questions(array $env, array $answers = []): array
{
    return $env['questions']($answers);
}

/**
 * Every question key of every environment: the options `lenv new` and `lenv update` accept.
 */
function all_question_keys(): array
{
    $keys = [];
    foreach (environment_names() as $name) {
        $keys = array_merge($keys, array_keys(environment_questions(load_environment($name))));
    }

    return array_values(array_unique($keys));
}

/**
 * Stop when an option was given that the chosen environment does not ask.
 */
function reject_foreign_options(array $env, array $cli, array $own): void
{
    $keys = array_merge($own, array_keys(environment_questions($env, $cli['options'])));
    foreach (array_keys($cli['options']) as $key) {
        if (!in_array($key, $keys, true)) {
            abort("Option --{$key} does not apply to {$env['label']} projects.");
        }
    }
}

/**
 * The first broken rule stops the command. A rule runs once every value it needs is known.
 */
function check_environment_rules(array $env, array $answers): void
{
    foreach ($env['rules'] ?? [] as $rule) {
        if (array_diff($rule['keys'], array_keys($answers)) !== []) {
            continue;
        }

        $error = $rule['check']($answers);
        if ($error !== null) {
            abort($error);
        }
    }
}

/**
 * Whether the environment's answers pass every rule. Used to list valid combinations.
 */
function environment_values_valid(array $env, array $values): bool
{
    foreach ($env['rules'] ?? [] as $rule) {
        if ($rule['check']($values) !== null) {
            return false;
        }
    }

    return true;
}

function environment_supports(array $env, string $command): bool
{
    return in_array($command, $env['supports'] ?? [], true);
}

/**
 * The environment for `lenv new`: --type, a question when there is more than one, or the only one.
 */
function choose_environment(array $cli): array
{
    $names   = environment_names();
    $default = $names[0];

    $labels = array_combine($names, array_map(fn ($name) => load_environment($name)['label'], $names));
    if (count($names) > 1 && !asks_with_list($cli, 'type') && !isset($cli['options']['type'])) {
        echo "  ⓘ  Press Enter to use default. Options: " . implode(', ', array_map(fn ($name) => "{$name} ({$labels[$name]})", $names)) . "\n";
    }

    $type = count($names) > 1 || isset($cli['options']['type'])
        ? ask_choice($cli, 'type', 'Project type', $names, $default, 'project type', 'default', $labels)
        : $default;

    if (count($names) > 1) {
        echo "\n";
    }

    return load_environment($type);
}
