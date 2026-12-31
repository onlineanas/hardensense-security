#!/usr/bin/env python3
"""Tests of each hardening control, on and off: hardening.py CONTAINER PORT [multisite|https]. Needs a fresh site."""
import ssl, sys
HTTPS = "https" in sys.argv
sys.argv = [sys.argv[0], *[a for a in sys.argv[1:] if a != "https"]]
src = open(__file__.replace("hardening.py", "run.py")).read().split("# Permissions\n")[0]
if HTTPS:
    # A throwaway certificate that nobody signed.
    ssl._create_default_https_context = ssl._create_unverified_context
    src = src.replace('BASE = f"http://localhost:{PORT}"', 'BASE = "https://localhost"')
exec(compile(src, "run.py", "exec"))

class Full(Browser):
    """Like Browser, but keeps the headers."""
    def get(self, path, method="GET", data=None, base=None, headers=None):
        r = urllib.request.Request((base or BASE) + path, data=data, method=method, headers=headers or {})
        try: x = self.o.open(r, timeout=40)
        except urllib.error.HTTPError as e: x = e
        return x.status if hasattr(x, "status") else x.code, x.read().decode(errors="replace"), x.headers
v = Full()
sh(f"mkdir -p {ROOT}/.git"); put(f"{ROOT}/.git/config", b"secret-git"); put(f"{ROOT}/.env", b"secret-env"); put(f"{UP}/backup.sql.gz", b"secret-sql"); put(f"{ROOT}/info.php", b"<?php phpinfo();"); put(f"{UP}/pic.png", b"png"); put(f"{UP}/readme-first.pdf", b"pdf")
xml = lambda m: f'<?xml version="1.0"?><methodCall><methodName>{m}</methodName></methodCall>'.encode()
post_id = wp("post list --post_type=post --field=ID")[1].split()[0]
gone = (401, 403, 404)

# What each control must do, as a visitor sees it. True means closed.
def login(user):
    b = Full(); b.get("/wp-login.php")
    s, body, h = b.get("/wp-login.php", "POST", urllib.parse.urlencode({"log": user, "pwd": "wrong", "testcookie": 1}).encode())
    e = re.search(r'id="login_error"[^>]*>(.*?)</div>', body, re.S)
    return re.sub(r"<[^>]+>", " ", e.group(1)).replace(user, "NAME").split() if e else body[:200]
def lost(user):
    b = Full(); s, body, h = b.get("/wp-login.php?action=lostpassword", "POST", urllib.parse.urlencode({"user_login": user}).encode()); return s, h.get("Location", "")
def cookies_ok():
    c = v.get("/wp-login.php")[2].get_all("Set-Cookie") or []
    return bool(c) and all("samesite=" in x.lower() and (not HTTPS or "; secure" in x.lower()) for x in c)
def one(name, value, path="/"):
    return (v.get(path)[2].get_all(name) or []) == [value]
probes = {
    "sensitive_files": lambda: all(v.get(p)[0] == 403 for p in ("/readme.html", "/license.txt", "/.git/config", "/.env", "/info.php", "/wp-content/uploads/backup.sql.gz", "/wp-content/debug.log")),
    "user_enum": lambda: v.get("/?author=1")[0] == 404 and v.get("/?rest_route=/wp/v2/users")[0] == 401 and v.get("/?rest_route=/wp/v2/users/1")[0] == 401 and v.get("/?rest_route=/WP/v2/users/")[0] in gone and all("<urlset" not in v.get(p)[1] for p in ("/?sitemap=users&paged=1", "/wp-sitemap-users-1.xml")) and "author_name" not in v.get("/?rest_route=/oembed/1.0/embed&url=" + urllib.parse.quote(BASE + f"/?p={post_id}"))[1],
    "login_errors": lambda: login("boss") == login("nobody-here"),
    "xmlrpc": lambda: v.get("/xmlrpc.php", "POST", xml("system.listMethods"))[0] == 403,
    "pingbacks": lambda: "pingback.ping" not in v.get("/xmlrpc.php", "POST", xml("system.listMethods"))[1] and v.get(f"/?p={post_id}")[2].get("X-Pingback") is None,
    "cookies": cookies_ok,
    "error_pages": lambda: "This page is not available" in v.get("/.htaccess")[1],
    "version_info": lambda: not re.search(r'name="generator" content="WordPress|EditURI|ver=' + re.escape(wpv) + r"[\"'&]", v.get("/")[1]) and "X-Powered-By" not in v.get("/")[2],
    "directory_listing": lambda: v.get("/wp-content/uploads/")[0] == 403,
    "header_nosniff": lambda: one("X-Content-Type-Options", "nosniff") and one("X-Content-Type-Options", "nosniff", "/wp-content/uploads/pic.png"),
    "header_frame": lambda: one("X-Frame-Options", "SAMEORIGIN"),
    "header_referrer": lambda: one("Referrer-Policy", "strict-origin-when-cross-origin"),
    "header_permissions": lambda: "camera=()" in v.get("/")[2].get("Permissions-Policy", ""),
    "header_coop": lambda: one("Cross-Origin-Opener-Policy", "same-origin-allow-popups"),
    "header_corp": lambda: one("Cross-Origin-Resource-Policy", "same-site"),
    "header_coep": lambda: one("Cross-Origin-Embedder-Policy", "require-corp"),
    "rest_visitors": lambda: v.get("/?rest_route=/wp/v2/posts")[0] == 401,
}
tls = {
    "https_redirect": lambda: v.get("/hello/?a=1", base="http://localhost")[0] == 301 and v.get("/hello/?a=1", base="http://localhost")[2]["Location"] == "https://localhost/hello/?a=1",
    "header_hsts": lambda: one("Strict-Transport-Security", "max-age=86400"),
    "header_upgrade": lambda: all("upgrade-insecure-requests" in " ".join(v.get(p)[2].get_all("Content-Security-Policy") or []) for p in ("/", "/wp-login.php")),
}
if HTTPS: probes.update(tls)
wpv = wp("core version")[1].strip()
v.get("/"); time.sleep(1); owned = content()  # WordPress saves a menu of its own on the first visit.

