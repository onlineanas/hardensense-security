#!/usr/bin/env python3
"""Tests of the Content Security Policy and its reports: csp.py CONTAINER PORT [multisite]. Needs a fresh site."""
src = open(__file__.replace("csp.py", "hardening.py")).read().split("sh(f\"mkdir -p {ROOT}/.git\")")[0].replace('"hardening.py", "run.py"', '"csp.py", "run.py"')
exec(compile(src, "hardening.py", "exec"))
RO, CSP = "Content-Security-Policy-Report-Only", "Content-Security-Policy"
wpv = tuple(int(x) for x in wp("core version")[1].strip().split(".")[:2])
opt = lambda i, **o: {"changes": {"options": {i: o}}}
core = lambda h: h.strip("; ") == "frame-ancestors 'self'"  # WordPress 7.2 sends this with the admin and the login page.
def head(path="/", name=CSP, who=None): return [h for h in (who or v).get(path)[2].get_all(name) or [] if not core(h)]
def saved():
    s, st = admin.api("state"); return {c["id"][4:]: c["reports"] for c in st["controls"] if c["group"] == "csp"}
def send(policy="front", body=None, raw=None, **r):
    r = {"document-uri": BASE + "/secret-page/?key=abc", "blocked-uri": "https://cdn.example.com/a.js?token=1", "effective-directive": "script-src-elem", "source-file": BASE + "/x", **r}
    return v.get(f"/?rest_route=/hardensense/v1/csp-report&policy={policy}", "POST", raw if raw is not None else json.dumps(body or {"csp-report": r}).encode(), headers={"Content-Type": "application/csp-report"})[0]
db = lambda: wp("eval 'echo wp_json_encode(get_site_option(\"hardensense_csp_reports\", array()));'")[1].strip()

v.get("/"); admin.req("/wp-admin/"); time.sleep(1); owned = content(); was_rows = rows()  # WordPress saves a draft and a menu of its own on the first visits.
ok("no policy at first", not head() and not head(name=RO) and not head("/wp-login.php"))
ok("a report is ignored while the policy is off", send() == 204 and db() == "[]", db())

s, r = admin.change("apply", on(["csp_front", "csp_admin"])); m = mods(r["state"]); ok("both start by only watching", r["change"]["result"] == "applied" and m["csp_front"]["status"] == m["csp_admin"]["status"] == "watching", (m["csp_front"]["status"], m["csp_admin"]["status"]))
ok("they never count as a gap", not m["csp_front"]["counts"] and not m["csp_admin"]["counts"])
h = head(name=RO); ok("the website gets one watching header", len(h) == 1 and not head() and "object-src 'none'" in h[0] and "policy=front" in h[0], h)
h = head("/wp-login.php", RO); ok("the login page gets the admin policy", len(h) == 1 and "policy=admin" in h[0] and "'unsafe-eval'" in h[0], h)
def adm(path, name=CSP): return [h for h in admin.o.open(BASE + path).headers.get_all(name) or [] if not core(h)]
ok("the admin gets it too", "policy=admin" in "".join(adm("/wp-admin/", RO)))

# Reports
ok("a report is taken in", send() == 204); a = saved()["front"]; ok("it holds the kind and the site only", len(a) == 1 and a[0]["directive"] == "script-src" and a[0]["source"] == "https://cdn.example.com" and a[0]["addable"] and set(a[0]) == {"policy", "directive", "source", "first", "last", "addable"} and not re.search("secret|token|key", db()), db())
was = db(); time.sleep(1.1); send(); ok("the same report again writes nothing", db() == was)
junk = {"no JSON": dict(raw=b"{{{"), "empty": dict(raw=b""), "a list": dict(raw=b"[1,2]"), "deep nesting": dict(raw=b"[" * 5000), "too large": dict(**{"script-sample": "x" * 9000}), "wrong types": dict(**{"blocked-uri": ["x"]}), "no array inside": dict(body={"csp-report": "x"}),
    "another site": dict(**{"document-uri": "https://attacker.example/"}), "browser extension": dict(**{"blocked-uri": "chrome-extension://abc/x.js"}), "script of an extension": dict(**{"source-file": "moz-extension://abc"}),
    "code in the address": dict(**{"blocked-uri": "https://a.example.com\"><script>"}), "rule in the address": dict(**{"blocked-uri": "https://a.example;script-src *"}), "file address": dict(**{"blocked-uri": "file:///etc/passwd"}), "javascript address": dict(**{"blocked-uri": "javascript:alert(1)"})}
