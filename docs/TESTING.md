# Test results

Version 0.4.0, 31 December 2026. Every result comes from a run on real WordPress sites in Docker, with MariaDB. The lab scripts are in `tests/lab`, so you can repeat them.

## Every supported set-up

Four test sets ran, each on a fresh site: `run.py` (changes, rollback and recovery), `hardening.py` (each control on and off), `csp.py` (Content Security Policy) and `scanner.py` (inventory, vulnerability check, file check and quarantine).

| WordPress | PHP | Type | run.py | hardening.py | csp.py | scanner.py |
| --- | --- | --- | --- | --- | --- | --- |
| 7.2 | 7.4, 8.3, 8.6 | Single | 61 of 61 on each | 83 of 83 on each | 61 of 61 on each | 108 of 108 on each |
| 7.0.9 | 7.4, 8.5 | Single | 61 of 61 on each | 83 of 83 on each | 61 of 61 on each | 108 of 108 on each |
| 6.9.12 | 7.4, 8.4 | Single | 61 of 61 on each | 83 of 83 on each | 61 of 61 on each | 108 of 108 on each |
| 6.6.12 | 7.4, 8.3 | Single | 61 of 61 on each | 83 of 83 on each | 61 of 61 on each | 108 of 108 on each |
| 6.2.16 | 7.4, 8.2 | Single | 61 of 61 on each | 83 of 83 on each | 60 of 60 on each | 108 of 108 on each |
| 7.2 | 8.3 | Network | 63 of 63 | 83 of 83 | 61 of 61 | 108 of 108 |
| 6.2.16 | 7.4 | Network | 63 of 63 | 83 of 83 | 60 of 60 | 108 of 108 |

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

### Content Security Policy

- **Headers:** one watching header or one blocking header, separate for the website and the admin. The policy that WordPress 7.2 sends itself, or one from another plugin, stays in place.
- **Bad input:** 14 kinds of invalid addresses are dropped, such as `*`, `javascript:` and attempts to add a second rule or header.
- **Forged reports:** 14 kinds change nothing, such as broken JSON, deep nesting, large bodies, reports about another site and reports from browser extensions. A flood of 150 different reports stores at most 20 a minute, and the list never passes 100.
- **Privacy:** paths, queries and page addresses are not stored. Visitors and subscribers can't read or clear the list.
- **Strict mode:** a new nonce for every page view, and every script that WordPress prints carries it. WordPress 6.2 does not offer the mode.

In Chromium, on WordPress 6.2 and 7.2: watching blocks nothing, blocking stops an unknown script and eval, an allowed picture still loads, and WordPress’s own home page and 11 admin screens break no rule.

| Plugin, with both policies blocking | Result on WordPress 6.2.16 |
| --- | --- |
| Contact Form 7 5.1.6 | The form checks and answers. Nothing was blocked. |
| WooCommerce 7.5.1 | Cart and checkout open. Choosing a product colour only works with eval allowed. |
| Elementor 3.12.0 | The editor and its preview open. Google Fonts and the code field’s script from cdnjs.cloudflare.com were blocked until allowed. |

### Vulnerability check

**The answers came from a stand-in server with invented records, not from Wordfence or WPScan, because we have no key for either.** Their format was taken from their own open-source tools. The checksums of WordPress and Akismet were the real ones.

- **Consent:** nothing is asked before set-up. The Wordfence request holds the key and no plugin names.
- **Key:** not readable in the database, the export, the screen, the email or the debug log.
- **Large list:** 125 MB is read with a memory limit of 128 MB. The highest use was 17 MB. Only matches are stored, and the download is deleted.
- **Bad answers:** 16 kinds, such as a download cut off at three places, an empty list, a web page, a broken record, a refused key, a redirect to an internal address and too many requests. Each one says so, keeps the last good result and never shows anything as clear.
- **No false “fine”:** an updated plugin, a result older than three days, a used-up WPScan quota and a private plugin don’t show as “No known issue”.
- **Advice:** update, maker, replace, delete and WordPress itself.
- **File check:** untouched WordPress and Akismet match. A changed, a missing and an added file are found, also a hidden one. A path trick in a checksum list is ignored.
- **Quarantine:** only phpinfo files can be moved. They come back byte for byte, and a new file with the same name is never overwritten.
- **Daily check, email, Site Health and WP-CLI** work, and deactivating and deleting clean up.

