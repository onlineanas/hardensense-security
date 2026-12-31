# Test results

Version 0.2.0, 31 December 2026. Every result comes from a run on real WordPress sites in Docker, with MariaDB. The lab scripts are in `tests/lab`, so you can repeat them.

## Every supported set-up

Two test sets ran on a fresh site each time: `run.py` (changes, rollback and recovery) and `hardening.py` (each control on and off).

| WordPress | PHP | Type | run.py | hardening.py |
| --- | --- | --- | --- | --- |
| 7.2 | 7.4, 8.3, 8.6 | Single | 61 of 61 on each | 83 of 83 on each |
| 7.0.9 | 7.4, 8.5 | Single | 61 of 61 on each | 83 of 83 on each |
| 6.9.12 | 7.4, 8.4 | Single | 61 of 61 on each | 83 of 83 on each |
| 6.6.12 | 7.4, 8.3 | Single | 61 of 61 on each | 83 of 83 on each |
| 6.2.16 | 7.4, 8.2 | Single | 61 of 61 on each | 83 of 83 on each |
| 7.2 | 8.3 | Network | 63 of 63 | 83 of 83 |
| 6.2.16 | 7.4 | Network | 63 of 63 | 83 of 83 |

### Changes, rollback and recovery

- **Permissions:** visitors, subscribers, requests without a nonce and site admins of a network are refused. A path trick in a snapshot id and a bad import are refused.
- **Rollback:** an invalid rule, a rule that breaks the site, a PHP fatal error, a browser that says the site is broken, a browser that never answers, two changes at once, and a server process that is killed half way.
- **Undo:** restore, export, import, pause, resume, the off switch, deactivation and uninstall. The site's own rules come back byte for byte.
- **Content:** posts, pages, terms, comments and links have the same checksums before and after.
- **PHP warnings:** none from the plugin, with debugging on.

### Each control

- Open before, closed after, open again when turned off, as a visitor sees it. The lab's own Apache settings already close directory listing and TRACE, so these were tested on a server where both were open.
- The plugin's own verdict is compared with what the visitor sees. No open gap is called closed.
- Still works with all controls on: pages, uploads, embeds, logging in, the lost password form, WP-CLI, the editor and the REST API for administrators.
- Options: hostile text in error pages and header lists can't add server rules. Strict cookies, allow and block lists, DENY, HSTS preload and HSTS undo work.

## Other tests

| Test | Set-up | Result |
| --- | --- | --- |
| HTTPS site (`hardening.py ... https`) | WordPress 7.2, PHP 8.3 | 95 of 95 |
| Nginx (`nginx.py`) | WordPress 7.2, PHP 8.3 | 16 of 16. Nothing is written, Nginx accepts the lines to copy, and the live test then sees them work. |
| Database stopped in the middle of a change (`db_outage.py`) | WordPress 7.2, PHP 8.3 | 13 of 13. Rules were put back while the database was down. No file or content was lost. |
| Admin screens in Chromium (`screens.mjs`) | WordPress 7.2 with PHP 8.3, and 6.2.16 with PHP 7.4 | 17 of 17 on each |
| Apache with TRACE and directory listing open (`hardening.py`) | WordPress 7.2, PHP 8.3 | 87 of 87 |
| TLS check against four server set-ups | Apache, OpenSSL 3.5 | Right each time for TLS 1.0 to 1.3 and for ciphers without forward secrecy |
| Unit tests (`npm test`) | Node 22, PHP | 16 of 16 |
| WordPress coding standards and PHPCompatibilityWP | | No errors or warnings |
| Plugin Check | WordPress 7.2 | No errors. 4 warnings about `ini_set`, which “Show clean error pages” uses on purpose to hide PHP errors from visitors. |

The older plugin and database tests ran just before the last small change, which only touched the TRACE control.

## Beside older plugins

`compat.py` on WordPress 6.2.16 with PHP 7.4. For each plugin, 18 controls were applied together, pages were compared before and after, and everything was turned off again.

| Plugin | Result |
| --- | --- |
| Contact Form 7 5.1.6 | Passed, and a visitor could send a form |
| WooCommerce 7.5.1 | Passed, and a visitor could fill the cart |
| Jetpack 11.9 (not connected) | Passed |
| Elementor 3.12.0 | Passed |
| Yoast SEO 20.4 | Passed |
| Wordfence 7.9.1 | Passed |
| Really Simple SSL 6.2.3 | Passed |
| Limit Login Attempts Reloaded 2.25.15 | Passed |
| WP Super Cache 1.9.4 (caching not turned on) | Passed |
| Akismet 5.1 | Passed |
| Classic Editor 1.6.3 | Passed |
| All-In-One Security 5.1.6 | Not tested. It stops with a PHP error of its own when WP-CLI activates it, also without Hardensense. |
| Contact Form 7 6.1 | Not tested here. It needs WordPress 6.7. |

## Not tested yet

- LiteSpeed and IIS
- A server that really accepts SSL 3.0, RC4 or 3DES. Current OpenSSL no longer has them, so only the code that reads the answer was tested.
- WordPress in its own folder, and subdomain networks
- Sites behind a real proxy or CDN, and pages from an active page cache
- A complete checkout with payment, and a connected Jetpack
- Browsers other than Chromium
- Screen readers and right-to-left languages
- Real shared hosting

## Known behaviour in the test lab

On some fresh WordPress 7.2 networks the first admin login was dropped shortly after it was made. This also happened with Hardensense turned off, and logging in again worked. The cause is not known. It has not come back in later runs.
