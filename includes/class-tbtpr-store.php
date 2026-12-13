<?php
/**
 * Exercises: storage, access and validation.
 *
 * An exercise is a private `tbt_paraphrase` post. Its content lives in the
 * `_tbt_para` meta, the shape used since 1.0 (data contract — keys are only
 * ever added):
 *
 *   title, mode, focus, level, context, topic,
 *   rows: [ { original, opening, answer, context } ]
 *
 * post_status `publish` = published, `draft` = draft. Sets made before 2.0
 * are all published, so every lesson shortcode keeps working.
 *
 * The student link uses a random slug (`_tbt_para_slug`), created the first
 * time a link is needed.
 */

defined( 'ABSPATH' ) || exit;

class TBTPR_Store {

	const TYPE      = 'tbt_paraphrase';
	const META      = '_tbt_para';
	const SLUG_META = '_tbt_para_slug';

	const LEVELS   = array( 'A1', 'A2', 'B1', 'B2', 'C1', 'C2' );
	const FOCUS    = array( 'Grammar', 'Vocabulary' );
	const CONTEXTS = array( 'General', 'Business' );

	const MAX_ROWS  = 30;
	const MAX_FIELD = 350;

	public static function register_type() {
		register_post_type(
			self::TYPE,
			array(
				'public'     => false,
				'supports'   => array( 'title', 'author' ),
				'can_export' => true,
			)
		);
	}

	/* ------------------------------------------------------------------ *
	 * Access
	 * ------------------------------------------------------------------ */

	/**
	 * May the current user make exercises (and spend AI credits)?
	 * Unchanged since 1.1: administrators, TBT teachers, or anyone with
	 * tbt_use_teaching_tools.
	 */
	public static function can_build() {
		return is_user_logged_in() && (
			current_user_can( self::admin_capability() )
			|| current_user_can( 'tbt_use_teaching_tools' )
			|| ( function_exists( 'tbt_hub_is_teacher' ) && tbt_hub_is_teacher() )
		);
	}

	/** Settings and the all-teachers list in wp-admin. */
	public static function admin_capability() {
		return (string) apply_filters( 'tbt_paraphrase_capability', 'manage_options' );
	}

	/* ------------------------------------------------------------------ *
	 * Reading
	 * ------------------------------------------------------------------ */

	/**
	 * One exercise, or null.
	 *
	 * @param int $id Post ID.
	 * @return array|null id, author, status, modified, slug + the meta keys.
	 */
	public static function get( $id ) {
		$id   = absint( $id );
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || self::TYPE !== $post->post_type || ! in_array( $post->post_status, array( 'publish', 'draft' ), true ) ) {
			return null;
		}
		$data = get_post_meta( $id, self::META, true );
		$data = is_array( $data ) ? $data : array();
		$rows = isset( $data['rows'] ) && is_array( $data['rows'] ) ? array_values( $data['rows'] ) : array();

