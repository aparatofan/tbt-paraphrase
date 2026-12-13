<?php
/**
 * REST routes for the teacher page. All owner-scoped, all behind the
 * wp_rest nonce and TBTPR_Store::can_build(). There is no read route:
 * students get exercises only inside the server-rendered page.
 *
 *   POST   /tbt-paraphrase/v1/manage/exercises        save (create / update)
 *   DELETE /tbt-paraphrase/v1/manage/exercises/{id}   delete (to the trash)
 *   POST   /tbt-paraphrase/v1/manage/generate         AI writes pairs
 *   POST   /tbt-paraphrase/v1/manage/record           record one pair
 */

defined( 'ABSPATH' ) || exit;

class TBTPR_Rest {

	const NS = 'tbt-paraphrase/v1';

	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	public function routes() {
		$can = array( 'TBTPR_Store', 'can_build' );
		register_rest_route( self::NS, '/manage/exercises', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'save' ),
			'permission_callback' => $can,
		) );
		register_rest_route( self::NS, '/manage/exercises/(?P<id>\d+)', array(
			'methods'             => 'DELETE',
			'callback'            => array( $this, 'delete' ),
			'permission_callback' => $can,
		) );
		register_rest_route( self::NS, '/manage/generate', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'generate' ),
			'permission_callback' => $can,
		) );
		register_rest_route( self::NS, '/manage/record', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'record' ),
			'permission_callback' => $can,
		) );
	}

	public function save( WP_REST_Request $req ) {
		$id = TBTPR_Store::save( (array) $req->get_json_params(), get_current_user_id() );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		return rest_ensure_response( self::summary( TBTPR_Store::get( $id ) ) );
	}

	public function delete( WP_REST_Request $req ) {
		$done = TBTPR_Store::delete( (int) $req['id'], get_current_user_id() );
		return is_wp_error( $done ) ? $done : rest_ensure_response( array( 'deleted' => true ) );
	}

	public function generate( WP_REST_Request $req ) {
		$rows = TBTPR_AI::generate( (array) $req->get_json_params() );
		return is_wp_error( $rows ) ? $rows : rest_ensure_response( array( 'rows' => $rows ) );
	}

	/**
	 * Record one pair from the builder's current text, saved or not. A pair
	 * already recorded with the same text and voice returns at no cost.
	 */
	public function record( WP_REST_Request $req ) {
		$p   = (array) $req->get_json_params();
		$row = TBTPR_Store::row_shape( $p );
		if ( '' === $row['original'] || '' === $row['answer'] ) {
			return new WP_Error( 'tbtpr_record', __( 'Write the original and the model answer first.', 'tbt-paraphrase' ), array( 'status' => 400 ) );
		}
		if ( strlen( $row['original'] ) > TBTPR_Store::MAX_FIELD || strlen( $row['answer'] ) > TBTPR_Store::MAX_FIELD ) {
			return new WP_Error( 'tbtpr_long', __( 'That pair is too long to record.', 'tbt-paraphrase' ), array( 'status' => 400 ) );
		}
		$url = TBTPR_AI::recording( $row['original'], $row['answer'], absint( $p['index'] ?? 0 ), true );
		return is_wp_error( $url ) ? $url : rest_ensure_response( array( 'audio' => $url ) );
	}

	/**
	 * What the builder needs after a save.
	 *
	 * @param array $ex Exercise from TBTPR_Store::get().
	 * @return array
	 */
	public static function summary( array $ex ) {
		return array(
			'id'        => $ex['id'],
			'status'    => $ex['status'],
			'url'       => TBTPR_Urls::exercise_url( $ex['id'] ),
			'shortcode' => TBTPR_Urls::shortcode( $ex['id'] ),
		);
	}

	/**
	 * The builder's starting data for an exercise.
	 *
	 * @param array $ex Exercise from TBTPR_Store::get().
	 * @return array
	 */
	public static function builder_payload( array $ex ) {
		$audio = TBTPR_AI::audio_for( $ex['rows'] );
		$rows  = array();
		foreach ( $ex['rows'] as $i => $row ) {
			$rows[] = $row + array( 'audio' => $audio[ $i ] );
		}
		return self::summary( $ex ) + array(
			'title' => $ex['title'],
			'level' => $ex['level'],
			'focus' => $ex['focus'],
			'topic' => $ex['topic'],
			'rows'  => $rows,
		);
	}
}
