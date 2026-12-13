<?php
/**
 * Plugin Name:       TBT Paraphrase
 * Description:       Sentence transformations for speaking practice. The teacher writes or generates pairs (original sentence → opening words → model answer) on a front-end page, records both sentences with ElevenLabs, and shares the exercise by link, QR code or lesson shortcode.
 * Version:           2.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            The Blue Tree
 * License:           GPL-2.0-or-later
 * Text Domain:       tbt-paraphrase
 */

defined( 'ABSPATH' ) || exit;

define( 'TBTP_VERSION', '2.0.0' );
define( 'TBTP_FILE', __FILE__ );
define( 'TBTP_DIR', plugin_dir_path( __FILE__ ) );
define( 'TBTP_URL', plugin_dir_url( __FILE__ ) );

/** Hub AI Keys slot, for both the OpenAI and the ElevenLabs key. */
define( 'TBTP_AI_SLOT', 'paraphrase' );

require_once TBTP_DIR . 'includes/class-tbtp-store.php';
require_once TBTP_DIR . 'includes/class-tbtp-urls.php';
require_once TBTP_DIR . 'includes/class-tbtp-ai.php';
require_once TBTP_DIR . 'includes/class-tbtp-rest.php';
require_once TBTP_DIR . 'includes/class-tbtp-teacher.php';
require_once TBTP_DIR . 'includes/class-tbtp-player.php';
require_once TBTP_DIR . 'includes/class-tbtp-settings.php';

add_action( 'init', array( 'TBTP_Store', 'register_type' ) );

add_filter(
	'tbt_hub_items',
	function ( $items ) {
		$items[] = array(
			'slug'        => TBTP_Settings::SLUG,
			'title'       => 'TBT Paraphrase',
			'description' => 'Sentence transformations: say it differently from the opening words, then listen and repeat.',
			'capability'  => 'manage_options',
		);
		return $items;
	}
);

add_action(
	'plugins_loaded',
	function () {
		new TBTP_Rest();
		new TBTP_Teacher();
		new TBTP_Player();
		if ( is_admin() ) {
			new TBTP_Settings();
		}
	}
);
