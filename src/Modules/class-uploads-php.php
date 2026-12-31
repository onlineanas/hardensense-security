<?php
/**
 * Stops PHP in the uploads folder.
 *
 * @package Hardensense
 */

namespace Hardensense\Modules;

use Hardensense\Apply\Health;
use Hardensense\Server\Detector;
use Hardensense\Server\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Denies PHP files under uploads through a server rule.
 */
final class Uploads_Php extends Module {

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'uploads_php';
	}

	/**
	 * {@inheritDoc}
	 */
	public function group() {
		return 'server';
	}

	/**
	 * {@inheritDoc}
	 */
	public function weight() {
		return 10;
	}

	/**
	 * {@inheritDoc}
	 */
	public function risk() {
		return self::SAFE;
	}

	/**
	 * {@inheritDoc}
	 */
	public function texts() {
		return array(
			'title'       => __( 'Stop PHP from running in uploads', 'hardensense-security' ),
			'description' => __( 'Prevents an uploaded script from being run.', 'hardensense-security' ),
			'does'        => __( 'Adds a server rule that refuses PHP files in the uploads folder.', 'hardensense-security' ),
			'breaks'      => __( 'Rare plugins that keep PHP files in uploads and open them directly.', 'hardensense-security' ),
			'undo'        => __( 'Turn this off, or restore an earlier snapshot.', 'hardensense-security' ),
		);
	}

	/**
	 * Rules to write, by rule file.
	 *
	 * @param string $server Server name, see Detector.
	 * @return array<string,string[]>
	 */
	public function server_rules( $server ) {
		if ( Detector::NGINX === $server ) {
			$uploads = wp_upload_dir( null, false );
			$path    = trailingslashit( (string) wp_parse_url( $uploads['baseurl'], PHP_URL_PATH ) );
			return array(
				Rules::UPLOADS => array(
					'location ~* ^' . preg_quote( $path, '~' ) . '.*\.(?:php[0-9]?|phtml|phps|phar|pht)(?:/|$) {',
					'    deny all;',
					'}',
				),
			);
		}
		if ( Detector::IIS === $server ) {
			return array(
				Rules::UPLOADS => array(
					'<configuration><system.webServer><handlers accessPolicy="Read" /></system.webServer></configuration>',
				),
			);
		}
		return array(
			Rules::UPLOADS => array(
				'<FilesMatch "(?i)\.(php[0-9]?|phtml|phps|phar|pht)(\.|$)">',
				'<IfModule mod_authz_core.c>',
				'Require all denied',
				'</IfModule>',
				'<IfModule !mod_authz_core.c>',
				'Order deny,allow',
				'Deny from all',
				'</IfModule>',
				'</FilesMatch>',
			),
		);
	}

	/**
	 * Puts a harmless script in uploads, opens it and deletes it.
	 *
	 * @param \Hardensense\Server\Rules $rules Server rules.
	 * @return string VERIFIED, INEFFECTIVE or UNKNOWN.
	 */
	public function verify( Rules $rules ) {
		$uploads = wp_upload_dir( null, false );
		$token   = strtolower( wp_generate_password( 20, false ) );
		$name    = 'hardensense-test-' . $token . '.php';
		$path    = trailingslashit( $uploads['basedir'] ) . $name;
		if ( false === $rules->write_atomic( $path, "<?php echo strrev( '" . strrev( $token ) . "' );\n" ) ) {
			return self::UNKNOWN;
		}
		$response = Health::request( trailingslashit( $uploads['baseurl'] ) . $name );
		wp_delete_file( $path );
		if ( null === $response || $response['status'] >= 500 ) {
			return self::UNKNOWN;
		}
		return false === strpos( $response['body'], $token ) ? self::VERIFIED : self::INEFFECTIVE;
	}
}
