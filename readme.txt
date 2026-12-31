=== Hardensense Security ===
Contributors: onlineanas
Tags: security, hardening, htaccess, rest api, backup
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.0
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
* No tracking, ads or locked features, and no requests to other services.

= Controls in this version =

* Block anonymous REST batch requests
* Stop PHP from running in the uploads folder
* Turn off directory listing
* Turn off the theme and plugin file editors

= What it does not do =

Hardensense closes gaps. It does not remove malware, and it does not replace updates or full site backups. No plugin can make a site impossible to hack.

= If you are locked out =

Add `define( 'HARDENSENSE_DISABLE', true );` to wp-config.php, or run `wp hardensense off`.

= Source code =

The admin screen is built with esbuild from the files in the `app` folder. The code, tests and build script are at https://github.com/onlineanas/hardensense-security

== Frequently Asked Questions ==

= Which servers are supported? =

Apache rules are written for you and tested. On Nginx, Hardensense shows the lines to copy instead. Other servers have not been tested yet.

= What happens when I deactivate it? =

Its rules are taken out of your .htaccess files. Your own lines stay as they were.

== Changelog ==

= 0.1.0 =
* First development version: four controls, snapshots, tested changes with automatic rollback, and WP-CLI commands.
