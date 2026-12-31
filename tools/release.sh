#!/bin/bash
# Builds dist/hardensense-security.zip with only the files a site needs.
set -e
cd "$(dirname "$0")/.."
node tools/build.mjs
rm -rf dist && mkdir -p dist/hardensense-security
cp -r hardensense-security.php uninstall.php src build dist/hardensense-security/
for f in readme.txt LICENSE app; do [ -e "$f" ] && cp -r "$f" dist/hardensense-security/; done
(cd dist && zip -qr9X hardensense-security.zip hardensense-security)
echo "ZIP: $(du -k dist/hardensense-security.zip | cut -f1) KB. Installed: $(du -sk --apparent-size dist/hardensense-security | cut -f1) KB."
