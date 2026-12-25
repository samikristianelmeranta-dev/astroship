<?php
/**
 * Plugin Name:       Kipsa Varasto
 * Description:       Piikkiön Kipsan varastokirjanpito: kassan myyntiraporttien tuonti, saapuneet, hävikki, inventaario ja raportit. Upota sivulle lyhytkoodilla [kipsa_varasto] tai käytä hallintapaneelin Varasto-valikosta.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Piikkiön Kipsa, Since 1981 Oy
 * License:           GPL-2.0-or-later
 * Text Domain:       kipsa-varasto
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'KIPSA_VARASTO_VERSION', '1.0.0' );
define( 'KIPSA_VARASTO_REV', 'kipsa_varasto_rev' );

/** Tallennettavat kokoelmat. Jokainen on oma rivinsä wp_options-taulussa (ei autoload). */
function kipsa_varasto_keys() {
	return array( 'products', 'links', 'movements', 'imports', 'settings' );
}

/**
 * Käyttöoikeus, joka vaaditaan varaston käyttöön.
 * Oletus: päätoimittajat ja ylläpitäjät. Muuta suodattimella kipsa_varasto_capability.
 */
function kipsa_varasto_capability() {
	return apply_filters( 'kipsa_varasto_capability', 'edit_others_posts' );
}

function kipsa_varasto_can() {
	return is_user_logged_in() && current_user_can( kipsa_varasto_capability() );
}

function kipsa_varasto_read( $key ) {
	$raw  = get_option( 'kipsa_varasto_' . $key, '' );
	$data = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : null;
	return is_array( $data ) ? $data : array();
}

function kipsa_varasto_write( $key, $data ) {
	update_option( 'kipsa_varasto_' . $key, wp_json_encode( $data ), false );
}

function kipsa_varasto_rev() {
	return (int) get_option( KIPSA_VARASTO_REV, 0 );
}

// ---------- REST-rajapinta ----------

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'kipsa-varasto/v1',
			'/state',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => 'kipsa_varasto_rest_get',
					'permission_callback' => 'kipsa_varasto_can',
				),
				array(
					'methods'             => 'POST',
					'callback'            => 'kipsa_varasto_rest_post',
					'permission_callback' => 'kipsa_varasto_can',
				),
			)
		);
	}
);

function kipsa_varasto_rest_get() {
	$data = array();
	foreach ( kipsa_varasto_keys() as $key ) {
		$data[ $key ] = kipsa_varasto_read( $key );
	}
	if ( empty( $data['settings'] ) ) {
		$data['settings'] = new stdClass();
	}
	$response = rest_ensure_response(
		array(
			'rev'  => kipsa_varasto_rev(),
			'data' => $data,
		)
	);
	$response->header( 'Cache-Control', 'no-store' );
	return $response;
}

function kipsa_varasto_rest_post( WP_REST_Request $request ) {
	global $wpdb;

	$params = $request->get_json_params();
	if ( ! is_array( $params ) || ! isset( $params['rev'], $params['data'] ) || ! is_array( $params['data'] ) ) {
		return new WP_Error( 'kipsa_varasto_bad_request', 'Virheellinen pyyntö.', array( 'status' => 400 ) );
	}
	foreach ( $params['data'] as $key => $value ) {
		if ( ! in_array( $key, kipsa_varasto_keys(), true ) || ! is_array( $value ) ) {
			return new WP_Error( 'kipsa_varasto_bad_request', 'Virheellinen pyyntö.', array( 'status' => 400 ) );
		}
	}

	// Versionumero estää kahta laitetta kirjoittamasta toistensa päälle:
	// tallennus onnistuu vain, jos selaimella on uusin versio.
	$rev = (int) $params['rev'];
	add_option( KIPSA_VARASTO_REV, '0', '', false );
	$won = $wpdb->query(
		$wpdb->prepare(
			"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
			(string) ( $rev + 1 ),
			KIPSA_VARASTO_REV,
			(string) $rev
		)
	);
	wp_cache_delete( KIPSA_VARASTO_REV, 'options' );
	if ( ! $won ) {
		return new WP_Error( 'kipsa_varasto_conflict', 'Tiedot ovat muuttuneet toisella laitteella.', array( 'status' => 409 ) );
	}

	foreach ( $params['data'] as $key => $value ) {
		if ( 'movements' === $key ) {
			// Tapahtumista lähetetään vain lisäykset ja poistot.
			$remove = array_flip( array_map( 'strval', isset( $value['remove'] ) && is_array( $value['remove'] ) ? $value['remove'] : array() ) );
			$add    = isset( $value['add'] ) && is_array( $value['add'] ) ? $value['add'] : array();
			$rows   = kipsa_varasto_read( 'movements' );
			if ( $remove ) {
				$rows = array_values(
					array_filter(
						$rows,
						function ( $m ) use ( $remove ) {
							return ! isset( $m['id'] ) || ! isset( $remove[ $m['id'] ] );
						}
					)
				);
			}
			foreach ( $add as $m ) {
				if ( is_array( $m ) && isset( $m['id'] ) ) {
					$rows[] = $m;
				}
			}
			kipsa_varasto_write( 'movements', $rows );
		} else {
			kipsa_varasto_write( $key, $value );
		}
	}

	return rest_ensure_response( array( 'rev' => $rev + 1 ) );
}

// ---------- Sovelluksen lataus ----------

function kipsa_varasto_enqueue() {
	$base = plugin_dir_url( __FILE__ ) . 'assets/';
	wp_enqueue_script( 'kipsa-varasto', $base . 'app.js', array(), KIPSA_VARASTO_VERSION, true );
	wp_localize_script(
		'kipsa-varasto',
		'KipsaVarasto',
		array(
			'restUrl' => esc_url_raw( rest_url( 'kipsa-varasto/v1/state' ) ),
			'nonce'   => wp_create_nonce( 'wp_rest' ),
			'cssUrl'  => $base . 'app.css?ver=' . KIPSA_VARASTO_VERSION,
		)
	);
}

/** Lyhytkoodi [kipsa_varasto] */
function kipsa_varasto_shortcode() {
	if ( ! is_user_logged_in() ) {
		return '<p class="kipsa-varasto-login">Varastokirjanpito vaatii kirjautumisen. <a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">Kirjaudu sisään</a></p>';
	}
	if ( ! kipsa_varasto_can() ) {
		return '<p class="kipsa-varasto-login">Käyttäjätunnuksellasi ei ole oikeutta varastokirjanpitoon.</p>';
	}
	kipsa_varasto_enqueue();
	return '<div id="kipsa-varasto-app"></div>';
}
add_shortcode( 'kipsa_varasto', 'kipsa_varasto_shortcode' );

/** Hallintapaneelin valikko */
add_action(
	'admin_menu',
	function () {
		add_menu_page(
			'Varasto',
			'Varasto',
			kipsa_varasto_capability(),
			'kipsa-varasto',
			function () {
				kipsa_varasto_enqueue();
				echo '<div class="wrap"><div id="kipsa-varasto-app"></div></div>';
			},
			'dashicons-archive',
			26
		);
	}
);
