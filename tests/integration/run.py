#!/usr/bin/env python3
"""Integration tests against a real WordPress in a container: run.py CONTAINER PORT [multisite]"""
import json, re, secrets, subprocess, sys, threading, time, urllib.request, urllib.parse, urllib.error, http.cookiejar

NAME, PORT = sys.argv[1], sys.argv[2]
MULTI = len(sys.argv) > 3
BASE = f"http://localhost:{PORT}"
ROOT = "/var/www/html"
HT, UP = f"{ROOT}/.htaccess", f"{ROOT}/wp-content/uploads"
results = []

def sh(cmd, user="www-data"):
    r = subprocess.run(["docker", "exec", "-u", user, "-w", ROOT, NAME, "sh", "-c", cmd], capture_output=True, text=True)
    return r.returncode, r.stdout + r.stderr
def wp(args):
    return sh("php /usr/local/bin/wp " + args)
def cat(path):
    return subprocess.run(["docker", "exec", NAME, "cat", path], capture_output=True).stdout
def put(path, data):
    subprocess.run(["docker", "exec", "-i", "-u", "www-data", NAME, "sh", "-c", f"cat > {path}"], input=data, check=True)
def content():
    """Checksum of everything the site owner wrote."""
    q = 'checksum table ' + ','.join(f'`{NAME}`.wp_{t}' for t in ('posts', 'postmeta', 'terms', 'term_relationships', 'comments', 'links'))
    return subprocess.run(['docker', 'exec', 'labdb', 'mariadb', '-uroot', '-px', '-Ne', q], capture_output=True, text=True).stdout
def rows():
    """The posts and their extra fields, to show what changed when the checksums differ."""
    q = f'select id, post_type, post_status, post_name, post_modified from `{NAME}`.wp_posts; select * from `{NAME}`.wp_postmeta'
    return subprocess.run(['docker', 'exec', 'labdb', 'mariadb', '-uroot', '-px', '-Ne', q], capture_output=True, text=True).stdout
def ok(name, cond, info=""):
    results.append(bool(cond))
    print(("PASS " if cond else "FAIL ") + name + ("" if cond else f"  -> {str(info)[:600]}"), flush=True)

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a): return None
class Browser:
    def __init__(self): self.jar = http.cookiejar.CookieJar(); self.o = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar), NoRedirect); self.nonce = None
    def req(self, path, data=None, headers=None, method=None):
        r = urllib.request.Request(BASE + path, data=data, headers=headers or {}, method=method)
        try:
            with self.o.open(r, timeout=90) as f: return f.status, f.read().decode("utf-8", "replace")
        except urllib.error.HTTPError as e: return e.code, e.read().decode("utf-8", "replace")
        except Exception as e: return 0, repr(e)
    def login(self, user, pw):
        self.req("/wp-login.php")
        self.req("/wp-login.php", urllib.parse.urlencode({"log": user, "pwd": pw, "testcookie": 1}).encode())
        s, b = self.req("/wp-admin/admin-ajax.php?action=rest-nonce"); self.nonce = b.strip()
        return s == 200 and len(self.nonce) == 10
    def api(self, path, data=None, nonce=True):
        h = {"Content-Type": "application/json"}
        if nonce and self.nonce: h["X-WP-Nonce"] = self.nonce
        p, _, q = path.partition("?")
        s, b = self.req("/?rest_route=/hardensense/v1/" + p + ("&" + q if q else ""), None if data is None else json.dumps(data).encode(), h)
        try: return s, json.loads(b)
        except ValueError: return s, b
    def change(self, path, data, answer=True):
        """Applies a change like the admin screen does. answer=None never confirms."""
        cid, out = secrets.token_hex(16), {}
        t = threading.Thread(target=lambda: out.update(r=self.api(path, {**data, "change_id": cid}))); t.start()
        while t.is_alive():
            time.sleep(.3)
            s, p = self.api("pulse?change_id=" + cid)
            if answer is not None and s == 200 and p["phase"] == "verifying":
                self.api("confirm", {"change_id": cid, "ok": answer}); break
        t.join(); return out["r"]

