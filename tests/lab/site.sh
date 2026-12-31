#!/bin/bash
# Starts a throwaway WordPress in Docker: site.sh NAME WPVERSION PHPIMAGE PORT [multisite|https]
# https uses ports 80 and 443 of this computer, whatever PORT says.
# Admin login: boss / lab-pass-1. Only for local tests: never put these sites on the internet.
set -e
N=$1 V=$2 IMG=$3 P=$4 MS=${5#https} S=${5%multisite} REPO=$(cd "$(dirname "$0")/../.." && pwd) L=${LAB_DIR:-$HOME/.cache/hardensense-lab}
mkdir -p "$L/cores/$V"
[ -e "$L/wp-cli.phar" ] || curl -sSfL -o "$L/wp-cli.phar" https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar
[ -e "$L/cores/$V/wordpress" ] || curl -sSfL "https://wordpress.org/wordpress-$V.tar.gz" | tar xz -C "$L/cores/$V"
docker network inspect lab >/dev/null 2>&1 || docker network create lab >/dev/null
docker inspect labdb >/dev/null 2>&1 || docker run -d --name labdb --network lab -e MARIADB_ROOT_PASSWORD=x mariadb:lts >/dev/null
for i in $(seq 40); do docker exec labdb mariadb -uroot -px -e 'select 1' >/dev/null 2>&1 && break; sleep 1; done
docker rm -f $N >/dev/null 2>&1 || true
docker exec labdb mariadb -uroot -px -e "drop database if exists \`$N\`; create database \`$N\`"
URL=http://localhost:$P PORTS="-p $P:$P" TLS=true
if [ -n "$S" ]; then
	P=80 URL=https://localhost PORTS="-p 80:80 -p 443:443"
	TLS="openssl req -x509 -newkey rsa:2048 -nodes -days 30 -subj /CN=localhost -keyout /etc/ssl/private/ssl-cert-snakeoil.key -out /etc/ssl/certs/ssl-cert-snakeoil.pem 2>/dev/null; a2enmod -q ssl; a2ensite -q default-ssl"
fi
docker run -d --name $N --network lab $PORTS -v $REPO:/plugin:ro -v $L/wp-cli.phar:/usr/local/bin/wp:ro --entrypoint sh $IMG -c "sed -i 's/Listen 80/Listen $P/' /etc/apache2/ports.conf; sed -i 's/:80>/:$P>/' /etc/apache2/sites-enabled/*; a2enmod -q rewrite headers; $TLS; exec apache2-foreground" >/dev/null
docker cp -q $L/cores/$V/wordpress/. $N:/var/www/html/ 
docker exec $N sh -c "mkdir -p /var/www/html/wp-content/plugins/hardensense-security /var/www/html/wp-content/uploads; cd /plugin && cp -r hardensense-security.php uninstall.php src build /var/www/html/wp-content/plugins/hardensense-security/; chown -R www-data:www-data /var/www"
W="docker exec -u www-data -w /var/www/html $N php -d memory_limit=512M /usr/local/bin/wp"
$W config create --dbname=$N --dbuser=root --dbpass=x --dbhost=labdb --quiet
for c in "WP_DEBUG true" "WP_DEBUG_LOG true" "WP_DEBUG_DISPLAY false" "WP_HTTP_BLOCK_EXTERNAL true"; do $W config set $c --raw --quiet; done
if [ -n "$MS" ]; then I=multisite-install; else I=install; fi
$W core $I --url=$URL --title=Lab --admin_user=boss --admin_password=lab-pass-1 --admin_email=a@example.org --skip-email --quiet
[ -n "$MS" ] || $W rewrite structure '/%postname%/' --hard --quiet
[ -n "$MS" ] || docker exec -i -u www-data $N sh -c 'cat > /var/www/html/.htaccess' <<'H'
# BEGIN WordPress
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
RewriteBase /
RewriteRule ^index\.php$ - [L]
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule . /index.php [L]
</IfModule>
# END WordPress
H
echo "$N ready: WP $V $(docker exec $N php -r 'echo PHP_VERSION;')"
