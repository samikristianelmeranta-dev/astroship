<?php
/**
 * Tarjous: henkilökunta liittää tarjouksen (Skaalan tarjoustyökalun PDF, hinta, sisältö, voimassaolo) CRM:ssä,
 * asiakas näkee sen Oma kohde -sivulla ja voi hyväksyä (maksutavan valinta), kysyä tarkennusta tai kieltäytyä.
 * Muistutukset asiakkaalle 3 ja 7 päivän kohdalla sekä 2 päivää ennen voimassaolon päättymistä.
 * PDF:t tallennetaan suojattuun kansioon, eikä niihin pääse ilman kirjautumista.
 */

defined( 'ABSPATH' ) || exit;

function nap_get_offer( $p ) {
	return ! empty( $p['offer'] ) ? json_decode( $p['offer'], true ) : null;
}

function nap_offer_open( $offer ) {
	return $offer && 'sent' === $offer['status'] && ! nap_offer_expired( $offer );
}

function nap_offer_expired( $offer ) {
	return ! empty( $offer['valid_until'] ) && $offer['valid_until'] < current_time( 'Y-m-d' );
}

/* ---------- PDF-tiedostot suojattuun kansioon ---------- */

function nap_private_dir() {
	$up  = wp_upload_dir();
	$dir = trailingslashit( $up['basedir'] ) . 'nap-private';
	if ( ! is_dir( $dir ) ) {
		wp_mkdir_p( $dir );
	}
	if ( ! file_exists( $dir . '/.htaccess' ) ) {
		file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" );
		file_put_contents( $dir . '/index.php', "<?php // Hiljaisuus on kultaa.\n" );
	}
	return $dir;
}

/** Tallentaa ladatun PDF:n. Palauttaa tiedostonimen tai WP_Errorin. */
function nap_store_offer_pdf( $file ) {
	if ( empty( $file['tmp_name'] ) || UPLOAD_ERR_OK !== (int) $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
		return new WP_Error( 'nap', 'Tiedoston lataus epäonnistui.' );
	}
	if ( $file['size'] > 15 * MB_IN_BYTES ) {
		return new WP_Error( 'nap', 'PDF on liian suuri (enintään 15 Mt).' );
	}
	$head = file_get_contents( $file['tmp_name'], false, null, 0, 5 );
	if ( '%PDF-' !== $head ) {
		return new WP_Error( 'nap', 'Liitteen pitää olla PDF-tiedosto.' );
	}
	$name = 'tarjous-' . bin2hex( random_bytes( 16 ) ) . '.pdf';
	if ( ! move_uploaded_file( $file['tmp_name'], nap_private_dir() . '/' . $name ) ) {
		return new WP_Error( 'nap', 'Tiedoston tallennus epäonnistui.' );
	}
	return $name;
}

/** Lähettää tarjouksen PDF:n selaimeen (oikeus tarkistettu kutsujassa). */
function nap_send_offer_pdf( $offer, $download_name = 'tarjous.pdf' ) {
	$path = nap_private_dir() . '/' . basename( (string) ( $offer['file'] ?? '' ) );
	if ( empty( $offer['file'] ) || ! is_file( $path ) ) {
		status_header( 404 );
		exit( 'Tiedostoa ei löytynyt.' );
	}
	nocache_headers();
	header( 'Content-Type: application/pdf' );
	header( 'Content-Disposition: inline; filename="' . sanitize_file_name( $download_name ) . '"' );
	header( 'Content-Length: ' . filesize( $path ) );
	header( 'X-Content-Type-Options: nosniff' );
	readfile( $path ); // phpcs:ignore
	exit;
}

/* ---------- Tarjouksen liitteet: tuote-esite ja tuotekuva ---------- */

function nap_offer_attachment_kinds() {
	return array( 'esite' => 'Tuote-esite', 'kuva' => 'Tuotekuva' );
}

