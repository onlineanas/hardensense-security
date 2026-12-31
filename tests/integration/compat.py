#!/usr/bin/env python3
"""Works beside another plugin: compat.py CONTAINER PORT PLUGIN.zip... Needs a fresh site. Each plugin is tested alone."""
import sys, os
zips = sys.argv[3:]; sys.argv = sys.argv[:3]
exec(compile(open(__file__.replace("compat.py", "run.py")).read().split("code, out = wp(\"user create reader")[0], "run.py", "exec"))
wp("plugin activate hardensense-security"); admin.login("boss", "lab-pass-1")
SKIP = ("https_redirect", "header_hsts", "header_upgrade", "rest_visitors", "header_corp", "header_coep")
SHOTS = {"home": "/", "post": "/hello-world/", "page": "/sample-page/", "login": "/wp-login.php", "rest": "/?rest_route=/", "feed": "/feed/"}
def look():
    b = Browser(); r = {k: b.req(p)[0] for k, p in SHOTS.items()}
    # A fresh login each time, because some plugins end older sessions.
    a = Browser(); r["admin"] = a.login("boss", "lab-pass-1") and a.req("/wp-admin/")[0]; r["plugins"] = a.req("/wp-admin/plugins.php")[0]; return r
for z in zips:
    slug = os.path.basename(z).split(".")[0]; label = os.path.basename(z)[:-4]
    subprocess.run(["docker", "cp", "-q", z, f"{NAME}:/tmp/p.zip"], check=True); sh("chmod 644 /tmp/p.zip", "root")
    code, out = wp("plugin install /tmp/p.zip --activate --force")
    if code:
        wp(f"plugin deactivate hardensense-security {slug} --skip-plugins"); alone, out = wp(f"plugin activate {slug}"); wp(f"plugin deactivate {slug} --skip-plugins"); wp(f"plugin delete {slug} --skip-plugins"); wp("plugin activate hardensense-security"); admin.login("boss", "lab-pass-1")
        if alone: print(f"SKIP {label}: does not start here without Hardensense either: {out[:200]}")
        else: ok(f"{label}: starts beside Hardensense", False, out)
        continue
    before_ht = cat(HT); v = Browser(); [v.req("/") for _ in range(2)]; look(); before = look()  # The first admin visit often opens a welcome page.
    admin.login("boss", "lab-pass-1"); s, st = admin.api("state"); ids = [c["id"] for c in st["controls"] if c["id"] not in SKIP]
    s, r = admin.change("apply", on(ids)); fine = s == 200 and r["change"]["result"] == "applied"; ok(f"{label}: all controls applied", fine, r)
    if fine:
        after = look(); ok(f"{label}: same pages work", after == before, (before, after))
        weak = [c["id"] for c in r["state"]["controls"] if c["on"] and c["status"] == "ineffective"]; print(f"     {label}: not effective: {weak or 'none'}")
        if slug == "contact-form-7":
            fid = wp("post list --post_type=wpcf7_contact_form --field=ID")[1].split()[0]; key = "--x"
            body = "".join(f'{key}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{x}\r\n' for k, x in {"your-name": "A", "your-email": "a@example.org", "your-subject": "S", "your-message": "Hi", "_wpcf7_unit_tag": f"wpcf7-f{fid}-o1"}.items()) + key + "--\r\n"
            c, t = anon.req(f"/?rest_route=/contact-form-7/v1/contact-forms/{fid}/feedback", body.encode(), {"Content-Type": "multipart/form-data; boundary=x"}); ok(f"{label}: a visitor can send a form", c == 200 and '"status"' in t and '"validation_failed"' not in t, (c, t[:200]))
        if slug == "woocommerce":
            wp("wc product create --name=Cup --regular_price=5 --user=boss"); pid = wp("post list --post_type=product --field=ID")[1].split()[0]
            b = Browser(); c1 = b.req(f"/?add-to-cart={pid}"); c, t = b.req("/?rest_route=/wc/store/v1/cart"); ok(f"{label}: a visitor can fill the cart", c == 200 and json.loads(t)["items_count"] == 1, (c, t[:300]))
        s, r = admin.change("apply", on(ids, False))
        if s != 200: admin.login("boss", "lab-pass-1"); s, r = admin.change("apply", on(ids, False))
        ok(f"{label}: all off again, its own server rules kept", s == 200 and r["change"]["result"] == "applied" and cat(HT) == before_ht, r if s != 200 else "server rules differ")
    log = sh(f"grep -i hardensense-security {ROOT}/wp-content/debug.log")[1]; ok(f"{label}: no PHP warnings from Hardensense", "PHP" not in log, log)
    wp(f"plugin deactivate {slug}"); wp(f"plugin delete {slug}")
print(f"{sum(results)} of {len(results)} passed on {NAME}"); sys.exit(0 if all(results) else 1)
