<?php
/**
 * Content Security Policy.
 *
 * @package Hardensense
 */

namespace Hardensense\Modules;

use Hardensense\Apply\Health;
use Hardensense\Headers\Sources;
use Hardensense\Server\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * One policy for the website, and one for the admin and the login page.
 */
final class Csp extends Module {

	const HEADER = 'Content-Security-Policy';

	/**
	 * What WordPress itself needs, apart from the site's own address.
	 */
	const BASE = array(
		'front' => array(
			'default-src'     => "'self'",
			'script-src'      => "'self'",
			'style-src'       => "'self' 'unsafe-inline'",
			'img-src'         => "'self' data: blob: *.gravatar.com https://*.w.org",
			'font-src'        => "'self' data:",
			'connect-src'     => "'self'",
			'frame-src'       => "'self'",
			'media-src'       => "'self' blob:",
			'worker-src'      => "'self' blob:",
			'form-action'     => "'self'",
			'frame-ancestors' => '',
			'base-uri'        => "'self'",
			'object-src'      => "'none'",
		),
		'admin' => array(
			'default-src'     => "'self'",
			'script-src'      => "'self'",
			'style-src'       => "'self' 'unsafe-inline'",
			'img-src'         => "'self' data: blob: *.gravatar.com https://*.w.org",
			'font-src'        => "'self' data:",
			'connect-src'     => "'self' data: blob: https://api.wordpress.org",
			'frame-src'       => "'self' blob:",
			'media-src'       => "'self' blob: https://*.w.org",
			'worker-src'      => "'self' blob:",
			'form-action'     => "'self'",
			'frame-ancestors' => '',
			'base-uri'        => "'self'",
			'object-src'      => "'none'",
		),
	);

	/**
	 * Policy: front or admin.
	 *
	 * @var string
	 */
	private $part;

	/**
	 * Random value of this page view.
	 *
	 * @var string
	 */
	private $nonce = '';