/** Usean tiedoston kenttä (liitteet[]) yksittäisten tiedostojen listaksi. Tyhjät rivit jätetään pois. */
function nap_uploaded_list( $field ) {
	$out = array();
	if ( ! is_array( $field ) || ! isset( $field['name'] ) ) {
		return $out;
	}
	if ( ! is_array( $field['name'] ) ) {
		return '' !== (string) $field['name'] ? array( $field ) : $out;
	}
	foreach ( $field['name'] as $i => $name ) {
		if ( '' === (string) $name ) {
			continue;
		}
		$out[] = array(
			'name'     => $name,
			'tmp_name' => $field['tmp_name'][ $i ] ?? '',
			'error'    => $field['error'][ $i ] ?? UPLOAD_ERR_NO_FILE,
			'size'     => $field['size'][ $i ] ?? 0,
		);
	}
	return $out;
}

/** Tallentaa liitteen suojattuun kansioon: PDF (esite) tai JPG-, PNG- tai WebP-kuva. Palauttaa liitteen tiedot tai WP_Errorin. */
function nap_store_offer_attachment( $file ) {
	if ( empty( $file['tmp_name'] ) || UPLOAD_ERR_OK !== (int) $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
		return new WP_Error( 'nap', 'Liitteen lataus epäonnistui.' );
	}
	if ( $file['size'] > 15 * MB_IN_BYTES ) {
		return new WP_Error( 'nap', 'Liite on liian suuri (enintään 15 Mt).' );
	}
	$head = (string) file_get_contents( $file['tmp_name'], false, null, 0, 12 );
	$type = null;
	if ( 0 === strpos( $head, '%PDF-' ) ) {
		$type = array( 'application/pdf', 'pdf' );
	} elseif ( 0 === strpos( $head, "\xFF\xD8\xFF" ) ) {
		$type = array( 'image/jpeg', 'jpg' );
	} elseif ( 0 === strpos( $head, "\x89PNG" ) ) {
		$type = array( 'image/png', 'png' );
	} elseif ( 0 === strpos( $head, 'RIFF' ) && 'WEBP' === substr( $head, 8, 4 ) ) {
		$type = array( 'image/webp', 'webp' );
	}
	if ( ! $type ) {
		return new WP_Error( 'nap', 'Liitteen pitää olla PDF tai kuva (JPG, PNG, WebP).' );
	}
	$kind = 'application/pdf' === $type[0] ? 'esite' : 'kuva';
	$name = 'liite-' . bin2hex( random_bytes( 16 ) ) . '.' . $type[1];
	if ( ! move_uploaded_file( $file['tmp_name'], nap_private_dir() . '/' . $name ) ) {
		return new WP_Error( 'nap', 'Liitteen tallennus epäonnistui.' );
	}
	return array( 'kind' => $kind, 'file' => $name, 'name' => sanitize_file_name( (string) $file['name'] ), 'mime' => $type[0] );
}

function nap_offer_attachments( $offer ) {
	return $offer && ! empty( $offer['attachments'] ) && is_array( $offer['attachments'] ) ? array_values( $offer['attachments'] ) : array();
}

/** Lähettää tarjouksen liitteen selaimeen (oikeus tarkistettu kutsujassa). */
function nap_send_offer_attachment( $offer, $index ) {
	$atts = nap_offer_attachments( $offer );
	$a    = isset( $atts[ $index ] ) ? $atts[ $index ] : null;
	$path = $a ? nap_private_dir() . '/' . basename( (string) $a['file'] ) : '';
	$ok   = array( 'application/pdf', 'image/jpeg', 'image/png', 'image/webp' );
	if ( ! $a || ! is_file( $path ) || ! in_array( $a['mime'], $ok, true ) ) {
		status_header( 404 );
		exit( 'Tiedostoa ei löytynyt.' );
	}
	nocache_headers();
	header( 'Content-Type: ' . $a['mime'] );
	header( 'Content-Disposition: inline; filename="' . sanitize_file_name( $a['name'] ?: 'liite' ) . '"' );
	header( 'Content-Length: ' . filesize( $path ) );
	header( 'X-Content-Type-Options: nosniff' );
	readfile( $path ); // phpcs:ignore
	exit;
}

/* ---------- Laskurin laskelma (tallennetaan, jotta tarjousta voi muokata ja lähettää uudelleen) ---------- */

