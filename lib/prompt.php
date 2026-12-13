<?php
// Questions, confirmations and command-line options.

function prompt(string $question, string $default = ''): string
{
    $hint  = $default !== '' ? " [{$default}]" : '';
    echo "{$question}{$hint}: ";
    $input = trim((string) fgets(STDIN));
    return $input !== '' ? $input : $default;
}

function confirm(string $question, string $default = 'y'): bool
{
    if (select_is_interactive()) {
        $answer = select_option($question, ['Yes', 'No'], $default === 'y' ? 'Yes' : 'No', 'default', [], ['y' => 'Yes', 'n' => 'No']);

        return $answer === 'Yes';
    }

    return strtolower(prompt("{$question} [y/n]", $default)) === 'y';
}

function abort(string $message): void
{
    echo "\nError: {$message}\n\n";
    exit(1);
}

function box(string $title): void
{
    $width    = 42;
    $padTotal = max(0, $width - strlen($title));
    $padLeft  = (int) floor($padTotal / 2);
    $padRight = (int) ceil($padTotal / 2);
    $line     = str_repeat(' ', $padLeft) . $title . str_repeat(' ', $padRight);
    echo "\n╔" . str_repeat('═', $width) . "╗\n";
    echo "║{$line}║\n";
    echo "╚" . str_repeat('═', $width) . "╝\n\n";
}

/**
 * Split command arguments into positional values and --key=value / --flag options.
 * Every option must be listed in $allowed.
 */
function parse_cli_args(array $args, array $allowed): array
{
    $positional = [];
    $options    = [];

    foreach ($args as $arg) {
        if (!str_starts_with($arg, '--')) {
            $positional[] = $arg;
            continue;
        }

        [$key, $value] = array_pad(explode('=', substr($arg, 2), 2), 2, null);
        if (!in_array($key, $allowed, true)) {
            abort("Unknown option: --{$key}");
        }
        $options[$key] = $value ?? true;
    }

    return ['args' => $positional, 'options' => $options];
}

/**
 * The answer to a question: the --key option when given, the default under --yes, or a prompt.
 */
function ask(array $cli, string $key, string $question, string $default = ''): string
{
    if (array_key_exists($key, $cli['options'])) {
        $value = $cli['options'][$key];
        if ($value === true) {
            abort("Option --{$key} needs a value, e.g. --{$key}=...");
        }

        return $value;
    }

    if (!empty($cli['options']['yes'])) {
        return $default;
    }

    return prompt($question, $default);
}

/**
 * The answer to a question with fixed options: the --key option when given, the default under
 * --yes, the arrow-key list on a terminal, or a typed prompt. An answer that is not one of the
 * options stops with $invalid in the message.
 */
function ask_choice(array $cli, string $key, string $question, array $options, string $default, string $invalid, string $marker = 'default', array $descriptions = []): string
{
    if (!array_key_exists($key, $cli['options']) && empty($cli['options']['yes']) && select_is_interactive()) {
        return select_option($question, $options, $default, $marker, $descriptions);
    }

    $value = ask($cli, $key, $question, $default);
    if (!in_array($value, $options, true)) {
        abort("Invalid {$invalid}. Choose from: " . implode(', ', $options));
    }

    return $value;
}

/**
 * Whether ask_choice() shows the arrow-key list for $key (and not a typed prompt).
 */
function asks_with_list(array $cli, string $key): bool
{
    return !array_key_exists($key, $cli['options']) && empty($cli['options']['yes']) && select_is_interactive();
}

/**
 * A yes/no confirmation that --yes answers with yes.
 */
function ask_confirm(array $cli, string $question, string $default = 'y'): bool
{
    if (!empty($cli['options']['yes'])) {
        return true;
    }

    return confirm($question, $default);
}

/**
 * Ask every question an environment declares, in order, and return the answers.
 *
 * $current holds the project's values when updating (they become the defaults), or null when
 * creating a project. $suggested holds defaults for a new project that differ from the
 * environment's (what an existing app asks for). Rules run as soon as every value they need is
 * known, so an invalid combination stops at the same point it would on the terminal.
 */
function ask_environment_questions(array $env, array $cli, ?array $current, array $answers = [], array $suggested = []): array
{
    $hint  = $current === null ? 'Press Enter to use default' : 'Press Enter to keep current';
    $first = true;

    foreach (array_keys(environment_questions($env, $answers)) as $key) {
        // Asked again on every step: an option list may depend on an earlier answer.
        $question = environment_questions($env, $answers)[$key];
        $options  = $question['options'];
        $default = $current[$key] ?? $suggested[$key] ?? $question['default'];

        // An answer the environment no longer offers (e.g. after another answer changed) is not a default.
        if (!in_array($default, $options, true)) {
            $default = $question['default'];
        }

        // A question with one option answers itself; an option that names something else is
        // still refused below.
        if (count($options) === 1 && !array_key_exists($key, $cli['options'])) {
            $answers[$key] = $options[0];
            check_environment_rules($env, $answers);
            continue;
        }

        // The arrow-key list shows the options and the default itself; a typed prompt needs the hint.
        $list = asks_with_list($cli, $key);
        echo ($first && $current !== null ? '' : "\n") . ($list ? '' : "  ⓘ  {$hint}. Options: " . implode(', ', $options) . "\n");
        $first = false;
        if (isset($question['note'])) {
            echo $question['note']($current);
        }

        $value = ask_choice($cli, $key, $question['label'], $options, $default, $question['invalid'], $current === null ? 'default' : 'current');

        $confirm = $question['confirm'] ?? null;
        $changed = $current === null || $value !== ($current[$key] ?? null);
        if ($confirm !== null && $changed && $confirm['when']($value)) {
            $confirm['warning']();
            if (!ask_confirm($cli, $confirm['question'], $confirm['default'])) {
                abort('Aborted.');
            }
        }

        $answers[$key] = $value;
        check_environment_rules($env, $answers);
    }

    return $answers;
}
