#!/usr/bin/env python3
"""Tests of the inventory, the vulnerability scan, the file check and quarantine: scanner.py CONTAINER PORT [multisite]. Needs a fresh site and internet access for real checksums."""
import os, sys
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from feed import record, members, filler
src = open(__file__.replace("scanner.py", "run.py")).read().split("# Permissions\n")[0]
exec(compile(src, "run.py", "exec"))
wpv = wp("core version")[1].strip()
MOCK, WF, WS = "/tmp/hs-mock", "https://www.wordfence.com/", "https://wpscan.com/api/v4/"
INFO, SUMS, CORE_SUMS = "https://api.wordpress.org/plugins/info/", "https://downloads.wordpress.org/plugin-checksums/", "https://api.wordpress.org/core/checksums/"
KEY = "test-key-not-real-0123456789"
sh(f"mkdir -p {MOCK} wp-content/mu-plugins")
here = os.path.dirname(os.path.abspath(__file__))
put(f"{ROOT}/wp-content/mu-plugins/mock-services.php", open(here + "/mock-services.php", "rb").read())
rules = {}
def answer(start, code=200, body=None, files=None, **more):
    name = re.sub(r"\W", "_", start)
    if body is not None: put(f"{MOCK}/{name}", body if isinstance(body, bytes) else json.dumps(body).encode()); files = [name]
    rules[start] = {"code": code, "files": files or [], **more}; put(f"{MOCK}/config.json", json.dumps(rules).encode())
def sent():
    lines = [json.loads(l) for l in sh(f"cat {MOCK}/log 2>/dev/null; rm -f {MOCK}/log")[1].splitlines() if l.startswith("{")]; return lines
def mails(): return [json.loads(l) for l in sh(f"cat {MOCK}/mail 2>/dev/null; rm -f {MOCK}/mail")[1].splitlines() if l.startswith("{")]
def plugin(slug, version, name=None): sh(f"mkdir -p wp-content/plugins/{slug}"); put(f"{ROOT}/wp-content/plugins/{slug}/{slug}.php", f"<?php\n/*\nPlugin Name: {name or slug}\nVersion: {version}\n*/\n".encode())
def known(**new):
    """Fills the update list that WordPress would get from WordPress.org."""
    php = '$t = new stdClass; $t->last_checked = time() + 9999; $t->checked = array(); $t->response = array(); $t->no_update = array(); foreach (json_decode(stream_get_contents(STDIN), true) as $s => $v) { $o = (object) array("id" => "w.org/plugins/$s", "slug" => $s, "new_version" => $v); if ($v) { $t->response["$s/$s.php"] = $o; } else { $t->no_update["$s/$s.php"] = $o; } } set_site_transient("update_plugins", $t);'
    subprocess.run(["docker", "exec", "-i", "-u", "www-data", "-w", ROOT, NAME, "php", "/usr/local/bin/wp", "eval", php], input=json.dumps({k.replace("_", "-"): v for k, v in new.items()}).encode(), check=True)
def again(): wp("eval '$r = get_site_option(\"hardensense_scan_run\"); $r[\"retry_at\"] = 0; update_site_option(\"hardensense_scan_run\", $r);'")
def option(name): return wp(f"eval 'echo wp_json_encode(get_site_option(\"{name}\"));'")[1].strip()
def scan(): again(); s, st = admin.api("scan", {}); assert s == 200, (s, st); return st["scanner"], {c["key"]: c for c in st["scanner"]["components"]}
P = lambda s: f"plugin:{s}/{s}.php"

plugin("bad-one", "1.2.0"); plugin("fine-one", "3.0"); plugin("secret-client-tool", "1.0"); plugin("closed-one", "1.0"); plugin("no-fix", "2.0"); plugin("sleeper", "1.0"); plugin("old-one", "1.0"); plugin("no-version", ""); plugin("paid-one", "4.0")
wp("plugin activate bad-one fine-one secret-client-tool closed-one no-fix old-one paid-one" + (" --network" if MULTI else ""))
known(bad_one="1.4.0", fine_one="", no_fix="", sleeper="", old_one="", paid_one="")
code = admin.login("boss", "lab-pass-1"); sub.login("reader", "sub-pass-1"); ok("admin logs in", code)

