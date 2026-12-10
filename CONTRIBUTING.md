# Contributing

Thank you for helping to improve Vivace.

## Where to contribute

`vivace-project/html-min` is developed in this repository; its issues and pull requests belong here. The core packages (`admin-bundle`, `admin-orm-bundle`, `block-bundle`, `exporter`, `form-extensions`, `twig-extensions`) are developed in [vivace-project/core](https://github.com/vivace-project/core). How decisions are made is described in the [governance of the Vivace project](https://github.com/vivace-project/core/blob/main/GOVERNANCE.md).

## Branches and versions

`main` holds the next minor release. Maintenance branches (`1.4`, ...) exist only for supported release lines; bug fixes target the oldest supported branch they apply to and are merged upwards. This package follows Semantic Versioning: bug fixes in patch releases, compatible features in minor releases, breaking changes only in major releases. It is released on its own schedule, independent of the core packages; `composer.json` states which core versions it supports.

## Pull requests

Keep a pull request focused on one change and include tests. Before you push, run the tests, PHPStan and the coding standard check:

```bash
composer install
vendor/bin/phpunit
vendor/bin/phpstan analyse
php-cs-fixer fix --dry-run --diff
```

`composer test:all` runs all of them, PHPStan also against PHP 8.2 for `src/` (`phpstan-php82.neon.dist`). php-cs-fixer is not a Composer dependency of this package; install it globally or use its PHAR. CI runs these checks on every pull request.

Commit messages follow the Symfony convention without a component prefix, because the library is a single package: a capitalized, imperative sentence without a trailing period, for example `Keep the whitespace inside textarea elements`. After a blank line, the body explains why, in plain text wrapped at 72 characters, without Markdown headings. The pull request title is the subject of the commit.

Breaking changes need an RFC first, see the governance.

## Tests

The semantic and fuzz tests need PHP 8.4 (`Dom\HTMLDocument`); on older versions they are skipped. They parse input and output with the HTML5 parser and compare element tree, attributes, raw text and the rendered text. The JavaScript syntax check needs `node` and skips itself without it.

```bash
composer pages:fetch     # download the real-world pages (tests/pages.txt) for the semantic tests
composer benchmark       # comparison with voku/html-min and abordage/html-min, written to build/benchmark.md
```

The real-world pages change all the time and depend on external servers, so CI runs them and the benchmark weekly and on demand (`.github/workflows/pages.yml`), not on pull requests.

## Trying a change in an application

To try a change in an application before it is released, link your checkout into the application with the [Vivace CLI](https://docs.vivace-project.org/cli/). The CLI expects the checkout in a directory named `html-min` of your workspace, next to the other Vivace repositories you work on:

```bash
vivace dev:link html-min --workspace=~/Projects/vivace
vivace dev:unlink
```

The application then uses your checkout in place of the release, without a change to its `composer.json` or `composer.lock`, and `dev:unlink` switches back. [The development mode](https://docs.vivace-project.org/cli/stable/development-mode.html) explains the details.

## File headers

New PHP files start with:

```php
/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */
```

php-cs-fixer adds and checks it.

## Security

Report vulnerabilities privately, see [.github/SECURITY.md](.github/SECURITY.md).
