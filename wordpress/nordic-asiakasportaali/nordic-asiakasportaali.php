<?php
/**
 * Plugin Name:       Nordic Asiakasportaali
 * Description:       Asiakasportaali "Oma kohde" ja Nordicin myynnin ja projektien hallinta (CRM): asiakkaat, kohteet, myyntiputki, tehtävät ja käyttöoikeudet. Vaihe 1.
 * Version:           0.17.0
 * Author:            Nordic Ikkunat & Ovet Oy
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * License:           GPL-2.0-or-later
 * Text Domain:       nordic-asiakasportaali
 */

defined( 'ABSPATH' ) || exit;

define( 'NAP_VERSION', '0.17.0' );
define( 'NAP_DB_VERSION', '12' ); // 12: kohteen merkintä "asiakas ei ostanut" (sarake lost)
define( 'NAP_FILE', __FILE__ );
define( 'NAP_DIR', __DIR__ );
define( 'NAP_URL', plugin_dir_url( __FILE__ ) );

require_once NAP_DIR . '/includes/db.php';
require_once NAP_DIR . '/includes/roles.php';
require_once NAP_DIR . '/includes/settings.php';
require_once NAP_DIR . '/includes/mail.php';
require_once NAP_DIR . '/includes/customer-auth.php';
require_once NAP_DIR . '/includes/twofa.php';
require_once NAP_DIR . '/includes/staff-login.php';
require_once NAP_DIR . '/includes/intake.php';
require_once NAP_DIR . '/includes/huolto-form.php';
require_once NAP_DIR . '/includes/automation.php';
require_once NAP_DIR . '/includes/offer.php';
require_once NAP_DIR . '/includes/accept-code.php';
require_once NAP_DIR . '/includes/inbox.php';
require_once NAP_DIR . '/includes/visits.php';
require_once NAP_DIR . '/includes/followup.php';
require_once NAP_DIR . '/includes/calendar-feed.php';
require_once NAP_DIR . '/includes/staff.php';
require_once NAP_DIR . '/includes/rest.php';
require_once NAP_DIR . '/includes/routes.php';

register_activation_hook( __FILE__, function () {
	nap_install_db();
	nap_install_roles();
	nap_add_rewrites();
	flush_rewrite_rules();
} );

register_deactivation_hook( __FILE__, function () {
	wp_clear_scheduled_hook( 'nap_hourly' );
	wp_clear_scheduled_hook( 'nap_inbox_cron' );
	flush_rewrite_rules();
} );

/* Tietokanta päivitetään automaattisesti, kun lisäosan versio vaihtuu. */
add_action( 'plugins_loaded', function () {
	if ( get_option( 'nap_db_version' ) !== NAP_DB_VERSION ) {
		if ( (int) get_option( 'nap_db_version' ) < 10 ) { // yksinkertainen kulku: asiakkaalle vain kiitos, käyntien ja tarjouksen viestit
			$s = get_option( 'nap_settings' );
			if ( is_array( $s ) ) {
				$s['notify_stage'] = 0;
				update_option( 'nap_settings', $s );
			}
		}
		if ( (int) get_option( 'nap_db_version' ) < 7 ) { // kirjautuminen käyttäjänimellä ja salasanalla: sähköpostikoodi pois
			$s = get_option( 'nap_settings' );
			if ( is_array( $s ) ) {
				$s['twofa'] = 0;
				update_option( 'nap_settings', $s );
			}
		}
		if ( (int) get_option( 'nap_db_version' ) < 6 ) { // tarjoukset voimassa 14 pv (aiempi oletus 30)
			$s = get_option( 'nap_settings' );
			if ( is_array( $s ) && isset( $s['offer_days'] ) && 30 === (int) $s['offer_days'] ) {
				$s['offer_days'] = 14;
				update_option( 'nap_settings', $s );
			}
		}
		nap_install_db();
		nap_install_roles();
		update_option( 'nap_flush_rewrites', 1, false );
	}
	if ( get_option( 'nap_rw_version' ) !== NAP_VERSION ) { // uudet osoitteet (esim. /crm/sw.js)
		update_option( 'nap_rw_version', NAP_VERSION, false );
		update_option( 'nap_flush_rewrites', 1, false );
	}
} );
add_action( 'init', function () {
	if ( get_option( 'nap_flush_rewrites' ) ) {
		delete_option( 'nap_flush_rewrites' );
		flush_rewrite_rules();
	}
}, 99 );
