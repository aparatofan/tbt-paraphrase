<?php
/**
 * [tbt_paraphrase_generator] — the teacher page, built like TBT Translation
 * Drill's: one page, two views, chosen by the query string.
 *
 *   (none)          the library: every exercise this teacher owns
 *   ?tbtpr_new=1     the builder, empty
 *   ?tbtpr_edit=ID   the builder, opened on one of the teacher's exercises
 *
 * Renders nothing for a visitor who can't make exercises.
 */

defined( 'ABSPATH' ) || exit;

class TBTPR_Teacher {

	/** The 1.x name, kept: the page that already holds it keeps working. */
	const SHORTCODE = 'tbt_paraphrase_generator';
	/** The name the other tools' pattern suggests; same page. */
	const ALIAS = 'tbt_paraphrase_builder';

	private static $enqueued = false;

	public function __construct() {
		add_shortcode( self::SHORTCODE, array( $this, 'render' ) );
		add_shortcode( self::ALIAS, array( $this, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue' ) );
		add_action( 'template_redirect', array( $this, 'maybe_nocache' ) );
	}

	private function is_teacher_page() {
		$post = is_singular() ? get_post() : null;
		return $post && ( has_shortcode( $post->post_content, self::SHORTCODE ) || has_shortcode( $post->post_content, self::ALIAS ) );
	}

	public function maybe_enqueue() {
		if ( $this->is_teacher_page() && TBTPR_Store::can_build() ) {
			self::enqueue();
		}
	}

	/** The page carries a REST nonce, so no shared cache may keep it. */
	public function maybe_nocache() {
		if ( headers_sent() || ! $this->is_teacher_page() ) {
			return;
		}
		nocache_headers();
		header( 'X-LiteSpeed-Cache-Control: no-cache' );
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
	}

	public static function enqueue() {
		if ( self::$enqueued ) {
			return;
		}
		self::$enqueued = true;

		wp_enqueue_style( 'tbtpr-tokens', TBTPR_URL . 'assets/css/tbt-tokens.css', array(), TBTPR_VERSION );
		wp_enqueue_style( 'tbtpr-teacher', TBTPR_URL . 'assets/css/teacher.css', array( 'tbtpr-tokens' ), TBTPR_VERSION );
		wp_enqueue_script( 'tbtpr-qrcode', TBTPR_URL . 'assets/js/lib/qrcode.min.js', array(), TBTPR_VERSION, true );
		wp_enqueue_script( 'tbtpr-teacher', TBTPR_URL . 'assets/js/teacher.js', array( 'tbtpr-qrcode' ), TBTPR_VERSION, true );
		wp_localize_script(
			'tbtpr-teacher',
			'tbtprTeacher',
			array(
				'restBase'    => esc_url_raw( rest_url( TBTPR_Rest::NS . '/manage/' ) ),
				'nonce'       => wp_create_nonce( 'wp_rest' ),
				'maxRows'     => TBTPR_Store::MAX_ROWS,
				'maxGenerate' => TBTPR_AI::GENERATE_MAX,
				'editParam'   => TBTPR_Urls::EDIT_PARAM,
				'newParam'    => TBTPR_Urls::NEW_PARAM,
				'playerReady' => '' !== TBTPR_Urls::player_page(),
				'i18n'        => self::strings(),
			)
		);
	}

	private static function strings() {
		return array(
			'original'        => __( 'Original sentence', 'tbt-paraphrase' ),
			'opening'         => __( 'Opening words', 'tbt-paraphrase' ),
			'answer'          => __( 'Model answer', 'tbt-paraphrase' ),
			'originalPh'      => __( 'It would be wise for us to take raincoats.', 'tbt-paraphrase' ),
			'openingPh'       => __( 'We’d', 'tbt-paraphrase' ),
			'answerPh'        => __( 'We’d better take raincoats.', 'tbt-paraphrase' ),
			'general'         => __( 'General', 'tbt-paraphrase' ),
			'business'        => __( 'Business', 'tbt-paraphrase' ),
			'removePair'      => __( 'Remove pair', 'tbt-paraphrase' ),
			'aiTag'           => __( 'AI', 'tbt-paraphrase' ),
			'aiTagTitle'      => __( 'Written by the AI — check it', 'tbt-paraphrase' ),
			/* translators: %d: pair number */
			'pairLabel'       => __( 'Pair %d', 'tbt-paraphrase' ),
			'pair1'           => __( '1 pair', 'tbt-paraphrase' ),
			/* translators: %d: number of pairs */
			'pairN'           => __( '%d pairs', 'tbt-paraphrase' ),
			'prefixBad'       => __( 'The model answer must start with the opening words.', 'tbt-paraphrase' ),
			'sameBad'         => __( 'The model answer is the same as the original.', 'tbt-paraphrase' ),
			'incomplete'      => __( 'Fill in all three parts.', 'tbt-paraphrase' ),
			/* translators: 1: number of pairs, 2: CEFR level */
			'generating'      => __( 'Writing %1$d pairs at %2$s — this can take up to a minute…', 'tbt-paraphrase' ),
			'writing'         => __( 'Writing the paraphrases — this can take up to a minute…', 'tbt-paraphrase' ),
			'generated1'      => __( 'Added 1 pair. Check it before you continue.', 'tbt-paraphrase' ),
			/* translators: %d: number of pairs */
			'generatedN'      => __( 'Added %d pairs. Check each one before you continue.', 'tbt-paraphrase' ),
			/* translators: %d: maximum pairs per exercise */
			'tooMany'         => __( 'An exercise can hold up to %d pairs.', 'tbt-paraphrase' ),
			/* translators: %d: maximum sentences per request */
			'pasteTooMany'    => __( 'Paste up to %d sentences at a time.', 'tbt-paraphrase' ),
			'pasteEmpty'      => __( 'Paste at least one sentence.', 'tbt-paraphrase' ),
			'needTitle'       => __( 'Give the exercise a title.', 'tbt-paraphrase' ),
			'noPairs'         => __( 'Add at least one pair before you publish.', 'tbt-paraphrase' ),
			'listEmpty'       => __( 'No pairs yet. Generate some above, or add your own.', 'tbt-paraphrase' ),
			'confirmRemoveAll' => __( 'Remove all pairs?', 'tbt-paraphrase' ),
			// Audio.
			'audioNone'       => __( 'Not recorded', 'tbt-paraphrase' ),
			'audioIncomplete' => __( 'Finish the pair first', 'tbt-paraphrase' ),
			/* translators: %d: number of pairs */
			'recordN'         => __( 'Record %d pairs', 'tbt-paraphrase' ),
			'record1'         => __( 'Record 1 pair', 'tbt-paraphrase' ),
			'recordDone'      => __( 'Every pair has audio', 'tbt-paraphrase' ),
			/* translators: 1: current pair, 2: number of pairs to record */
			'recording'       => __( 'Recording %1$d of %2$d…', 'tbt-paraphrase' ),
			'recorded'        => __( 'Audio ready. Students can listen to both sentences and repeat.', 'tbt-paraphrase' ),
			'audioWait'       => __( 'Your pairs appear here once you have some in Stage 2.', 'tbt-paraphrase' ),
			// Approve and share.
			/* translators: %d: pair number */
			'warnPair'        => __( 'Pair %d: %s', 'tbt-paraphrase' ),
			/* translators: %d: number of pairs */
			'warnAudio'       => __( '%d pairs have no audio yet — students will see text only.', 'tbt-paraphrase' ),
			'warnAudio1'      => __( '1 pair has no audio yet — students will see text only.', 'tbt-paraphrase' ),
			'audioConfirm'    => __( 'Some pairs have no audio, so students will only read them. Publish anyway?', 'tbt-paraphrase' ),
			'saving'          => __( 'Saving…', 'tbt-paraphrase' ),
			'savedDraft'      => __( 'Draft saved.', 'tbt-paraphrase' ),
			'savedLive'       => __( 'Saved. Students see the changes straight away.', 'tbt-paraphrase' ),
			'published'       => __( 'Published. Share the link or the QR code with your students.', 'tbt-paraphrase' ),
			'publishedNoLink' => __( 'Published. Put it in a lesson with the shortcode below.', 'tbt-paraphrase' ),
			'saveDraft'       => __( 'Save draft', 'tbt-paraphrase' ),
			'saveChanges'     => __( 'Save changes', 'tbt-paraphrase' ),
			'publish'         => __( 'Approve and publish', 'tbt-paraphrase' ),
			'stateNew'        => __( 'Not saved yet.', 'tbt-paraphrase' ),
			'stateDraft'      => __( 'Draft — students cannot open it yet.', 'tbt-paraphrase' ),
			'stateLive'       => __( 'Published — students with the link can practise.', 'tbt-paraphrase' ),
			'unpublishConfirm' => __( 'Move this exercise back to drafts? Students will no longer be able to open it, and lessons using it will show nothing.', 'tbt-paraphrase' ),
			'confirmDelete'   => __( 'Delete this exercise? Lessons that use its shortcode will show nothing.', 'tbt-paraphrase' ),
			'copied'          => __( 'Copied!', 'tbt-paraphrase' ),
			'staleNonce'      => __( 'Your session has expired. Refresh the page.', 'tbt-paraphrase' ),
			'networkError'    => __( 'Something went wrong. Check your connection and try again.', 'tbt-paraphrase' ),
			// Library filter.
			'itemOne'         => __( 'exercise', 'tbt-paraphrase' ),
			'itemMany'        => __( 'exercises', 'tbt-paraphrase' ),
			/* translators: 1: shown, 2: total, 3: "exercise" or "exercises" */
			'filterShowing'   => __( 'Showing %1$d of %2$d %3$s', 'tbt-paraphrase' ),
		);
	}

	public function render( $atts = array() ) {
		if ( ! TBTPR_Store::can_build() ) {
			return '';
		}
		$atts = shortcode_atts( array( 'hero' => 'no' ), is_array( $atts ) ? $atts : array() );
		$hero = 'yes' === strtolower( trim( (string) $atts['hero'] ) );

		self::enqueue();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view switch.
		$edit_id = isset( $_GET[ TBTPR_Urls::EDIT_PARAM ] ) ? absint( $_GET[ TBTPR_Urls::EDIT_PARAM ] ) : 0;
		$is_new  = isset( $_GET[ TBTPR_Urls::NEW_PARAM ] );
		// phpcs:enable

		ob_start();
		echo '<div class="tbt tbtpr-teacher"><div class="tbtpr-page">';
		if ( $hero ) {
			$this->render_hero( $edit_id > 0 || $is_new );
		}
		if ( $edit_id > 0 || $is_new ) {
			$ex = null;
			if ( $edit_id > 0 ) {
				$ex = TBTPR_Store::get_owned( $edit_id, get_current_user_id() );
				if ( ! $ex ) {
					$this->render_backlink();
					echo '<div class="tbtpr-notice tbtpr-notice--error">' . esc_html__( 'That exercise no longer exists, or it isn\'t yours.', 'tbt-paraphrase' ) . '</div>';
					echo '</div></div>';
					return ob_get_clean();
				}
			}
			$this->render_builder( $ex );
		} else {
			$this->render_library();
		}
		echo '</div></div>';
		return ob_get_clean();
	}

	private function render_hero( $building ) {
		?>
		<header class="tbtpr-hero">
			<div class="tbtpr-hero-content">
				<p class="tbtpr-hero-eyebrow"><?php esc_html_e( 'The Blue Tree Teacher Tools', 'tbt-paraphrase' ); ?></p>
				<h1 class="tbtpr-hero-title"><?php esc_html_e( 'Paraphrase', 'tbt-paraphrase' ); ?></h1>
				<p class="tbtpr-hero-sub">
					<?php if ( $building ) : ?>
						<span><?php esc_html_e( 'Write or generate the pairs, check them, record the audio.', 'tbt-paraphrase' ); ?></span>
						<span><?php esc_html_e( 'Then publish and share the link, or put it in a lesson.', 'tbt-paraphrase' ); ?></span>
					<?php else : ?>
						<span><?php esc_html_e( 'Say the same thing differently, starting from the opening words.', 'tbt-paraphrase' ); ?></span>
						<span><?php esc_html_e( 'Every exercise you have made, ready to share with your students.', 'tbt-paraphrase' ); ?></span>
					<?php endif; ?>
				</p>
			</div>
			<img class="tbtpr-hero-logo" src="https://thebluetree.pl/wp-content/uploads/2020/12/TBT-white-logo.png"
				alt="<?php esc_attr_e( 'The Blue Tree', 'tbt-paraphrase' ); ?>" loading="lazy" decoding="async">
		</header>
		<?php
	}

	private function render_backlink() {
		$url = TBTPR_Urls::library_url();
		if ( '' !== $url ) {
			echo '<a class="tbtpr-backlink" href="' . esc_url( $url ) . '">' . esc_html__( '← Back to your exercises', 'tbt-paraphrase' ) . '</a>';
		}
	}

	/* ------------------------------------------------------------------ *
	 * Library
	 * ------------------------------------------------------------------ */

	private function render_library() {
		$exercises = TBTPR_Store::for_owner( get_current_user_id() );
		$has_items = ! empty( $exercises );
		$drafts    = array_values( array_filter( $exercises, function ( $e ) { return 'draft' === $e['status']; } ) );
		$live      = array_values( array_filter( $exercises, function ( $e ) { return 'published' === $e['status']; } ) );
		$levels    = array_values( array_intersect( TBTPR_Store::LEVELS, array_unique( array_column( $exercises, 'level' ) ) ) );
		?>
		<div class="tbtpr-library" data-role="library">
			<div class="tbtpr-library-head<?php echo $has_items ? ' tbtpr-library-head--filter' : ''; ?>">
				<div class="tbtpr-section-head">
					<h2 class="tbtpr-section-title"><?php esc_html_e( 'Your exercises', 'tbt-paraphrase' ); ?></h2>
					<span class="tbtpr-library-line" aria-hidden="true"></span>
				</div>
				<?php if ( $has_items ) : ?>
					<div class="tbtpr-filter" role="search">
						<div class="tbtpr-filter-search">
							<label class="tbtpr-sr" for="tbtpr-filter-q"><?php esc_html_e( 'Search exercises', 'tbt-paraphrase' ); ?></label>
							<svg class="tbtpr-filter-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false">
								<circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="2.2"/>
								<path d="m20 20-3.6-3.6" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/>
							</svg>
							<input type="search" id="tbtpr-filter-q" class="tbtpr-input" data-role="filter-q"
								placeholder="<?php esc_attr_e( 'Search exercises and sentences', 'tbt-paraphrase' ); ?>"
								autocomplete="off" spellcheck="false">
							<button type="button" class="tbtpr-filter-clear" data-role="filter-clear"
								aria-label="<?php esc_attr_e( 'Clear search', 'tbt-paraphrase' ); ?>" hidden>&times;</button>
						</div>
						<span class="tbtpr-library-line" aria-hidden="true"></span>
						<label class="tbtpr-sr" for="tbtpr-filter-level"><?php esc_html_e( 'Level', 'tbt-paraphrase' ); ?></label>
						<select id="tbtpr-filter-level" class="tbtpr-select tbtpr-filter-class" data-role="filter-level">
							<option value=""><?php esc_html_e( 'All levels', 'tbt-paraphrase' ); ?></option>
							<?php foreach ( $levels as $level ) : ?>
								<option value="<?php echo esc_attr( $level ); ?>"><?php echo esc_html( $level ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<span class="tbtpr-library-line tbtpr-library-line--end" aria-hidden="true"></span>
				<?php endif; ?>
				<a class="tbtpr-btn tbtpr-btn--primary tbtpr-library-cta" href="<?php echo esc_url( TBTPR_Urls::new_url() ); ?>"><?php esc_html_e( 'Create new exercise', 'tbt-paraphrase' ); ?></a>
			</div>

			<p class="tbtpr-filter-summary" data-role="filter-summary" aria-live="polite" hidden>
				<span data-role="filter-summary-text"></span>
				<button type="button" class="tbtpr-filter-link" data-role="filter-reset"><?php esc_html_e( 'Clear filters', 'tbt-paraphrase' ); ?></button>
			</p>

			<div class="tbtpr-notice tbtpr-notice--error" data-role="error" hidden></div>

			<?php if ( '' === TBTPR_Urls::player_page() ) : ?>
				<div class="tbtpr-notice tbtpr-notice--warn">
					<?php esc_html_e( 'No student page is set yet, so exercises have no student link or QR code — only the lesson shortcode. An administrator can choose the page under TBT → Paraphrase.', 'tbt-paraphrase' ); ?>
				</div>
			<?php endif; ?>

			<div class="tbtpr-empty" data-role="library-empty"<?php echo $has_items ? ' hidden' : ''; ?>>
				<p><?php esc_html_e( 'No exercises yet. Create your first one: pick a level and a grammar point, and let the AI write the pairs — or write your own.', 'tbt-paraphrase' ); ?></p>
			</div>

			<?php
			$this->render_group( 'drafts', __( 'Drafts', 'tbt-paraphrase' ), $drafts );
			$this->render_group( 'live', __( 'Published', 'tbt-paraphrase' ), $live );
			?>

			<div class="tbtpr-empty" data-role="filter-empty" hidden>
				<p>
					<?php esc_html_e( 'No exercises match your search.', 'tbt-paraphrase' ); ?>
					<button type="button" class="tbtpr-filter-link" data-role="filter-reset"><?php esc_html_e( 'Clear filters', 'tbt-paraphrase' ); ?></button>
				</p>
			</div>
		</div>

		<div class="tbt tbtpr-modal" data-role="qr-modal" hidden>
			<div class="tbtpr-modal-box" role="dialog" aria-modal="true" aria-labelledby="tbtpr-qr-title">
				<p class="tbtpr-modal-title" id="tbtpr-qr-title" data-role="qr-title"></p>
				<div class="tbtpr-qr" data-role="qr-target"></div>
				<button type="button" class="tbtpr-btn tbtpr-btn--ghost" data-role="qr-close"><?php esc_html_e( 'Close', 'tbt-paraphrase' ); ?></button>
			</div>
		</div>
		<?php
	}

	private function render_group( $key, $title, array $exercises ) {
		if ( ! $exercises ) {
			return;
		}
		$count = count( $exercises );
		?>
		<section class="tbtpr-group" data-role="group" data-group="<?php echo esc_attr( $key ); ?>">
			<div class="tbtpr-group-head">
				<h3 class="tbtpr-group-name"><?php echo esc_html( $title ); ?></h3>
				<span class="tbtpr-group-count" data-role="group-count">
					<?php
					/* translators: %d: number of exercises */
					echo esc_html( sprintf( _n( '%d exercise', '%d exercises', $count, 'tbt-paraphrase' ), $count ) );
					?>
				</span>
				<span class="tbtpr-group-rule" aria-hidden="true"></span>
			</div>
			<?php foreach ( $exercises as $ex ) : ?>
				<?php $this->render_row( $ex ); ?>
			<?php endforeach; ?>
		</section>
		<?php
	}

	/**
	 * One exercise row. Drafts offer Preview, Edit and Delete only: a
	 * student opening a draft's link gets nothing.
	 */
	private function render_row( array $ex ) {
		$is_draft = 'draft' === $ex['status'];
		$url      = TBTPR_Urls::exercise_url( $ex['id'] );
		$count    = count( $ex['rows'] );
		$search   = array( $ex['title'] );
		foreach ( $ex['rows'] as $row ) {
			$search[] = $row['original'];
			$search[] = $row['answer'];
		}
		?>
		<article class="tbtpr-drill<?php echo $is_draft ? ' tbtpr-drill--draft' : ''; ?>" data-id="<?php echo (int) $ex['id']; ?>"
			data-level="<?php echo esc_attr( $ex['level'] ); ?>"
			data-search="<?php echo esc_attr( implode( "\n", $search ) ); ?>">
			<div class="tbtpr-drill-body">
				<h4 class="tbtpr-drill-title"><?php echo esc_html( $ex['title'] ); ?></h4>
				<div class="tbtpr-drill-meta">
					<?php if ( $is_draft ) : ?>
						<span class="tbtpr-chip tbtpr-chip--draft"><?php esc_html_e( 'Draft', 'tbt-paraphrase' ); ?></span>
					<?php endif; ?>
					<span class="tbtpr-chip"><?php echo esc_html( $ex['level'] . ' · ' . $ex['focus'] ); ?></span>
					<span>
						<?php
						/* translators: %d: number of pairs */
						echo esc_html( sprintf( _n( '%d pair', '%d pairs', $count, 'tbt-paraphrase' ), $count ) );
						?>
					</span>
					<span aria-hidden="true">·</span>
					<span><?php echo esc_html( mysql2date( get_option( 'date_format' ), $ex['modified'] ) ); ?></span>
					<?php if ( ! $is_draft ) : ?>
						<span aria-hidden="true">·</span>
						<code class="tbtpr-code"><?php echo esc_html( TBTPR_Urls::shortcode( $ex['id'] ) ); ?></code>
					<?php endif; ?>
				</div>
			</div>
			<div class="tbtpr-drill-actions">
				<?php if ( '' !== $url ) : ?>
					<a class="tbtpr-btn tbtpr-btn--ghost<?php echo $is_draft ? '' : ' tbtpr-btn--fill'; ?>" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener">
						<?php echo $is_draft ? esc_html__( 'Preview', 'tbt-paraphrase' ) : esc_html__( 'Open', 'tbt-paraphrase' ); ?>
					</a>
				<?php endif; ?>
				<a class="tbtpr-btn tbtpr-btn--ghost" href="<?php echo esc_url( TBTPR_Urls::edit_url( $ex['id'] ) ); ?>"><?php esc_html_e( 'Edit', 'tbt-paraphrase' ); ?></a>
				<?php if ( ! $is_draft && '' !== $url ) : ?>
					<button type="button" class="tbtpr-btn tbtpr-btn--ghost" data-role="copy" data-text="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Copy link', 'tbt-paraphrase' ); ?></button>
					<button type="button" class="tbtpr-btn tbtpr-btn--ghost" data-role="qr" data-url="<?php echo esc_url( $url ); ?>" data-title="<?php echo esc_attr( $ex['title'] ); ?>"><?php esc_html_e( 'QR code', 'tbt-paraphrase' ); ?></button>
				<?php endif; ?>
				<button type="button" class="tbtpr-btn tbtpr-btn--ghost tbtpr-btn--danger" data-role="delete"><?php esc_html_e( 'Delete', 'tbt-paraphrase' ); ?></button>
			</div>
		</article>
		<?php
	}

	/* ------------------------------------------------------------------ *
	 * Builder
	 * ------------------------------------------------------------------ */

	/**
	 * Four stages: details, pairs, audio, approve and share. Pair cards are
	 * drawn by teacher.js from the JSON below; everything static is here.
	 *
	 * @param array|null $ex Exercise, or null for a new one.
	 */
	private function render_builder( $ex ) {
		$data   = $ex ? TBTPR_Rest::builder_payload( $ex ) : null;
		$is_new = ! $ex;
		$level  = $ex ? $ex['level'] : 'B1';
		$focus  = $ex ? $ex['focus'] : 'Grammar';
		$levels = array(
			'A1' => __( 'elementary', 'tbt-paraphrase' ),
			'A2' => __( 'pre-intermediate', 'tbt-paraphrase' ),
			'B1' => __( 'intermediate', 'tbt-paraphrase' ),
			'B2' => __( 'upper-intermediate', 'tbt-paraphrase' ),
			'C1' => __( 'advanced', 'tbt-paraphrase' ),
			'C2' => __( 'proficient', 'tbt-paraphrase' ),
		);
		$hub_text  = TBTPR_AI::has_text_key();
		$hub_audio = '' !== TBTPR_AI::audio_key();
		?>
		<?php $this->render_backlink(); ?>

		<div class="tbtpr-builder" data-role="builder">
			<div class="tbtpr-notice tbtpr-notice--error" data-role="error" hidden></div>

			<script type="application/json" data-role="exercise-data"><?php echo wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ); ?></script>

			<section class="tbtpr-stage" data-stage="1">
				<div class="tbtpr-stage-card">
					<div class="tbtpr-stage-head">
						<h2 class="tbtpr-stage-title"><b>1</b> <?php esc_html_e( 'Details', 'tbt-paraphrase' ); ?></h2>
						<p class="tbtpr-stage-sub"><?php esc_html_e( 'Name the exercise and choose its level. Students see both above the pairs.', 'tbt-paraphrase' ); ?></p>
					</div>

					<div class="tbtpr-field">
						<label class="tbtpr-label" for="tbtpr-title"><?php esc_html_e( 'Title', 'tbt-paraphrase' ); ?></label>
						<input type="text" class="tbtpr-input" id="tbtpr-title" maxlength="150" data-role="title"
							placeholder="<?php esc_attr_e( 'e.g. Say it differently · Part 1', 'tbt-paraphrase' ); ?>"
							value="<?php echo esc_attr( $ex ? $ex['title'] : '' ); ?>">
					</div>

					<fieldset class="tbtpr-fieldset">
						<legend class="tbtpr-label"><?php esc_html_e( 'Level', 'tbt-paraphrase' ); ?></legend>
						<div class="tbtpr-tiles tbtpr-tiles--level">
							<?php foreach ( $levels as $code => $name ) : ?>
								<label class="tbtpr-tile">
									<input type="radio" class="tbtpr-tile-input" name="tbtpr-level" value="<?php echo esc_attr( $code ); ?>" <?php checked( $level, $code ); ?>>
									<span class="tbtpr-tile-box">
										<span class="tbtpr-tile-code"><?php echo esc_html( $code ); ?></span>
										<span class="tbtpr-tile-name"><?php echo esc_html( $name ); ?></span>
									</span>
								</label>
							<?php endforeach; ?>
						</div>
					</fieldset>

					<fieldset class="tbtpr-fieldset">
						<legend class="tbtpr-label"><?php esc_html_e( 'Focus', 'tbt-paraphrase' ); ?></legend>
						<div class="tbtpr-tiles tbtpr-tiles--two">
							<?php
							$foci = array(
								'Grammar'    => __( 'structures, tenses, modals', 'tbt-paraphrase' ),
								'Vocabulary' => __( 'words, collocations, phrases', 'tbt-paraphrase' ),
							);
							foreach ( $foci as $code => $name ) :
								?>
								<label class="tbtpr-tile">
									<input type="radio" class="tbtpr-tile-input" name="tbtpr-focus" value="<?php echo esc_attr( $code ); ?>" <?php checked( $focus, $code ); ?>>
									<span class="tbtpr-tile-box">
										<span class="tbtpr-tile-code"><?php echo esc_html( 'Grammar' === $code ? __( 'Grammar', 'tbt-paraphrase' ) : __( 'Vocabulary', 'tbt-paraphrase' ) ); ?></span>
										<span class="tbtpr-tile-name"><?php echo esc_html( $name ); ?></span>
									</span>
								</label>
							<?php endforeach; ?>
						</div>
					</fieldset>
				</div>
			</section>

			<section class="tbtpr-stage" data-stage="2">
				<div class="tbtpr-stage-card">
					<div class="tbtpr-stage-head">
						<h2 class="tbtpr-stage-title"><b>2</b> <?php esc_html_e( 'Pairs', 'tbt-paraphrase' ); ?></h2>
						<p class="tbtpr-stage-sub"><?php esc_html_e( 'Each pair is an original sentence, the opening words of the paraphrase, and the model answer. Let the AI write them, or write your own.', 'tbt-paraphrase' ); ?></p>
					</div>

					<?php if ( ! $hub_text ) : ?>
						<div class="tbtpr-notice tbtpr-notice--warn"><?php esc_html_e( 'AI writing is off: there is no OpenAI key for Paraphrase in TBT → AI Keys yet. You can still write pairs yourself.', 'tbt-paraphrase' ); ?></div>
					<?php endif; ?>

					<fieldset class="tbtpr-modes">
						<legend class="tbtpr-sr"><?php esc_html_e( 'How do you want to add pairs?', 'tbt-paraphrase' ); ?></legend>
						<label class="tbtpr-tile">
							<input type="radio" class="tbtpr-tile-input" name="tbtpr-mode" value="ai" data-role="mode-ai" <?php checked( $is_new ); ?>>
							<span class="tbtpr-tile-box">
								<span class="tbtpr-tile-code"><?php esc_html_e( 'Generate with AI', 'tbt-paraphrase' ); ?></span>
								<span class="tbtpr-tile-name"><?php esc_html_e( 'Choose the context and the grammar or vocabulary. The AI writes the pairs.', 'tbt-paraphrase' ); ?></span>
							</span>
						</label>
						<label class="tbtpr-tile">
							<input type="radio" class="tbtpr-tile-input" name="tbtpr-mode" value="own" data-role="mode-own" <?php checked( ! $is_new ); ?>>
							<span class="tbtpr-tile-box">
								<span class="tbtpr-tile-code"><?php esc_html_e( 'Use my sentences', 'tbt-paraphrase' ); ?></span>
								<span class="tbtpr-tile-name"><?php esc_html_e( 'Paste your originals for the AI to paraphrase, or write whole pairs yourself.', 'tbt-paraphrase' ); ?></span>
							</span>
						</label>
					</fieldset>

					<div class="tbtpr-compose" data-role="compose-ai" <?php echo $is_new ? '' : 'hidden'; ?>>
						<fieldset class="tbtpr-fieldset">
							<legend class="tbtpr-label"><?php esc_html_e( 'How many pairs?', 'tbt-paraphrase' ); ?></legend>
							<div class="tbtpr-tiles tbtpr-tiles--count">
								<?php for ( $n = TBTPR_AI::GENERATE_MIN; $n <= TBTPR_AI::GENERATE_MAX; $n++ ) : ?>
									<label class="tbtpr-tile">
										<input type="radio" class="tbtpr-tile-input" name="tbtpr-count" value="<?php echo (int) $n; ?>" <?php checked( 6, $n ); ?>>
										<span class="tbtpr-tile-box"><span class="tbtpr-tile-code"><?php echo (int) $n; ?></span></span>
									</label>
								<?php endfor; ?>
							</div>
						</fieldset>

						<fieldset class="tbtpr-fieldset">
							<legend class="tbtpr-label"><?php esc_html_e( 'Context', 'tbt-paraphrase' ); ?></legend>
							<div class="tbtpr-tiles tbtpr-tiles--three">
								<?php
								$contexts = array(
									'General'  => __( 'everyday situations', 'tbt-paraphrase' ),
									'Business' => __( 'work and the office', 'tbt-paraphrase' ),
									'Mixed'    => __( 'half and half, in turn', 'tbt-paraphrase' ),
								);
								foreach ( $contexts as $code => $name ) :
									?>
									<label class="tbtpr-tile">
										<input type="radio" class="tbtpr-tile-input" name="tbtpr-context" value="<?php echo esc_attr( $code ); ?>" <?php checked( 'General', $code ); ?>>
										<span class="tbtpr-tile-box">
											<span class="tbtpr-tile-code"><?php echo esc_html( $code ); ?></span>
											<span class="tbtpr-tile-name"><?php echo esc_html( $name ); ?></span>
										</span>
									</label>
								<?php endforeach; ?>
							</div>
						</fieldset>

						<div class="tbtpr-field">
							<label class="tbtpr-label" for="tbtpr-topic"><?php esc_html_e( 'What to practise', 'tbt-paraphrase' ); ?> <span class="tbtpr-optional"><?php esc_html_e( 'optional', 'tbt-paraphrase' ); ?></span></label>
							<input type="text" class="tbtpr-input" id="tbtpr-topic" maxlength="300" data-role="topic"
								placeholder="<?php esc_attr_e( 'e.g. giving advice with had better, should and If I were you', 'tbt-paraphrase' ); ?>"
								value="<?php echo esc_attr( $ex ? $ex['topic'] : '' ); ?>">
						</div>

						<div class="tbtpr-gen-row">
							<button type="button" class="tbtpr-btn tbtpr-btn--primary" data-role="generate" <?php disabled( ! $hub_text ); ?>><?php esc_html_e( 'Generate pairs', 'tbt-paraphrase' ); ?></button>
							<p class="tbtpr-help" data-role="gen-status" role="status" aria-live="polite"><?php esc_html_e( 'New pairs are added to the list below. Check each one before you publish.', 'tbt-paraphrase' ); ?></p>
						</div>
					</div>

					<div class="tbtpr-compose" data-role="compose-own" <?php echo $is_new ? 'hidden' : ''; ?>>
						<details class="tbtpr-paste" data-role="paste-box" <?php echo $hub_text ? '' : 'hidden'; ?>>
							<summary><?php esc_html_e( 'Paste your own sentences for the AI to paraphrase', 'tbt-paraphrase' ); ?></summary>
							<textarea class="tbtpr-textarea" data-role="paste" rows="6"
								placeholder="<?php echo esc_attr( sprintf( /* translators: %d: maximum sentences */ __( "One original sentence per line, up to %d.\nThe AI writes the opening words and the model answer.", 'tbt-paraphrase' ), TBTPR_AI::GENERATE_MAX ) ); ?>"></textarea>
							<button type="button" class="tbtpr-btn tbtpr-btn--soft" data-role="paste-add"><?php esc_html_e( 'Write the paraphrases', 'tbt-paraphrase' ); ?></button>
							<p class="tbtpr-help" data-role="paste-status" role="status" aria-live="polite"></p>
						</details>
						<p class="tbtpr-help tbtpr-compose-help"><?php esc_html_e( 'Or add pairs one by one below and write all three parts yourself.', 'tbt-paraphrase' ); ?></p>
					</div>

					<div class="tbtpr-list-head">
						<h3 class="tbtpr-list-title"><?php esc_html_e( 'Your pairs', 'tbt-paraphrase' ); ?></h3>
						<span class="tbtpr-list-count" data-role="list-count"></span>
						<span class="tbtpr-list-rule" aria-hidden="true"></span>
					</div>
					<ol class="tbtpr-items" data-role="items"></ol>
					<div class="tbtpr-list-empty" data-role="list-empty" hidden><?php esc_html_e( 'No pairs yet. Generate some above, or add your own.', 'tbt-paraphrase' ); ?></div>
					<div class="tbtpr-list-tools">
						<button type="button" class="tbtpr-btn tbtpr-btn--ghost" data-role="add"><?php esc_html_e( '+ Add a pair', 'tbt-paraphrase' ); ?></button>
						<button type="button" class="tbtpr-linkbtn" data-role="remove-all" hidden><?php esc_html_e( 'Remove all', 'tbt-paraphrase' ); ?></button>
					</div>
				</div>
			</section>

			<section class="tbtpr-stage" data-stage="3" data-role="stage-audio">
				<div class="tbtpr-stage-card">
					<div class="tbtpr-stage-head">
						<h2 class="tbtpr-stage-title"><b>3</b> <?php esc_html_e( 'Audio', 'tbt-paraphrase' ); ?></h2>
						<p class="tbtpr-stage-sub"><?php esc_html_e( 'Record both sentences of each pair, so students can listen and repeat. A pair is recorded once; only new or changed pairs use ElevenLabs credits.', 'tbt-paraphrase' ); ?></p>
					</div>

					<?php if ( ! $hub_audio ) : ?>
						<div class="tbtpr-notice tbtpr-notice--warn"><?php esc_html_e( 'Recording is off: there is no ElevenLabs key for Paraphrase in TBT → AI Keys yet. Students will see text only.', 'tbt-paraphrase' ); ?></div>
					<?php endif; ?>

					<p class="tbtpr-stage-wait" data-role="audio-wait"><?php esc_html_e( 'Your pairs appear here once you have some in Stage 2.', 'tbt-paraphrase' ); ?></p>
					<ol class="tbtpr-arows" data-role="arows"></ol>

					<div class="tbtpr-translate-bar" data-role="record-bar" hidden>
						<button type="button" class="tbtpr-btn tbtpr-btn--primary" data-role="record" <?php disabled( ! $hub_audio ); ?>><?php esc_html_e( 'Record audio', 'tbt-paraphrase' ); ?></button>
						<p class="tbtpr-help" data-role="record-status" role="status" aria-live="polite"></p>
					</div>
				</div>
			</section>

			<section class="tbtpr-stage" data-stage="4">
				<div class="tbtpr-stage-card">
					<div class="tbtpr-stage-head">
						<h2 class="tbtpr-stage-title"><b>4</b> <?php esc_html_e( 'Approve and share', 'tbt-paraphrase' ); ?></h2>
						<p class="tbtpr-stage-sub" data-role="state-line"></p>
					</div>

					<ul class="tbtpr-warnings" data-role="warnings" hidden></ul>

					<div class="tbtpr-save-row">
						<button type="button" class="tbtpr-btn tbtpr-btn--ghost" data-role="save"><?php esc_html_e( 'Save draft', 'tbt-paraphrase' ); ?></button>
						<a class="tbtpr-btn tbtpr-btn--ghost" data-role="preview" href="#" target="_blank" rel="noopener" hidden><?php esc_html_e( 'Preview as a student', 'tbt-paraphrase' ); ?></a>
						<button type="button" class="tbtpr-btn tbtpr-btn--primary" data-role="publish"><?php esc_html_e( 'Approve and publish', 'tbt-paraphrase' ); ?></button>
						<button type="button" class="tbtpr-linkbtn" data-role="unpublish" hidden><?php esc_html_e( 'Back to draft', 'tbt-paraphrase' ); ?></button>
					</div>
					<p class="tbtpr-saved-msg" data-role="saved-msg" role="status" aria-live="polite"></p>

					<div class="tbtpr-share" data-role="share" hidden>
						<figure class="tbtpr-qr" data-role="share-qr"></figure>
						<div class="tbtpr-share-body">
							<div data-role="share-link">
								<label class="tbtpr-label" for="tbtpr-share-url"><?php esc_html_e( 'Student link', 'tbt-paraphrase' ); ?></label>
								<div class="tbtpr-linkrow">
									<input type="text" class="tbtpr-input tbtpr-input--mono" id="tbtpr-share-url" data-role="share-url" readonly>
									<button type="button" class="tbtpr-btn tbtpr-btn--ghost" data-role="share-copy"><?php esc_html_e( 'Copy link', 'tbt-paraphrase' ); ?></button>
									<a class="tbtpr-btn tbtpr-btn--ghost tbtpr-btn--fill" data-role="share-open" href="#" target="_blank" rel="noopener"><?php esc_html_e( 'Open', 'tbt-paraphrase' ); ?></a>
								</div>
								<p class="tbtpr-help"><?php esc_html_e( 'Students must be logged in to TBT to open it. The link stays the same when you edit the exercise later.', 'tbt-paraphrase' ); ?></p>
							</div>
							<div class="tbtpr-lesson-field">
								<label class="tbtpr-label" for="tbtpr-share-code"><?php esc_html_e( 'Put it in a lesson', 'tbt-paraphrase' ); ?></label>
								<div class="tbtpr-linkrow">
									<input type="text" class="tbtpr-input tbtpr-input--mono" id="tbtpr-share-code" data-role="share-code" readonly>
									<button type="button" class="tbtpr-btn tbtpr-btn--ghost" data-role="code-copy"><?php esc_html_e( 'Copy shortcode', 'tbt-paraphrase' ); ?></button>
								</div>
								<p class="tbtpr-help"><?php esc_html_e( 'Paste it into any page or post, such as a lesson in Divi, and the exercise appears there.', 'tbt-paraphrase' ); ?></p>
							</div>
						</div>
					</div>
				</div>
			</section>
			<div class="tbtpr-another-row" data-role="another-row" hidden>
				<a class="tbtpr-btn tbtpr-btn--primary" href="<?php echo esc_url( TBTPR_Urls::new_url() ); ?>"><?php esc_html_e( 'Create another exercise', 'tbt-paraphrase' ); ?></a>
			</div>
		</div>
		<?php
	}
}