		return array(
			'id'       => $id,
			'author'   => (int) $post->post_author,
			'status'   => 'publish' === $post->post_status ? 'published' : 'draft',
			'modified' => $post->post_modified,
			'title'    => isset( $data['title'] ) && '' !== $data['title'] ? (string) $data['title'] : $post->post_title,
			'level'    => in_array( $data['level'] ?? '', self::LEVELS, true ) ? $data['level'] : 'B1',
			'focus'    => in_array( $data['focus'] ?? '', self::FOCUS, true ) ? $data['focus'] : 'Grammar',
			'context'  => (string) ( $data['context'] ?? 'General' ),
			'mode'     => (string) ( $data['mode'] ?? 'Topic' ),
			'topic'    => (string) ( $data['topic'] ?? '' ),
			'rows'     => array_map( array( __CLASS__, 'row_shape' ), $rows ),
		);
	}

	/** An exercise the user owns, or null. Owner-scoped for everyone, admins included. */
	public static function get_owned( $id, $user_id ) {
		$ex = self::get( $id );
		return ( $ex && $ex['author'] === (int) $user_id ) ? $ex : null;
	}

	/** A published exercise, or null. What students may see. */
	public static function get_published( $id ) {
		$ex = self::get( $id );
		return ( $ex && 'published' === $ex['status'] ) ? $ex : null;
	}

	/**
	 * Exercise ID for a student-link slug, or 0.
	 *
	 * @param string $slug Slug.
	 * @return int
	 */
	public static function id_by_slug( $slug ) {
		$slug = sanitize_key( (string) $slug );
		if ( '' === $slug ) {
			return 0;
		}
		$ids = get_posts(
			array(
				'post_type'      => self::TYPE,
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => self::SLUG_META, // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => $slug, // phpcs:ignore WordPress.DB.SlowDBQuery
				'no_found_rows'  => true,
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * The exercise's student-link slug, created on first use.
	 *
	 * @param int $id Post ID.
	 * @return string
	 */
	public static function slug( $id ) {
		$slug = (string) get_post_meta( $id, self::SLUG_META, true );
		if ( '' === $slug ) {
			$slug = strtolower( wp_generate_password( 10, false, false ) );
			update_post_meta( $id, self::SLUG_META, $slug );
		}
		return $slug;
	}

	/**
	 * Every exercise one teacher owns, newest edit first.
	 *
	 * @param int $user_id Owner.
	 * @return array[] Exercises as from get().
	 */
	public static function for_owner( $user_id ) {
		return self::query( array( 'author' => (int) $user_id ) );
	}

	/** Every exercise, for wp-admin oversight. */
	public static function all() {
		return self::query( array() );
	}

	private static function query( array $args ) {
		$ids = get_posts(
			array_merge(
				array(
					'post_type'      => self::TYPE,
					'post_status'    => array( 'publish', 'draft' ),
					'posts_per_page' => -1,
					'orderby'        => 'modified',
					'order'          => 'DESC',
					'fields'         => 'ids',
				),
				$args
			)
		);
		return array_values( array_filter( array_map( array( __CLASS__, 'get' ), $ids ) ) );
	}

	/* ------------------------------------------------------------------ *
	 * Writing
	 * ------------------------------------------------------------------ */

	/**
	 * Create or update an exercise for its owner.
	 *
	 * Drafts keep whatever the teacher has typed (empty pairs are dropped).
	 * Publishing needs a complete, valid list.
	 *
	 * @param array $data    Request body.
	 * @param int   $user_id Current user.
	 * @return int|WP_Error Post ID.
	 */
	public static function save( array $data, $user_id ) {
		$id = absint( $data['id'] ?? 0 );
		if ( $id && ! self::get_owned( $id, $user_id ) ) {
			return new WP_Error( 'tbtpr_not_yours', __( 'That exercise no longer exists, or it isn\'t yours.', 'tbt-paraphrase' ), array( 'status' => 404 ) );
		}

		$title = trim( sanitize_text_field( (string) ( $data['title'] ?? '' ) ) );
		if ( '' === $title ) {
			return new WP_Error( 'tbtpr_title', __( 'Give the exercise a title.', 'tbt-paraphrase' ), array( 'status' => 400 ) );
		}
		$title   = mb_substr( $title, 0, 150 );
		$publish = 'published' === ( $data['status'] ?? '' );

		$rows = self::clean_rows( $data['rows'] ?? array(), $publish );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}

		$old  = $id ? self::get( $id ) : null;
		$meta = array(
			'title'   => $title,
			'mode'    => in_array( $data['mode'] ?? '', array( 'Topic', 'My sentences' ), true ) ? $data['mode'] : ( $old['mode'] ?? 'Topic' ),
			'focus'   => in_array( $data['focus'] ?? '', self::FOCUS, true ) ? $data['focus'] : 'Grammar',
			'level'   => in_array( $data['level'] ?? '', self::LEVELS, true ) ? $data['level'] : 'B1',
			'context' => in_array( $data['context'] ?? '', array( 'General', 'Business', 'Mixed' ), true ) ? $data['context'] : ( $old['context'] ?? 'General' ),
			'topic'   => mb_substr( trim( sanitize_text_field( (string) ( $data['topic'] ?? ( $old['topic'] ?? '' ) ) ) ), 0, self::MAX_FIELD ),
			'rows'    => $rows,
		);

		$post = wp_insert_post(
			wp_slash(
				array(
					'ID'          => $id,
					'post_author' => $id ? (int) $old['author'] : (int) $user_id,
					'post_type'   => self::TYPE,
					'post_title'  => $title,
					'post_status' => $publish ? 'publish' : 'draft',
				)
			),
			true
		);
		if ( is_wp_error( $post ) || ! $post ) {
			return new WP_Error( 'tbtpr_save', __( 'Could not save the exercise. Try again.', 'tbt-paraphrase' ), array( 'status' => 500 ) );
		}
		update_post_meta( $post, self::META, wp_slash( $meta ) );
		self::slug( $post );
		return (int) $post;
	}

	/**
	 * Delete one of the user's exercises. Lesson shortcodes that point at it
	 * then render nothing.
	 *
	 * @return true|WP_Error
	 */
	public static function delete( $id, $user_id ) {
		if ( ! self::get_owned( $id, $user_id ) ) {
			return new WP_Error( 'tbtpr_not_yours', __( 'That exercise no longer exists, or it isn\'t yours.', 'tbt-paraphrase' ), array( 'status' => 404 ) );
		}
		return wp_trash_post( $id ) ? true : new WP_Error( 'tbtpr_delete', __( 'Could not delete the exercise.', 'tbt-paraphrase' ), array( 'status' => 500 ) );
	}

	/* ------------------------------------------------------------------ *
	 * Validation (pure functions — covered by tests/test.php)
	 * ------------------------------------------------------------------ */

	/**
	 * Sanitise the pair list.
	 *
	 * @param mixed $rows   Submitted rows.
	 * @param bool  $strict Publishing: every pair must be complete and valid.
	 * @return array|WP_Error
	 */
	public static function clean_rows( $rows, $strict ) {
		$rows  = is_array( $rows ) ? array_values( $rows ) : array();
		$clean = array();
		foreach ( $rows as $row ) {
			$row = self::row_shape( is_array( $row ) ? $row : array() );
			if ( '' === $row['original'] && '' === $row['opening'] && '' === $row['answer'] ) {
				continue; // An empty card is not a pair.
			}
			$clean[] = $row;
		}

		if ( count( $clean ) > self::MAX_ROWS ) {
			/* translators: %d: maximum pairs */
			return new WP_Error( 'tbtpr_rows', sprintf( __( 'An exercise can hold up to %d pairs.', 'tbt-paraphrase' ), self::MAX_ROWS ), array( 'status' => 400 ) );
		}
		foreach ( $clean as $i => $row ) {
			foreach ( array( 'original', 'opening', 'answer' ) as $key ) {
				if ( strlen( $row[ $key ] ) > self::MAX_FIELD ) {
					/* translators: 1: pair number, 2: character limit */
					return new WP_Error( 'tbtpr_long', sprintf( __( 'Pair %1$d is too long (up to %2$d characters per field).', 'tbt-paraphrase' ), $i + 1, self::MAX_FIELD ), array( 'status' => 400 ) );
				}
			}
		}
		if ( ! $strict ) {
			return $clean;
		}

		if ( ! $clean ) {
			return new WP_Error( 'tbtpr_empty', __( 'Add at least one pair before you publish.', 'tbt-paraphrase' ), array( 'status' => 400 ) );
		}
		foreach ( $clean as $i => $row ) {
			$problem = self::row_problem( $row );
			if ( '' !== $problem ) {
				/* translators: 1: pair number, 2: what is wrong */
				return new WP_Error( 'tbtpr_pair', sprintf( __( 'Pair %1$d: %2$s', 'tbt-paraphrase' ), $i + 1, $problem ), array( 'status' => 400 ) );
			}
		}
		return $clean;
	}

	/**
	 * Why a pair can't be published, or ''. The JS twin is rowProblem().
	 *
	 * @param array $row Clean row.
	 * @return string
	 */
	public static function row_problem( array $row ) {
		if ( '' === $row['original'] || '' === $row['opening'] || '' === $row['answer'] ) {
			return __( 'fill in all three parts.', 'tbt-paraphrase' );
		}
		$opening = self::fold_quotes( $row['opening'] );
		$answer  = self::fold_quotes( $row['answer'] );
		if ( 0 !== strncasecmp( $answer, $opening, strlen( $opening ) ) || strlen( trim( substr( $answer, strlen( $opening ) ) ) ) < 2 ) {
			return __( 'the model answer must start with the opening words and go on from there.', 'tbt-paraphrase' );
		}
		if ( 0 === strcasecmp( $answer, self::fold_quotes( $row['original'] ) ) ) {
			return __( 'the model answer is the same as the original.', 'tbt-paraphrase' );
		}
		return '';
	}

	/**
	 * One row in its stored shape, trimmed and sanitised.
	 *
	 * @param array $row Raw row.
	 * @return array
	 */
	public static function row_shape( array $row ) {
		$out = array();
		foreach ( array( 'original', 'opening', 'answer' ) as $key ) {
			$out[ $key ] = isset( $row[ $key ] ) && is_scalar( $row[ $key ] ) ? trim( sanitize_text_field( (string) $row[ $key ] ) ) : '';
		}
		// The cue is shown followed by "…", so a typed ellipsis would double it.
		$out['opening'] = trim( preg_replace( '/(\.\.\.|…)+$/u', '', $out['opening'] ) );
		$out['context'] = in_array( $row['context'] ?? '', self::CONTEXTS, true ) ? $row['context'] : 'General';
		return $out;
	}

	/** Curly and straight apostrophes/quotes compare equal: "We’d" = "We'd". */
	public static function fold_quotes( $s ) {
		return str_replace( array( '’', '‘', '“', '”' ), array( "'", "'", '"', '"' ), (string) $s );
	}
}
