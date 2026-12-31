#!/bin/bash
# A blocking policy beside one popular plugin, in a real browser: csp-plugins.sh NAME PORT PLUGIN.zip [eval]
cd "$(dirname "$0")"; N=$1 P=$2 Z=$3 E=$4; S=$(basename $Z | cut -d. -f1); W="./wp $N"
./site.sh $N ${WPV:-6.2.16} ${IMG:-wordpress:6.1-php7.4-apache} $P | tail -1
$W plugin activate hardensense-security --quiet  # First, because the first request after some plugins only opens their welcome page.
docker cp -q $Z $N:/tmp/p.zip; docker exec $N chmod 644 /tmp/p.zip; $W plugin install /tmp/p.zip --activate --quiet; $W option get home >/dev/null
page(){ $W post create --post_type=page --post_status=publish --post_title="$1" --post_content="$2" --porcelain | tail -1; }
J='{}'
case $S in
contact-form-7) F=$($W post list --post_type=wpcf7_contact_form --field=ID | head -1); J="{\"form\":\"/?page_id=$(page Form "[contact-form-7 id=\"$F\"]")\"}";;
woocommerce)
	A=$($W wc product create --name=Cup --regular_price=5 --user=boss --porcelain | tail -1)
	B=$($W wc product create --name=Shirt --type=variable --attributes='[{"name":"Colour","visible":true,"variation":true,"options":["Red","Blue"]}]' --user=boss --porcelain | tail -1)
	for c in Red:7 Blue:9; do $W wc product_variation create $B --regular_price=${c#*:} --attributes="[{\"name\":\"Colour\",\"option\":\"${c%:*}\"}]" --user=boss --quiet; done
	J="{\"simple\":\"/?p=$A&post_type=product\",\"variable\":\"/?p=$B&post_type=product\",\"cart\":\"/?page_id=$(page Cart2 '[woocommerce_cart]')\",\"checkout\":\"/?page_id=$($W option get woocommerce_checkout_page_id)\",\"eval\":$([ -n "$E" ] && echo true || echo false)}";;
elementor) I=$(page Built "Hello"); $W post meta update $I _elementor_edit_mode builder --quiet; J="{\"page\":\"/?page_id=$I\",\"editor\":\"/wp-admin/post.php?post=$I&action=elementor\"}";;
esac
echo "$J" > /tmp/$N.json
$W eval '$s = Hardensense\Core\Plugin::instance()->settings; $s->save( $s->merge( array( "modules" => array( "csp_front" => true, "csp_admin" => true ), "options" => array( "csp_front" => array( "mode" => "enforce", "eval" => "'${E:+allow}'" ), "csp_admin" => array( "mode" => "enforce" ) ) ) ) );'
node ../e2e/csp-plugins.mjs http://localhost:$P $S /tmp/$N.json; docker rm -f $N >/dev/null
