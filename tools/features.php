<?php
/**
 * Writes docs/FEATURES.md from the texts in the code, so that both always say the same: php tools/features.php
 *
 * @package Hardensense
 */

// phpcs:disable
define( 'ABSPATH', __DIR__ );
function __( $text ) { return $text; }
function get_bloginfo() { return '99'; }
function home_url() { return 'https://example.org'; }
function wp_parse_url( $url, $part ) { return parse_url( $url, $part ); }
require __DIR__ . '/../src/autoload.php';
use Hardensense\Modules\Security_Header;

$groups = array( 'users' => 'Users and login', 'server' => 'Server and files', 'rest' => 'REST API and XML-RPC', 'https' => 'HTTPS and cookies', 'info' => 'Information', 'headers' => 'Security headers', 'csp' => 'Content Security Policy' );
$risks  = array( 'safe' => 'Safe', 'test_first' => 'Test first', 'advanced' => 'Advanced' );
$found  = array();
foreach ( glob( __DIR__ . '/../src/Modules/class-*.php' ) as $file ) {
	$name = str_replace( ' ', '_', ucwords( str_replace( '-', ' ', substr( basename( $file, '.php' ), 6 ) ) ) );
	if ( in_array( $name, array( 'Module', 'Security_Header', 'Csp' ), true ) ) { continue; }
	$class   = 'Hardensense\\Modules\\' . $name;
	$found[] = new $class();
}
foreach ( Security_Header::NAMES as $id => $header ) { $found[] = new Security_Header( $id ); }
$found[] = new Hardensense\Modules\Csp( 'front' );
$found[] = new Hardensense\Modules\Csp( 'admin' );
usort( $found, static function ( $a, $b ) { return array( $b->weight(), $a->id() ) <=> array( $a->weight(), $b->id() ); } );

$out = "# Every control in detail\n\n<!-- Made by tools/features.php. Change the texts in src/Modules, then run it again. -->\n\nHardensense has " . count( $found ) . " controls. All are off until you turn them on. The risk label says how likely a control is to get in the way:\n\n- **Safe**: fine on almost every site.\n- **Test first**: fine on most sites. Check your forms, shop and logins afterwards.\n- **Advanced**: only for people who know that they need it. It does not count as a gap when it is off.\n";
foreach ( $groups as $group => $title ) {
	$out .= "\n## $title\n";
	foreach ( $found as $module ) {
		if ( $module->group() !== $group ) { continue; }
		$t    = $module->texts();
		$out .= "\n### {$t['title']}\n\n{$t['description']}\n\n| | |\n| --- | --- |\n| **Risk** | {$risks[ $module->risk() ]} |\n| **What it does** | {$t['does']} |\n| **What may break** | {$t['breaks']} |\n| **How to undo it** | {$t['undo']} |\n";
		foreach ( $module->options() as $option ) {
			$default = $option['default'] ? (array) $option['default'] : array( 'empty' );
			$names   = array_map( static function ( $v ) use ( $option ) { return isset( $option['choices'][ $v ] ) ? $option['choices'][ $v ] : "`$v`"; }, 'text' === $option['type'] ? array() : $default );
			$all     = isset( $option['choices'] ) ? implode( '; ', $option['choices'] ) . '. ' : '';
			$out    .= "| **Option: {$option['label']}** | {$all}Starts as: " . ( $names ? implode( ', ', $names ) : $default[0] ) . ". |\n";
		}
		$out .= "| **WP-CLI name** | `{$module->id()}` |\n";
	}
}
file_put_contents( __DIR__ . '/../docs/FEATURES.md', $out );
echo count( $found ) . " controls written.\n";
