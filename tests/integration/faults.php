<?php
/**
 * Test-only must-use plugin: adds controls that break the site on purpose.
 *
 * @package Hardensense
 */

// phpcs:disable
add_action( 'plugins_loaded', function () {
	if ( ! class_exists( 'Hardensense\Core\Plugin' ) || Hardensense\Core\Safe_Mode::is_on() ) {
		return;
	}
	abstract class Fault extends Hardensense\Modules\Module {
		public function group() { return 'server'; }
		public function weight() { return 1; }
		public function risk() { return self::ADVANCED; }
		public function texts() { return array( 'title' => $this->id(), 'description' => '', 'does' => '', 'breaks' => '', 'undo' => '' ); }
		public function verify( Hardensense\Server\Rules $rules ) { return self::VERIFIED; }
	}
	class Fault_Syntax extends Fault {
		public function id() { return 'fault_syntax'; }
		public function server_rules( $server ) { return array( 'root' => array( 'ThisIsNotADirective On' ) ); }
	}
	// Works in the trial folder and breaks everything else, WordPress included.
	class Fault_Sneaky extends Fault {
		public function id() { return 'fault_sneaky'; }
		public function server_rules( $server ) { return array( 'root' => array( 'RewriteEngine On', 'RewriteCond %{REQUEST_URI} !wp-content', 'RewriteRule ^ - [R=500,L]' ) ); }
	}
	class Fault_Php extends Fault {
		public function id() { return 'fault_php'; }
	}
	$plugin = Hardensense\Core\Plugin::instance();
	foreach ( array( new Fault_Syntax(), new Fault_Sneaky(), new Fault_Php() ) as $fault ) {
		$plugin->registry->add( $fault );
	}
	$raw = (array) Hardensense\Core\Store::get( Hardensense\Core\Store::SETTINGS, array() );
	if ( ! empty( $raw['modules']['fault_php'] ) && empty( $raw['paused'] ) && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
		hardensense_undefined_function_for_test();
	}
} );
