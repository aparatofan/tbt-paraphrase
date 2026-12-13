<?php
/**
 * Plugin Name:       TBT Paraphrase
 * Description:       Sentence transformations for speaking practice. The teacher writes or generates pairs (original sentence → opening words → model answer) on a front-end page, records both sentences with ElevenLabs, and shares the exercise by link, QR code or lesson shortcode.
 * Version:           2.0.3
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            The Blue Tree
 * License:           GPL-2.0-or-later
 * Text Domain:       tbt-paraphrase
 */

defined( 'ABSPATH' ) || exit;

define( 'TBTPR_VERSION', '2.0.3' );
define( 'TBTPR_FILE', __FILE__ );
define( 'TBTPR_DIR', plugin_dir_path( __FILE__ ) );
define( 'TBTPR_URL', plugin_dir_url( __FILE__ ) );

/** Hub AI Keys slot, for both the OpenAI and the ElevenLabs key. */
define( 'TBTPR_AI_SLOT', 'paraphrase' );

require_once TBTPR_DIR . 'includes/class-tbtpr-store.php';
require_once TBTPR_DIR . 'includes/class-tbtpr-urls.php';
require_once TBTPR_DIR . 'includes/class-tbtpr-ai.php';
require_once TBTPR_DIR . 'includes/class-tbtpr-rest.php';
require_once TBTPR_DIR . 'includes/class-tbtpr-teacher.php';
require_once TBTPR_DIR . 'includes/class-tbtpr-player.php';
require_once TBTPR_DIR . 'includes/class-tbtpr-settings.php';

add_action( 'init', array( 'TBTPR_Store', 'register_type' ) );

add_filter(
	'tbt_hub_items',
	function ( $items ) {
		$items[] = array(
			'slug'        => TBTPR_Settings::SLUG,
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
		new TBTPR_Rest();
		new TBTPR_Teacher();
		new TBTPR_Player();
		if ( is_admin() ) {
			new TBTPR_Settings();
		}
	}
);
