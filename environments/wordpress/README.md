# WordPress environment

Lando's `wordpress` recipe with Apache, Nginx or LiteSpeed, or a custom FrankenPHP appserver.
`lenv new` asks for the PHP version, the database, the webserver and Xdebug; then
`lando start` and `lando wp-install` give a working site.

The options, the URLs and the known issues are in the [main README](../../README.md) for now.

| File | What it is |
|---|---|
| `environment.php` | The definition: questions, rules, templates, files, URLs |
| `e2e.php` | The end-to-end checks run by `tests/e2e.php` |
| `templates/` | Everything that goes into a WordPress project |