CORE = ["rest_batch", "uploads_php", "directory_listing", "file_editor"]
on = lambda ids, v=True: {"changes": {"modules": {i: v for i in ids}}}
anon, admin, sub = Browser(), Browser(), Browser()
mods = lambda st: {c["id"]: c for c in st["controls"]}

code, out = wp("user create reader reader@example.org --role=subscriber --user_pass=sub-pass-1"); ok("test subscriber made", code == 0, out)
owned = content()
original = b"# my own rule\r\n<IfModule mod_headers.c>\r\nHeader set X-Mine yes\r\n</IfModule>\r\n\r\n# BEGIN WordPress\n<IfModule mod_rewrite.c>\nRewriteEngine On\nRewriteBase /\nRewriteRule ^index\\.php$ - [L]\nRewriteCond %{REQUEST_FILENAME} !-f\nRewriteCond %{REQUEST_FILENAME} !-d\nRewriteRule . /index.php [L]\n</IfModule>\n# END WordPress\n"
put(HT, original)
code, out = wp("plugin activate hardensense-security" + (" --network" if MULTI else "")); ok("activates", code == 0, out)
ok("activation changes no server file", cat(HT) == original)
ok("admin can log in", admin.login("boss", "lab-pass-1")); ok("subscriber can log in", sub.login("reader", "sub-pass-1") and sub.nonce not in (None, "0"))

# Permissions
ok("state refused to visitors", anon.api("state")[0] == 401)
ok("state refused to subscribers", sub.api("state")[0] == 403)
ok("state refused without nonce", admin.api("state", nonce=False)[0] == 401)
ok("apply refused to subscribers", sub.api("apply", {**on(CORE), "change_id": "a" * 32})[0] == 403)
s, st = admin.api("state"); ok("state served to admin", s == 200 and len(st["controls"]) >= 4, st)
ok("nothing on by default", s == 200 and not any(c["on"] for c in st["controls"]))
if MULTI:
    wp("user create siteadmin siteadmin@example.org --role=administrator --user_pass=site-pass-1"); b = Browser(); ok("site admin can log in", b.login("siteadmin", "site-pass-1") and b.nonce not in (None, "0"))
    ok("site admin of a network refused", b.api("state")[0] == 403)
ok("path trick in snapshot id refused", admin.api("restore", {"snapshot": "../../../etc", "change_id": "a" * 32})[0] == 400)
ok("bad import refused", admin.api("import", {"data": {"x": 1}, "change_id": "a" * 32})[0] == 400)

# Before: gaps are real
put(UP + "/x.php", b"<?php echo 6*7;")
ok("before: PHP runs in uploads", anon.req("/wp-content/uploads/x.php") == (200, "42"))
batch = json.dumps({"requests": [{"path": "/wp/v2/posts", "method": "POST", "body": {}}]}).encode(); J = {"Content-Type": "application/json"}
ok("before: anonymous batch open", anon.req("/?rest_route=/batch/v1", batch, J)[0] == 207)

# Normal change
s, r = admin.change("apply", on(CORE)); ok("four controls applied", s == 200 and r["change"]["result"] == "applied", r)
if s == 200: ok("all four verified live", all(mods(r["state"])[i]["status"] == "closed" for i in CORE), {i: mods(r["state"])[i]["status"] for i in CORE})
ok("PHP in uploads refused", anon.req("/wp-content/uploads/x.php")[0] == 403)
put(UP + "/x.php.jpg", b"<?php echo 6*7;"); ok("double extension refused", anon.req("/wp-content/uploads/x.php.jpg")[0] == 403)
put(UP + "/ok.txt", b"hello"); ok("normal upload still opens", anon.req("/wp-content/uploads/ok.txt") == (200, "hello"))
for p in ["/?rest_route=/batch/v1", "/wp-json/batch/v1", "/index.php?rest_route=/batch/v1/", "/?rest_route=/BATCH/v1"]:
    c = anon.req(p, batch, J)[0]; ok(f"anonymous batch refused: {p}", c in (401, 404), c)