for name, d in junk.items():
    c = send(**d); ok(f"bad report changes nothing: {name}", c == 204 and db() == was, (c, db()))
ok("a report needs a known policy", send("other") == 400 and db() == was)
send(**{"effective-directive": "<b>evil", "blocked-uri": "https://b.example.com/"}); ok("an unknown directive is stored under a fixed name", [x["directive"] for x in saved()["front"] if x["source"] == "https://b.example.com"] == ["default-src"], db())
send(**{"blocked-uri": "inline"}); send(**{"blocked-uri": "eval"}); send(**{"blocked-uri": "data", "effective-directive": "font-src"}); ok("what is already allowed is not listed", sorted(x["source"] for x in saved()["front"]) == ["eval", "https://b.example.com", "https://cdn.example.com"], saved()["front"])
for i in range(150): send(**{"blocked-uri": f"https://flood{i}.example.com/"})
n = len(json.loads(db())); ok("a flood of 150 stores at most 20 a minute", n <= 41, n)
wp("eval '$r = get_site_option(\"hardensense_csp_reports\"); foreach ($r as $k => $x) { $r[$k][\"first\"] -= 7200; $r[$k][\"last\"] -= 7200; } for ($i = 0; count($r) < 100; $i++) { $r[\"front img-src https://p$i.example.com\"] = array(\"policy\" => \"front\", \"directive\" => \"img-src\", \"source\" => \"https://p$i.example.com\", \"first\" => 1, \"last\" => 1); } update_site_option(\"hardensense_csp_reports\", $r);'")
send(**{"blocked-uri": "https://one-too-many.example.com/"}); ok("the list never passes 100", len(json.loads(db())) == 100 and "one-too-many" not in db())
send(); ok("an old report is brought up to date", [x for x in saved()["front"] if x["source"] == "https://cdn.example.com"][0]["last"] > time.time() - 60)
ok("visitors can't read or clear reports", anon.api("csp-clear", {})[0] == 401 and sub.api("csp-clear", {})[0] == 403 and anon.api("state")[0] == 401 and len(json.loads(db())) == 100)
ok("the export holds no reports", "example.com" not in json.dumps(admin.api("export")[1]))
s, st = admin.api("csp-clear", {}); ok("an admin can clear them", s == 200 and db() == "[]")
ts = [threading.Thread(target=lambda i=i: urllib.request.urlopen(urllib.request.Request(BASE + "/?rest_route=/hardensense/v1/csp-report&policy=front", json.dumps({"csp-report": {"document-uri": BASE, "blocked-uri": f"https://same{i}.example.com", "effective-directive": "img-src"}}).encode(), {"Content-Type": "application/csp-report"}))) for i in range(8)]; [t.start() for t in ts]; [t.join() for t in ts]
ok("8 reports at the same moment are all kept", len(json.loads(db())) == 8, db()); admin.api("csp-clear", {})
admin.change("apply", on(["rest_visitors"])); ok("reports still arrive with the REST API limited", send() == 204 and len(json.loads(db())) == 1); admin.change("apply", on(["rest_visitors"], False))

# Editing the policy
bad = ["https:", "*", "data:", "http://*", "'unsafe-inline'", "https://x.example.com; script-src *", "https://x.example.com, *", "https://a.example.com\nX-Evil: 1", "https://a b.example.com", "javascript:", "https://user@example.com", ["x"], 5, "https://" + "a" * 300 + ".com"]
s, r = admin.change("apply", opt("csp_front", **{"script-src": bad + ["https://cdn.example.com", " https://*.good.example "], "img-src": ["https:", "http:"], "default-src": ["https:"]})); val = mods(r["state"])["csp_front"]["values"]
ok("only real addresses are kept", val["script-src"] == ["https://cdn.example.com", "https://*.good.example"] and val["img-src"] == ["https:"] and val["default-src"] == [], val)
h = v.get("/")[2]; ok("the header is clean", "X-Evil" not in h and re.search(r"script-src 'self' 'unsafe-inline' https://cdn\.example\.com https://\*\.good\.example;", h[RO]), h[RO])
ok("an allowed address leaves the report list", saved()["front"] == [], saved())
send(**{"blocked-uri": "https://notgood.example/"}); send(**{"blocked-uri": "https://a.b.good.example/"}); ok("a wildcard covers subdomains only", [x["source"] for x in saved()["front"]] == ["https://notgood.example"], saved()["front"])
admin.change("apply", opt("csp_front", services=["stripe", "evil", "google_fonts"])); h = head(name=RO)[0]; ok("services add their addresses", "https://js.stripe.com" in h and "font-src 'self' data: https://fonts.gstatic.com" in h and "evil" not in h, h)
admin.change("apply", opt("csp_front", **{"frame-ancestors": ["https://partner.example.com"]})); ok("frame rule is left out while watching", "frame-ancestors" not in head(name=RO)[0])

