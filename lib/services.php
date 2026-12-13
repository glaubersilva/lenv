<?php
// The shared services of a project (shared/fragments/): the mail catcher and the database tool,
// and the rule of which database tools serve which database.

/**
 * Metadata of every fragment: its kind (mail or dbtool), the label shown to people and the
 * subdomain it answers on.
 */
function fragment_catalog(): array
{
    static $catalog = null;

    return $catalog ??= require LENV_DIR . '/shared/fragments/fragments.php';
}

/**
 * The shared services of a project, in the order they go into the .lando.yml.
 */
function project_services(array $env, array $values): array
{
    $services = [];
    foreach ($env['fragments']($values) as $name) {
        $services[$name] = ['name' => $name] + fragment_catalog()[$name];
    }

    return $services;
}

/**
 * The database tools that can manage $database (e.g. `mysql:8.0`, `postgres:16`), in the order
 * offered, followed by `none`. The first one is the default for a new project.
 */
function db_tool_options(string $database): array
{
    $engine = strtok($database, ':');
    $tools  = [];
    foreach (fragment_catalog() as $name => $fragment) {
        if ($fragment['kind'] === 'dbtool' && in_array($engine, $fragment['engines'], true)) {
            $tools[] = $name;
        }
    }
    $tools[] = 'none';

    return $tools;
}

/**
 * The database tool question, for an environment's questions. Its options depend on the database
 * answered before it.
 */
function db_tool_question(string $database): array
{
    $options = db_tool_options($database);

    return [
        'label'   => 'Database tool',
        'invalid' => 'database tool',
        'summary' => 'DB tool',
        'options' => $options,
        'default' => $options[0],
    ];
}

/**
 * The fragment names of a project's shared services: the mail catcher, then the database tool.
 */
function shared_service_fragments(string $mail, string $dbTool): array
{
    return $dbTool === 'none' ? [$mail] : [$mail, $dbTool];
}