ok("batch works for logged-in admin", admin.req("/?rest_route=/batch/v1", batch, {**J, "X-WP-Nonce": admin.nonce})[0] == 207)
ok("file editor refused", admin.req("/wp-admin/" + ("network/" if MULTI else "") + "plugin-editor.php")[0] in (403, 500) and "wp-die" in admin.req("/wp-admin/" + ("network/" if MULTI else "") + "plugin-editor.php")[1])
ok("own rules kept", cat(HT).endswith(original) and b"Options -Indexes" in cat(HT), cat(HT))
ok("public REST still works", anon.req("/?rest_route=/wp/v2/posts")[0] == 200)
good, goodup = cat(HT), cat(UP + "/.htaccess")
_, st = admin.api("state"); first = st["history"][0].get("snapshot")

# Broken on purpose
sh(f"mkdir -p {ROOT}/wp-content/mu-plugins"); put(f"{ROOT}/wp-content/mu-plugins/faults.php", open(__file__.replace("run.py", "faults.php"), "rb").read())
s, r = admin.change("apply", on(["fault_syntax"])); ok("invalid rule stopped in trial folder", s == 500 and r["code"] == "hardensense_trial_failed", r)
ok("rules untouched after trial", cat(HT) == good)
down = []
stop = threading.Event()
def watch():
    b = Browser()
    while not stop.is_set(): down.append(b.req("/")[0]); time.sleep(.05)
w = threading.Thread(target=watch); w.start(); t0 = time.time()
s, r = admin.change("apply", on(["fault_sneaky"])); took = time.time() - t0; stop.set(); w.join()
ok("site-breaking rule rolled back", s == 200 and r["change"]["result"] == "rolled_back" and r["change"]["restored"], r)
ok("site really was down in between", 500 in down, set(down)); print(f"     recovered; about {down.count(500)} of {len(down)} checks failed, change took {took:.1f}s")
ok("rules restored byte for byte", cat(HT) == good and cat(UP + "/.htaccess") == goodup); ok("site works again", anon.req("/")[0] == 200)
s, r = admin.change("apply", on(["fault_php"])); ok("PHP fatal rolled back", s == 200 and r["change"]["result"] == "rolled_back", r); ok("site works after fatal", anon.req("/")[0] == 200)
code, out = wp("hardensense enable fault_sneaky"); ok("WP-CLI change also rolled back", code == 1 and "undone" in out and cat(HT) == good, out)
s, r = admin.change("apply", on(["directory_listing"], False), answer=False); ok("browser says broken: rolled back", s == 200 and r["change"]["reason"] == "browser_check" and cat(HT) == good, r)

# Silent browser, and a second change at the same time
box = {}; t = threading.Thread(target=lambda: box.update(r=admin.change("apply", on(["directory_listing"], False), answer=None))); t.start(); time.sleep(4)
b2 = Browser(); b2.login("boss", "lab-pass-1"); ok("second change refused meanwhile", b2.api("apply", {**on(["file_editor"], False), "change_id": "b" * 32})[0] == 409); t.join()
s, r = box["r"]; ok("no answer: rolled back", s == 200 and r["change"]["reason"] == "no_answer" and cat(HT) == good, r)

# Server process killed in the middle
t = threading.Thread(target=lambda: admin.change("apply", on(["directory_listing"], False), answer=None)); t.start(); time.sleep(4)
half = cat(HT); sh("apache2ctl -k restart; sleep 1; pkill -9 -f nothing; true", "root"); 
sh("for p in $(pgrep apache2); do [ $p != 1 ] && kill -9 $p; done; true", "root"); t.join(); time.sleep(1)
ok("kill left the change half done", half != good and cat(HT) != good, cat(HT))
opt = "site_option" if MULTI else "option"
wp("eval '$p=get_site_option(\"hardensense_pending\"); $p[\"until\"]=1; update_site_option(\"hardensense_pending\",$p);'"); anon.req("/")
ok("next visit undoes the abandoned change", cat(HT) == good, cat(HT))