/** Siivoaa laskurin tilan: vain tunnetut kentät, tekstit puhdistettuna, enintään 60 riviä. */
function nap_clean_calc( $raw ) {
	if ( ! is_string( $raw ) || '' === $raw || strlen( $raw ) > 40000 ) {
		return null;
	}
	$d = json_decode( $raw, true );
	if ( ! is_array( $d ) ) {
		return null;
	}
	$out = array();
	foreach ( array( 'laskija', 'numero', 'asiakas', 'kohde', 'ikkunat', 'ovet', 'alvmode', 'alv', 'hakijat', 'muut' ) as $k ) {
		$out[ $k ] = isset( $d[ $k ] ) && is_scalar( $d[ $k ] ) ? mb_substr( sanitize_text_field( (string) $d[ $k ] ), 0, 200 ) : '';
	}
	$out['lisatiedot'] = isset( $d['lisatiedot'] ) && is_string( $d['lisatiedot'] ) ? mb_substr( sanitize_textarea_field( $d['lisatiedot'] ), 0, 3000 ) : '';
	$out['ktvon']      = ! isset( $d['ktvon'] ) || false !== $d['ktvon'];
	$out['rows']       = array();
	foreach ( array_slice( isset( $d['rows'] ) && is_array( $d['rows'] ) ? $d['rows'] : array(), 0, 60 ) as $r ) {
		if ( ! is_array( $r ) ) {
			continue;
		}
		$row = array( 'on' => ! empty( $r['on'] ) );
		foreach ( array( 'id', 'name', 'qty', 'unit', 'price', 'mat' ) as $k ) {
			$row[ $k ] = isset( $r[ $k ] ) && is_scalar( $r[ $k ] ) ? mb_substr( sanitize_text_field( (string) $r[ $k ] ), 0, 200 ) : '';
		}
		$out['rows'][] = $row;
	}
	return $out;
}

/* ---------- Tarjouksen lähetys (CRM) ---------- */