# Blocking
OWN = "/wp-admin/" + ("network/" if MULTI else "") + "admin.php?page=hardensense"
s, r = admin.change("apply", opt("csp_front", mode="enforce")); h = head(); ok("blocking sends the real header", len(h) == 1 and not head(name=RO) and "frame-ancestors 'self' https://partner.example.com" in h[0] and mods(r["state"])["csp_front"]["status"] == "closed", h)
post = wp("post list --post_type=post --field=ID")[1].split()[0]; ok("embeds may still be framed", "frame-ancestors" not in "".join(head(f"/?p={post}&embed=true")))
admin.change("apply", opt("csp_admin", mode="enforce")); ok("the admin policy counts as working", mods(admin.api("state")[1])["csp_admin"]["status"] == "closed"); ok("the admin can block too, never on our own screen", len(adm("/wp-admin/")) == 1 and not adm(OWN) and len(adm(OWN, RO)) == 1, (adm("/wp-admin/"), adm(OWN)))
b = Browser(); ok("logging in still works", b.login("boss", "lab-pass-1") and b.api("state")[0] == 200)
s, r = admin.change("apply", opt("csp_front", inline="nonce")); val = mods(r["state"])["csp_front"]["values"]["inline"]
if wpv >= (6, 4):
    page = lambda: (lambda x: (re.search(r"'nonce-([^']+)'", x[2][CSP]).group(1), x[1]))(v.get("/")); (n1, b1), (n2, b2) = page(), page()
    tags = re.findall(r"<script\b([^>]*)>", b1); bare = [t for t in tags if "src=" not in t and f'nonce="{n1}"' not in t]
    ok("strict: a new nonce each time", n1 != n2 and len(n1) == 24 and "'unsafe-inline'" not in head()[0].split("style-src")[0]); ok("strict: every script WordPress prints has it", len(tags) > 0 and not bare, bare)
else: ok("strict is not offered before WordPress 6.4", val == "allow" and "nonce" not in head()[0], val)
s, r = admin.change("apply", opt("csp_front", mode="report")); ok("back to watching", not head() and len(head(name=RO)) == 1)
s, r = admin.change("apply", {"changes": {"paused": True}}); was = db(); send(**{"blocked-uri": "https://late.example.com"}); ok("a pause stops headers and reports", not head(name=RO) and db() == was)
s, r = admin.change("apply", {"changes": {"paused": False}})

# A policy from somewhere else
admin.change("apply", on(["csp_front", "csp_admin"], False)); ok("off sends nothing", not head() and not head(name=RO))
sh("mkdir -p wp-content/mu-plugins"); put(f"{ROOT}/wp-content/mu-plugins/other.php", b"<?php add_action('send_headers', function () { header(\"Content-Security-Policy: script-src 'self'\"); });")
time.sleep(3); s, st = admin.api("verify", {}); ok("a policy from another plugin is seen", mods(st)["csp_front"]["status"] == "elsewhere", mods(st)["csp_front"]["status"])
admin.change("apply", on(["csp_front"])); ok("ours is added and does not replace it", head() == ["script-src 'self'"] and len(head(name=RO)) == 1, head()); admin.change("apply", on(["csp_front"], False))
ok("posts, pages, terms and comments unchanged", owned and content() == owned, set(rows().split("\n")) ^ set(was_rows.split("\n")))
log = sh(f"grep -i hardensense {ROOT}/wp-content/debug.log")[1]; ok("no PHP warnings from the plugin", "PHP" not in log, log)
wp("plugin deactivate hardensense-security" + (" --network" if MULTI else "")); wp("eval '" + 'define("WP_UNINSTALL_PLUGIN","x"); include WP_PLUGIN_DIR."/hardensense-security/uninstall.php";' + "'"); ok("deleting the plugin deletes the reports", db() == "[]" and "hardensense" not in wp("eval 'global $wpdb; echo wp_json_encode($wpdb->get_col(is_multisite() ? \"select meta_key from $wpdb->sitemeta\" : \"select option_name from $wpdb->options\"));'")[1], db())
print(f"{sum(results)} of {len(results)} passed on {NAME}"); sys.exit(0 if all(results) else 1)
