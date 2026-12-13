<?php
// The shared services an environment can add to its .lando.yml. Each key matches a
// shared/fragments/<key>.yml file. `kind` is `mail` or `dbtool`; `subdomain` is where the
// service answers (http://<subdomain>.<project>.lndo.site).

return [
    'mailhog' => [
        'kind'      => 'mail',
        'label'     => 'Mailhog',
        'subdomain' => 'mailhog',
    ],
    'phpmyadmin' => [
        'kind'      => 'dbtool',
        'label'     => 'phpMyAdmin',
        'subdomain' => 'phpmyadmin',
    ],
];