function nap_api_offer( WP_REST_Request $req ) {
	$p = nap_get_project( (int) $req['id'] );
	if ( ! nap_can_see_project( $p ) ) {
		return nap_err( 'Ei oikeutta tähän kohteeseen.' );
	}
	if ( ! empty( $p['approval'] ) ) {
		return nap_err( 'Tarjous on jo hyväksytty.', 409 );
	}
	// pdf = valmis PDF-tarjous (erittely ja hinta PDF:ssä), fields = tiedot täytetään CRM:ssä
	$mode = 'pdf' === $req->get_param( 'mode' ) ? 'pdf' : 'fields';
	$sum  = (float) str_replace( array( ' ', ',' ), array( '', '.' ), (string) $req->get_param( 'sum' ) );
	if ( $sum <= 0 && 'fields' === $mode ) {
		return nap_err( 'Anna tarjouksen hinta.', 400 );
	}
	$old   = nap_get_offer( $p );
	$file  = $old['file'] ?? '';
	$fname = $old['file_name'] ?? '';
	$files = $req->get_file_params();
	if ( ! empty( $files['pdf']['name'] ) ) {
		$stored = nap_store_offer_pdf( $files['pdf'] );
		if ( is_wp_error( $stored ) ) {
			return nap_err( $stored->get_error_message(), 400 );
		}
		$file  = $stored;
		$fname = sanitize_file_name( $files['pdf']['name'] );
	}
	if ( 'pdf' === $mode && ! $file ) {
		return nap_err( 'Liitä tarjous PDF-tiedostona.', 400 );
	}
	// Liitteet: uudet tiedostot lisätään aiempien perään. Yksittäisen tai kaikki aiemmat voi poistaa.
	$atts = $req->get_param( 'remove_attachments' ) ? array() : nap_offer_attachments( $old );
	$drop = array_map( 'absint', (array) $req->get_param( 'remove_attachment' ) );
	if ( $drop ) {
		$atts = array_values( array_diff_key( $atts, array_flip( $drop ) ) );
	}
	$uploads = nap_uploaded_list( $files['liitteet'] ?? null );
	if ( count( $atts ) + count( $uploads ) > 10 ) {
		return nap_err( 'Tarjouksessa voi olla enintään 10 liitettä.', 400 );
	}
	foreach ( $uploads as $upload ) {
		$stored = nap_store_offer_attachment( $upload );
		if ( is_wp_error( $stored ) ) {
			return nap_err( $stored->get_error_message() . ' (' . sanitize_file_name( (string) $upload['name'] ) . ')', 400 );
		}
		$atts[] = $stored;
	}
	// Voimassa asetuksen mukaan (oletus 14 pv) siitä päivästä, kun tarjous lähetetään.
	$valid = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' +' . (int) nap_settings()['offer_days'] . ' days' ) );
	$pdf   = 'pdf' === $mode;
	$me    = wp_get_current_user();
	$offer = array(
		'version'     => (int) ( $old['version'] ?? 0 ) + 1,
		'status'      => 'sent',
		'mode'        => $mode,
		'sum'         => max( 0, $sum ), // PDF-tilassa vain myyntiputkeen, ei näy asiakkaalle
		'labor'       => $pdf ? 0 : max( 0, (float) str_replace( array( ' ', ',' ), array( '', '.' ), (string) $req->get_param( 'labor' ) ) ),
		'valid_until' => $valid,
		'content'     => $pdf ? '' : sanitize_textarea_field( (string) $req->get_param( 'content' ) ),
		'notes'       => $pdf ? '' : sanitize_textarea_field( (string) $req->get_param( 'notes' ) ),
		'file'        => $file,
		'file_name'   => $fname,
		'calc'        => $pdf ? nap_clean_calc( $req->get_param( 'calc' ) ) : null,
		'attachments' => $atts,
		'sent_at'     => nap_now(),
		'sent_by'     => (int) $me->ID,
		'sent_name'   => $me->display_name,
		'viewed_at'   => '',
		'reminders'   => array(),
	);
	$prev = (int) $p['stage'];
	$upd = array( 'offer' => $offer, 'stage' => max( 2, $prev ), 'lost' => null ); // uusi tarjous palauttaa "ei ostanut" -kohteen myyntiin
	if ( $sum > 0 ) {
		$upd['value'] = $sum;
	}
	nap_update_project( (int) $p['id'], $upd );
	$p   = nap_get_project( (int) $p['id'] );
	$c   = nap_get_customer( (int) $p['customer_id'] );
	$eur = number_format( $sum, 0, ',', ' ' ) . ' €';
	nap_log( $c['id'], $p['id'], 'offer', ( $offer['version'] > 1 ? 'Päivitetty tarjous' : 'Tarjous' ) . ' lähetetty (' . ( $pdf ? 'PDF' : $eur ) . ')', true );
	if ( $pdf && $sum > 0 ) {
		nap_log( $c['id'], $p['id'], 'offer', 'Tarjouksen hinta CRM:ään: ' . $eur );
	}
	if ( $prev < 2 ) {
		nap_log( $c['id'], $p['id'], 'stage', 'Vaihe: ' . nap_stage_names( nap_delivery( $p ) )[2], true );
		nap_on_stage_change( $p, $prev );
	}
	if ( $req->get_param( 'notify' ) && 'false' !== $req->get_param( 'notify' ) && $c['email'] ) {
		if ( nap_mail_offer( $c, $p, $offer, nap_create_offer_link( (int) $c['id'], (int) $p['id'] ) ) ) {
			nap_log( $c['id'], $p['id'], 'mail', 'Tarjous lähetetty asiakkaalle sähköpostilla (Oma kohde -linkki)' );
		}
	}
	return nap_project_out( $p );
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'nap/v1', '/projects/(?P<id>\d+)/offer', array(
		'methods'             => 'POST',
		'callback'            => 'nap_api_offer',
		'permission_callback' => function () {
			return current_user_can( 'nap_access' );
		},
	) );
} );

/* ---------- Asiakkaan toiminnot Oma kohde -sivulla ---------- */

/** Asiakaskohtainen lomakeavain (WordPressin nonce ei erottele kirjautumattomia). */
function nap_customer_nonce( $c, $action ) {
	return substr( hash_hmac( 'sha256', $c['id'] . '|' . $c['session_version'] . '|' . $action . '|' . wp_date( 'Y-m-d' ), wp_salt( 'nonce' ) ), 0, 20 );
}

function nap_check_customer_nonce( $c, $action, $value ) {
	$value = (string) $value;
	foreach ( array( 0, 1 ) as $days_ago ) {
		$exp = substr( hash_hmac( 'sha256', $c['id'] . '|' . $c['session_version'] . '|' . $action . '|' . wp_date( 'Y-m-d', time() - $days_ago * DAY_IN_SECONDS ), wp_salt( 'nonce' ) ), 0, 20 );
		if ( hash_equals( $exp, $value ) ) {
			return true;
		}
	}
	return false;
}