# Restore, export and import, pause
s, r = admin.api("export"); ok("export has settings", s == 200 and r["settings"]["modules"]["uploads_php"] is True, r); exported = r
s, r = admin.change("restore", {"snapshot": first}); ok("restore goes back to all off", s == 200 and not any(c["on"] for c in r["state"]["controls"]), r); ok("own file identical after restore", cat(HT) == original, cat(HT))
s, r = admin.change("import", {"data": exported}); ok("import brings settings back", s == 200 and mods(r["state"])["uploads_php"]["on"] and cat(HT) == good, r)
s, r = admin.change("apply", {"changes": {"paused": True}}); ok("pause removes rules, keeps choices", cat(HT) == original and mods(r["state"])["uploads_php"]["on"], r)
admin.change("apply", {"changes": {"paused": False}}); ok("resume brings rules back", cat(HT) == good)

# File that WordPress may not write
sh(f"cp {HT} /tmp/h; chown root:root {ROOT} {HT}; chmod 755 {ROOT}; chmod 644 {HT}", "root")
s, r = admin.change("apply", on(["directory_listing"], False)); ok("read-only file: clear refusal", s == 500 and r["code"] == "hardensense_not_writable" and cat(HT) == good, r)
sh(f"chown www-data:www-data {ROOT} {HT}", "root")

# Emergency switch
wp("config set HARDENSENSE_DISABLE true --raw"); time.sleep(3); anon.req("/"); ok("off switch removes rules on next visit", cat(HT) == original); ok("off switch opens batch route", anon.req("/?rest_route=/batch/v1", batch, J)[0] == 207)
ok("no change possible while off", admin.api("apply", {**on(["file_editor"]), "change_id": "c" * 32})[0] == 409); wp("config delete HARDENSENSE_DISABLE"); time.sleep(3)
code, out = wp("hardensense resume"); ok("resume from WP-CLI", code == 0 and cat(HT) == good, out)

ok("posts, pages, terms and comments unchanged", owned and content() == owned)

# Leaving
sh(f"rm {ROOT}/wp-content/mu-plugins/faults.php")
wp("plugin deactivate hardensense-security" + (" --network" if MULTI else "")); ok("deactivation removes rules", cat(HT) == original); ok("deactivation removes uploads file", sh(f"test -e {UP}/.htaccess")[0] == 1)
wp("plugin activate hardensense-security" + (" --network" if MULTI else "")); ok("reactivation writes nothing", cat(HT) == original)
code, out = wp("plugin uninstall hardensense-security --deactivate"); left = wp("db query \"select option_name from wp_options where option_name like '%hardensense%'" + (" union select meta_key from wp_sitemeta where meta_key like '%hardensense%'" if MULTI else "") + "\" --skip-column-names --skip-ssl")[1]
ok("uninstall leaves no options", code == 0 and "hardensense" not in left, out + left); ok("uninstall leaves no files", sh("find /var/www -iname '*hardensense*' | grep .")[0] == 1, sh("find /var/www -iname '*hardensense*'")[1])
wp("eval 'trigger_error(\"canary\", E_USER_NOTICE);'"); ok("PHP warnings are being recorded", "canary" in sh(f"cat {ROOT}/wp-content/debug.log")[1])
log = sh(f"grep -i hardensense {ROOT}/wp-content/debug.log | grep -v undefined_function_for_test | grep -v '^#' | grep -v 'Stack trace'")[1]; ok("no PHP warnings from the plugin", "PHP" not in log, log)
print(f"{sum(results)} of {len(results)} passed on {NAME}"); sys.exit(0 if all(results) else 1)
