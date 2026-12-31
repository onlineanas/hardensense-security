# Test results

Version 0.1.0, 31 December 2026. Every result here comes from a run on real WordPress sites in Docker (Apache, MariaDB).

## Integration tests

`tests/integration/run.py`, each on a fresh site. Multisite has one more test.

| WordPress | PHP | Type | Passed |
| --- | --- | --- | --- |
| 7.2 | 7.4, 8.3, 8.6 | Single | 59 of 59 on each |
| 7.0.9 | 7.4, 8.5 | Single | 59 of 59 on each |
| 6.9.12 | 7.4, 8.4 | Single | 59 of 59 on each |
| 6.6.12 | 7.4, 8.3 | Single | 59 of 59 on each |
| 6.2.16 | 7.4, 8.2 | Single | 59 of 59 on each |
| 7.2 | 8.3 | Multisite | 60 of 60 |
| 6.2.16 | 7.4 | Multisite | 60 of 60 |

What they cover:

- **Permissions:** visitors, subscribers, requests without a nonce and site admins of a network are refused. A path trick in a snapshot id and a bad import are refused.
- **Controls:** each is open before, works after, and is verified on the live site. Normal uploads, the public REST API and logged-in batch requests still work.
- **Rollback:** an invalid rule, a rule that breaks the site, a PHP fatal error, a browser that says the site is broken, a browser that never answers, and a process that is killed half way.
- **Undo:** restore, export, import, pause, resume, the off switch, deactivation and uninstall. The site's own rules come back byte for byte.
- **Content:** posts, pages, terms, comments and links have the same checksums before and after.
- **PHP warnings:** none from the plugin, with debugging on.

## Other tests

| Test | Set-up | Result |
| --- | --- | --- |
| Database stopped in the middle of a change (`db_outage.py`) | WordPress 7.2, PHP 8.3 | 11 of 11. Rules were put back while the database was down. No file or content was lost. |
| Admin screens in Chromium (`tests/e2e/screens.mjs`) | WordPress 7.2 with PHP 8.3, and 6.2.16 with PHP 7.4 | 6 of 6 on each |
| Unit tests (`npm test`) | Node 22 | 6 of 6 |
| WordPress coding standards and PHPCompatibilityWP | | No errors or warnings |
| Plugin Check | WordPress 7.2 | No errors found |

## Not tested yet

- Nginx, LiteSpeed and IIS
- WordPress in its own folder, and subdomain networks
- Other browsers than Chromium
- Other plugins, including older ones, and page caches
- Screen readers and right-to-left languages
- Real shared hosting

## Known behaviour in the test lab

On some fresh WordPress 7.2 networks the first admin login was dropped shortly after it was made. This also happened with Hardensense turned off, and logging in again worked. The cause is not known. It did not come back in the last 16 fresh networks checked for it.