## Other tests

| Test | Set-up | Result |
| --- | --- | --- |
| HTTPS site (`hardening.py ... https`) | WordPress 7.2, PHP 8.3 | 95 of 95 |
| Nginx (`nginx.py`) | WordPress 7.2, PHP 8.3 | 16 of 16. Nothing is written, Nginx accepts the lines to copy, and the live test then sees them work. |
| Database stopped in the middle of a change (`db_outage.py`) | WordPress 7.2, PHP 8.3 | 13 of 13. Rules were put back while the database was down. No file or content was lost. |
| Admin screens in Chromium (`screens.mjs`) | WordPress 7.2 with PHP 8.3, and 6.2.16 with PHP 7.4 | 30 of 30 on each |
| Inventory screen in Chromium (`scanner.mjs`) | WordPress 7.2 with PHP 8.3, and 6.2.16 with PHP 7.4 | 14 of 14 on each |
| Apache with TRACE and directory listing open (`hardening.py`) | WordPress 7.2, PHP 8.3 | 87 of 87 |
| TLS check against four server set-ups | Apache, OpenSSL 3.5 | Right each time for TLS 1.0 to 1.3 and for ciphers without forward secrecy |
| Unit tests (`npm test`) | Node 22, PHP | 16 of 16 |
| WordPress coding standards and PHPCompatibilityWP | | No errors or warnings |
| Plugin Check | WordPress 7.2 | No errors. 5 warnings: 4 about `ini_set`, which “Show clean error pages” uses on purpose to hide PHP errors from visitors, and 1 about putting a file from quarantine back into the main folder, where it came from. One rule is turned off for the list of service addresses, because it takes them for files that the plugin loads. They are only names in a header. |

Not repeated for 0.4.0, because that code did not change: the TRACE server test (0.2.0), the database test and the three plugins with a blocking policy (0.3.0). After the matrix, only one link on the Inventory screen changed. Its browser test was then repeated.

## Beside older plugins

`compat.py` on WordPress 6.2.16 with PHP 7.4. For each plugin, 20 controls were applied together, pages were compared before and after, and everything was turned off again.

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

- The real Wordfence and WPScan services with a real key
- A real download of the large list on slow shared hosting
- A site with hundreds of plugins
- LiteSpeed and IIS
- A server that really accepts SSL 3.0, RC4 or 3DES. Current OpenSSL no longer has them, so only the code that reads the answer was tested.
- WordPress in its own folder, and subdomain networks
- Sites behind a real proxy or CDN, and pages from an active page cache
- Real pages of Stripe, PayPal, Google and the other listed services with a blocking policy. Their lists follow each service’s own documentation where it has one.
- A complete checkout with payment, and a connected Jetpack
- Browsers other than Chromium
- Screen readers and right-to-left languages
- Real shared hosting

## Runs that needed a second try

- **A login dropped on fresh networks.** On some networks that were only seconds old, WordPress refused the first admin login for a moment, so the rest of that test run stopped. It was seen on WordPress 6.2.16 and 7.2, and earlier also with Hardensense turned off. The account and the login session were intact in the database. The cause is not known. The network row for `hardening.py` on 6.2.16 comes from repeated runs: 2 of 3 passed fully, and 1 stopped at this login.
- **The same login on a network of version 0.4.0.** `csp.py` stopped at the first login of a test subscriber on WordPress 7.2. Two repeats on fresh networks gave 61 of 61.
- **A draft counted as a change.** On WordPress 6.2.16 with PHP 8.2, `csp.py` first gave 59 of 60, because WordPress saved its own “Quick Draft” when the dashboard was opened during the test. The test now opens the dashboard before it takes the checksums, and the run was repeated.
