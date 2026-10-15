# Translations

Simple Image Optimizer 1.1.0 uses **English source strings** and bundles a complete **French (fr_FR)** translation for PHP and JavaScript. No translation download is needed. WordPress selects the current administrator's profile language, falling back to the site language. Other locales fall back to English until a matching catalog is installed.

The POT contains 238 messages. The French PO is editable; its MO serves PHP, and the JSON catalog serves wp.i18n under the simple-image-optimizer domain. Plural forms and formatting parameters are included. Existing database log messages retain their original language.

## Rebuilding from the development repository

With WP-CLI installed locally (these commands use .dev/wp-cli.phar):

~~~powershell
php -d extension=mbstring .dev/wp-cli.phar i18n make-pot simple-image-optimizer simple-image-optimizer/languages/simple-image-optimizer.pot --domain=simple-image-optimizer
python tools/build-translations.py
php -d extension=mbstring .dev/wp-cli.phar i18n make-mo simple-image-optimizer/languages
php -d extension=mbstring .dev/wp-cli.phar i18n make-json simple-image-optimizer/languages --no-purge --pretty-print
~~~

Update tools/translations-fr.json first: the Python builder rejects missing messages and mismatched parameters/plurals. --no-purge retains JavaScript strings in the PO. The JSON filename derives from admin/js/optimizer.js; regenerate after changing this path. Avoid naming the script admin.js: WP-CLI 2.12.0 treats its ending as a minified filename when generating JSON.

For another locale, copy the POT into simple-image-optimizer-<locale>.po, translate it with a gettext editor, then generate MO and JSON using the last two commands. Preserve the domain, formatting parameters and the language's plural rules. WordPress also supports language packs in its standard global language directory.

Validate in a real administrator session. Developer checks are in tests/locales.php and tests/browser.cjs; the browser suite accepts SIO_TEST_LOCALE=fr_FR or en_US. This variable does not change the WordPress user profile: set the administrator language first.

Reference: [WP-CLI internationalization commands](https://developer.wordpress.org/cli/commands/i18n/).
