#!/bin/bash
# Starts a throwaway WordPress on Nginx: nginx.sh NAME WPVERSION FPMIMAGE PORT. For local tests only. Run site.sh once before, it starts the database.
set -e
N=$1 V=$2 IMG=$3 P=$4 REPO=$(cd "$(dirname "$0")/../.." && pwd) L=${LAB_DIR:-$HOME/.cache/hardensense-lab}
docker rm -f $N $N-web >/dev/null 2>&1 || true; docker volume rm $N >/dev/null 2>&1 || true
docker exec labdb mariadb -uroot -px -e "drop database if exists \`$N\`; create database \`$N\`"
docker run -d --name $N --network lab -p $P:$P -v $N:/var/www/html -v $REPO:/plugin:ro -v $L/wp-cli.phar:/usr/local/bin/wp:ro --entrypoint php-fpm $IMG >/dev/null
docker cp -q $L/cores/$V/wordpress/. $N:/var/www/html/
docker exec $N sh -c "mkdir -p /var/www/html/wp-content/plugins/hardensense-security /var/www/html/wp-content/uploads; cd /plugin && cp -r hardensense-security.php uninstall.php src build /var/www/html/wp-content/plugins/hardensense-security/; chown -R www-data:www-data /var/www"
docker run -d --name $N-web --network container:$N -v $N:/var/www/html:ro nginx:alpine >/dev/null
sleep 2
docker exec -i $N-web sh -c 'cat > /etc/nginx/conf.d/default.conf; touch /etc/nginx/hardensense.conf; nginx -s reload' <<C
server {
	listen $P; server_name localhost; root /var/www/html; index index.php; autoindex on; port_in_redirect off;
	include /etc/nginx/hardensense.conf;
	location / { try_files \$uri \$uri/ /index.php?\$args; }
	location ~ \.php\$ { include fastcgi_params; fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name; fastcgi_pass 127.0.0.1:9000; }
}
C
W="docker exec -u www-data -w /var/www/html $N php -d memory_limit=512M /usr/local/bin/wp"
$W config create --dbname=$N --dbuser=root --dbpass=x --dbhost=labdb --quiet
for c in "WP_DEBUG true" "WP_DEBUG_LOG true" "WP_DEBUG_DISPLAY false" "WP_HTTP_BLOCK_EXTERNAL true"; do $W config set $c --raw --quiet; done
$W core install --url=http://localhost:$P --title=Lab --admin_user=boss --admin_password=lab-pass-1 --admin_email=a@example.org --skip-email --quiet
$W rewrite structure '/%postname%/' --quiet
echo "$N ready on Nginx"
