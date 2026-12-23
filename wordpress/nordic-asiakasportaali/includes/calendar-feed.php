<?php
/**
 * Kalenterisyöte puhelimen kalenteriin (iCalendar): /crm/kalenteri.ics?u=KÄYTTÄJÄ&k=AVAIN
 *  - Jokaisella käyttäjällä on oma salainen avain. Osoite toimii ilman kirjautumista, koska puhelimen
 *    kalenteri ei osaa kirjautua: avaimen voi vaihtaa, jolloin vanha osoite lakkaa toimimasta.
 *  - Oletuksena omat käynnit (käyttäjä merkitty asentajaksi). &kaikki=1 näyttää kaikki käynnit, jotka käyttäjä saa nähdä.
 */

defined( 'ABSPATH' ) || exit;

function nap_ics_token( $user_id, $reset = false ) {
	$t = (string) get_user_meta( $user_id, 'nap_ics_token', true );
	if ( $reset || ! preg_match( '/^[a-f0-9]{40}$/', $t ) ) {
		$t = bin2hex( random_bytes( 20 ) );
		update_user_meta( $user_id, 'nap_ics_token', $t );
	}
	return $t;
}

function nap_ics_urls( $user_id, $reset = false ) {
	$own = add_query_arg( array( 'u' => (int) $user_id, 'k' => nap_ics_token( $user_id, $reset ) ), home_url( '/crm/kalenteri.ics' ) );
	return array(
		'own'        => $own,
		'all'        => add_query_arg( 'kaikki', 1, $own ),
		'own_webcal' => preg_replace( '#^https?://#', 'webcal://', $own ),
		'all_webcal' => preg_replace( '#^https?://#', 'webcal://', add_query_arg( 'kaikki', 1, $own ) ),
	);
}

function nap_ics_escape( $s ) {
	$s = str_replace( array( "\r\n", "\r" ), "\n", (string) $s );
	return str_replace( array( '\\', ';', ',', "\n" ), array( '\\\\', '\;', '\,', '\n' ), $s );
}

/** Rivit taitetaan 75 tavuun (RFC 5545), monitavuisia merkkejä katkaisematta. */
function nap_ics_fold( $line ) {
	$out = '';
	while ( strlen( $line ) > 73 ) {
		$part = mb_strcut( $line, 0, 73, 'UTF-8' );
		$out .= $part . "\r\n ";
		$line = substr( $line, strlen( $part ) );
	}
	return $out . $line;
}

