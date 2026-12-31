#!/usr/bin/env python3
"""Prepares a fresh lab site for scanner.mjs with invented plugins and records: scanner-site.py CONTAINER PORT"""
import os, sys
here = os.path.dirname(os.path.abspath(__file__)) + "/../integration/"
sys.path.insert(0, here)
__file__ = here + "scanner.py"
src = open(__file__).read().split('\nplugin("bad-one"')[0]
exec(compile(src, "scanner.py", "exec"))
names = {"example-gallery": ("2.3.0", "Example Gallery"), "example-forms": ("5.1", "Example Forms"), "example-shop-addon": ("1.8", "Example Shop Add-on"), "example-slider": ("3.0.2", "Example Slider"), "example-seo": ("12.4", "Example SEO"), "example-cache": ("4.4", "Example Cache"), "agency-tweaks": ("1.0", "Agency Tweaks")}
for slug, (v, name) in names.items(): plugin(slug, v, name)
wp("plugin activate example-gallery example-forms example-shop-addon example-seo example-cache agency-tweaks")
known(example_gallery="2.5.0", example_forms="5.2", example_shop_addon="", example_slider="", example_seo="", example_cache="4.5")
F = [record("plugin", "example-gallery", "Example Gallery <= 2.4.0 - Unauthenticated File Upload", "2.4.0", score=9.8, fixes=["2.4.1"], cve="CVE-2026-00001"), record("plugin", "example-gallery", "Example Gallery < 2.5.0 - Stored Cross-Site Scripting", "2.5.0", to_in=False, score=6.4, fixes=["2.5.0"]),
    record("plugin", "example-shop-addon", "Example Shop Add-on - SQL Injection", "*", score=8.8), record("plugin", "example-slider", "Example Slider <= 3.0.2 - Missing Authorization", "3.0.2", score=4.3, fixes=["3.0.3"]), record("plugin", "example-seo", "Fixed", "1.0", score=5, fixes=["1.1"])]
answer(WF, body=b"{" + members(F) + b"}")
answer(INFO, 200, {"last_updated": time.strftime("%Y-%m-%d 1:00am GMT")})
answer(INFO + "1.2/?action=plugin_information&slug=example-shop-addon&", 404, {"error": "closed", "closed": True, "closed_date": "2026-05-01", "reason_text": "Security Issue"})
answer(INFO + "1.2/?action=plugin_information&slug=example-forms&", 200, {"last_updated": "2023-02-03 4:05am GMT"})
answer(CORE_SUMS, body=urllib.request.urlopen(f"https://api.wordpress.org/core/checksums/1.0/?version={wpv}&locale=en_US").read())
sh("echo '// x' >> wp-includes/version.php"); put(f"{ROOT}/info.php", b"<?php phpinfo();")