	/**
	 * Sets up one policy.
	 *
	 * @param string $part front or admin.
	 */
	public function __construct( $part ) {
		$this->part = $part;
	}

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'csp_' . $this->part;
	}

	/**
	 * {@inheritDoc}
	 */
	public function group() {
		return 'csp';
	}

	/**
	 * {@inheritDoc}
	 */
	public function weight() {
		return 'front' === $this->part ? 5 : 1;
	}

	/**
	 * {@inheritDoc}
	 */
	public function risk() {
		return self::ADVANCED;
	}

	/**
	 * {@inheritDoc}
	 */
	public function only_watches() {
		return 'report' === $this->option( 'mode' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function texts() {
		$undo = __( 'Choose “Only watch” to stop blocking at once, or turn this off.', 'hardensense-security' );
		if ( 'front' === $this->part ) {
			return array(
				'title'       => __( 'Content Security Policy for your website', 'hardensense-security' ),
				'description' => __( 'Your pages only load scripts, styles and images from places you allow.', 'hardensense-security' ),
				'does'        => __( 'Sends a list of allowed places with every page. If an attacker adds code that loads from somewhere else, the browser refuses it. It starts by only watching, so nothing is blocked until you choose so.', 'hardensense-security' ),
				'breaks'      => __( 'While it only watches: nothing. When it blocks: maps, videos, payments, chats, adverts and statistics that are not on the list.', 'hardensense-security' ),
				'undo'        => $undo,
			);
		}
		return array(
			'title'       => __( 'Content Security Policy for the admin', 'hardensense-security' ),
			'description' => __( 'The same for the admin and the login page. Best left on “Only watch”.', 'hardensense-security' ),
			'does'        => __( 'Sends a separate list with the admin and the login page. The Hardensense screens are never blocked, so you can always change this back.', 'hardensense-security' ),
			'breaks'      => __( 'While it only watches: nothing. When it blocks: plugin screens that load things from other sites, and some logins through another service.', 'hardensense-security' ),
			'undo'        => $undo,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function options() {
		$options = array(
			'mode' => array(
				'type'    => 'select',
				'label'   => __( 'What to do', 'hardensense-security' ),
				'default' => 'report',
				'choices' => array(
					'report'  => __( 'Only watch, and block nothing', 'hardensense-security' ),
					'enforce' => __( 'Block what is not allowed', 'hardensense-security' ),
				),
			),
		);
		if ( 'front' === $this->part ) {
			$inline = array( 'allow' => __( 'Allow (needed by most sites)', 'hardensense-security' ) );
			if ( self::has_nonces() ) {
				$inline['nonce'] = __( 'Only those that WordPress prints itself (strict)', 'hardensense-security' );
			}
			$options['inline'] = array(
				'type'    => 'select',
				'label'   => __( 'Scripts written inside your pages', 'hardensense-security' ),
				'help'    => __( 'Strict stops most injected code, but also themes and plugins that write scripts into the page themselves. It needs WordPress 6.4, and a page cache weakens it.', 'hardensense-security' ),
				'default' => 'allow',
				'choices' => $inline,
			);
		}
		$options['eval']     = array(
			'type'    => 'select',
			'label'   => __( 'Scripts that turn text into code (eval)', 'hardensense-security' ),
			'help'    => 'front' === $this->part ? __( 'WooCommerce needs this for products with choices, such as a size.', 'hardensense-security' ) : __( 'WordPress needs this for its media library.', 'hardensense-security' ),
			'default' => 'front' === $this->part ? 'block' : 'allow',
			'choices' => array(
				'block' => __( 'Don’t allow', 'hardensense-security' ),
				'allow' => __( 'Allow', 'hardensense-security' ),
			),
		);
		$options['services'] = array(
			'type'    => 'multi',
			'label'   => __( 'Services you use', 'hardensense-security' ),
			'default' => array(),
			'choices' => array(
				'google_fonts'     => __( 'Google Fonts', 'hardensense-security' ),
				'google_analytics' => __( 'Google Analytics and Tag Manager', 'hardensense-security' ),
				'google_maps'      => __( 'Google Maps', 'hardensense-security' ),
				'recaptcha'        => __( 'Google reCAPTCHA', 'hardensense-security' ),
				'hcaptcha'         => __( 'hCaptcha', 'hardensense-security' ),
				'turnstile'        => __( 'Cloudflare Turnstile', 'hardensense-security' ),
				'youtube'          => __( 'YouTube', 'hardensense-security' ),
				'vimeo'            => __( 'Vimeo', 'hardensense-security' ),
				'stripe'           => __( 'Stripe', 'hardensense-security' ),
				'paypal'           => __( 'PayPal', 'hardensense-security' ),
				'jetpack_stats'    => __( 'Jetpack Stats', 'hardensense-security' ),
			),
		);
		$labels              = array(
			'script-src'      => __( 'Scripts from', 'hardensense-security' ),
			'style-src'       => __( 'Styles from', 'hardensense-security' ),
			'img-src'         => __( 'Images from', 'hardensense-security' ),
			'font-src'        => __( 'Fonts from', 'hardensense-security' ),
			'connect-src'     => __( 'Scripts may connect to', 'hardensense-security' ),
			'frame-src'       => __( 'Embedded pages from', 'hardensense-security' ),
			'media-src'       => __( 'Video and sound from', 'hardensense-security' ),
			'form-action'     => __( 'Forms may send to', 'hardensense-security' ),
			'frame-ancestors' => __( 'Sites that may show yours in a frame', 'hardensense-security' ),
			'default-src'     => __( 'Everything else from', 'hardensense-security' ),
		);
		foreach ( $labels as $directive => $label ) {
			$options[ $directive ] = array(
				'type'      => 'sources',
				'label'     => $label,
				'directive' => $directive,
				'pattern'   => Sources::pattern( $directive ),
				'default'   => array(),
			);
		}
		if ( 'admin' === $this->part ) {
			// WordPress itself keeps other sites from framing the admin.
			unset( $options['frame-ancestors'] );
			return $options;
		}
		$options['frame-ancestors']['help'] = __( 'Leave this empty unless another site must show yours. Your own site is then allowed too, and this replaces “Stop other sites from framing yours”.', 'hardensense-security' );
		return $options;
	}

	/**
	 * Whether WordPress prints all of its inline scripts in a way that takes a nonce.
	 *
	 * @return bool
	 */
	private static function has_nonces() {
		return version_compare( get_bloginfo( 'version' ), '6.4', '>=' );
	}

	/**
	 * The policy, without a report address.
	 *
	 * @param string $nonce Nonce for inline scripts, when they are strict.
	 * @return string
	 */
	public function policy( $nonce = '' ) {
		$own   = self::own_origins();
		$parts = array();
		foreach ( self::BASE[ $this->part ] as $directive => $base ) {
			$sources = '' === $base ? array() : explode( ' ', $base );
			if ( in_array( "'self'", $sources, true ) && 'base-uri' !== $directive ) {
				$sources = array_merge( $sources, $own );
			}
			if ( 'script-src' === $directive ) {
				$sources[] = $this->strict() ? "'nonce-" . $nonce . "'" : "'unsafe-inline'";
				if ( 'allow' === $this->option( 'eval' ) ) {
					$sources[] = "'unsafe-eval'";
				}
			}
			$sources = array_merge( $sources, $this->added( $directive ) );
			if ( 'frame-ancestors' === $directive && $sources ) {
				array_unshift( $sources, "'self'" );
			}
			if ( $sources ) {
				$parts[] = $directive . ' ' . implode( ' ', array_unique( $sources ) );
			}
		}
		return implode( '; ', $parts );
	}

	/**
	 * Sources the user allowed, through a service or by address.
	 *
	 * @param string $directive Directive.
	 * @return string[]
	 */
	private function added( $directive ) {
		$listed = isset( $this->options()[ $directive ] ) ? $this->option( $directive ) : array();
		return array_merge( Sources::of_services( $this->option( 'services' ), $directive ), $listed );
	}

	/**
	 * Whether inline scripts need a nonce.
	 *
	 * @return bool
	 */
	private function strict() {
		return 'front' === $this->part && 'nonce' === $this->option( 'inline' );
	}

	/**
	 * Addresses of the site itself, when it uses more than one.
	 *
	 * @return string[]
	 */
	private static function own_origins() {
		$origins = array();
		foreach ( array( home_url(), site_url(), content_url() ) as $url ) {
			$at = wp_parse_url( $url );
			if ( ! empty( $at['host'] ) ) {
				$origins[] = $at['scheme'] . '://' . $at['host'] . ( isset( $at['port'] ) ? ':' . $at['port'] : '' );
			}
		}
		$origins = array_values( array_unique( $origins ) );
		return count( $origins ) > 1 ? $origins : array();
	}

	/**
	 * Whether the policy now allows something that a browser reported earlier.
	 *
	 * @param string $directive Directive.
	 * @param string $source    Source from Csp_Reports.
	 * @return bool
	 */
	public function allows( $directive, $source ) {
		if ( 'inline' === $source ) {
			return 'script-src' === $directive ? ! $this->strict() : 'style-src' === $directive;
		}
		if ( 'eval' === $source || 'wasm-eval' === $source ) {
			return 'allow' === $this->option( 'eval' );
		}
		$base = isset( self::BASE[ $this->part ][ $directive ] ) ? explode( ' ', self::BASE[ $this->part ][ $directive ] ) : array();
		return Sources::cover( array_merge( $base, self::own_origins(), $this->added( $directive ) ), $source );
	}

	/**
	 * {@inheritDoc}
	 */
	public function register() {
		if ( 'front' === $this->part ) {
			add_action( 'template_redirect', array( $this, 'send' ), 0 );
			if ( $this->strict() ) {
				$this->nonce = base64_encode( random_bytes( 18 ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- The form that browsers expect.
				add_filter( 'wp_script_attributes', array( $this, 'add_nonce' ) );
				add_filter( 'wp_inline_script_attributes', array( $this, 'add_nonce' ) );
				add_filter( 'hardensense_csp_nonce', array( $this, 'nonce' ) );
			}
			return;
		}
		// Last, because WordPress 7.2 sends a policy of its own here that replaces earlier ones.
		add_action( 'admin_init', array( $this, 'send' ), PHP_INT_MAX );
		add_action( 'login_init', array( $this, 'send' ), PHP_INT_MAX );
	}

	/**
	 * Gives themes and plugins the nonce for their own inline scripts: apply_filters( 'hardensense_csp_nonce', '' ).
	 *
	 * @return string
	 */
	public function nonce() {
		return $this->nonce;
	}

	/**
	 * Marks a script that WordPress prints.
	 *
	 * @param array $attributes Attributes.
	 * @return array
	 */
	public function add_nonce( $attributes ) {
		if ( is_array( $attributes ) && did_action( 'template_redirect' ) ) {
			$attributes['nonce'] = $this->nonce;
		}
		return $attributes;
	}

	/**
	 * Sends the policy.
	 */
	public function send() {
		if ( headers_sent() || wp_doing_ajax() || is_customize_preview() ) {
			return;
		}
		$watch = $this->only_watches();
		// The way back has to stay open, so nothing is ever blocked on our own screen.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only compared.
		if ( 'admin' === $this->part && isset( $_GET['page'] ) && 'hardensense' === $_GET['page'] ) {
			$watch = true;
		}
		$policy = $this->policy( $this->nonce );
		if ( is_embed() || $watch ) {
			// Other sites may show embeds. Browsers ignore this directive while they only watch, and complain about it.
			$policy = preg_replace( '/; frame-ancestors [^;]*/', '', $policy );
		}
		$url = add_query_arg( 'policy', $this->part, rest_url( 'hardensense/v1/csp-report' ) );
		header( self::HEADER . ( $watch ? '-Report-Only: ' : ': ' ) . $policy . '; report-uri ' . esc_url_raw( $url ), false );
	}

	/**
	 * Tests the live site.
	 *
	 * @param Rules $rules Server rules.
	 * @return string VERIFIED, INEFFECTIVE or UNKNOWN.
	 */
	public function verify( Rules $rules ) {
		unset( $rules );
		$response = Health::page( 'front' === $this->part ? home_url( '/' ) : wp_login_url() );
		$ours     = '#script-src .*csp-report\S*policy=' . $this->part . '#';
		$found    = preg_grep( $ours, Health::header( $response, strtolower( self::HEADER ) . ( $this->only_watches() ? '-report-only' : '' ) ) );
		// A policy from the server or another plugin counts too, when it really limits scripts.
		$other = preg_grep( '/(script|default)-src /i', preg_grep( $ours, Health::header( $response, strtolower( self::HEADER ) ), PREG_GREP_INVERT ) );
		return self::result( $response, $found || $other );
	}
}
