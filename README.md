# Hardensense

A free WordPress security hardening plugin. It shows which common gaps are open on a site and closes them one switch at a time. Every change is tested on the live site and undone automatically if a page breaks.

**Status: early development (0.1.0). Not ready for live sites.**

![The dashboard after four gaps were closed](docs/images/dashboard.png)

## How a change works

1. You pick controls and read what each one does, what may break and how to undo it. Nothing changes until you choose Apply.
2. Hardensense saves a snapshot of its settings and the server rules files.
3. It tries new server rules in a scratch folder, then writes them inside marked blocks.
4. It tests the site from the server and from your browser.
5. If a page breaks, or no answer comes back, it puts everything back.

Hardensense never changes posts, pages, comments, design or `wp-config.php`. It sends no data to other services.

| Review before applying | Go back to any snapshot |
| --- | --- |
| ![Review dialog](docs/images/review.png) | ![Backups screen](docs/images/backups.png) |

## Controls so far

- Block anonymous REST batch requests
- Stop PHP from running in the uploads folder
- Turn off directory listing
- Turn off the theme and plugin file editors

Planned next: security headers, HTTPS and cookie options, Content Security Policy, a vulnerability check for WordPress, PHP, plugins and themes, and login protection.

## Requirements

WordPress 6.2 or later and PHP 7.4 or later. Server rules are written for Apache. On Nginx you get the lines to copy. See [what has been tested, and what has not](docs/TESTING.md).

## Locked out?

Add `define( 'HARDENSENSE_DISABLE', true );` to `wp-config.php`, or run `wp hardensense off`.

## Development

```bash
npm install
npm run build        # admin screen
npm test             # unit tests
tools/release.sh     # dist/hardensense-security.zip
tests/lab/site.sh demo 7.2 wordpress:7.2-php8.3-apache 8101   # throwaway site, needs Docker
```

Contributions are welcome: read [CONTRIBUTING.md](CONTRIBUTING.md). Report security problems privately, as described in [SECURITY.md](SECURITY.md).

## License

GPL-2.0-or-later