/** Käsittelee asiakkaan tarjoustoiminnon. Palauttaa viestikoodin uudelleenohjaukseen. */
function nap_customer_offer_action( $c, $action ) {
	$p = nap_get_project( (int) ( $_POST['project_id'] ?? 0 ) ); // phpcs:ignore
	if ( ! $p || (int) $p['customer_id'] !== (int) $c['id'] || ! nap_check_customer_nonce( $c, 'offer' . $p['id'], wp_unslash( $_POST['nap_n'] ?? '' ) ) ) { // phpcs:ignore
		return 'virhe';
	}
	$offer = nap_get_offer( $p );
	if ( ! nap_offer_open( $offer ) ) {
		return 'suljettu';
	}
	$need_code = nap_accept_code_required( $c );
	// Vaihe 1: asiakas kirjoittaa nimensä ja hyväksyy ehdot → koodi sähköpostiin.
	if ( 'offer_code' === $action ) {
		if ( ! $need_code ) {
			return 'virhe';
		}
		if ( empty( $_POST['terms'] ) ) { // phpcs:ignore
			return 'ehdot';
		}
		$name = mb_substr( trim( sanitize_text_field( wp_unslash( $_POST['signer'] ?? '' ) ) ), 0, 120 ); // phpcs:ignore
		if ( mb_strlen( $name ) < 3 ) {
			return 'nimi';
		}
		return nap_accept_code_send( $c, $p, $name );
	}
	if ( 'offer_code_cancel' === $action ) {
		delete_transient( nap_accept_code_key( $p ) );
		return 'peruttu';
	}
	if ( 'offer_accept' === $action ) {
		$verify  = null;
		$by_name = $c['name'];
		if ( $need_code ) {
			$verify = nap_accept_code_verify( $c, $p, wp_unslash( $_POST['code'] ?? '' ) ); // phpcs:ignore
			if ( ! is_array( $verify ) ) {
				return $verify;
			}
			$by_name = $verify['name'] ?: $c['name'];
		} elseif ( empty( $_POST['terms'] ) ) { // phpcs:ignore
			return 'ehdot';
		}
		$r = nap_record_approval( $p, array( 'value' => $offer['sum'] > 0 ? $offer['sum'] : $p['value'], 'price_in_pdf' => 'pdf' === ( $offer['mode'] ?? '' ), 'how' => 'portaali', 'payment' => 'auki', 'note' => '', 'by' => 0, 'by_name' => $by_name, 'confirm' => true, 'verify' => $verify ) );
		return is_wp_error( $r ) ? 'virhe' : 'hyvaksytty';
	}
	if ( 'offer_question' === $action ) {
		$q = trim( sanitize_textarea_field( wp_unslash( $_POST['question'] ?? '' ) ) ); // phpcs:ignore
		if ( '' === $q ) {
			return 'tyhja';
		}
		$q = mb_substr( $q, 0, 2000 );
		nap_log( $c['id'], $p['id'], 'question', 'Kysymys tarjouksesta: ' . $q, true );
		nap_create_task( array(
			'project_id'  => $p['id'],
			'customer_id' => $c['id'],
			'title'       => 'Vastaa asiakkaan kysymykseen tarjouksesta: ' . $c['name'],
			'assignee_id' => $p['owner_id'] ?: (int) nap_settings()['default_owner'],
			'due_date'    => current_time( 'Y-m-d' ),
		) );
		nap_notify_owner( $p, 'Kysymys tarjouksesta: ' . $c['name'], 'Asiakas kysyy tarjouksesta',
			array( $c['name'] . ' (' . $c['email'] . ( $c['phone'] ? ', ' . $c['phone'] : '' ) . ') kysyy:', $q, 'Voit vastata suoraan tähän viestiin.' ),
			$c['email'] ? $c['name'] . ' <' . $c['email'] . '>' : null );
		return 'kysytty';
	}
	if ( 'offer_decline' === $action ) {
		$why               = mb_substr( trim( sanitize_textarea_field( wp_unslash( $_POST['reason'] ?? '' ) ) ), 0, 1000 ); // phpcs:ignore
		$offer['status']      = 'declined';
		$offer['answered_at'] = nap_now();
		nap_update_project( (int) $p['id'], array( 'offer' => $offer ) );
		nap_log( $c['id'], $p['id'], 'offer', 'Asiakas ei ole kiinnostunut tarjouksesta' . ( $why ? ': ' . $why : '' ), true );
		nap_notify_owner( $p, 'Tarjous hylätty: ' . $c['name'], 'Asiakas ei ole kiinnostunut',
			array( $c['name'] . ' kertoi Oma kohde -sivulla, ettei ole kiinnostunut tarjouksesta.', $why ? 'Syy: ' . $why : 'Syytä ei kerrottu.' ) );
		return 'kiitos';
	}
	return 'virhe';
}

