# Release Checklist

## Pre-release

- [ ] Version bumped in `local-external-script-cacher.php`, `readme.txt`
      (`Stable tag`), `CHANGELOG.md`.
- [ ] `php -l` passes for all PHP files.
- [ ] `php tests/standalone/run.php` → all pass.
- [ ] `composer test` (PHPUnit) passes on supported PHP/WP matrix.
- [ ] `composer lint` (PHPCS) clean.
- [ ] WordPress Plugin Check tool passes.
- [ ] Manual browser pass of all 7 screens (empty + populated states).
- [ ] Google Fonts localize → verify → rollback cycle confirmed on a real site.
- [ ] Genuine screenshots captured and referenced.
- [ ] `readme.txt` "Tested up to" updated.

## Packaging

- [ ] Build a ZIP excluding `vendor/`, `node_modules/`, `tests/`, `.github/`,
      dotfiles and docs not needed at runtime.
- [ ] No secrets, private URLs, debug artifacts or local logs committed.
- [ ] `uninstall.php` present and correct.

## Do not claim

- Do not state the plugin is published/approved on WordPress.org until it is.
- Do not state legal GDPR compliance — only technical risk reduction.
