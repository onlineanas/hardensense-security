# Hardensense: reversible WordPress security hardening

Hardensense is a free WordPress plugin that finds common security gaps on your site and closes them one switch at a time. Every change is tested on your live site and undone by itself if a page breaks.

**Status: early development (0.3.0). Please do not use it on a live site yet.** It is not on WordPress.org yet.

WordPress 6.2 to 7.2 · PHP 7.4 to 8.6 · Apache and Nginx · Multisite · GPL-2.0-or-later

![Dashboard with a score and the last change](docs/images/dashboard.png)

**On this page:** [What it does](#what-it-does) · [Features](#features) · [Screenshots](#screenshots) · [Install](#install) · [First steps](#first-steps) · [How a change works](#how-a-change-works) · [Undo and recovery](#undo-and-recovery) · [Supported versions](#supported-versions) · [Test results](#test-results) · [Privacy](#privacy) · [Limits](#limits) · [Planned](#planned-not-in-the-plugin-yet) · [Contribute](#contribute)

## What it does

- **Shows your open gaps.** Hardensense opens your own pages the way a bot does and lists what it finds.
- **Closes them safely.** Each control tells you what it does, what may break and how to undo it before you turn it on.
- **Proves it.** A gap only counts as closed after a test on your live site.
- **Puts things back.** If the site breaks after a change, Hardensense restores the earlier state without asking.

It never changes your posts, pages, comments, design or `wp-config.php`.

## Features

All of these work today. [Every control in detail](docs/FEATURES.md) lists the options, the risks and the way back.

| Control | What it stops | May break | Risk |
| --- | --- | --- | --- |
| **Users and login** | | | |
| Stop username scans | Bots that collect names through `?author=1`, the REST API, the sitemap and embeds | Apps that read authors without logging in | Safe |
| Use one message for failed logins | A login page that confirms which names exist | Nothing. The hint is less exact. | Safe |
| Turn off the file editors | Code changes by someone who takes over an admin account | Editing code in the admin | Safe |
| **Server and files** | | | |
| Stop PHP from running in uploads | Uploaded scripts | Rare plugins that run PHP from uploads | Safe |
| Block sensitive files | Downloads of logs, backups, database copies, `.env` and `.git` | Links to files with these names | Safe |
| Turn off directory listing | Browsing through your folders | Folders you share as a list | Safe |
| Block TRACE and TRACK | Old test methods that echo private headers. You get one line for your host, and a test that it works. | Nothing common | Safe |
| **REST API and XML-RPC** | | | |
| Block anonymous REST batch requests | The route used by the July 2026 attack on WordPress core (CVE-2026-63030) | Front ends that send batches without logging in | Safe |
| Turn off pingbacks and trackbacks | Use of your site to attack others | Notices from other blogs | Safe |
| Turn off XML-RPC | Password guessing through an old login | Jetpack and older apps | Test first |
| Limit the REST API for visitors | Everything that is not on your list, or only what is | Forms and shops that are not on the list | Advanced |
| **HTTPS and cookies** | | | |
| Send all visitors to HTTPS | Reading or changing pages on the way | Sites behind an unusual proxy | Test first |
| Always use HTTPS (HSTS) | Downgrade to HTTP, with 5 minutes to 1 year, subdomains and preload | The site can't be opened if the certificate fails | Test first |
| Load everything over HTTPS | Mixed content, without changing posts | Files on sites without HTTPS | Test first |
| Protect cookies | Theft or misuse of login cookies: Secure, HttpOnly, SameSite Lax or Strict | Strict can log people out | Test first |
| **Information** | | | |
| Show clean error pages | File paths, versions and PHP errors on error pages, with your own text | Nothing on a working site | Safe |
| Hide version details | Easy hints for bots. A small measure. | Very old publishing tools | Safe |
| **Security headers** | | | |
| X-Content-Type-Options | Files that pretend to be another type | Files sent with a wrong type | Safe |
| Referrer-Policy | Full page addresses given to other sites | Some affiliate tools | Safe |
| X-Frame-Options | Clickjacking | Pages framed by other sites on purpose | Test first |
| Permissions-Policy | Camera, microphone, location and 10 more features, by tick box | Maps or calls that need a ticked feature | Test first |
| Cross-Origin-Opener-Policy | Reaching into your window from another site | Popups that wait for an answer | Test first |
| Cross-Origin-Resource-Policy | Other sites that load your files | Images in newsletters | Advanced |
| Cross-Origin-Embedder-Policy | Embeds that have not agreed to it | Most videos, maps and adverts | Advanced |
| **Content Security Policy** | | | |
| Policy for your website | Code and content that load from places you did not allow | Nothing while it only watches. When it blocks: services that are not on your list. | Advanced |
| Policy for the admin and login page | The same for the admin | Plugin screens that load things from other sites | Advanced |

### Content Security Policy builder

A Content Security Policy is a list of places your pages may load from. If an attacker adds code that loads from somewhere else, the browser refuses it.

- **Starts by only watching.** Nothing is blocked until you choose so, and one click goes back to watching.
- **Collects what would be blocked**, and lets you allow each address with one button. Nothing is allowed by itself, because anyone can send a false report.
- **Ready lists for 11 services:** Google Fonts, Analytics and Tag Manager, Maps, reCAPTCHA, hCaptcha, Cloudflare Turnstile, YouTube, Vimeo, Stripe, PayPal and Jetpack Stats.
- **Your own addresses** for scripts, styles, images, fonts, connections, embeds, media, forms and frames. Each one is checked.
- **Strict mode** for scripts inside the page, on WordPress 6.4 and later. Only scripts that WordPress prints itself run. Themes and plugins can mark their own with `apply_filters( 'hardensense_csp_nonce', '' )`.
- **Never locks you out.** The Hardensense screens are never blocked.

Good to know: most sites have to allow scripts inside the page, and that leaves part of the protection out. A shop with WooCommerce needs “eval” for products with choices, such as a size.

**Test my site** checks all of the above and also:

- **Username leaks** in seven places, including public names and author addresses that equal the login name.
- **Encryption:** SSL 3.0, TLS 1.0, 1.1, 1.2 and 1.3, broken ciphers and ciphers without forward secrecy, with Apache and Nginx lines to give to your host. A plugin can't change these itself.
- **Advice:** weak login keys, visible PHP errors, a public debug log, an “admin” user, open rights on `wp-config.php`, phpinfo files (found by content, not name) and database copies in the public folder.

**Also included:** a one-minute set-up for a blog, business, shop or headless site, snapshots, change history, export and import, pause and resume, an emergency off switch and WP-CLI commands.

## Screenshots

| Set-up: check the plan before anything changes | Controls with options |
| --- | --- |
| ![Set-up wizard](docs/images/wizard.png) | ![Hardening screen](docs/images/hardening.png) |
| **Test my site** | **Review before applying** |
| ![Test results](docs/images/test.png) | ![Review dialog](docs/images/review.png) |
| **Security headers** | **Go back to an earlier state** |
| ![Headers screen](docs/images/headers.png) | ![Backups screen](docs/images/backups.png) |
| **Content Security Policy, watching** | |
| ![Policy with reports](docs/images/csp.png) | |

## Install

There is no release yet. To try it on a **test site**:

```bash
git clone https://github.com/onlineanas/hardensense-security.git
cd hardensense-security
npm install
tools/release.sh          # makes dist/hardensense-security.zip
```

In WordPress, open **Plugins → Add New → Upload Plugin**, choose the ZIP and activate it. On a network, activate it for the whole network. Activation changes nothing on your site.

You need `bash`, `zip` and Node.js 20 or later to build it.

## First steps

1. Open **Hardensense** in the admin menu. It tests your site once and shows the open gaps.
2. Choose **Set up in one minute** and pick your kind of site.
3. Untick what you don't want, then choose **Apply and test**. Keep the tab open.
4. Check your forms, shop and logins.
5. If you use a page cache, empty it. Old cached pages lack the new headers.

## How a change works

1. **Snapshot.** Your Hardensense settings and server rules files are saved. This is not a full site backup.
2. **Trial.** New server rules are tried in an empty folder first. If the server rejects them, nothing else is touched.
3. **Apply.** Rules go inside marked `# BEGIN Hardensense` blocks. Your own lines stay byte for byte.
4. **Test.** Your server and your browser both open the home, login and admin pages.
5. **Keep or undo.** If a page breaks, or your browser gives no answer within 25 seconds, everything is put back. If the server process dies half way, the next visit after 150 seconds undoes the change.

On Nginx, Hardensense can't write server rules. It shows the lines to copy, and says “not working” until a live test proves that they are in place.

## Undo and recovery

| Situation | What to do |
| --- | --- |
| You don't want a control any more | Turn it off, or open **Backups** and choose **Undo from here** |
| Something acts strangely | Choose **Pause protection**. Your choices are kept. |
| You can't reach the admin | Add `define( 'HARDENSENSE_DISABLE', true );` to `wp-config.php` |
| You have command line access | `wp hardensense off` |
| You leave | Deactivating removes all rules. Deleting removes settings and snapshots too, unless you choose to keep them. |

HSTS is the one exception to a quick undo, because browsers remember it. Choose **Forget it** first, then turn it off.

```text
wp hardensense status                 list the controls
wp hardensense enable <name>...       turn on, with the same tests and rollback
wp hardensense disable <name>...      turn off
wp hardensense snapshots              list snapshots
wp hardensense restore <snapshot>     go back
wp hardensense off | resume           emergency off, and back on
```

## Supported versions

| | Supported |
| --- | --- |
| WordPress | 6.2 to 7.2, single sites and networks |
| PHP | 7.4 to 8.6 |
| Apache | Rules are written for you, apart from one line against TRACE |
| Nginx | Lines to copy, checked by a live test |
| LiteSpeed and IIS | Recognised, but not tested yet |

## Test results

| Test | Result |
| --- | --- |
| 11 single sites, WordPress 6.2 to 7.2 with PHP 7.4 to 8.6, three test sets on each | All passed |
| 2 networks (multisite), WordPress 6.2 and 7.2 | All passed |
| HTTPS site, with redirect, HSTS and TLS check | 95 of 95 |
| Content Security Policy blocking, with Contact Form 7, WooCommerce and Elementor in a browser | Form, cart, checkout and editor worked |
| Nginx, with the copied lines | 16 of 16 |
| Beside 11 older plugin versions, such as WooCommerce 7.5, Jetpack 11.9 and Wordfence 7.9 | All passed |
| Database stopped in the middle of a change | 13 of 13, nothing lost |
| Admin screens in Chromium, on WordPress 6.2 and 7.2 | 30 of 30 on each |

[The full test report](docs/TESTING.md) lists every set-up and **what is not tested yet**.

## Privacy

No tracking, no adverts, no locked features and no requests to other services. Tests only open your own site. When you turn a Content Security Policy on, your visitors’ browsers report blocked content to your own site. Hardensense keeps only the kind of content, the address of the other site and the time, for at most 100 entries. It keeps no visitor, page or IP address.

## Limits

Hardening makes attacks harder. It does not remove malware, and it does not replace updates, backups, strong passwords or a firewall. No plugin can make a site impossible to hack.

## Planned, not in the plugin yet

- Vulnerability check for WordPress, PHP, plugins and themes with a suggested fix, using your own free API key
- File check against the official WordPress.org checksums, and quarantine for phpinfo files
- Login limits, two-factor login, password rules, application password control and an optional login address
- Activity log and email alerts
- A video, translations and the WordPress.org release

## Contribute

Bug reports, tests on other hosts, translations and code are welcome. Start with [CONTRIBUTING.md](CONTRIBUTING.md). Please report security problems privately, as [SECURITY.md](SECURITY.md) explains.

| Folder | Holds |
| --- | --- |
| `src/Modules` | One class for each control |
| `src/Apply` | Snapshots, live tests and rollback |
| `src/Server` | Server detection and rule files |
| `src/Headers` | Content Security Policy sources and reports |
| `src/Scan` | Test my site |
| `app/src` | Admin screens (React) |
| `tests` | Unit, integration and browser tests, and the Docker lab |

## License

[GPL-2.0-or-later](LICENSE)
