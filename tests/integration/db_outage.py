#!/usr/bin/env python3
"""Stops the database in the middle of a change: db_outage.py CONTAINER PORT. Needs a fresh site, and no other test on the same database."""
import sys, subprocess, threading, time
sys.argv = [sys.argv[0], *sys.argv[1:3]]
src = open(__file__.replace("db_outage.py", "run.py")).read().split("# Permissions\n")[0]
exec(compile(src, "run.py", "exec"))
db = lambda verb: subprocess.run(["docker", verb, "labdb"], capture_output=True, check=True)

sh(f"mkdir -p {ROOT}/wp-content/mu-plugins"); put(f"{ROOT}/wp-content/mu-plugins/faults.php", open(__file__.replace("db_outage.py", "faults.php"), "rb").read())
s, r = admin.change("apply", on(["uploads_php"])); ok("first change applied", s == 200 and r["change"]["result"] == "applied", r)
files = sh("find /var/www/html -type f ! -path '*debug.log' | sort | xargs md5sum | md5sum")[1]
t = threading.Thread(target=lambda: admin.change("apply", on(["directory_listing"]), answer=None)); t.start(); time.sleep(4)
ok("change is half done", b"Options -Indexes" in cat(HT))
db("stop"); t.join(); time.sleep(1)
ok("server rules put back while the database is down", cat(HT) == original, cat(HT))
code, body = anon.req("/"); ok("site shows WordPress's database error", code == 500 and "database" in body.lower(), (code, body[:200]))
ok("no file on the site was changed or deleted", sh("find /var/www/html -type f ! -path '*debug.log' | sort | xargs md5sum | md5sum")[1] == files)
db("start"); 
for _ in range(40):
    if anon.req("/")[0] == 200: break
    time.sleep(1)
ok("site is back with its content", anon.req("/")[0] == 200 and content() == owned)
wp("eval '$p=get_site_option(\"hardensense_pending\"); if($p){$p[\"until\"]=1; update_site_option(\"hardensense_pending\",$p);}'"); anon.req("/")
s, st = admin.api("state"); m = mods(st)
ok("unfinished change is undone, earlier one kept", m["directory_listing"]["on"] is False and m["uploads_php"]["on"] is True, {k: v["on"] for k, v in m.items()})
ok("uploads rule still there", b"FilesMatch" in cat(UP + "/.htaccess"))
print(f"{sum(results)} of {len(results)} passed on {NAME}"); sys.exit(0 if all(results) else 1)
