<?php
/**
 * The plugin's two page addresses and the links built from them, in one
 * place so the library, the builder and the share box agree.
 */

defined( 'ABSPATH' ) || exit;

class TBTPR_Urls {

	/** Query parameter carrying an exercise's slug on the student page. */
	const PARAM = 'paraphrase';

	const EDIT_PARAM = 'tbtpr_edit';
	const NEW_PARAM  = 'tbtpr_new';

	/** The student page (the page holding [tbt_paraphrase]), or ''. */
	public static function player_page() {
		return self::page_url( (int) get_option( 'tbtpr_player_page_id', 0 ) );
	}

	/**
	 * The teacher page: the setting, else the current page. The fallback lets
	 * an unconfigured site work the moment the shortcode is placed.
	 */
	public static function builder_page() {
		$url = self::page_url( (int) get_option( 'tbtpr_builder_page_id', 0 ) );
		if ( '' !== $url ) {
			return $url;
		}
		$post = get_post();
		if ( $post && is_singular() ) {
			$link = get_permalink( $post );
			return $link ? (string) $link : '';
		}
		return '';
	}

	/** An exercise's student link, or '' when no student page is set. */
	public static function exercise_url( $id ) {
		$base = self::player_page();
		return '' === $base ? '' : add_query_arg( self::PARAM, rawurlencode( TBTPR_Store::slug( (int) $id ) ), $base );
	}

	public static function edit_url( $id ) {
		$base = self::builder_page();
		return '' === $base ? '' : add_query_arg( self::EDIT_PARAM, (int) $id, $base );
	}

	public static function new_url() {
		$base = self::builder_page();
		return '' === $base ? '' : add_query_arg( self::NEW_PARAM, '1', $base );
	}

	public static function library_url() {
		$base = self::builder_page();
		return '' === $base ? '' : remove_query_arg( array( self::EDIT_PARAM, self::NEW_PARAM ), $base );
	}

	/** The lesson shortcode, unchanged since 1.0. */
	public static function shortcode( $id ) {
		return '[tbt_paraphrase id="' . (int) $id . '"]';
	}

	private static function page_url( $page_id ) {
		if ( $page_id <= 0 || 'publish' !== get_post_status( $page_id ) ) {
			return '';
		}
		$url = get_permalink( $page_id );
		return $url ? (string) $url : '';
	}
}
