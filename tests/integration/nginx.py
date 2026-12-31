#!/usr/bin/env python3
"""Nginx: nothing is written, the lines to copy work, and the plugin notices: nginx.py CONTAINER PORT. Needs a site from tests/lab/nginx.sh."""
import sys
exec(compile(open(__file__.replace("nginx.py", "run.py")).read().split("code, out = wp(\"user create reader")[0], "run.py", "exec"))
put(f"{ROOT}/.env", b"secret"); put(f"{UP}/x.php", b"<?php echo 6*7;"); put(f"{UP}/a.txt", b"hello"); sh(f"mkdir -p {UP}/dir"); put(f"{UP}/dir/f.txt", b"x")
code, out = wp("plugin activate hardensense-security"); ok("activates", code == 0, out); ok("admin can log in", admin.login("boss", "lab-pass-1"))
s, st = admin.api("verify", {}); ok("server recognised", st["server"] == "nginx", st.get("server"))
server = ["uploads_php", "sensitive_files", "directory_listing", "http_methods"]; php = ["user_enum", "login_errors", "xmlrpc", "pingbacks", "cookies", "version_info", "header_nosniff", "header_frame", "header_referrer", "header_permissions", "header_coop", "rest_batch", "file_editor", "error_pages"]
gaps = [i for i in server if mods(st)[i]["status"] == "open"]; ok("server gaps found before", set(gaps) >= {"uploads_php", "sensitive_files", "directory_listing"}, gaps)
s, r = admin.change("apply", on(server + php)); ok("applied", s == 200 and r["change"]["result"] == "applied", r); m = mods(r["state"])
ok("no .htaccess written", sh(f"test -e {HT} || test -e {UP}/.htaccess")[0] == 1)
ok("server controls honestly not working yet", all(m[i]["status"] == "ineffective" for i in gaps), {i: m[i]["status"] for i in server}); ok("lines to copy shown", all(m[i]["snippet"] for i in server))
ok("WordPress controls closed without them", all(m[i]["status"] == "closed" for i in php if i != "error_pages"), {i: m[i]["status"] for i in php})
subprocess.run(["docker", "exec", "-i", NAME + "-web", "sh", "-c", "cat > /etc/nginx/hardensense.conf"], input="\n".join(m[i]["snippet"] for i in server if i != "directory_listing").encode(), check=True)
subprocess.run(["docker", "exec", NAME + "-web", "sed", "-i", "s/autoindex on;/" + m["directory_listing"]["snippet"] + "/", "/etc/nginx/conf.d/default.conf"], check=True)
t = subprocess.run(["docker", "exec", NAME + "-web", "sh", "-c", "nginx -t && nginx -s reload"], capture_output=True, text=True); ok("Nginx accepts the lines", t.returncode == 0, t.stderr); time.sleep(1)
s, st = admin.api("verify", {}); ok("Test again sees them working", all(mods(st)[i]["status"] == "closed" for i in server), {i: mods(st)[i]["status"] for i in server})
ok("PHP in uploads refused", anon.req("/wp-content/uploads/x.php")[0] == 403); ok(".env refused", anon.req("/.env")[0] == 403); ok("normal upload opens", anon.req("/wp-content/uploads/a.txt") == (200, "hello")); ok("home opens", anon.req("/")[0] == 200)
log = sh(f"grep -i hardensense {ROOT}/wp-content/debug.log")[1]; ok("no PHP warnings from the plugin", "PHP" not in log, log)
print(f"{sum(results)} of {len(results)} passed on {NAME}"); sys.exit(0 if all(results) else 1)
