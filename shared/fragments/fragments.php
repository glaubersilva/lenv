<?php
// The shared services an environment can add to its .lando.yml. Each key matches a
// shared/fragments/<key>.yml file. `kind` is `mail` or `dbtool`; `subdomain` is where the
// service answers (http://<subdomain>.<project>.lndo.site); `plugin` is the Lando plugin the
// service type needs, checked by lenv doctor.

return [
    'mailpit' => [
        'kind'      => 'mail',
        'label'     => 'Mailpit',
        'subdomain' => 'mail',
        'plugin'    => '@lando/mailpit',
    ],
    'phpmyadmin' => [
        'kind'      => 'dbtool',
        'label'     => 'phpMyAdmin',
        'subdomain' => 'phpmyadmin',
        'plugin'    => '@lando/phpmyadmin',
    ],
];