# Before the owner chooses
s, st = admin.api("state"); sc = st["scanner"]; c = {x["key"]: x for x in sc["components"]}
ok("nothing is asked before set-up", s == 200 and sent() == [] and not sc["settings"]["source"] and sc["time"] == 0)
ok("the list has WordPress, plugins and themes", c["core"]["version"] == wpv and c[P("bad-one")]["version"] == "1.2.0" and any(k.startswith("theme:") for k in c) and "mu:mock-services.php" in c)
ok("everything is unchecked, nothing is called clear", all(x["status"] in ("unchecked", "unknown") for x in c.values()))
ok("active and inactive are right", c[P("bad-one")]["active"] and not c[P("sleeper")]["active"])
ok("PHP support is shown", sc["server"]["php"].startswith("7.4" if "p74" in NAME else "8.") and (sc["server"]["support"] == "ended") == ("p74" in NAME) and sc["server"]["until"], sc["server"])
ok("a scan with no source asks nobody", scan()[0]["time"] == 0 and sent() == [])

# Permissions
R = [("scan", {}), ("scanner", {"source": "wordfence", "key": KEY}), ("files", {"component": "core"}), ("quarantine", {"name": "info.php"}), ("unquarantine", {"id": "x"})]
ok("visitors are refused", all(anon.api(p, d)[0] == 401 for p, d in R)); ok("subscribers are refused", all(sub.api(p, d)[0] == 403 for p, d in R)); ok("a missing nonce is refused", all(admin.api(p, d, nonce=False)[0] == 401 for p, d in R))

# Keys
ok("odd keys are refused", all(admin.api("scanner", {"source": "wordfence", "key": k})[0] == 400 for k in ("short", "has spaces in the middle", "line\nbreak-0123456789", "x" * 300, "<script>alert(1)</script>")) and option("hardensense_keys") == "false")
ok("an unknown source is refused", admin.api("scanner", {"source": "evil"})[0] == 400)
s, st = admin.api("scanner", {"source": "wordfence", "key": KEY, "directory": False, "daily": True, "email": True}); ok("set-up is saved", s == 200 and st["scanner"]["settings"] == {"source": "wordfence", "directory": False, "daily": True, "email": True} and st["scanner"]["keys"]["wordfence"] == "saved")
ok("the key is never given out", KEY not in json.dumps(st) and KEY not in json.dumps(admin.api("export")[1]) and KEY not in json.dumps(admin.api("state")[1]))
dump = subprocess.run(["docker", "exec", "labdb", "mariadb-dump", "-uroot", "-px", NAME], capture_output=True, text=True).stdout
ok("the key is not readable in the database", "hardensense_keys" in dump and KEY not in dump)
ok("the daily check is planned once", wp("cron event list --hook=hardensense_daily_scan --format=count")[1].strip() == "1")

# A big list
big = filler(125); subprocess.run(["docker", "cp", "-q", big, f"{NAME}:{MOCK}/filler"], check=True); sh(f"chmod 644 {MOCK}/filler", "root")
special = [record("plugin", "bad-one", "First flaw", "1.2.9", score=9.8, fixes=["1.3.0"], cve="CVE-2026-12345"), record("plugin", "bad-one", "Second flaw <b>bold</b>", "1.4.0", to_in=False, score=5.4, fixes=["1.4.0"]), record("plugin", "bad-one", "Old flaw", "1.1", score=8, fixes=["1.1.1"]),
    record("plugin", "fine-one", "Fixed long ago", "2.9", score=8, fixes=["3.0"]), record("plugin", "no-fix", "No fix", "*", score=7.5), record("plugin", "sleeper", "Inactive flaw", "1.0", score=4.1, fixes=["1.1"]), record("plugin", "paid-one", "Paid flaw <= 4.0", "4.0", score=6, fixes=["4.1"]),
    record("theme", "bad-one", "Same name, but a theme", "*", score=9), record("core", "wordpress", "Core flaw", wpv, score=3.1, frm="1.0", fixes=["99.1"]), record("plugin", "old-one", "Not rated", "1.0", informational=False)]