for i, closed in probes.items():
    if i == "pingbacks" or not closed(): ok(f"{i}: open before", not closed())
    else: print(f"NOTE {i}: already closed before")
s, st = admin.api("verify", {}); ok("Test my site runs", s == 200 and st["report"]["reachable"], st if s != 200 else st["report"])
before = mods(st)
if not HTTPS:
    ok("HTTPS controls say why they can't work", all(before[i]["unavailable"] and not before[i]["counts"] for i in tls))
    ok("TLS result is empty, not good, without HTTPS", not st["report"]["tls"])
else: ok("TLS check: modern on", "on" in (st["report"]["tls"]["tls12"], st["report"]["tls"]["tls13"]), st["report"]["tls"]); print("     TLS:", st["report"]["tls"])
u = st["report"]["usernames"]; ok("username leaks found before", all(u[k] == "open" for k in ("author_link", "rest_users", "sitemap", "embed", "login_message", "display_name", "author_slug")), u)
ok("finds phpinfo file by content", st["report"]["advice"].get("phpinfo") == ["info.php"], st["report"]["advice"])
wrong = [i for i in probes if before[i]["status"] == "elsewhere" and not probes[i]()]; ok("no gap is called closed when it is open", not wrong, wrong)

s, r = admin.change("apply", on(list(probes))); ok("all applied together", s == 200 and r["change"]["result"] == "applied", r)
now = mods(r["state"]) if s == 200 else {}
bad = {i: now[i]["status"] for i in probes if now and now[i]["status"] != "closed"}; ok("own tests say all are closed", not bad, bad)
for i, closed in probes.items(): ok(f"{i}: closed after", closed(), login("boss") + login("nobody-here") if i == "login_errors" else "")

# Things that must keep working
ok("home page opens", v.get("/")[0] == 200); ok("a post opens", v.get(f"/?p={post_id}")[0] in (200, 301))
ok("normal uploads open", v.get("/wp-content/uploads/pic.png")[0] == 200 and v.get("/wp-content/uploads/readme-first.pdf")[0] == 200)
ok("oEmbed still allowed for visitors", v.get("/?rest_route=/oembed/1.0/embed&url=" + urllib.parse.quote(BASE + f"/?p={post_id}"))[0] == 200)
A = {"X-WP-Nonce": admin.nonce}
ok("admin still sees users, posts and types in REST", all(admin.req("/?rest_route=/wp/v2/" + p, headers=A)[0] == 200 for p in ("users", "posts", "types", "users/me")))
ok("subscriber sees only itself", sub.api and sub.req("/?rest_route=/wp/v2/users", headers={"X-WP-Nonce": sub.nonce})[0] == 403 and sub.req("/?rest_route=/wp/v2/users/me", headers={"X-WP-Nonce": sub.nonce})[0] == 200)
b = Browser(); ok("logging in still works", b.login("boss", "lab-pass-1") and b.api("state")[0] == 200)
known, unknown = lost("boss"), lost("nobody-here"); ok("lost password form answers the same", unknown[0] == 302 and "checkemail=confirm" in unknown[1], (known, unknown))
s, st = admin.api("verify", {}); u = st["report"]["usernames"]; ok("username leaks closed after", all(u[k] == "closed" for k in ("author_link", "rest_users", "sitemap", "embed", "login_message")), u)
ok("report keeps the result before", st["report"]["before"]["usernames"]["rest_users"] == "open")
if HTTPS:
    ok("health check path not redirected in a loop", v.get("/")[0] == 200)
    ok("proxy that says https is left alone", v.get("/", base="http://localhost", headers={"X-Forwarded-Proto": "https"})[0] in (200, 301) and v.get("/", base="http://localhost", headers={"X-Forwarded-Proto": "https"})[2].get("X-Redirect-By") != "Hardensense")

