# Every control in detail

<!-- Made by tools/features.php. Change the texts in src/Modules, then run it again. -->

Hardensense has 26 controls. All are off until you turn them on. The risk label says how likely a control is to get in the way:

- **Safe**: fine on almost every site.
- **Test first**: fine on most sites. Check your forms, shop and logins afterwards.
- **Advanced**: only for people who know that they need it. It does not count as a gap when it is off.

## Users and login

### Turn off the theme and plugin file editors

Someone who takes over an admin account can no longer edit code from the dashboard.

| | |
| --- | --- |
| **Risk** | Safe |
| **What it does** | Removes the built-in file editors for everyone. Your files stay as they are. |
| **What may break** | You can no longer edit theme or plugin code from the admin. Use your host or SFTP. |
| **How to undo it** | Turn this off. The editors come back at once. |
| **WP-CLI name** | `file_editor` |

### Use one message for failed logins

The login page no longer confirms which usernames exist.

| | |
| --- | --- |
| **Risk** | Safe |
| **What it does** | Shows the same message for a wrong username and a wrong password. The lost password form answers the same way for every name. |
| **What may break** | People who mistype their username get a less exact hint. |
| **How to undo it** | Turn this off. The standard messages come back at once. |
| **WP-CLI name** | `login_errors` |

### Stop username scans

Bots collect usernames first, then guess passwords.

| | |
| --- | --- |
| **Risk** | Safe |
| **What it does** | Closes the usual sources for visitors: ?author= links, the REST user list, the user sitemap and author details in embeds. Author pages that your theme links to stay open. |
| **What may break** | Headless sites or apps that read authors from the REST API without logging in. |
| **How to undo it** | Turn this off. The sources open again at once. |
| **WP-CLI name** | `user_enum` |

## Server and files

### Block sensitive files

Keeps logs, backups, database copies and version files away from visitors.

| | |
| --- | --- |
| **Risk** | Safe |
| **What it does** | Adds a server rule that refuses readme and license files, phpinfo files, logs, backups, database copies, .env files and version control folders. |
| **What may break** | Links to files with these names, such as a backup that you share by its address. |
| **How to undo it** | Turn this off, or restore an earlier snapshot. |
| **WP-CLI name** | `sensitive_files` |

### Stop PHP from running in uploads

Prevents an uploaded script from being run.

| | |
| --- | --- |
| **Risk** | Safe |
| **What it does** | Adds a server rule that refuses PHP files in the uploads folder. |
| **What may break** | Rare plugins that keep PHP files in uploads and open them directly. |
| **How to undo it** | Turn this off, or restore an earlier snapshot. |
| **WP-CLI name** | `uploads_php` |

### Turn off directory listing

Stops visitors from browsing the files in your folders.

| | |
| --- | --- |
| **Risk** | Safe |
| **What it does** | Adds a server rule that hides file lists. Files that people link to still open. |
| **What may break** | Folders that you share on purpose as a file list. |
| **How to undo it** | Turn this off, or restore an earlier snapshot. |
| **WP-CLI name** | `directory_listing` |

### Block TRACE and TRACK requests

These old test methods can echo back private headers.

| | |
| --- | --- |
| **Risk** | Safe |
| **What it does** | Tests your server. If it is open, you get one line for your host to add, because Apache and Nginx only accept this in their main settings. Methods that WordPress needs, such as DELETE, stay open. |
| **What may break** | Nothing that WordPress or common plugins use. |
| **How to undo it** | Take the line out of your server settings, and turn this off. |
| **WP-CLI name** | `http_methods` |

## REST API and XML-RPC

### Block anonymous REST batch requests

Closes the route used by the July 2026 attack on WordPress core.

| | |
| --- | --- |
| **Risk** | Safe |
| **What it does** | Refuses the WordPress batch route for visitors who are not logged in. It does not replace updating WordPress. |
| **What may break** | Custom front ends that send batch requests without logging in. |
| **How to undo it** | Turn this off. The route opens again at once. |
| **WP-CLI name** | `rest_batch` |

### Turn off pingbacks and trackbacks

Stops others from using your site to attack other sites.

