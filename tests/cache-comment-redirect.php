<?php
/**
 * Small executable regression checks for the comment/cache seam.
 * Run: php tests/cache-comment-redirect.php
 */
declare( strict_types=1 );

const ABSPATH = '/tmp/';

function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ): void {}
function add_action( $tag, $callback, $priority = 10, $accepted_args = 1 ): void {}
function wp_parse_url( $url ) { return parse_url( $url ); }

class WP_Comment {
	public $comment_ID;
	public function __construct( int $id ) { $this->comment_ID = $id; }
}

require dirname( __DIR__ ) . '/paddysun-newsprint/inc/cache.php';

$cases = array(
	array(
		'https://www.example.test/contact-us',
		new WP_Comment( 389 ),
		'https://www.example.test/contact-us?np_comment=1#comment-389',
	),
	array(
		'https://www.example.test/archives/42/?replytocom=7',
		new WP_Comment( 390 ),
		'https://www.example.test/archives/42/?replytocom=7&np_comment=1#comment-390',
	),
);

foreach ( $cases as $case ) {
	$actual = paddysun_ns_comment_post_redirect( $case[0], $case[1] );
	if ( $actual !== $case[2] ) {
		fwrite( STDERR, "FAIL: {$case[0]} => {$actual}; expected {$case[2]}\n" );
		exit( 1 );
	}
}

$unchanged = 'not-a-valid-location';
if ( paddysun_ns_comment_post_redirect( $unchanged, new stdClass() ) !== $unchanged ) {
	fwrite( STDERR, "FAIL: malformed/non-comment input was changed\n" );
	exit( 1 );
}

$rules = file_get_contents( dirname( __DIR__ ) . '/docs/edgeone-cache-rules-template.json' );
if ( false === $rules || false === strpos( $rules, "http.request.uri.args['np_comment']" ) ) {
	fwrite( STDERR, "FAIL: EdgeOne template does not bypass np_comment=1\n" );
	exit( 1 );
}

fwrite( STDOUT, "OK (" . count( $cases ) . " redirect cases + malformed input + EO rule pin)\n" );
