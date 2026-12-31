=== Hardensense Security ===
Contributors: ianas
Tags: security, hardening, vulnerability scanner, security headers, rest api
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Close common WordPress security gaps. Each change is tested on your live site and undone if a page breaks.

== Description ==

Hardensense shows which common gaps are open on your site and closes them one switch at a time.

* Nothing changes until you choose Apply.
* A snapshot of the settings and server rules is saved before every change.
* After a change, Hardensense tests your site from the server and from your browser. If a page breaks, it puts everything back.
* A gap only counts as closed after a test on your live site.
* Your posts, pages, comments and design are never changed.
* No tracking, ads or locked features. No other service is asked before you set up the vulnerability check yourself.

= 26 controls =

* Users and login: stop username scans, one message for failed logins, no file editors.
* Server and files: no PHP in uploads, no access to logs, backups and other sensitive files, no directory listing, no TRACE requests.
* REST API and XML-RPC: block anonymous batch requests, turn off XML-RPC or only pingbacks, limit the REST API for visitors with your own list.
* HTTPS and cookies: redirect to HTTPS, HSTS, fix mixed content without changing posts, Secure, HttpOnly and SameSite cookies.
* Information: clean error pages with your own text, no version details.
* Security headers: X-Content-Type-Options, X-Frame-Options, Referrer-Policy, Permissions-Policy and the Cross-Origin policies.
* Content Security Policy: a builder that starts by only watching, collects what would be blocked, and has ready lists for services such as Google Fonts, YouTube, Stripe and PayPal.

= Vulnerability check =

* Lists WordPress, PHP, the database, plugins and themes with their versions, and says when your PHP version stops getting security fixes.
* Compares them with Wordfence Intelligence or WPScan, using your own free key, and suggests a fix for each finding.
* Never calls something safe that was not checked: a failed, cut-off or old check shows as "Not checked".
* Finds plugins that WordPress.org closed or that got no update for two years.
* Compares WordPress and plugin files with the official checksums.
* Moves phpinfo files to quarantine, and back.
* Checks once a day and sends an email about new findings, if you want. Also in Site Health.

= Test my site =

Looks for username leaks, open gaps, old encryption (SSL 3.0, TLS 1.0 and 1.1) and weak ciphers, and gives advice on settings that only you or your host should change.

= What it does not do =

Hardensense closes gaps. It does not remove malware, and it does not replace updates or full site backups. No plugin can make a site impossible to hack.

= If you are locked out =

Add `define( 'HARDENSENSE_DISABLE', true );` to wp-config.php, or run `wp hardensense off`.

= Source code =

The admin screen is built with esbuild from the files in the `app` folder. The code, tests and build script are at https://github.com/onlineanas/hardensense-security

== Frequently Asked Questions ==

= Which servers are supported? =

Apache rules are written for you and tested. On Nginx, Hardensense shows the lines to copy and tests them. Other servers have not been tested yet.

= What happens when I deactivate it? =

Its rules are taken out of your .htaccess files. Your own lines stay as they were.

= Will it work with my other plugins? =

Most controls do not touch other plugins. Each control says what it may break, and a control marked "Test first" needs a look at your forms, shop and logins afterwards.

= Does the Content Security Policy break my site? =

It starts by only watching and blocks nothing. You see what would be blocked, allow what you know, and only then choose to block. One click goes back to watching.

= What does it store about my visitors? =

Nothing. Reports about blocked content hold the kind of content, the address of the other site and the time. There is no IP address, page or name in them.

= Do I need an API key? =

Only for the vulnerability check. The key is free, comes from Wordfence or WPScan, and is saved encrypted. You can also set HARDENSENSE_WORDFENCE_KEY or HARDENSENSE_WPSCAN_TOKEN in wp-config.php. Everything else works without a key.

== External services ==

Hardensense asks nobody until you save the scanner settings under Inventory. You choose each service there.

= Wordfence Intelligence =

A list of known vulnerabilities by Defiant Inc. When you choose it, your site downloads the whole list from www.wordfence.com when you select "Check now", and once a day if you tick that. It sends your API key, the Hardensense version and, like every request, your server's IP address. It does not send what you have installed. [Terms](https://www.wordfence.com/wordfence-intelligence-terms-and-conditions/), [privacy policy](https://www.wordfence.com/privacy-policy/).

= WPScan =

A vulnerability database by Automattic. When you choose it, your site asks wpscan.com about each plugin and theme and your WordPress version, at the same moments. It sends your API token, these names, your WordPress version, the Hardensense version and your server's IP address. The free plan is for non-commercial use. [Terms](https://wpscan.com/terms/), [privacy policy](https://automattic.com/privacy/).

= WordPress.org =

When you tick "Also ask WordPress.org", each check asks api.wordpress.org whether your plugins are closed or forgotten, and sends their names. A file check gets the official checksums from api.wordpress.org or downloads.wordpress.org, and sends the name and version of what you check, and for WordPress its language. [Privacy policy](https://wordpress.org/about/privacy/).

== Changelog ==

= 0.4.0 =
* Inventory with a vulnerability check for WordPress, plugins and themes, PHP support dates and a suggested fix for each finding.
* File check against the official checksums, and quarantine for phpinfo files.
* Daily check, email about new findings, Site Health and "wp hardensense scan".

= 0.3.0 =
* Content Security Policy builder for the website and for the admin, with reports, one-button approval and lists for 11 services.
* Fixed: "Load everything over HTTPS" had no effect on the login page and the admin of WordPress 7.2.

= 0.2.0 =
* 20 new controls: usernames, login messages, sensitive files, XML-RPC, pingbacks, REST limits, HTTPS, cookies, error pages, version details and security headers.
* Test my site, with a username leak scan, a TLS check and advice.
* One-minute set-up.
* Controls that your server or another plugin already closed are shown as closed.

= 0.1.0 =
* First development version: four controls, snapshots, tested changes with automatic rollback, and WP-CLI commands.
