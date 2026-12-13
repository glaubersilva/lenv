<?php
// Runtime Xdebug state, for environments that declare support for the lenv xdebug command.

function format_xdebug_runtime_status(?array $runtime): string
{
    if ($runtime === null) {
        return 'n/a (lando is not running)';
    }

    if (!$runtime['loaded']) {
        return 'disabled';
    }

    $mode = $runtime['mode'] ?? '';

    return 'enabled' . ($mode !== '' ? " (mode={$mode})" : '');
}

function print_xdebug_status_lines(string $configured, ?array $runtime): void
{
    echo "Xdebug:\n";
    echo "  configured:  {$configured}\n";
    echo "  runtime:     " . format_xdebug_runtime_status($runtime) . "\n";
}

function get_lando_xdebug_runtime_status(string $projectDir): ?array
{
    $php = <<<'PHP'
php -r 'if (!extension_loaded("xdebug")) { echo json_encode(["loaded" => false]); exit; } echo json_encode(["loaded" => true, "mode" => ini_get("xdebug.mode")]);'
PHP;
    $cmd    = 'cd ' . escapeshellarg($projectDir) . ' && lando ssh -s appserver -c ' . escapeshellarg($php) . ' 2>/dev/null';
    $output = shell_exec($cmd);

    if ($output === null || trim($output) === '') {
        return null;
    }

    $decoded = json_decode(trim($output), true);

    return is_array($decoded) ? $decoded : null;
}