/** Ilmoitus kohteen vastuumyyjälle (tai osakkaille, jos vastuumyyjää ei ole). */
function nap_notify_owner( $p, $subject, $heading, $lines, $reply_to = null ) {
	$owner = $p['owner_id'] ? get_userdata( (int) $p['owner_id'] ) : null;
	$to    = $owner ? $owner->user_email : wp_list_pluck( nap_osakkaat(), 'user_email' );
	return nap_mail( $to, $subject, $heading, $lines, array( 'Avaa asiakas', home_url( '/crm/#asiakas-' . (int) $p['customer_id'] ) ), $reply_to );
}

/** Asiakkaan ensimmäinen avaus kirjataan myyjälle. */
function nap_mark_offer_viewed( $p ) {
	$offer = nap_get_offer( $p );
	if ( $offer && 'sent' === $offer['status'] && empty( $offer['viewed_at'] ) ) {
		$offer['viewed_at'] = nap_now();
		nap_update_project( (int) $p['id'], array( 'offer' => $offer ) );
		nap_log( (int) $p['customer_id'], (int) $p['id'], 'offer', 'Asiakas avasi tarjouksen' );
	}
}

/* ---------- Muistutukset ---------- */

add_action( 'nap_hourly', function () {
	if ( nap_settings()['offer_reminders'] ) {
		nap_offer_reminders();
	}
}, 20 );

function nap_offer_reminders() {
	global $wpdb;
	$rows  = $wpdb->get_results( 'SELECT * FROM ' . nap_table( 'projects' ) . " WHERE offer IS NOT NULL AND offer LIKE '%\"status\":\"sent\"%' AND approval IS NULL LIMIT 100", ARRAY_A ); // phpcs:ignore
	$today = current_time( 'Y-m-d' );
	foreach ( $rows as $p ) {
		$offer = nap_get_offer( $p );
		if ( ! nap_offer_open( $offer ) ) {
			continue;
		}
		$c = nap_get_customer( (int) $p['customer_id'] );
		if ( ! $c || ! $c['email'] ) {
			continue;
		}
		$days = (int) floor( ( strtotime( $today ) - strtotime( substr( $offer['sent_at'], 0, 10 ) ) ) / DAY_IN_SECONDS );
		$left = $offer['valid_until'] ? (int) floor( ( strtotime( $offer['valid_until'] ) - strtotime( $today ) ) / DAY_IN_SECONDS ) : 999;
		$sent = (array) $offer['reminders'];
		$due  = '';
		if ( $left <= 2 && $left >= 0 && ! in_array( 'exp', $sent, true ) && $days >= 1 ) {
			$due = 'exp';
		} elseif ( $days >= 7 && ! in_array( 'd7', $sent, true ) ) {
			$due = 'd7';
		} elseif ( $days >= 3 && ! in_array( 'd3', $sent, true ) && ! in_array( 'd7', $sent, true ) ) {
			$due = 'd3';
		}
		if ( ! $due ) {
			continue;
		}
		// Vain yksi muistutus kerrallaan: aiemmat merkitään hoidetuiksi.
		$order = array( 'd3', 'd7', 'exp' );
		$sent  = array_values( array_unique( array_merge( $sent, array_slice( $order, 0, array_search( $due, $order, true ) + 1 ) ) ) );
		$offer['reminders'] = $sent;
		nap_update_project( (int) $p['id'], array( 'offer' => $offer ) );
		if ( nap_mail_offer_reminder( $c, $p, $offer, $due, nap_create_offer_link( (int) $c['id'], (int) $p['id'] ) ) ) {
			nap_log( $c['id'], $p['id'], 'mail', 'Muistutus tarjouksesta lähetetty asiakkaalle' );
		}
	}
}