put(f"{MOCK}/open", b"{" + members(special)); put(f"{MOCK}/close", b"}")
answer(WF, files=["open", "filler", "close"])
t = time.time(); sc, c = scan(); took = time.time() - t; log = sent()
ok("a list of 125 MB is read", sc["error"] == "" and sc["time"] > 0, sc["error"]); mem = max((l.split() for l in sh(f"cat {MOCK}/memory")[1].splitlines()), key=lambda l: int(l[0])); print(f"     took {took:.0f} s with the mock server, peak memory {int(mem[0]) >> 20} MB, limit {mem[1]}")
ok("it needs little memory", int(mem[0]) < 64 << 20, mem)
ok("one request, with the key and nothing about the site", len(log) == 1 and log[0]["headers"] == {"Authorization": "Bearer " + KEY} and "?" not in log[0]["url"] and re.fullmatch(r"Hardensense/[\d.]+", log[0]["agent"]), log)
f = c[P("bad-one")]; ok("findings, worst first", [x["title"] for x in f["found"]] == ["First flaw", "Second flaw bold"] and f["worst"] == "critical" and f["status"] == "vulnerable", f)
ok("severity, CVE, fix, link and notices", f["found"][0]["cve"] == "CVE-2026-12345" and f["found"][0]["fix"] == "1.3.0" and f["found"][0]["link"].startswith("https://www.wordfence.com/threat-intel/") and len(f["found"][0]["notices"]) == 2, f["found"][0])
ok("advice: update", f["advice"] == "update" and f["update_to"] == "1.4.0"); ok("advice: no fix", c[P("no-fix")]["advice"] == "replace"); ok("advice: delete what is not used", c[P("sleeper")]["advice"] == "delete"); ok("advice: get it from the maker", c[P("paid-one")]["advice"] == "vendor"); ok("advice: WordPress", c["core"]["status"] == "vulnerable" and c["core"]["advice"] == "wait", c["core"])
ok("a fixed version is clear", c[P("fine-one")]["status"] == "clear"); ok("an unknown plugin is not called clear", c[P("secret-client-tool")]["status"] == "unknown"); ok("a plugin without a version is unchecked", c[P("no-version")]["status"] == "unchecked"); ok("signs in titles stay as they are", c[P("paid-one")]["found"][0]["title"] == "Paid flaw <= 4.0", c[P("paid-one")]); ok("a missing score is shown as not rated", c[P("old-one")]["worst"] == "unrated")
ok("the worst comes first", sc["components"][0]["key"] == P("bad-one"))
ok("only matches are stored", len(option("hardensense_scan")) < 9000 and "nobody-has" not in option("hardensense_scan"), len(option("hardensense_scan")))
ok("the download is deleted", sh("ls /tmp | grep -c hardensense-feed")[1].strip() == "0", sh("ls -la /tmp")[1])
m = mails(); ok("one email about new findings, without the key", len(m) == 1 and "First flaw" in m[0]["message"] and KEY not in m[0]["message"], m)
sent(); s, st = admin.api("scan", {}); ok("a second scan has to wait 30 minutes", sent() == [] and st["scanner"]["retry_at"] > time.time() + 1700)

# The small list is enough from here on
answer(WF, files=["open", "close"]); scan(); ok("no second email about the same", mails() == [])
s, body = admin.req("/wp-admin/" + ("network/" if MULTI else "") + "plugins.php"); ok("the plugins page warns about serious ones", "Serious known vulnerabilities in: bad-one" in body and s == 200)
plugin("bad-one", "1.4.0"); s, st = admin.api("state"); x = {k["key"]: k for k in st["scanner"]["components"]}[P("bad-one")]; ok("after an update it is unchecked, not clear", x["status"] == "unchecked" and x["found"] == [], x)
sc, c = scan(); ok("and clear after the next scan", c[P("bad-one")]["status"] == "clear"); plugin("bad-one", "1.2.0")

