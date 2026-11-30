# Google API client build (Post SMTP)

FluentSMTP-style tooling to refresh `../vendor_prefixed/google` for Gmail OAuth / API.

## Quick fix (PHP 8.4 deprecations)

When only explicit nullable types are needed on the current pinned tree:

```bash
php fix-implicit-nullable.php
```

## Full rebuild (Composer + PHP-Scoper)

1. Place `composer.phar` in this directory (or install Composer globally).
2. Run `php build.php` from a **short path** (Windows may fail on long paths when downloading `google/apiclient-services`).
3. Scoped output is copied to `../vendor_prefixed/google`.

`composer.json` targets `google/apiclient` **^2.18.1** with Gmail-only services, prefix `PostSMTP\Vendor` (`scoper.inc.php`).