# Contributing

Thank you for helping. Bug reports, tests on other servers and hosts, translations and code are all useful.

## Rules every change must keep

- Nothing on a site changes until the owner applies it, and every change can be undone.
- Never change posts, pages, comments, design or `wp-config.php`. Never delete or repair a database.
- No tracking, ads or locked features. No request to another service unless the owner turned it on.
- A control counts as closed only after a test on the live site.
- Keep the plugin small. Do not add a library when WordPress already has one.
- **Never commit secrets**: API keys, passwords, tokens, real site addresses, email addresses or logs from a real site. Check screenshots too.

## Before you open a pull request

1. `npm run build && npm test`
2. Coding standards: `phpcs` with [WPCS](https://github.com/WordPress/WordPress-Coding-Standards) and PHPCompatibilityWP. The rules are in `phpcs.xml.dist`.
3. Integration tests on a fresh Docker site:
   ```bash
   tests/lab/site.sh demo 7.2 wordpress:7.2-php8.3-apache 8101
   python3 tests/integration/run.py demo 8101
   tests/lab/site.sh demo 7.2 wordpress:7.2-php8.3-apache 8101
   python3 tests/integration/hardening.py demo 8101
   ```
   `tests/lab/matrix.sh` runs them on all 13 set-ups.
4. Say in the pull request what you tested, and what you did not.

## Adding a control

Add a class in `src/Modules` that extends `Module`, list it in `src/Core/class-plugin.php`, and give it a `verify()` that tests the live site. Add it to `tests/integration/hardening.py`, then run `php tools/features.php` to update the feature list.