| | |
| --- | --- |
| **Risk** | Safe |
| **What it does** | Removes the pingback methods and closes pings on every post. The setting stored in your posts is not changed. |
| **What may break** | You no longer get a notice when another blog links to you. |
| **How to undo it** | Turn this off. Pings work again as each post says. |
| **WP-CLI name** | `pingbacks` |

### Turn off XML-RPC

Closes an old remote login that lets bots try many passwords at once.

| | |
| --- | --- |
| **Risk** | Test first |
| **What it does** | Refuses every request to xmlrpc.php and removes the link that points to it. |
| **What may break** | Jetpack, the WordPress mobile app with a username and password, and older publishing tools. |
| **How to undo it** | Turn this off. XML-RPC answers again at once. |
| **WP-CLI name** | `xmlrpc` |

### Limit the REST API for visitors

Visitors can only use the parts you allow. Logged-in people keep full access.

| | |
| --- | --- |
| **Risk** | Advanced |
| **What it does** | Refuses REST requests from visitors, apart from your list. The editor, the admin and all logged-in users are never blocked. |
| **What may break** | Forms, shops, search and apps whose routes are not on the list. |
| **How to undo it** | Turn this off. The API opens again at once. |
| **Option: Visitors may use** | Only the routes on this list; Everything except the routes on this list. Starts as: Only the routes on this list. |
| **Option: Allowed routes** | Starts as: `/oembed/*`, `/contact-form-7/*`, `/wc/store/*`, `/jetpack/*`. |
| **Option: Blocked routes** | Starts as: `/wp/v2/users*`. |
| **WP-CLI name** | `rest_visitors` |

## HTTPS and cookies

### Send all visitors to HTTPS

Nobody reads or changes your pages on the way.

| | |
| --- | --- |
| **Risk** | Test first |
| **What it does** | Redirects every http:// page to its https:// address. Images and other files are not redirected. |
| **What may break** | Sites behind a proxy that hides HTTPS from WordPress. The live test catches this and undoes the change. |
| **How to undo it** | Turn this off. The redirect stops at once. |
| **WP-CLI name** | `https_redirect` |

### Protect cookies

Makes login cookies harder to steal or misuse from another site.

| | |
| --- | --- |
| **Risk** | Test first |
| **What it does** | Adds Secure (on HTTPS sites) and SameSite to every cookie that WordPress and plugins send, and HttpOnly to login and session cookies. Cookies that scripts need stay readable. |
| **What may break** | Strict can log people out when they arrive from another site, such as a payment page or an external login. Lax rarely breaks anything. |
| **How to undo it** | Turn this off. People may need to log in again. |
| **Option: SameSite for login cookies** | Lax (recommended); Strict (never sent from links on other sites). Starts as: Lax (recommended). |
| **WP-CLI name** | `cookies` |

### Always use HTTPS (HSTS)

Browsers refuse to open your site without HTTPS.

| | |
| --- | --- |
| **Risk** | Test first |
| **What it does** | Tells browsers to use only HTTPS for the time you choose. Start short, and choose a longer time when all is well. |
| **What may break** | If your certificate stops working, visitors can’t open the site until it is fixed. With subdomains included, this applies to every subdomain. Leaving the preload list takes months. |
| **How to undo it** | Choose “Forget it” first, so that browsers drop the rule. Then turn this off. If you only turn it off, browsers remember it until the time runs out. |
| **Option: Browsers remember it for** | 5 minutes, to try it; 1 day; 30 days; 1 year (recommended in the end); Forget it (use this to undo). Starts as: 1 day. |
| **Option: Applies to** | This address only; All subdomains too; All subdomains, ready for the preload list (hard to undo). Starts as: This address only. |
| **WP-CLI name** | `header_hsts` |

### Load everything over HTTPS

Fixes “mixed content” without changing your posts.

| | |
| --- | --- |
| **Risk** | Test first |
| **What it does** | Tells browsers to load old http:// images, styles and scripts over https:// instead. |
| **What may break** | Files on other sites that have no HTTPS address stop loading. |
| **How to undo it** | Turn this off. The header is no longer sent. |
| **WP-CLI name** | `header_upgrade` |

