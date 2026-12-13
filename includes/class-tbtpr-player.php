<?php
/**
 * [tbt_paraphrase] — what students see. Two uses, one shortcode:
 *
 *   [tbt_paraphrase id="7"]  inside a lesson (unchanged since 1.0). Shows a
 *                            published exercise; the lesson page keeps its
 *                            own access rules, as before.
 *   [tbt_paraphrase]         the student page. The exercise comes from
 *                            ?paraphrase={slug}; students must be logged in.
 *                            The owner (or an administrator) also sees a
 *                            draft here, with a banner — the preview.
 *
 * Never calls a paid API: audio is shown only if it was already recorded.
 */

defined( 'ABSPATH' ) || exit;

class TBTPR_Player {

	const SHORTCODE = 'tbt_paraphrase';

	public function __construct() {
		add_shortcode( self::SHORTCODE, array( $this, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue' ) );
		add_action( 'template_redirect', array( $this, 'maybe_nocache' ) );
	}

	private function is_player_page() {
		$id = (int) get_option( 'tbtpr_player_page_id', 0 );
		return $id > 0 && is_page( $id );
	}

	/** Load the styles in <head> wherever the shortcode is in the content. */
	public function maybe_enqueue() {
		$post = is_singular() ? get_post() : null;
		if ( $post && has_shortcode( $post->post_content, self::SHORTCODE ) ) {
			self::enqueue();
		}
	}

	/** The student page differs per visitor and per exercise. */
	public function maybe_nocache() {
		if ( headers_sent() || ! $this->is_player_page() ) {
			return;
		}
		nocache_headers();
		header( 'X-LiteSpeed-Cache-Control: no-cache' );
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
	}

	public static function enqueue() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		wp_enqueue_style( 'tbtpr-tokens', TBTPR_URL . 'assets/css/tbt-tokens.css', array(), TBTPR_VERSION );
		wp_enqueue_style( 'tbtpr-player', TBTPR_URL . 'assets/css/player.css', array( 'tbtpr-tokens' ), TBTPR_VERSION );
		wp_enqueue_script( 'tbtpr-player', TBTPR_URL . 'assets/js/player.js', array(), TBTPR_VERSION, true );
		wp_localize_script(
			'tbtpr-player',
			'tbtprPlayer',
			array(
				'listen' => __( 'Listen', 'tbt-paraphrase' ),
				'stop'   => __( 'Stop', 'tbt-paraphrase' ),
			)
		);
	}

	public function render( $atts = array() ) {
		$atts = shortcode_atts( array( 'id' => 0 ), is_array( $atts ) ? $atts : array(), self::SHORTCODE );
		$id   = absint( $atts['id'] );

		// In a lesson: published only, no extra checks (as in 1.x).
		if ( $id ) {
			$ex = TBTPR_Store::get_published( $id );
			if ( ! $ex ) {
				return '';
			}
			self::enqueue();
			return $this->exercise( $ex, false );
		}

		// The student page.
		self::enqueue();
		if ( ! is_user_logged_in() ) {
			return $this->message(
				__( 'Log in to The Blue Tree to practise.', 'tbt-paraphrase' ),
				'<a class="tbtpr-p-btn" href="' . esc_url( wp_login_url( (string) add_query_arg( array() ) ) ) . '">' . esc_html__( 'Log in', 'tbt-paraphrase' ) . '</a>'
			);
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view.
		$slug = isset( $_GET[ TBTPR_Urls::PARAM ] ) ? sanitize_key( wp_unslash( $_GET[ TBTPR_Urls::PARAM ] ) ) : '';
		$ex   = $slug ? TBTPR_Store::get( TBTPR_Store::id_by_slug( $slug ) ) : null;
		if ( $ex && 'draft' === $ex['status'] && ! ( get_current_user_id() === $ex['author'] || current_user_can( 'manage_options' ) ) ) {
			$ex = null;
		}
		if ( ! $ex ) {
			return $this->message( __( 'This exercise isn\'t available. Ask your teacher for a new link.', 'tbt-paraphrase' ) );
		}
		return $this->exercise( $ex, true );
	}

	private function message( $text, $extra = '' ) {
		return '<div class="tbt tbtpr-player"><div class="tbtpr-p-message"><p>' . esc_html( $text ) . '</p>' . $extra . '</div></div>';
	}

	/**
	 * @param array $ex   Exercise.
	 * @param bool  $page On the student page (draft banner possible).
	 */
	private function exercise( array $ex, $page ) {
		$audio = TBTPR_AI::audio_for( $ex['rows'] );
		$count = count( $ex['rows'] );
		ob_start();
		?>
		<section class="tbt tbtpr-player<?php echo $page ? ' tbtpr-player--page' : ''; ?>" lang="en">
			<?php if ( 'draft' === $ex['status'] ) : ?>
				<p class="tbtpr-p-draft"><?php esc_html_e( 'Draft preview — only you can see this. Students can open it once you publish it.', 'tbt-paraphrase' ); ?></p>
			<?php endif; ?>
			<header class="tbtpr-p-head">
				<p class="tbtpr-p-kicker">
					<?php
					/* translators: 1: CEFR level, 2: Grammar or Vocabulary, 3: number of pairs */
					echo esc_html( sprintf( _n( '%1$s · %2$s · %3$d pair', '%1$s · %2$s · %3$d pairs', $count, 'tbt-paraphrase' ), $ex['level'], $ex['focus'], $count ) );
					?>
				</p>
				<h3 class="tbtpr-p-title"><?php echo esc_html( $ex['title'] ); ?></h3>
				<p class="tbtpr-p-how"><?php esc_html_e( 'Say the same thing, starting with the opening words. Then show the model answer, listen, and repeat both sentences.', 'tbt-paraphrase' ); ?></p>
			</header>
			<ol class="tbtpr-p-list">
				<?php foreach ( $ex['rows'] as $i => $row ) : ?>
					<li class="tbtpr-p-card">
						<span class="tbtpr-p-n" aria-hidden="true"><?php echo (int) $i + 1; ?></span>
						<div class="tbtpr-p-body">
							<p class="tbtpr-p-original"><?php echo esc_html( $row['original'] ); ?></p>
							<p class="tbtpr-p-cue"><span><?php echo esc_html( $row['opening'] ); ?></span> …</p>
							<details class="tbtpr-p-reveal">
								<summary>
									<span class="tbtpr-p-show"><?php esc_html_e( 'Show the model answer', 'tbt-paraphrase' ); ?></span>
									<span class="tbtpr-p-hide"><?php esc_html_e( 'Hide the model answer', 'tbt-paraphrase' ); ?></span>
								</summary>
								<div class="tbtpr-p-answer">
									<p><?php echo esc_html( $row['answer'] ); ?></p>
									<?php if ( '' !== $audio[ $i ] ) : ?>
										<button type="button" class="tbtpr-p-listen" data-src="<?php echo esc_url( $audio[ $i ] ); ?>"
											aria-label="<?php esc_attr_e( 'Listen to both sentences', 'tbt-paraphrase' ); ?>"><?php esc_html_e( 'Listen', 'tbt-paraphrase' ); ?></button>
									<?php endif; ?>
								</div>
							</details>
						</div>
					</li>
				<?php endforeach; ?>
			</ol>
		</section>
		<?php
		return ob_get_clean();
	}
}
