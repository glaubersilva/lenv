<?php
// The shared services an environment can add to its .lando.yml. Each key matches a
// shared/fragments/<key>.yml file.
//
// - kind: `mail` or `dbtool`. Every service of a kind answers on the same subdomain, so changing
//   the tool never changes the address (mail.<project>.lndo.site, db.<project>.lndo.site).
//   The Lando service keeps the tool's own name: Lando mounts a home volume per service at
//   /var/www, where phpMyAdmin and Adminer keep their code, so a shared name would keep serving
//   the previous tool after a switch.
// - engines: for a database tool, the database engines it manages (db_tool_options()).
// - plugin: the Lando plugin the service type needs, checked by lenv doctor.

return [
    'mailpit' => [
        'kind'      => 'mail',
        'label'     => 'Mailpit',
        'subdomain' => 'mail',
        'plugin'    => '@lando/mailpit',
    ],
    'adminer' => [
        'kind'      => 'dbtool',
        'label'     => 'Adminer',
        'subdomain' => 'db',
        'engines'   => ['mysql', 'mariadb', 'postgres'],
    ],
    'phpmyadmin' => [
        'kind'      => 'dbtool',
        'label'     => 'phpMyAdmin',
        'subdomain' => 'db',
        'engines'   => ['mysql', 'mariadb'],
        'plugin'    => '@lando/phpmyadmin',
    ],
];
