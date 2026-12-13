<?php
// Questions with fixed options as a list you move through with the arrow keys, on a terminal.
// Without a terminal (a pipe, a script, an agent) the typed prompt of prompt.php stays.
//
// The file stands alone: an environment may copy it into its projects (its `files`), for a menu
// that runs inside the container.

/**
 * Whether the arrow-key list can run: the input and the output are a terminal, and `stty` can
 * switch the terminal to read single keys.
 */
function select_is_interactive(): bool
{
    static $interactive = null;

    return $interactive ??= stream_isatty(STDIN) && stream_isatty(STDOUT)
        && trim((string) shell_exec('stty -g < /dev/tty 2>/dev/null')) !== '';
}

/**
 * The lines of the list: the question, then one line per option. $marker names the default
 * ('default', or 'current' when updating); $descriptions maps an option to a short text. With
 * $columns, a longer line is cut: a line that wraps would break the redraw, which moves up one
 * terminal line per list line. $details maps an option to a longer text, shown under the list
 * for the highlighted option and wrapped to the width.
 */
function select_lines(string $question, array $options, int $cursor, string $default, string $marker, array $descriptions, int $columns = 0, array $details = []): array
{
    $color = getenv('NO_COLOR') === false;
    $width = max(array_map('strlen', $options));
    // Characters, not bytes, counted with PCRE: mbstring is not part of php-cli on every system.
    $fit   = fn (string $text, int $room) => $columns > 0 && preg_match_all('/./us', $text) > $room
        ? preg_replace('/^(.{' . max(1, $room - 1) . '}).*$/us', '$1', $text) . '…'
        : $text;
    $lines = [($color ? "\e[1m" : '') . $fit($question, $columns) . ($color ? "\e[0m" : '')];

    foreach (array_values($options) as $i => $option) {
        $text = str_pad($option, $width);
        if (isset($descriptions[$option])) {
            $text .= '  ' . $descriptions[$option];
        }
        if ($option === $default) {
            $text .= "  ({$marker})";
        }
        $text    = $fit($text, $columns - 2);
        $lines[] = $i === $cursor
            ? ($color ? "\e[36m" : '') . '❯ ' . $text . ($color ? "\e[0m" : '')
            : '  ' . $text;
    }

    $detail = $details[array_values($options)[$cursor]] ?? '';
    if ($detail !== '') {
        $lines[] = '';
        foreach (explode("\n", wordwrap($detail, max(20, ($columns ?: 80) - 4), "\n", true)) as $line) {
            $lines[] = '  ' . ($color ? "\e[2m" : '') . $line . ($color ? "\e[0m" : '');
        }
    }

    return $lines;
}

/**
 * Read one key from the terminal: 'up', 'down', 'enter', 'interrupt', or the character typed.
 */
function select_read_key(): string
{
    $key = fread(STDIN, 1);
    if ($key === false || $key === '') {
        return 'interrupt';
    }
    if ($key === "\e") {
        // An arrow is ESC [ A (or ESC O A); a lone ESC has nothing after it.
        stream_set_blocking(STDIN, false);
        usleep(20000);
        $rest = (string) fread(STDIN, 2);
        stream_set_blocking(STDIN, true);

        return ['[A' => 'up', 'OA' => 'up', '[B' => 'down', 'OB' => 'down'][$rest] ?? 'escape';
    }

    return ["\r" => 'enter', "\n" => 'enter', "\x03" => 'interrupt', "\x04" => 'interrupt', 'k' => 'up', 'j' => 'down'][$key] ?? $key;
}

/**
 * Let the person pick one of $options with the arrow keys, starting on $default. After the
 * choice, the list gives way to one line, "Question: answer". $hotkeys maps a typed character to
 * an option that it chooses at once (y and n on a yes/no question).
 */
function select_option(string $question, array $options, string $default, string $marker = 'default', array $descriptions = [], array $hotkeys = [], array $details = []): string
{
    $options = array_values($options);
    $cursor  = max(0, (int) array_search($default, $options, true));
    $help    = (getenv('NO_COLOR') === false ? "\e[2m" : '') . '  ↑/↓ to move, Enter to choose' . (getenv('NO_COLOR') === false ? "\e[0m" : '');

    $saved   = trim((string) shell_exec('stty -g < /dev/tty'));
    $restore = function () use ($saved): void {
        shell_exec('stty ' . escapeshellarg($saved) . ' < /dev/tty');
        echo "\e[?25h";
    };
    register_shutdown_function($restore);
    // One key at a time, no echo, and Ctrl+C arrives as a key, so the terminal is always restored.
    shell_exec('stty -icanon -echo -isig min 1 time 0 < /dev/tty');
    echo "\e[?25l";

    $drawn = 0;
    // The terminal's width, from `stty size` ("rows columns"); 80 when it does not say.
    $columns = (int) (explode(' ', trim((string) shell_exec('stty size < /dev/tty 2>/dev/null')))[1] ?? 0) ?: 80;
    $draw  = function () use (&$drawn, $question, $options, &$cursor, $default, $marker, $descriptions, $help, $columns, $details): void {
        $lines = array_merge(select_lines($question, $options, $cursor, $default, $marker, $descriptions, $columns - 1, $details), $details !== [] ? ['', $help] : [$help]);
        echo ($drawn > 0 ? "\e[{$drawn}A" : '') . "\r\e[J" . implode("\n", $lines) . "\n";
        $drawn = count($lines);
    };
    $draw();

    while (true) {
        $key = select_read_key();
        if ($key === 'interrupt') {
            echo "\e[{$drawn}A\r\e[J";
            $restore();
            // What abort() prints; written here so the file stands alone in the container.
            echo "\nError: Aborted.\n\n";
            exit(1);
        }
        if (isset($hotkeys[strtolower($key)])) {
            $cursor = array_search($hotkeys[strtolower($key)], $options, true);
            break;
        }
        if ($key === 'enter') {
            break;
        }
        if ($key === 'up' || $key === 'down') {
            $cursor = ($cursor + ($key === 'up' ? -1 : 1) + count($options)) % count($options);
            $draw();
        }
    }

    // The list gives way to one line with the answer.
    echo "\e[{$drawn}A\r\e[J" . $question . (str_ends_with($question, '?') ? ' ' : ': ') . $options[$cursor] . "\n";
    $restore();

    return $options[$cursor];
}
