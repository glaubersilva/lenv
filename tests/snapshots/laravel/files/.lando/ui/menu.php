<?php
// php .lando/ui/menu.php <file>
//
// Run by `lando laravel-install` inside the container, on a terminal, when no --ui was given.
// Shows the choices of choices.txt as an arrow-key list (select.php, the list lenv new uses):
// each line has the choice and the first sentence of its text, and the whole text of the
// highlighted choice is shown under the list. Writes the chosen one to <file>.
//
// Without the arrow-key list (no stty, say), it prints choices.txt and asks for a typed choice.

require __DIR__ . '/select.php';

$file  = $argv[1] ?? '';
$text  = file_get_contents(__DIR__ . '/choices.txt');
$lines = explode("\n", $text);

// "  <choice>   [(default)] <text>", with the rest of the text on indented lines below.
$choices = [];
$default = null;
$current = null;
foreach (array_slice($lines, 1) as $line) {
    if (preg_match('/^  (\S+)\s+(\(default\)\s*)?(.*)$/', $line, $m)) {
        $current           = $m[1];
        $choices[$current] = $m[3];
        if ($m[2] !== '') {
            $default = $current;
        }
    } elseif ($current !== null && trim($line) !== '') {
        $choices[$current] .= ' ' . trim($line);
    }
}
$default ??= array_key_first($choices);

if (select_is_interactive()) {
    $question = preg_replace('/\s*\(.*\)$/', '', $lines[0]);
    $first    = array_map(fn ($text) => preg_match('/^.*?\.(?=\s|$)/', $text, $m) ? $m[0] : $text, $choices);
    $choice   = select_option($question, array_keys($choices), $default, 'default', $first, [], $choices);
} else {
    echo $text;
    echo "Screens [{$default}]: ";
    $choice = trim((string) fgets(STDIN)) ?: $default;
}

file_put_contents($file, $choice);
