<?php
/**
 * Standalone checks: php tests/test.php. No WordPress, no network.
 * Covers validation, AI-answer parsing and the recording file name (which
 * must stay the 1.x one, or every lesson loses its audio).
 */
if ( PHP_SAPI !== 'cli' ) {
	exit;
}
define( 'ABSPATH', __DIR__ );
define( 'TBTPR_AI_SLOT', 'paraphrase' );

class WP_Error {
	public $code, $message;
	public function __construct( $code = '', $message = '', $data = null ) { $this->code = $code; $this->message = $message; }
	public function get_error_message() { return $this->message; }
}
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function __( $s ) { return $s; }
function sanitize_text_field( $s ) { return trim( preg_replace( '/\s+/', ' ', strip_tags( (string) $s ) ) ); }
function absint( $n ) { return abs( (int) $n ); }
function wp_json_encode( $x ) { return json_encode( $x ); }
function get_option( $k, $d = false ) { return $GLOBALS['options'][ $k ] ?? $d; }
function wp_upload_dir() { return array( 'basedir' => $GLOBALS['tmp'], 'baseurl' => 'https://example.test/up', 'error' => false ); }
function apply_filters( $n, $v ) { return $v; }

require dirname( __DIR__ ) . '/includes/class-tbtpr-store.php';
require dirname( __DIR__ ) . '/includes/class-tbtpr-ai.php';

$fails = 0;
function check( $name, $ok ) {
	global $fails;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	$fails += $ok ? 0 : 1;
}
$pair = function ( $o, $op, $a, $c = 'General' ) {
	return array( 'original' => $o, 'opening' => $op, 'answer' => $a, 'context' => $c );
};

// Row shape.
$r = TBTPR_Store::row_shape( array( 'original' => ' Hi ', 'opening' => 'We’d…', 'answer' => 'x', 'context' => 'Nope' ) );
check( 'row_shape trims and strips a trailing ellipsis', 'Hi' === $r['original'] && 'We’d' === $r['opening'] );
check( 'row_shape: unknown context → General', 'General' === $r['context'] );

// Pair problems.
check( 'valid pair', '' === TBTPR_Store::row_problem( $pair( 'It would be wise for us to take raincoats.', 'We’d', 'We’d better take raincoats.' ) ) );
check( 'curly and straight apostrophes match', '' === TBTPR_Store::row_problem( $pair( 'It would be wise to go.', "We'd", 'We’d better go.' ) ) );
check( 'opening must start the answer', '' !== TBTPR_Store::row_problem( $pair( 'A b c.', 'You', 'We should go.' ) ) );
check( 'answer must go on after the opening', '' !== TBTPR_Store::row_problem( $pair( 'A b c.', 'We should go.', 'We should go.' ) ) );
check( 'answer ≠ original', '' !== TBTPR_Store::row_problem( $pair( 'We should go now.', 'We', 'We should go now.' ) ) );
check( 'incomplete pair', '' !== TBTPR_Store::row_problem( $pair( 'A.', '', 'B c.' ) ) );

// Clean rows.
$rows = array( $pair( 'A.', '', '' ), array(), $pair( '', '', '' ) );
$c    = TBTPR_Store::clean_rows( $rows, false );
check( 'draft keeps unfinished pairs, drops empty cards', is_array( $c ) && 1 === count( $c ) );
check( 'publish refuses an unfinished pair', is_wp_error( TBTPR_Store::clean_rows( $rows, true ) ) );
check( 'publish refuses no pairs', is_wp_error( TBTPR_Store::clean_rows( array(), true ) ) );
check( 'publish accepts valid pairs', is_array( TBTPR_Store::clean_rows( array( $pair( 'I think you should tell her.', 'If I', 'If I were you, I’d tell her.' ) ), true ) ) );
check( 'too many pairs', is_wp_error( TBTPR_Store::clean_rows( array_fill( 0, 31, $pair( 'a', 'b', 'b c' ) ), false ) ) );
check( 'too long', is_wp_error( TBTPR_Store::clean_rows( array( $pair( str_repeat( 'a', 351 ), 'b', 'b c' ) ), false ) ) );

// Contexts.
check( 'Mixed alternates from General', array( 'General', 'Business', 'General' ) === TBTPR_AI::contexts( 'Mixed', 3 ) );
check( 'Business throughout', array( 'Business', 'Business' ) === TBTPR_AI::contexts( 'Business', 2 ) );

// Parsing AI rows.
$raw    = array(
	$pair( 'ignored', 'How', 'How about taking the earlier train?', 'X' ),
	$pair( 'It’s a good idea to book.', 'Maybe', 'You should book.', 'X' ),
	$pair( 'extra', 'a', 'a b' ),
);
$parsed = TBTPR_AI::parse_rows( $raw, array( 'General', 'Business' ), array( 'Why don’t we take the earlier train?' ) );
check( 'parse: one row per context', 2 === count( $parsed ) );
check( 'parse: teacher source kept verbatim', 'Why don’t we take the earlier train?' === $parsed[0]['original'] );
check( 'parse: context from the request', 'Business' === $parsed[1]['context'] );
check( 'parse: bad opening replaced by the answer\'s first words', 'You should' === $parsed[1]['opening'] && '' === TBTPR_Store::row_problem( $parsed[1] ) );
check( 'parse: garbage → empty', array() === TBTPR_AI::parse_rows( 'nope', array( 'General' ), array() ) );

// Recording file name: identical to 1.x so old MP3s are found.
$GLOBALS['tmp'] = sys_get_temp_dir() . '/tbtpr-test-' . getmypid();
@mkdir( $GLOBALS['tmp'] . '/tbt-paraphrase', 0700, true );
$o     = 'It would be wise for us to take raincoats.';
$a     = 'We’d better take raincoats.';
$v1    = TBTPR_AI::DEFAULT_VOICES[1];
$name1 = hash( 'sha256', $v1 . json_encode( array( 'model_id' => 'eleven_multilingual_v2', 'text' => $o . "\n\n" . $a ) ) ) . '.mp3';
file_put_contents( $GLOBALS['tmp'] . '/tbt-paraphrase/' . $name1, 'ID3' );
check( 'recording: finds a 1.x file (pair 2 → voice 2)', 'https://example.test/up/tbt-paraphrase/' . $name1 === TBTPR_AI::recording( $o, $a, 1 ) );
check( 'recording: pair 5 → voice 2 again', TBTPR_AI::recording( $o, $a, 4 ) === TBTPR_AI::recording( $o, $a, 1 ) );
check( 'recording: other voice, not recorded → ""', '' === TBTPR_AI::recording( $o, $a, 0 ) );
$GLOBALS['options']['tbtpr_voices'] = array( 'bad id!', 'AAAAAAAAAA', 'BBBBBBBBBB' );
check( 'voices: an invalid saved ID falls back to the default', TBTPR_AI::DEFAULT_VOICES[0] === TBTPR_AI::voices()[0] && 'AAAAAAAAAA' === TBTPR_AI::voices()[1] );
array_map( 'unlink', glob( $GLOBALS['tmp'] . '/tbt-paraphrase/*' ) );
@rmdir( $GLOBALS['tmp'] . '/tbt-paraphrase' );
@rmdir( $GLOBALS['tmp'] );

echo $fails ? "\n{$fails} FAILED\n" : "\nAll passed\n";
exit( $fails ? 1 : 0 );
