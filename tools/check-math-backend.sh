#!/bin/sh
set -eu
# Run inside the repository PHP container; keep the installed ini files unchanged.
backend="${1:-}"
case "$backend" in
    gmp|bcmath) ;;
    *) printf '%s\n' 'Usage: sh tools/check-math-backend.sh gmp|bcmath' >&2; exit 2 ;;
esac
cd "$(dirname "$0")/.."
scan_dir="$(mktemp -d /tmp/obfuscator-ini.XXXXXX)"
trap 'rm -rf "$scan_dir"' EXIT
for file in /usr/local/etc/php/conf.d/*.ini; do
    case "$file" in
        */docker-php-ext-gmp.ini) [ "$backend" = gmp ] || continue ;;
        */docker-php-ext-bcmath.ini) [ "$backend" = bcmath ] || continue ;;
    esac
    ln -s "$file" "$scan_dir/$(basename "$file")"
done
export PHP_INI_SCAN_DIR="$scan_dir"
php -r 'printf("PHP %s mbstring=%s gmp=%s bcmath=%s\n", PHP_VERSION, extension_loaded("mbstring") ? "yes" : "no", extension_loaded("gmp") ? "yes" : "no", extension_loaded("bcmath") ? "yes" : "no"); if (extension_loaded("gmp") === extension_loaded("bcmath")) { exit(1); }'
vendor/bin/phpunit --do-not-cache-result
php -n tools/no-dependencies.php
php -n tests/Fixtures/sqids-without-extensions.php
