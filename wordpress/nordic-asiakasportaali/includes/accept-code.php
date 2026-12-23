<?php
/**
 * Kaupan vahvistus sähköpostikoodilla: asiakas hyväksyy tarjouksen syöttämällä sähköpostiinsa tulevan
 * 6-numeroisen kertakoodin. Hyväksynnästä tallentuu todiste (nimi, sähköposti, aika, IP-osoite, selain,
 * tarjouksen versio ja PDF:n tiiviste). Ei ole vahva sähköinen tunnistautuminen, mutta osoittaa, että
 * hyväksyjällä oli pääsy asiakkaan sähköpostiin.
 *  - koodi voimassa 15 minuuttia, enintään 5 yritystä, enintään 5 koodia tunnissa per tarjous
 *  - koodista tallennetaan vain tiiviste
 *  - asiakkaalla ei sähköpostia tai asetus pois päältä → hyväksyntä toimii kuten ennen (rasti + painike)
 */

defined( 'ABSPATH' ) || exit;

const NAP_CODE_MINUTES = 15;

function nap_accept_code_required( $c ) {
	return ! empty( nap_settings()['accept_code'] ) && is_email( $c['email'] );
}

function nap_accept_code_key( $p ) {
	return 'nap_ac_' . (int) $p['id'];
}

function nap_accept_code_hash( $p, $code ) {
	return hash_hmac( 'sha256', (int) $p['id'] . '|' . $code, wp_salt( 'auth' ) . 'nap_ac' );
}

/** Odottava koodi (voimassa ja tälle tarjousversiolle) tai null. */
function nap_accept_code_pending( $p ) {
	$st    = get_transient( nap_accept_code_key( $p ) );
	$offer = nap_get_offer( $p );
	if ( ! is_array( $st ) || empty( $st['exp'] ) || $st['exp'] < time() || ! $offer || (int) $st['version'] !== (int) $offer['version'] ) {
		return null;
	}
	return $st;
}

/** m•••@gmail.com */
function nap_mask_email( $email ) {
	$parts = explode( '@', (string) $email, 2 );
	if ( 2 !== count( $parts ) ) {
		return '';
	}
	return mb_substr( $parts[0], 0, 1 ) . str_repeat( '•', max( 2, min( 6, mb_strlen( $parts[0] ) - 1 ) ) ) . '@' . $parts[1];
}

/**
 * Lähettää koodin. Palauttaa viestikoodin: koodi | koodiraja | koodiposti.
 */
function nap_accept_code_send( $c, $p, $name ) {
	$rl = 'nap_acn_' . (int) $p['id'];
	$n  = (int) get_transient( $rl );
	if ( $n >= 5 ) {
		return 'koodiraja';
	}
	set_transient( $rl, $n + 1, HOUR_IN_SECONDS );
	$code  = str_pad( (string) random_int( 0, 999999 ), 6, '0', STR_PAD_LEFT );
	$offer = nap_get_offer( $p );
	set_transient( nap_accept_code_key( $p ), array(
		'hash'    => nap_accept_code_hash( $p, $code ),
		'exp'     => time() + NAP_CODE_MINUTES * MINUTE_IN_SECONDS,
		'tries'   => 0,
		'name'    => $name,
		'version' => (int) $offer['version'],
	), NAP_CODE_MINUTES * MINUTE_IN_SECONDS + 60 );
	$ok = nap_mail( $c['email'], 'Vahvistuskoodisi: ' . $code, 'Vahvista tarjouksen hyväksyntä',
		array(
			'Hei ' . nap_first_name( $c['name'] ) . ',',
			'vahvistuskoodisi on:',
			$code,
			'Syötä koodi tarjoussivulle, niin tarjous hyväksytään. Koodi on voimassa ' . NAP_CODE_MINUTES . ' minuuttia.',
			'Kohde: ' . $p['title'] . ( $p['address'] ? ', ' . $p['address'] : '' ),
			'Jos et itse pyytänyt koodia, älä tee mitään: tarjousta ei hyväksytä ilman koodia. Voit myös soittaa meille: myynti 045 7832 5070.',
		) );
	if ( ! $ok ) {
		delete_transient( nap_accept_code_key( $p ) );
		return 'koodiposti';
	}
	nap_log( (int) $c['id'], (int) $p['id'], 'code', 'Vahvistuskoodi lähetetty asiakkaan sähköpostiin tarjouksen hyväksymistä varten' );
	return 'koodi';
}

/**
 * Tarkistaa koodin. Palauttaa todisteen (array) tai viestikoodin: koodivanha | koodivirhe.
 */
function nap_accept_code_verify( $c, $p, $code ) {
	$st = nap_accept_code_pending( $p );
	if ( ! $st ) {
		return 'koodivanha';
	}
	$code = preg_replace( '/\D/', '', (string) $code );
	if ( $st['tries'] >= 5 ) {
		delete_transient( nap_accept_code_key( $p ) );
		return 'koodivanha';
	}
	if ( 6 !== strlen( $code ) || ! hash_equals( $st['hash'], nap_accept_code_hash( $p, $code ) ) ) {
		$st['tries']++;
		set_transient( nap_accept_code_key( $p ), $st, max( 60, $st['exp'] - time() + 60 ) );
		return 'koodivirhe';
	}
	delete_transient( nap_accept_code_key( $p ) );
	$offer = nap_get_offer( $p );
	$path  = ! empty( $offer['file'] ) ? nap_private_dir() . '/' . basename( (string) $offer['file'] ) : '';
	return array(
		'method'        => 'email_code',
		'email'         => $c['email'],
		'name'          => (string) $st['name'],
		'at'            => nap_now(),
		'ip'            => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
		'ua'            => isset( $_SERVER['HTTP_USER_AGENT'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 200 ) : '',
		'offer_version' => (int) $offer['version'],
		'file_sha256'   => $path && is_file( $path ) ? hash_file( 'sha256', $path ) : '',
	);
}