# Bad answers. The good result stays, and nothing turns clear.
scan(); good = option("hardensense_scan"); whole = b"{" + members(special) + b"}"
bads = {"cut off": (200, whole[:-40], "incomplete"), "cut off between records": (200, b"{" + members(special[:2]), "incomplete"), "empty": (200, b"", "incomplete"), "empty object": (200, b"{}", "incomplete"), "a web page": (200, b"<html>{\"a\":{}}</html>", "incomplete"), "an error message": (200, b'{"error":"x"}', "incomplete"), "a list": (200, b"[" + b"{}," * 5 + b"{}]", "incomplete"), "text after the end": (200, whole + b"<br>Warning", "incomplete"), "broken record": (200, whole.replace(b'"title"', b'title', 1), "incomplete"), "one endless record": (200, b'{"a":{"b":"' + b"x" * 6_000_000, "incomplete"),
    "wrong key": (401, b"{}", "bad_key"), "forbidden": (403, b"{}", "bad_key"), "server error": (500, b"oops", "bad_answer"), "redirect": (302, b"", "bad_answer"), "too many requests": (429, b"{}", "limit")}
for name, (code, body, want) in bads.items():
    answer(WF, code, body, headers=["Location: http://169.254.169.254/"] if code == 302 else ["Retry-After: 7200"] if code == 429 else [])
    sc, c = scan(); ok(f"{name}: says so and keeps the last result", sc["error"] == want and option("hardensense_scan") == good and c[P("bad-one")]["status"] == "vulnerable", (sc["error"], c[P("bad-one")]["status"]))
ok("the wait from the service is respected", sc["retry_at"] > time.time() + 7000)
del rules[WF]; put(f"{MOCK}/config.json", json.dumps(rules).encode()); sc, c = scan(); ok("no answer: says so", sc["error"] == "no_answer" and c[P("bad-one")]["status"] == "vulnerable", sc["error"])
odd = [{"id": 5, "software": "x"}, {"id": ["x"], "title": {"a": 1}, "software": [{"type": ["plugin"], "slug": "bad-one"}, {"type": "plugin", "slug": "bad-one", "affected_versions": {"a": "b", "c": {"from_version": ["1"], "to_version": "9"}}, "patched_versions": [["1"], None]}], "cvss": "x", "copyrights": "x"}]
answer(WF, body=b'{"a":' + json.dumps(odd[0]).encode() + b',"b":' + json.dumps(odd[1]).encode() + b',' + members(special) + b"}"); sc, c = scan(); ok("records with odd types do no harm", sc["error"] == "" and P("bad-one") in c, sc["error"])
answer(WF, files=["open", "close"]); scan()
wp("eval '$r = get_site_option(\"hardensense_scan\"); $r[\"time\"] -= 4 * 86400; update_site_option(\"hardensense_scan\", $r);'"); s, st = admin.api("state"); x = {k["key"]: k for k in st["scanner"]["components"]}
ok("an old result says nothing is clear", st["scanner"]["stale"] and not [k for k in x.values() if k["status"] == "clear"] and x[P("bad-one")]["status"] == "vulnerable")
answer(WF, files=["open", "close"], sleep=6); again(); out = {}; th = threading.Thread(target=lambda: out.update(r=admin.api("scan", {}))); th.start(); time.sleep(3); sent(); s, st = admin.api("state"); busy = st["scanner"]["running"]; s2, st2 = admin.api("scan", {}); ok("only one scan runs at a time", busy and sent() == []); th.join(); ok("and it ends", not out["r"][1]["scanner"]["running"])
wp("eval 'update_site_option(\"hardensense_scan_run\", array(\"started\" => time() - 900));'"); s, st = admin.api("state"); ok("a scan that died is reported", st["scanner"]["error"] == "died" and not st["scanner"]["running"])
answer(WF, files=["open", "close"]); again(); sent(); code, out = wp("cron event run hardensense_daily_scan"); ok("the daily check runs", len(sent()) == 1, out)
again(); code, out = wp("hardensense scan --format=json"); ok("WP-CLI scans", code == 0 and any(r["component"] == P("bad-one") and r["severity"] == "critical" for r in json.loads(out[out.index("["):out.rindex("]") + 1])), out)

