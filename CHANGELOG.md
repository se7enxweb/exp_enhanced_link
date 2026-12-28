# Changelog

## Unreleased

### Release notes

After the update, register the URLs of the enhanced links that are already stored. The first command only counts, the
second one adds the missing rows:

```bash
php extension/exp_enhanced_link/bin/php/registerurls.php
php extension/exp_enhanced_link/bin/php/registerurls.php --write
```

Until then, the URL of an older enhanced link can still be removed when another field stops using it.

### Changes

- Added: `bin/php/registerurls.php` registers the URLs of stored enhanced links.
- Fixed: An enhanced link registers its URL in `ezurl_object_link`, so a URL in use is no longer removed.
