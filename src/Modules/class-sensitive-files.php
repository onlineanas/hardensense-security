<?php
/**
 * Blocks files that visitors should never open.
 *
 * @package Hardensense
 */

namespace Hardensense\Modules;

use Hardensense\Apply\Health;
use Hardensense\Server\Detector;
use Hardensense\Server\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Blocks files that visitors should never open.
 */
final class Sensitive_Files extends Module {

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'sensitive_files';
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
			'title'       => __( 'Block sensitive files', 'hardensense-security' ),
			'description' => __( 'Keeps logs, backups, database copies and version files away from visitors.', 'hardensense-security' ),
			'does'        => __( 'Adds a server rule that refuses readme and license files, phpinfo files, logs, backups, database copies, .env files and version control folders.', 'hardensense-security' ),
			'breaks'      => __( 'Links to files with these names, such as a backup that you share by its address.', 'hardensense-security' ),
			'undo'        => __( 'Turn this off, or restore an earlier snapshot.', 'hardensense-security' ),
		);
	}

	const FILES = '(^(readme|license)\.(html|txt)$|^(wp-config|info|phpinfo)\.php|^\.env|^composer\.(json|lock)$|\.(log|sql|bak|old|orig|save|swp|dist)(\.(gz|zip))?$|~$)';

	/**
	 * Rules to write, by rule file.
	 *
	 * @param string $server Server name, see Detector.
	 * @return array<string,string[]>
	 */
	public function server_rules( $server ) {
		if ( Detector::NGINX === $server ) {
			return array(
				Rules::ROOT => array(
					'location ~* (?:/(?:readme|license)\.(?:html|txt)|/(?:wp-config|info|phpinfo)\.php|/\.env[^/]*|/composer\.(?:json|lock)|\.(?:log|sql|bak|old|orig|save|swp|dist)(?:\.(?:gz|zip))?|~)$ { deny all; }',
					'location ~ /\.(?:git|svn|hg)(?:/|$) { deny all; }',
				),
			);
		}
		if ( ! Detector::reads_htaccess( $server ) ) {
			return array();
		}
		return array(
			Rules::ROOT => array(
				'<FilesMatch "(?i)' . self::FILES . '">',
				'<IfModule mod_authz_core.c>',
				'Require all denied',
				'</IfModule>',
				'<IfModule !mod_authz_core.c>',
				'Order deny,allow',
				'Deny from all',
				'</IfModule>',
				'</FilesMatch>',
				'<IfModule mod_alias.c>',
				'RedirectMatch 403 "/\.(git|svn|hg)(/|$)"',
				'</IfModule>',
			),
		);
	}

	/**
	 * Tests the live site.
	 *
	 * @param Rules $rules Server rules.
	 * @return string VERIFIED, INEFFECTIVE or UNKNOWN.
	 */
	public function verify( Rules $rules ) {
		$uploads = wp_upload_dir( null, false );
		$name    = 'hardensense-test-' . strtolower( wp_generate_password( 20, false ) ) . '.sql';
		$path    = trailingslashit( $uploads['basedir'] ) . $name;
		if ( false === $rules->write_atomic( $path, $name ) ) {
			return self::UNKNOWN;
		}
		$response = Health::request( trailingslashit( $uploads['baseurl'] ) . $name );
		wp_delete_file( $path );
		return self::result( $response, $response && false === strpos( $response['body'], $name ) );
	}
}