# WPScan
ws = lambda slug, *v: {slug: {"friendly_name": slug, "latest_version": "9", "vulnerabilities": [{"id": f"0000-{i}", "title": t, "references": {"cve": ["2026-55555"]}, "cvss": sev and {"score": str(sev), "vector": "x"}, "affected_versions": [{"introduced_in": a, "fixed_in": b}]} for i, (t, a, b, sev) in enumerate(v)]}}
answer(WS, 404, {"error": "Not found"}); answer(WS + "status", body={"plan": "free", "requests_limit": 25, "requests_remaining": 25})
answer(WS + "plugins/bad-one", body=ws("bad-one", ("Scan flaw", None, "1.3", 8.8), ("Later flaw", "1.3", "1.5", 9), ("Old", None, "1.0", 9))); answer(WS + "plugins/no-fix", body=ws("no-fix", ("Open flaw", None, None, None))); answer(WS + "wordpresses/" + wpv.replace(".", ""), body={wpv: {"vulnerabilities": []}})
s, st = admin.api("scanner", {"source": "wpscan", "key": KEY + "-ws"}); ok("changing the source forgets the old result", st["scanner"]["time"] == 0 and option("hardensense_scan") == "false")
sent(); sc, c = scan(); log = sent()
ok("WPScan: findings", [x["title"] for x in c[P("bad-one")]["found"]] == ["Scan flaw"] and c[P("bad-one")]["found"][0]["severity"] == "high" and c[P("bad-one")]["found"][0]["cve"] == "CVE-2026-55555" and c[P("bad-one")]["found"][0]["fix"] == "1.3" and c[P("no-fix")]["advice"] == "replace", c[P("bad-one")])
ok("WPScan: WordPress first, then what is active", log[0]["url"].endswith("/status") and "/wordpresses/" in log[1]["url"] and [l["url"] for l in log].index(WS + "plugins/sleeper") > [l["url"] for l in log].index(WS + "plugins/paid-one") and all(l["headers"]["Authorization"] == "Token token=" + KEY + "-ws" for l in log), log)
ok("WPScan: quota is shown", sc["left"] == 25 - (len(log) - 1), (sc["left"], len(log))); ok("WPScan: unknown there but in the directory is clear, a private one is not", c[P("fine-one")]["status"] == "clear" and c[P("secret-client-tool")]["status"] == "unknown" and c["core"]["status"] == "clear")
ok("WPScan: results are not kept for good", option("hardensense_scan") == "false" and 0 < int(wp("eval 'echo (is_multisite() ? get_site_option(\"_site_transient_timeout_hardensense_scan\") : get_option(\"_site_transient_timeout_hardensense_scan\")) - time();'")[1]) <= 86400)
answer(WS + "status", body={"requests_remaining": 2}); sc, c = scan(); ok("WPScan: a used-up quota keeps the earlier result", sc["error"] == "limit" and c[P("no-fix")]["status"] == "vulnerable" and sc["left"] == 0, sc["error"])
wp("transient delete hardensense_scan --network"); sc, c = scan(); ok("WPScan: the rest is unchecked, not clear", sc["error"] == "limit" and c["core"]["status"] == "clear" and [x["status"] for x in c.values()].count("unchecked") >= 6, [(k, x["status"]) for k, x in c.items()])
answer(WS + "status", 401, {"error": "x"}); ok("WPScan: wrong key", scan()[0]["error"] == "bad_key"); answer(WS + "status", 200, b"<html>"); ok("WPScan: unreadable answer", scan()[0]["error"] == "bad_answer")
answer(WS + "status", body={"requests_remaining": -1}); answer(WS + "plugins/bad-one", 200, b'{"other":{}}'); wp("transient delete hardensense_scan --network"); sc, c = scan(); ok("WPScan: one bad answer leaves only that one unchecked", sc["error"] == "bad_answer" and c[P("bad-one")]["status"] == "unchecked" and c[P("no-fix")]["status"] == "vulnerable" and sc["left"] is None, (sc["error"], c[P("bad-one")]["status"]))
s, st = admin.api("scanner", {"source": "wpscan", "key": ""}); ok("a key can be deleted", st["scanner"]["keys"]["wpscan"] == "" and scan()[0]["error"] == "no_key")
wp(f"config set HARDENSENSE_WORDFENCE_KEY constant-key-0123456789"); sh("apachectl graceful", "root"); time.sleep(2); s, st = admin.api("scanner", {"source": "wordfence"}); sent(); scan(); ok("a key in wp-config.php comes first", st["scanner"]["keys"]["wordfence"] == "fixed" and sent()[0]["headers"]["Authorization"] == "Bearer constant-key-0123456789"); wp("config delete HARDENSENSE_WORDFENCE_KEY")

