<?php
/**
 * Security headers.
 *
 * @package Hardensense
 */

namespace Hardensense\Modules;

use Hardensense\Apply\Health;
use Hardensense\Server\Detector;
use Hardensense\Server\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * One response header per instance. They only differ in value, texts and where they are sent.
 */
final class Security_Header extends Module {

	const NAMES = array(
		'hsts'        => 'Strict-Transport-Security',
		'upgrade'     => 'Content-Security-Policy',
		'nosniff'     => 'X-Content-Type-Options',
		'frame'       => 'X-Frame-Options',
		'referrer'    => 'Referrer-Policy',
		'permissions' => 'Permissions-Policy',
		'coop'        => 'Cross-Origin-Opener-Policy',
		'corp'        => 'Cross-Origin-Resource-Policy',
		'coep'        => 'Cross-Origin-Embedder-Policy',
	);

	const YEAR = 31536000;

	/**
	 * Key of NAMES.
	 *
	 * @var string
	 */
	private $key;

	/**
	 * Sets up one header.
	 *
	 * @param string $key Key of NAMES.
	 */
	public function __construct( $key ) {
		$this->key = $key;
	}

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'header_' . $this->key;
	}

	/**
	 * {@inheritDoc}
	 */
	public function group() {
		return in_array( $this->key, array( 'hsts', 'upgrade' ), true ) ? 'https' : 'headers';
	}

	/**
	 * {@inheritDoc}
	 */
	public function weight() {
		return in_array( $this->key, array( 'hsts', 'nosniff', 'frame' ), true ) ? 5 : 1;
	}

	/**
	 * {@inheritDoc}
	 */
	public function risk() {
		if ( in_array( $this->key, array( 'corp', 'coep' ), true ) ) {
			return self::ADVANCED;
		}
		return in_array( $this->key, array( 'nosniff', 'referrer' ), true ) ? self::SAFE : self::TEST_FIRST;
	}

	/**
	 * {@inheritDoc}
	 */
	public function unavailable() {
		return 'https' === $this->group() ? self::needs_https() : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function texts() {
		$off   = __( 'Turn this off. The header is no longer sent.', 'hardensense-security' );
		$texts = array(
			'hsts'        => array(
				__( 'Always use HTTPS (HSTS)', 'hardensense-security' ),
				__( 'Browsers refuse to open your site without HTTPS.', 'hardensense-security' ),
				__( 'Tells browsers to use only HTTPS for the time you choose. Start short, and choose a longer time when all is well.', 'hardensense-security' ),
				__( 'If your certificate stops working, visitors can’t open the site until it is fixed. With subdomains included, this applies to every subdomain. Leaving the preload list takes months.', 'hardensense-security' ),
				__( 'Choose “Forget it” first, so that browsers drop the rule. Then turn this off. If you only turn it off, browsers remember it until the time runs out.', 'hardensense-security' ),
			),
			'upgrade'     => array(
				__( 'Load everything over HTTPS', 'hardensense-security' ),
				__( 'Fixes “mixed content” without changing your posts.', 'hardensense-security' ),
				__( 'Tells browsers to load old http:// images, styles and scripts over https:// instead.', 'hardensense-security' ),
				__( 'Files on other sites that have no HTTPS address stop loading.', 'hardensense-security' ),
				$off,
			),
			'nosniff'     => array(
				__( 'Stop browsers from guessing file types', 'hardensense-security' ),
				__( 'A file that claims to be an image can’t run as a script.', 'hardensense-security' ),
				__( 'Sends X-Content-Type-Options: nosniff.', 'hardensense-security' ),
				__( 'Scripts and styles that your server sends with the wrong type.', 'hardensense-security' ),
				$off,
			),
			'frame'       => array(
				__( 'Stop other sites from framing yours', 'hardensense-security' ),
				__( 'Prevents clickjacking, where a hidden copy of your site catches clicks.', 'hardensense-security' ),
				__( 'Sends X-Frame-Options with your pages. WordPress embeds of your posts on other sites keep working.', 'hardensense-security' ),
				__( 'Pages that another site shows in a frame on purpose, such as a booking form. DENY also stops frames within your own site.', 'hardensense-security' ),
				$off,
			),
			'referrer'    => array(
				__( 'Share less when people leave your site', 'hardensense-security' ),
				__( 'Other sites see your domain, not the full page address.', 'hardensense-security' ),
				__( 'Sends Referrer-Policy: strict-origin-when-cross-origin.', 'hardensense-security' ),
				__( 'Affiliate or statistics tools that need the full address.', 'hardensense-security' ),
				$off,
			),
			'permissions' => array(
				__( 'Turn off browser features you don’t use', 'hardensense-security' ),
				__( 'A hacked script or advert can’t ask for the camera, microphone or location.', 'hardensense-security' ),
				__( 'Sends a Permissions-Policy header that blocks the features you tick, for your pages and everything embedded in them.', 'hardensense-security' ),
				__( 'Maps, video calls or payment buttons that need a feature you ticked.', 'hardensense-security' ),
				$off,
			),
			'coop'        => array(
				__( 'Separate your pages from other windows', 'hardensense-security' ),
				__( 'A site that opens yours can’t reach into its window.', 'hardensense-security' ),
				__( 'Sends Cross-Origin-Opener-Policy: same-origin-allow-popups. Payment and login windows that you open keep working.', 'hardensense-security' ),
				__( 'Other sites that open yours in a popup and wait for an answer.', 'hardensense-security' ),
				$off,
			),
			'corp'        => array(
				__( 'Stop other sites from loading your files', 'hardensense-security' ),
				__( 'Images, scripts and other files only load on your own domain.', 'hardensense-security' ),
				__( 'Sends Cross-Origin-Resource-Policy: same-site.', 'hardensense-security' ),
				__( 'Images shown on other sites, in newsletters or in some social previews.', 'hardensense-security' ),
				$off,
			),
			'coep'        => array(
				__( 'Only allow embeds that agree to it', 'hardensense-security' ),
				__( 'For sites that need full isolation. Most sites should leave this off.', 'hardensense-security' ),
				__( 'Sends Cross-Origin-Embedder-Policy: require-corp with your public pages.', 'hardensense-security' ),
				__( 'Most videos, maps, adverts, fonts and images from other sites.', 'hardensense-security' ),
				$off,
			),
		);
		return array_combine( array( 'title', 'description', 'does', 'breaks', 'undo' ), $texts[ $this->key ] );
	}

	/**
	 * {@inheritDoc}
	 */
	public function options() {
		if ( 'hsts' === $this->key ) {
			return array(
				'age'   => array(
					'type'    => 'select',
					'label'   => __( 'Browsers remember it for', 'hardensense-security' ),
					'default' => '86400',
					'choices' => array(
						'300'      => __( '5 minutes, to try it', 'hardensense-security' ),
						'86400'    => __( '1 day', 'hardensense-security' ),
						'2592000'  => __( '30 days', 'hardensense-security' ),
						'31536000' => __( '1 year (recommended in the end)', 'hardensense-security' ),
						'0'        => __( 'Forget it (use this to undo)', 'hardensense-security' ),
					),
				),
				'scope' => array(
					'type'    => 'select',
					'label'   => __( 'Applies to', 'hardensense-security' ),
					'default' => 'host',
					'choices' => array(
						'host'       => __( 'This address only', 'hardensense-security' ),
						'subdomains' => __( 'All subdomains too', 'hardensense-security' ),
						'preload'    => __( 'All subdomains, ready for the preload list (hard to undo)', 'hardensense-security' ),
					),
				),
			);
		}
		if ( 'frame' === $this->key ) {
			return array(
				'value' => array(
					'type'    => 'select',
					'label'   => __( 'Who may frame your pages', 'hardensense-security' ),
					'default' => 'SAMEORIGIN',
					'choices' => array(
						'SAMEORIGIN' => __( 'Only your own site', 'hardensense-security' ),
						'DENY'       => __( 'Nobody (DENY)', 'hardensense-security' ),
					),
				),
			);
		}
		if ( 'permissions' === $this->key ) {
			return array(
				'blocked' => array(
					'type'    => 'multi',
					'label'   => __( 'Features to block', 'hardensense-security' ),
					'default' => array( 'camera', 'microphone', 'geolocation', 'usb', 'serial', 'midi', 'browsing-topics' ),
					'choices' => array(
						'camera'          => __( 'Camera', 'hardensense-security' ),
						'microphone'      => __( 'Microphone', 'hardensense-security' ),
						'geolocation'     => __( 'Location', 'hardensense-security' ),
						'payment'         => __( 'Payment requests', 'hardensense-security' ),
						'usb'             => __( 'USB devices', 'hardensense-security' ),
						'serial'          => __( 'Serial devices', 'hardensense-security' ),
						'midi'            => __( 'Music devices (MIDI)', 'hardensense-security' ),
						'accelerometer'   => __( 'Motion sensor', 'hardensense-security' ),
						'gyroscope'       => __( 'Rotation sensor', 'hardensense-security' ),
						'display-capture' => __( 'Screen recording', 'hardensense-security' ),
						'autoplay'        => __( 'Autoplay of video and sound', 'hardensense-security' ),
						'fullscreen'      => __( 'Full screen', 'hardensense-security' ),
						'browsing-topics' => __( 'Ad topics', 'hardensense-security' ),
					),
				),
			);
		}
		return array();
	}

	/**
	 * Header value.
	 *
	 * @return string Empty when there is nothing to send.
	 */
	public function value() {
		switch ( $this->key ) {
			case 'hsts':
				$scope = $this->option( 'scope' );
				$age   = (int) $this->option( 'age' );
				if ( 'preload' === $scope && $age ) {
					$age = max( $age, self::YEAR );
				}
				return 'max-age=' . $age . ( 'host' === $scope ? '' : '; includeSubDomains' ) . ( 'preload' === $scope && $age ? '; preload' : '' );
			case 'permissions':
				return implode(
					', ',
					array_map(
						static function ( $feature ) {
							return $feature . '=()';
						},
						$this->option( 'blocked' )
					)
				);
			case 'frame':
				return $this->option( 'value' );
		}
		$values = array(
			'upgrade'  => 'upgrade-insecure-requests',
			'nosniff'  => 'nosniff',
			'referrer' => 'strict-origin-when-cross-origin',
			'coop'     => 'same-origin-allow-popups',
			'corp'     => 'same-site',
			'coep'     => 'require-corp',
		);
		return $values[ $this->key ];
	}

	/**
	 * {@inheritDoc}
	 */
	public function register() {
		if ( 'upgrade' === $this->key ) {
			// WordPress 7.2 sends a policy of its own with the admin and the login page, which replaces earlier ones.
			add_action( 'template_redirect', array( $this, 'send' ), 0 );
			add_action( 'admin_init', array( $this, 'send' ), PHP_INT_MAX );
			add_action( 'login_init', array( $this, 'send' ), PHP_INT_MAX );
			return;
		}
		// WordPress already keeps other sites from framing the admin and the login page.
		$pages_only = in_array( $this->key, array( 'frame', 'coep' ), true );
		add_action( $pages_only ? 'template_redirect' : 'init', array( $this, 'send' ), 0 );
	}

	/**
	 * Sends the header.
	 */
	public function send() {
		$value = $this->value();
		if ( headers_sent() || '' === $value || ( 'https' === $this->group() && ! is_ssl() ) || ( 'frame' === $this->key && ( is_embed() || is_customize_preview() ) ) ) {
			return;
		}
		// The CSP builder and other plugins may send a policy of their own, so ours is added and does not replace it.
		header( self::NAMES[ $this->key ] . ': ' . $value, 'upgrade' !== $this->key );
	}

	/**
	 * Sends the header with images, downloads and cached pages too. The rest only matters for pages that WordPress makes.
	 *
	 * @param string $server Server name, see Detector.
	 * @return array<string,string[]>
	 */
	public function server_rules( $server ) {
		$value = $this->value();
		if ( '' === $value || ! Detector::reads_htaccess( $server ) || in_array( $this->key, array( 'hsts', 'upgrade', 'frame', 'coep' ), true ) ) {
			return array();
		}
		return array(
			Rules::ROOT => array(
				'<IfModule mod_headers.c>',
				'Header set ' . self::NAMES[ $this->key ] . ' "' . $value . '"',
				'</IfModule>',
			),
		);
	}

	/**
	 * Tests the live site. A header that arrives twice does not count, because browsers may then ignore it.
	 *
	 * @param Rules $rules Server rules.
	 * @return string VERIFIED, INEFFECTIVE or UNKNOWN.
	 */
	public function verify( Rules $rules ) {
		unset( $rules );
		$good     = array(
			'hsts'        => '/max-age="?[1-9]/i',
			'upgrade'     => '/upgrade-insecure-requests/i',
			'nosniff'     => '/^nosniff$/i',
			'frame'       => '/^(SAMEORIGIN|DENY)$/i',
			'referrer'    => '/^(no-referrer|same-origin|strict-origin|origin|origin-when-cross-origin|strict-origin-when-cross-origin)$/i',
			'permissions' => '/=\(/',
			'coop'        => '/^(same-origin|same-origin-allow-popups|noopener-allow-popups)$/i',
			'corp'        => '/^(same-site|same-origin)$/i',
			'coep'        => '/^(require-corp|credentialless)$/i',
		);
		$response = Health::page( home_url( '/' ) );
		$sent     = Health::header( $response, strtolower( self::NAMES[ $this->key ] ) );
		$matching = preg_grep( $good[ $this->key ], $sent );
		if ( 'frame' === $this->key && ! $sent ) {
			$matching = preg_grep( '/frame-ancestors/i', Health::header( $response, 'content-security-policy' ) );
			$sent     = $matching;
		}
		return self::result( $response, $matching && ( 'upgrade' === $this->key || 1 === count( $sent ) ) );
	}
}