## Information

### Show clean error pages

Visitors never see file paths, versions or PHP errors.

| | |
| --- | --- |
| **Risk** | Safe |
| **What it does** | Replaces your server’s own blocked and server error pages, and the WordPress critical error text, with your message. Hides PHP errors from visitors. Your theme’s “not found” page stays as it is. |
| **What may break** | Nothing on a working site. You can still read errors in your log. |
| **How to undo it** | Turn this off, or restore an earlier snapshot. |
| **Option: Title** | Starts as: This page is not available. |
| **Option: Message** | Starts as: Please go back, or try again later.. |
| **WP-CLI name** | `error_pages` |

### Hide version details

A small measure: fewer hints for bots. It does not replace updates.

| | |
| --- | --- |
| **Risk** | Safe |
| **What it does** | Removes the WordPress version, old discovery links and the PHP version header from your pages. File addresses keep a code that changes with each update, so browsers still load new files. |
| **What may break** | Old desktop publishing tools that look for the discovery links. |
| **How to undo it** | Turn this off. The details come back at once. |
| **WP-CLI name** | `version_info` |

## Security headers

### Stop other sites from framing yours

Prevents clickjacking, where a hidden copy of your site catches clicks.

| | |
| --- | --- |
| **Risk** | Test first |
| **What it does** | Sends X-Frame-Options with your pages. WordPress embeds of your posts on other sites keep working. |
| **What may break** | Pages that another site shows in a frame on purpose, such as a booking form. DENY also stops frames within your own site. |
| **How to undo it** | Turn this off. The header is no longer sent. |
| **Option: Who may frame your pages** | Only your own site; Nobody (DENY). Starts as: Only your own site. |
| **WP-CLI name** | `header_frame` |

### Stop browsers from guessing file types

A file that claims to be an image can’t run as a script.

| | |
| --- | --- |
| **Risk** | Safe |
| **What it does** | Sends X-Content-Type-Options: nosniff. |
| **What may break** | Scripts and styles that your server sends with the wrong type. |
| **How to undo it** | Turn this off. The header is no longer sent. |
| **WP-CLI name** | `header_nosniff` |

### Only allow embeds that agree to it

For sites that need full isolation. Most sites should leave this off.

| | |
| --- | --- |
| **Risk** | Advanced |
| **What it does** | Sends Cross-Origin-Embedder-Policy: require-corp with your public pages. |
| **What may break** | Most videos, maps, adverts, fonts and images from other sites. |
| **How to undo it** | Turn this off. The header is no longer sent. |
| **WP-CLI name** | `header_coep` |

### Separate your pages from other windows

A site that opens yours can’t reach into its window.

| | |
| --- | --- |
| **Risk** | Test first |
| **What it does** | Sends Cross-Origin-Opener-Policy: same-origin-allow-popups. Payment and login windows that you open keep working. |
| **What may break** | Other sites that open yours in a popup and wait for an answer. |
| **How to undo it** | Turn this off. The header is no longer sent. |
| **WP-CLI name** | `header_coop` |

### Stop other sites from loading your files

Images, scripts and other files only load on your own domain.

| | |
| --- | --- |
| **Risk** | Advanced |
| **What it does** | Sends Cross-Origin-Resource-Policy: same-site. |
| **What may break** | Images shown on other sites, in newsletters or in some social previews. |
| **How to undo it** | Turn this off. The header is no longer sent. |
| **WP-CLI name** | `header_corp` |

### Turn off browser features you don’t use

A hacked script or advert can’t ask for the camera, microphone or location.

| | |
| --- | --- |
| **Risk** | Test first |
| **What it does** | Sends a Permissions-Policy header that blocks the features you tick, for your pages and everything embedded in them. |
| **What may break** | Maps, video calls or payment buttons that need a feature you ticked. |
| **How to undo it** | Turn this off. The header is no longer sent. |
| **Option: Features to block** | Camera; Microphone; Location; Payment requests; USB devices; Serial devices; Music devices (MIDI); Motion sensor; Rotation sensor; Screen recording; Autoplay of video and sound; Full screen; Ad topics. Starts as: Camera, Microphone, Location, USB devices, Serial devices, Music devices (MIDI), Ad topics. |
| **WP-CLI name** | `header_permissions` |