# Apache only takes this one in its main settings
trace = lambda: v.get("/", "TRACE")[0] in (403, 405)
if trace(): print("NOTE http_methods: already closed by the server")
else:
    s, r = admin.change("apply", on(["http_methods"])); m = mods(r["state"])["http_methods"]; ok("TRACE: says not working, and shows the line", m["status"] == "ineffective" and m["snippet"] == "TraceEnable Off", m)
    sh("F=$(grep -RlE ^TraceEnable /etc/apache2/conf-available); sed -i 's/^TraceEnable.*/%s/' $F; apache2ctl -k restart" % m["snippet"], "root"); time.sleep(3)
    s, st = admin.api("verify", {}); ok("TRACE: closed once the line is there", trace() and mods(st)["http_methods"]["status"] == "closed"); admin.change("apply", on(["http_methods"], False))

code, out = wp("hardensense status"); ok("WP-CLI still works", code == 0 and "Warning" not in out, out)

# Options
open_editor = lambda: ok("editor opens", admin.req("/wp-admin/post-new.php")[0] == 200)  # Last, because WordPress saves a draft.
opt = lambda i, **o: {"changes": {"options": {i: o}}}
admin.change("apply", opt("header_frame", value="DENY")); ok("option: DENY", one("X-Frame-Options", "DENY"))
admin.change("apply", opt("header_permissions", blocked=["camera", "evil\"\nHeader set X-Evil 1"])); h = v.get("/")[2]; ok("option: bad feature name dropped", h.get("Permissions-Policy") == "camera=()" and b"Evil" not in cat(HT) and "X-Evil" not in h, cat(HT))
admin.change("apply", opt("error_pages", title='A "B" 100% <script>x</script>\\', message="Line\nRequire all denied")); b1 = v.get("/.htaccess")[1]; ok("option: error text is escaped", v.get("/")[0] == 200 and "<script" not in b1 and "100%" in b1.replace("&#37;", "%") and b"\nRequire all denied\n" not in cat(HT).split(b"ErrorDocument")[1], b1)
admin.change("apply", opt("rest_visitors", allow=["/wp/v2/posts*", "bad route", "/x'(.+"])); ok("option: allowed route opens, others stay closed", v.get("/?rest_route=/wp/v2/posts")[0] == 200 and v.get("/?rest_route=/wp/v2/pages")[0] == 401)
admin.change("apply", opt("rest_visitors", mode="block", block=["/wp/v2/pages*"])); ok("option: block list", v.get("/?rest_route=/wp/v2/pages")[0] == 401 and v.get("/?rest_route=/wp/v2/types")[0] == 200)
admin.change("apply", opt("cookies", samesite="Strict")); b = Full(); b.get("/wp-login.php"); c = b.get("/wp-login.php", "POST", urllib.parse.urlencode({"log": "boss", "pwd": "lab-pass-1", "testcookie": 1}).encode())[2].get_all("Set-Cookie")
auth = [x for x in c if x.startswith("wordpress_") and not x.startswith("wordpress_test")]; ok("option: Strict login cookies", auth and all("SameSite=Strict" in x and "HttpOnly" in x for x in auth), c)
if HTTPS:
    admin.change("apply", opt("header_hsts", scope="preload", age="300")); ok("option: preload uses a full year", one("Strict-Transport-Security", "max-age=31536000; includeSubDomains; preload"))
    admin.change("apply", opt("header_hsts", scope="host", age="0")); ok("option: forget HSTS", one("Strict-Transport-Security", "max-age=0"))

# Everything off again
s, r = admin.change("apply", on(list(probes), False)); ok("all off again", s == 200 and r["change"]["result"] == "applied" and cat(HT) == original, r)
for i, closed in probes.items():
    if before[i]["status"] != "elsewhere": ok(f"{i}: open again", not closed())
ok("posts, pages, terms and comments unchanged", owned and content() == owned)
admin.change("apply", on(list(probes))); open_editor()
log = sh(f"grep -i hardensense {ROOT}/wp-content/debug.log")[1]; ok("no PHP warnings from the plugin", "PHP" not in log, log)
print(f"{sum(results)} of {len(results)} passed on {NAME}"); sys.exit(0 if all(results) else 1)