# WordPress.org
ok("the file check needs consent", admin.api("files", {"component": "core"})[0] == 409)
answer(INFO, 404, {"error": "Plugin not found."})
for slug, body in {"closed-one": {"error": "closed", "name": "x", "closed": True, "closed_date": "2026-05-01", "reason": "security-issue", "reason_text": "Security Issue"}, "old-one": {"slug": "old-one", "last_updated": "2019-02-03 4:05am GMT"}, "fine-one": {"slug": "fine-one", "last_updated": time.strftime("%Y-%m-%d 1:00am GMT")}}.items(): answer(INFO + f"1.2/?action=plugin_information&slug={slug}&", 404 if "error" in body else 200, body)
admin.api("scanner", {"directory": True}); sc, c = scan()
ok("a closed plugin is shown", c[P("closed-one")]["in_wporg"] == {"state": "closed", "updated": "2026-05-01", "reason": "Security Issue"} and c[P("closed-one")]["advice"] == "replace", c[P("closed-one")]["in_wporg"])
ok("a forgotten plugin is shown", c[P("old-one")]["in_wporg"]["state"] == "old" and c[P("fine-one")]["in_wporg"]["state"] == "ok" and c[P("secret-client-tool")]["in_wporg"]["state"] == "absent")

# Files, with the real checksums of WordPress
real = urllib.request.urlopen(f"https://api.wordpress.org/core/checksums/1.0/?version={wpv}&locale=en_US").read(); answer(CORE_SUMS, body=real); before = content()
def files(k): s, st = admin.api("files", {"component": k}); assert s == 200, (s, st); return st["scanner"]["files"][k]
r = files("core"); ok("untouched WordPress files match", r["error"] == "" and r["count"] == 0, r)
sh("echo '// x' >> wp-includes/version.php; echo '<?php' > wp-admin/evil.php; echo '<?php' > wp-includes/js/.hidden.php; echo x > wp-includes/note.txt; rm wp-admin/about.php readme.html"); r = files("core")
ok("changed, missing and added files are found", r["changed"] == ["wp-includes/version.php"] and r["missing"] == ["wp-admin/about.php"] and sorted(r["extra"]) == ["wp-admin/evil.php", "wp-includes/js/.hidden.php"] and r["count"] == 4, r)
ok("nothing was changed by the check", sh("ls wp-admin/evil.php && tail -1 wp-includes/version.php")[1].strip().endswith("// x"))
ak = re.search(r"Version: ([\d.]+)", cat(f"{ROOT}/wp-content/plugins/akismet/akismet.php").decode())
if ak:
    known(akismet="", bad_one="", fine_one=""); real = urllib.request.urlopen(f"https://downloads.wordpress.org/plugin-checksums/akismet/{ak.group(1)}.json").read(); answer(SUMS, body=real)
    r = files(P("akismet")); ok("untouched plugin files match", r["error"] == "" and r["count"] == 0, r)
    sh("echo x >> wp-content/plugins/akismet/readme.txt; echo '//' >> wp-content/plugins/akismet/akismet.php; echo '<?php' > wp-content/plugins/akismet/views/x.php"); r = files(P("akismet")); ok("a changed plugin file and an added one are found, a readme is ignored", r["changed"] == ["akismet.php"] and r["extra"] == ["views/x.php"] and r["count"] == 2, r)
