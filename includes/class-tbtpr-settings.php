<?php
/**
 * wp-admin: TBT → Paraphrase. Settings only, plus a read-only list of every
 * teacher's exercises. Making and editing happens on the teacher page.
 */

defined( 'ABSPATH' ) || exit;

class TBTPR_Settings {

	const SLUG  = 'tbt-paraphrase';
	const GROUP = 'tbtpr_settings';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ), 20 );
		add_action( 'admin_init', array( $this, 'register' ) );
	}

	public function menu() {
		add_submenu_page(
			defined( 'TBT_HUB_SLUG' ) ? TBT_HUB_SLUG : 'tools.php',
			__( 'TBT Paraphrase', 'tbt-paraphrase' ),
			__( 'Paraphrase', 'tbt-paraphrase' ),
			TBTPR_Store::admin_capability(),
			self::SLUG,
			array( $this, 'render' )
		);
	}

	public function register() {
		register_setting( self::GROUP, 'tbtpr_builder_page_id', array( 'type' => 'integer', 'sanitize_callback' => 'absint', 'default' => 0 ) );
		register_setting( self::GROUP, 'tbtpr_player_page_id', array( 'type' => 'integer', 'sanitize_callback' => 'absint', 'default' => 0 ) );
		register_setting( self::GROUP, 'tbtpr_voices', array( 'type' => 'array', 'sanitize_callback' => array( $this, 'clean_voices' ), 'default' => array() ) );
	}

	/**
	 * Three different, well-formed voice IDs, or the current ones are kept.
	 */
	public function clean_voices( $value ) {
		$ids = array_map( 'trim', array_map( 'strval', array_slice( (array) $value, 0, 3 ) ) );
		$ok  = 3 === count( $ids ) && 3 === count( array_unique( $ids ) );
		foreach ( $ids as $id ) {
			$ok = $ok && preg_match( '/^[A-Za-z0-9_-]{8,64}$/D', $id );
		}
		if ( ! $ok ) {
			add_settings_error( 'tbtpr_voices', 'tbtpr_voices', __( 'Voices need three different ElevenLabs voice IDs. The previous voices were kept.', 'tbt-paraphrase' ) );
			return TBTPR_AI::voices();
		}
		return $ids;
	}

	private function page_row( $option, $label, $help ) {
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $option ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<?php
				wp_dropdown_pages(
					array(
						'name'              => esc_attr( $option ),
						'id'                => esc_attr( $option ),
						'selected'          => (int) get_option( $option, 0 ),
						'show_option_none'  => esc_html__( '— Select a page —', 'tbt-paraphrase' ),
						'option_none_value' => 0,
					)
				);
				?>
				<p class="description"><?php echo wp_kses( $help, array( 'code' => array() ) ); ?></p>
			</td>
		</tr>
		<?php
	}

	public function render() {
		$keys_url  = admin_url( 'admin.php?page=tbt-hub-ai-keys' );
		$text_ok   = TBTPR_AI::has_text_key();
		$audio_ok  = '' !== TBTPR_AI::audio_key();
		$teacher   = TBTPR_Urls::library_url();
		$voices    = TBTPR_AI::voices();
		$exercises = TBTPR_Store::all();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'TBT Paraphrase', 'tbt-paraphrase' ); ?></h1>

			<?php if ( '' !== $teacher ) : ?>
				<p><?php esc_html_e( 'Teachers make and edit exercises on the teacher page:', 'tbt-paraphrase' ); ?> <a href="<?php echo esc_url( $teacher ); ?>"><?php echo esc_html( $teacher ); ?></a></p>
			<?php endif; ?>

			<h2 class="title"><?php esc_html_e( 'AI keys', 'tbt-paraphrase' ); ?></h2>
			<table class="widefat striped" style="max-width:720px">
				<tbody>
					<tr>
						<td><?php esc_html_e( 'OpenAI — writing pairs', 'tbt-paraphrase' ); ?></td>
						<td><?php echo $text_ok ? '<span style="color:#2E7D4F">✓ ' . esc_html__( 'Key set', 'tbt-paraphrase' ) . '</span>' : '<strong style="color:#660000">' . esc_html__( 'No key', 'tbt-paraphrase' ) . '</strong>'; ?></td>
					</tr>
					<tr>
						<td><?php esc_html_e( 'ElevenLabs — recording audio', 'tbt-paraphrase' ); ?></td>
						<td><?php echo $audio_ok ? '<span style="color:#2E7D4F">✓ ' . esc_html__( 'Key set', 'tbt-paraphrase' ) . '</span>' : '<strong style="color:#660000">' . esc_html__( 'No key', 'tbt-paraphrase' ) . '</strong>'; ?></td>
					</tr>
				</tbody>
			</table>
			<p class="description">
				<?php
				if ( TBTPR_AI::hub_ready() ) {
					printf(
						/* translators: %s: link to TBT → AI Keys */
						esc_html__( 'Both keys and the OpenAI model are set in %s, in the Paraphrase rows. Spend shows there too.', 'tbt-paraphrase' ),
						'<a href="' . esc_url( $keys_url ) . '">TBT → AI Keys</a>'
					);
				} else {
					esc_html_e( 'TBT Hub 1.10.0 or newer is needed for the keys. Without it, teachers can still write pairs by hand.', 'tbt-paraphrase' );
				}
				?>
			</p>

			<form method="post" action="options.php">
				<?php settings_fields( self::GROUP ); ?>
				<h2 class="title"><?php esc_html_e( 'Pages', 'tbt-paraphrase' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					$this->page_row( 'tbtpr_builder_page_id', __( 'Teacher page', 'tbt-paraphrase' ), __( 'The page with <code>[tbt_paraphrase_generator]</code>. Leave empty to use whichever page holds the shortcode.', 'tbt-paraphrase' ) );
					$this->page_row( 'tbtpr_player_page_id', __( 'Student page', 'tbt-paraphrase' ), __( 'A page with just <code>[tbt_paraphrase]</code> (no id). Student links and QR codes open exercises there.', 'tbt-paraphrase' ) );
					?>
				</table>

				<h2 class="title"><?php esc_html_e( 'Voices', 'tbt-paraphrase' ); ?></h2>
				<p><?php esc_html_e( 'Three ElevenLabs voice IDs, used in turn: pair 1 voice 1, pair 2 voice 2, pair 3 voice 3, pair 4 voice 1 again. Changing a voice means its pairs must be recorded again.', 'tbt-paraphrase' ); ?></p>
				<table class="form-table" role="presentation">
					<?php for ( $i = 0; $i < 3; $i++ ) : ?>
						<tr>
							<th scope="row"><label for="tbtpr_voice_<?php echo (int) $i; ?>"><?php echo esc_html( sprintf( /* translators: %d: voice number */ __( 'Voice %d', 'tbt-paraphrase' ), $i + 1 ) ); ?></label></th>
							<td><input type="text" class="regular-text code" id="tbtpr_voice_<?php echo (int) $i; ?>" name="tbtpr_voices[]" value="<?php echo esc_attr( $voices[ $i ] ); ?>"></td>
						</tr>
					<?php endfor; ?>
				</table>
				<?php submit_button(); ?>
			</form>

			<h2 class="title"><?php esc_html_e( 'All exercises', 'tbt-paraphrase' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Every teacher\'s exercises, for reference. Each teacher edits their own on the teacher page.', 'tbt-paraphrase' ); ?></p>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Title', 'tbt-paraphrase' ); ?></th>
						<th><?php esc_html_e( 'Teacher', 'tbt-paraphrase' ); ?></th>
						<th><?php esc_html_e( 'Status', 'tbt-paraphrase' ); ?></th>
						<th><?php esc_html_e( 'Level', 'tbt-paraphrase' ); ?></th>
						<th><?php esc_html_e( 'Pairs', 'tbt-paraphrase' ); ?></th>
						<th><?php esc_html_e( 'Lesson shortcode', 'tbt-paraphrase' ); ?></th>
						<th><?php esc_html_e( 'Updated', 'tbt-paraphrase' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( ! $exercises ) : ?>
						<tr><td colspan="7"><?php esc_html_e( 'No exercises yet.', 'tbt-paraphrase' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $exercises as $ex ) : ?>
						<?php $user = get_userdata( $ex['author'] ); ?>
						<tr>
							<td><strong><?php echo esc_html( $ex['title'] ); ?></strong></td>
							<td><?php echo esc_html( $user ? $user->display_name : '—' ); ?></td>
							<td><?php echo 'published' === $ex['status'] ? esc_html__( 'Published', 'tbt-paraphrase' ) : esc_html__( 'Draft', 'tbt-paraphrase' ); ?></td>
							<td><?php echo esc_html( $ex['level'] ); ?></td>
							<td><?php echo (int) count( $ex['rows'] ); ?></td>
							<td><code><?php echo esc_html( TBTPR_Urls::shortcode( $ex['id'] ) ); ?></code></td>
							<td><?php echo esc_html( mysql2date( get_option( 'date_format' ), $ex['modified'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