### Share less when people leave your site

Other sites see your domain, not the full page address.

| | |
| --- | --- |
| **Risk** | Safe |
| **What it does** | Sends Referrer-Policy: strict-origin-when-cross-origin. |
| **What may break** | Affiliate or statistics tools that need the full address. |
| **How to undo it** | Turn this off. The header is no longer sent. |
| **WP-CLI name** | `header_referrer` |

## Content Security Policy

### Content Security Policy for your website

Your pages only load scripts, styles and images from places you allow.

| | |
| --- | --- |
| **Risk** | Advanced |
| **What it does** | Sends a list of allowed places with every page. If an attacker adds code that loads from somewhere else, the browser refuses it. It starts by only watching, so nothing is blocked until you choose so. |
| **What may break** | While it only watches: nothing. When it blocks: maps, videos, payments, chats, adverts and statistics that are not on the list. |
| **How to undo it** | Choose “Only watch” to stop blocking at once, or turn this off. |
| **Option: What to do** | Only watch, and block nothing; Block what is not allowed. Starts as: Only watch, and block nothing. |
| **Option: Scripts written inside your pages** | Allow (needed by most sites); Only those that WordPress prints itself (strict). Starts as: Allow (needed by most sites). |
| **Option: Scripts that turn text into code (eval)** | Don’t allow; Allow. Starts as: Don’t allow. |
| **Option: Services you use** | Google Fonts; Google Analytics and Tag Manager; Google Maps; Google reCAPTCHA; hCaptcha; Cloudflare Turnstile; YouTube; Vimeo; Stripe; PayPal; Jetpack Stats. Starts as: `empty`. |
| **Option: Scripts from** | Starts as: `empty`. |
| **Option: Styles from** | Starts as: `empty`. |
| **Option: Images from** | Starts as: `empty`. |
| **Option: Fonts from** | Starts as: `empty`. |
| **Option: Scripts may connect to** | Starts as: `empty`. |
| **Option: Embedded pages from** | Starts as: `empty`. |
| **Option: Video and sound from** | Starts as: `empty`. |
| **Option: Forms may send to** | Starts as: `empty`. |
| **Option: Sites that may show yours in a frame** | Starts as: `empty`. |
| **Option: Everything else from** | Starts as: `empty`. |
| **WP-CLI name** | `csp_front` |

### Content Security Policy for the admin

The same for the admin and the login page. Best left on “Only watch”.

| | |
| --- | --- |
| **Risk** | Advanced |
| **What it does** | Sends a separate list with the admin and the login page. The Hardensense screens are never blocked, so you can always change this back. |
| **What may break** | While it only watches: nothing. When it blocks: plugin screens that load things from other sites, and some logins through another service. |
| **How to undo it** | Choose “Only watch” to stop blocking at once, or turn this off. |
| **Option: What to do** | Only watch, and block nothing; Block what is not allowed. Starts as: Only watch, and block nothing. |
| **Option: Scripts that turn text into code (eval)** | Don’t allow; Allow. Starts as: Allow. |
| **Option: Services you use** | Google Fonts; Google Analytics and Tag Manager; Google Maps; Google reCAPTCHA; hCaptcha; Cloudflare Turnstile; YouTube; Vimeo; Stripe; PayPal; Jetpack Stats. Starts as: `empty`. |
| **Option: Scripts from** | Starts as: `empty`. |
| **Option: Styles from** | Starts as: `empty`. |
| **Option: Images from** | Starts as: `empty`. |
| **Option: Fonts from** | Starts as: `empty`. |
| **Option: Scripts may connect to** | Starts as: `empty`. |
| **Option: Embedded pages from** | Starts as: `empty`. |
| **Option: Video and sound from** | Starts as: `empty`. |
| **Option: Forms may send to** | Starts as: `empty`. |
| **Option: Everything else from** | Starts as: `empty`. |
| **WP-CLI name** | `csp_admin` |