answer(SUMS, 200, {"files": {"../../../wp-config.php": {"md5": "x"}, "fine-one.php": {"md5": ["a", "b"]}}}); r = files(P("fine-one")); ok("a path trick in a checksum list is ignored", r["changed"] == ["fine-one.php"] and r["missing"] == [], r)
answer(SUMS, 404, {}); ok("no checksums: says so", files(P("fine-one"))["error"] == "none"); answer(SUMS, 500, {}); ok("no answer: says so", files(P("fine-one"))["error"] == "no_answer"); ok("a private plugin is not asked about", files(P("secret-client-tool"))["error"] == "none")
ok("an unknown component is refused", admin.api("files", {"component": "plugin:../../x.php"})[0] == 404)

# Quarantine
put(f"{ROOT}/info.php", b"<?php phpinfo();"); put(f"{ROOT}/shop.php", b"<?php // mine")
ok("only phpinfo files can be moved", all(admin.api("quarantine", {"name": n})[0] == 409 for n in ("shop.php", "wp-config.php", "../info.php", "./info.php", "wp-admin/../info.php", "", "/etc/passwd")) and sh("ls shop.php wp-config.php info.php")[0] == 0)
s, st = admin.api("quarantine", {"name": "info.php"}); q = st["scanner"]["quarantine"]; ok("a phpinfo file goes to quarantine", s == 200 and sh("ls info.php")[0] != 0 and [f["name"] for f in q.values()] == ["info.php"] and st["scanner"]["phpinfo"] == [], st if s != 200 else q)
qid = list(q)[0]; ok("bad ids are refused", all(admin.api("unquarantine", {"id": i})[0] == 500 for i in ("x", "../" + qid, "")))
put(f"{ROOT}/info.php", b"new"); ok("a new file is never overwritten", admin.api("unquarantine", {"id": qid})[0] == 409 and cat(f"{ROOT}/info.php") == b"new"); sh("rm info.php")
s, st = admin.api("unquarantine", {"id": qid}); ok("it comes back byte for byte", s == 200 and cat(f"{ROOT}/info.php") == b"<?php phpinfo();" and list(st["scanner"]["quarantine"]) == [])

# Site Health, off and gone
code, out = wp("eval 'wp_set_current_user(1); if (is_multisite()) { grant_super_admin(1); } class_exists(\"WP_Site_Health\") || require ABSPATH . \"wp-admin/includes/class-wp-site-health.php\"; $t = WP_Site_Health::get_tests()[\"direct\"]; foreach (array(\"hardensense_gaps\", \"hardensense_vulns\") as $i) { echo call_user_func($t[$i][\"test\"])[\"status\"], \" \"; }'"); ok("Site Health shows both", out.split()[-2:] == ["recommended", "critical"], out)
s, x = admin.change("apply", on(["login_errors"])); ok("other changes still work", s == 200 and x["change"]["result"] == "applied", x)
ok("posts, pages, terms and comments unchanged", content() == before, set(rows().split("\n")))
log = sh(f"grep -i hardensense {ROOT}/wp-content/debug.log")[1]; ok("no PHP warnings from the plugin", "PHP" not in log, log); ok("no key in the log", KEY not in cat(f"{ROOT}/wp-content/debug.log").decode(errors="replace"))
N = " --network" if MULTI else ""
wp("plugin deactivate hardensense-security" + N); ok("deactivating ends the daily check", wp("cron event list --hook=hardensense_daily_scan --format=count")[1].strip() == "0")
wp("plugin activate hardensense-security" + N); ok("activating plans it again", wp("cron event list --hook=hardensense_daily_scan --format=count")[1].strip() == "1"); wp("plugin deactivate hardensense-security" + N)
wp("eval '" + 'define("WP_UNINSTALL_PLUGIN","x"); include WP_PLUGIN_DIR."/hardensense-security/uninstall.php";' + "'"); left = wp("eval 'global $wpdb; echo wp_json_encode($wpdb->get_col(is_multisite() ? \"select meta_key from $wpdb->sitemeta\" : \"select option_name from $wpdb->options\"));'")[1]; ok("deleting the plugin deletes everything it saved", "hardensense" not in left, re.findall(r'[^"]*hardensense[^"]*', left))
print(f"{sum(results)} of {len(results)} passed on {NAME}"); sys.exit(0 if all(results) else 1)