/** Käynnit iCalendar-muodossa käyttäjälle. Ajat ovat sivuston paikallista aikaa. */
function nap_ics_build( $user_id, $all = false ) {
	global $wpdb;
	$tz = wp_timezone_string();
	if ( ! preg_match( '#^[A-Za-z_]+/[A-Za-z_/+-]+$#', $tz ) ) {
		$tz = 'Europe/Helsinki';
	}
	$from = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - 30 * DAY_IN_SECONDS );
	$to   = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) + 365 * DAY_IN_SECONDS );
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . nap_table( 'visits' ) . " WHERE status <> 'cancelled' AND start_at BETWEEN %s AND %s ORDER BY start_at ASC LIMIT 1000", $from, $to ), ARRAY_A );
	$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	$l    = array(
		'BEGIN:VCALENDAR',
		'VERSION:2.0',
		'PRODID:-//Nordic Ikkunat & Ovet Oy//Nordic CRM//FI',
		'CALSCALE:GREGORIAN',
		'METHOD:PUBLISH',
		'X-WR-CALNAME:' . nap_ics_escape( $all ? 'Nordic CRM: kaikki käynnit' : 'Nordic CRM: omat käynnit' ),
		'X-WR-TIMEZONE:' . $tz,
		'REFRESH-INTERVAL;VALUE=DURATION:PT1H',
		'X-PUBLISHED-TTL:PT1H',
	);
	if ( 'Europe/Helsinki' === $tz ) {
		array_push( $l, 'BEGIN:VTIMEZONE', 'TZID:Europe/Helsinki',
			'BEGIN:DAYLIGHT', 'TZOFFSETFROM:+0200', 'TZOFFSETTO:+0300', 'TZNAME:EEST', 'DTSTART:19700329T030000', 'RRULE:FREQ=YEARLY;BYMONTH=3;BYDAY=-1SU', 'END:DAYLIGHT',
			'BEGIN:STANDARD', 'TZOFFSETFROM:+0300', 'TZOFFSETTO:+0200', 'TZNAME:EET', 'DTSTART:19701025T040000', 'RRULE:FREQ=YEARLY;BYMONTH=10;BYDAY=-1SU', 'END:STANDARD',
			'END:VTIMEZONE' );
	}
	$stamp = gmdate( 'Ymd\THis\Z' );
	foreach ( $rows as $v ) {
		if ( $all ? ! nap_can_see_visit( $v, $user_id ) : (int) $v['installer_id'] !== (int) $user_id ) {
			continue;
		}
		$o     = nap_visit_out( $v );
		$start = strtotime( $v['start_at'] . ' UTC' );
		$end   = strtotime( $v['end_at'] . ' UTC' );
		$desc  = array_filter( array(
			$o['title'],
			$o['phone'] ? 'Puhelin: ' . $o['phone'] : '',
			$all && $v['installer_id'] ? 'Tekijä: ' . nap_user_name( $v['installer_id'] ) : '',
			$v['notes'] ? 'Lisätiedot: ' . $v['notes'] : '',
			in_array( $v['type'], array( 'asennus', 'toimitus' ), true ) && ! $v['confirmed_at'] ? 'Alustava: päivää ei ole vielä varmistettu asiakkaalle.' : '',
			home_url( '/crm/#kaynti-' . (int) $v['id'] ),
		) );
		$l[] = 'BEGIN:VEVENT';
		$l[] = 'UID:nap-kaynti-' . (int) $v['id'] . '@' . $host;
		$l[] = 'DTSTAMP:' . $stamp;
		if ( (int) $v['all_day'] ) {
			$l[] = 'DTSTART;VALUE=DATE:' . gmdate( 'Ymd', $start );
			$l[] = 'DTEND;VALUE=DATE:' . gmdate( 'Ymd', $start + DAY_IN_SECONDS );
		} else {
			$l[] = 'DTSTART;TZID=' . $tz . ':' . gmdate( 'Ymd\THis', $start );
			$l[] = 'DTEND;TZID=' . $tz . ':' . gmdate( 'Ymd\THis', max( $end, $start + 900 ) );
		}
		$l[] = 'SUMMARY:' . nap_ics_escape( $o['label'] . ': ' . $o['customer'] . ( 'done' === $v['status'] ? ' (tehty)' : '' ) );
		if ( $o['address'] ) {
			$l[] = 'LOCATION:' . nap_ics_escape( $o['address'] );
		}
		$l[] = 'DESCRIPTION:' . nap_ics_escape( implode( "\n", $desc ) );
		$l[] = 'STATUS:' . ( $v['confirmed_at'] || 'done' === $v['status'] ? 'CONFIRMED' : 'TENTATIVE' );
		$l[] = 'END:VEVENT';
	}
	$l[] = 'END:VCALENDAR';
	return implode( "\r\n", array_map( 'nap_ics_fold', $l ) ) . "\r\n";
}

/** /crm/kalenteri.ics: avain tarkistetaan, väärällä avaimella 404. */
function nap_send_ics() {
	$uid  = absint( $_GET['u'] ?? 0 ); // phpcs:ignore
	$key  = sanitize_text_field( wp_unslash( $_GET['k'] ?? '' ) ); // phpcs:ignore
	$have = $uid ? (string) get_user_meta( $uid, 'nap_ics_token', true ) : '';
	if ( ! $uid || '' === $have || ! hash_equals( $have, $key ) || ! user_can( $uid, 'nap_access' ) ) {
		status_header( 404 );
		exit( 'Kalenteria ei löytynyt.' );
	}
	header( 'Content-Type: text/calendar; charset=utf-8' );
	header( 'Content-Disposition: inline; filename="nordic-crm.ics"' );
	header( 'X-Content-Type-Options: nosniff' );
	echo nap_ics_build( $uid, ! empty( $_GET['kaikki'] ) ); // phpcs:ignore
	exit;
}

add_action( 'rest_api_init', function () {
	$perm = function () {
		return current_user_can( 'nap_access' );
	};
	register_rest_route( 'nap/v1', '/calendar-feed', array( 'methods' => 'GET', 'permission_callback' => $perm, 'callback' => function () {
		return nap_ics_urls( get_current_user_id() );
	} ) );
	register_rest_route( 'nap/v1', '/calendar-feed', array( 'methods' => 'POST', 'permission_callback' => $perm, 'callback' => function () {
		return nap_ics_urls( get_current_user_id(), true );
	} ) );
} );
