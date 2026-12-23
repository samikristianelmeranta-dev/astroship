<?php
/**
 * Seuranta:
 *  - Oma päivä -lista: mitä pitää tehdä nyt (uudet yhteydenotot, tekemättömät tarjoukset, vastausta odottavat
 *    ja vanhenevat tarjoukset, sopimatta olevat asennuspäivät, varmistamattomat käynnit, viikon asennukset)
 *  - myyjän muistutukset avoimesta tarjouksesta: ei vastausta N päivään, voimassaolo päättymässä, vanhentunut
 *  - arvostelupyyntö asiakkaalle muutama päivä valmistumisen jälkeen
 */

defined( 'ABSPATH' ) || exit;

/* ---------- Oma päivä ---------- */

/**
 * Tehtävälista käyttäjälle. Jokaisella rivillä on mine = kohde on käyttäjän oma
 * (vastuumyyjä tai asentaja, tai vastuumyyjää ei ole valittu).
 */
function nap_today_data( $uid = 0 ) {
	global $wpdb;
	$uid   = $uid ?: get_current_user_id();
	$today = current_time( 'Y-m-d' );
	$now   = current_time( 'timestamp' );
	$p_t   = nap_table( 'projects' );
	$out   = array( 'new' => array(), 'quote' => array(), 'offers' => array(), 'book' => array(), 'unconfirmed' => array(), 'week' => array() );

	$rows = $wpdb->get_results( "SELECT p.*, c.name AS cname, c.phone AS cphone FROM $p_t p JOIN " . nap_table( 'customers' ) . ' c ON c.id = p.customer_id WHERE p.stage < 6 AND p.lost IS NULL ORDER BY p.created_at ASC LIMIT 800', ARRAY_A ); // phpcs:ignore
	$projects = array();
	foreach ( $rows as $p ) {
		if ( nap_can_see_project( $p, $uid ) ) {
			$projects[ (int) $p['id'] ] = $p;
		}
	}
	if ( ! $projects ) {
		return $out;
	}
	$visits = array();
	foreach ( $wpdb->get_results( 'SELECT v.* FROM ' . nap_table( 'visits' ) . " v JOIN $p_t p ON p.id = v.project_id WHERE p.stage < 6 AND p.lost IS NULL AND v.status <> 'cancelled' ORDER BY v.start_at ASC LIMIT 3000", ARRAY_A ) as $v ) { // phpcs:ignore
		if ( isset( $projects[ (int) $v['project_id'] ] ) ) {
			$visits[ (int) $v['project_id'] ][] = $v;
		}
	}
	$base = function ( $p ) use ( $uid ) {
		return array(
			'project_id'  => (int) $p['id'],
			'customer_id' => (int) $p['customer_id'],
			'customer'    => $p['cname'],
			'title'       => $p['title'],
			'address'     => $p['address'],
			'phone'       => $p['cphone'],
			'owner_id'    => $p['owner_id'] ? (int) $p['owner_id'] : null,
			'mine'        => ! $p['owner_id'] || (int) $p['owner_id'] === $uid || (int) $p['installer_id'] === $uid,
		);
	};
	$week_end = gmdate( 'Y-m-d', strtotime( $today . ' +7 days' ) );

	foreach ( $projects as $pid => $p ) {
		$stage   = (int) $p['stage'];
		$vs      = $visits[ $pid ] ?? array();
		$offer   = nap_get_offer( $p );
		$install = array_values( array_filter( $vs, function ( $v ) {
			return in_array( $v['type'], array( 'asennus', 'toimitus' ), true );
		} ) );
		$measure = array_values( array_filter( $vs, function ( $v ) {
			return 'mittaus' === $v['type'];
		} ) );

		if ( 0 === $stage ) {
			$out['new'][] = $base( $p ) + array( 'hours' => max( 0, (int) floor( ( $now - strtotime( $p['created_at'] ) ) / HOUR_IN_SECONDS ) ) );
		}
		// Mittaus tehty (tai mitat saatu), tarjous tekemättä. Tuleva mittauskäynti = odotetaan käyntiä.
		if ( 1 === $stage && ! $offer ) {
			$last   = $measure ? end( $measure ) : null;
			$coming = $last && substr( $last['start_at'], 0, 10 ) >= $today && 'done' !== $last['status'];
			if ( ! $coming ) {
				$out['quote'][] = $base( $p ) + array( 'measured' => $last ? substr( $last['start_at'], 0, 10 ) : '' );
			}
		}
		if ( $offer && 'sent' === $offer['status'] && empty( $p['approval'] ) ) {
			$left = ! empty( $offer['valid_until'] ) ? (int) floor( ( strtotime( $offer['valid_until'] ) - strtotime( $today ) ) / DAY_IN_SECONDS ) : null;
			if ( null === $left || $left >= -30 ) {
				$out['offers'][] = $base( $p ) + array(
					'days'        => max( 0, (int) floor( ( strtotime( $today ) - strtotime( substr( $offer['sent_at'], 0, 10 ) ) ) / DAY_IN_SECONDS ) ),
					'left'        => $left,
					'expired'     => null !== $left && $left < 0,
					'viewed'      => ! empty( $offer['viewed_at'] ),
					'valid_until' => (string) ( $offer['valid_until'] ?? '' ),
					'sum'         => (float) $p['value'],
				);
			}
		}
		if ( $stage >= 3 && $stage <= 4 && ! $install ) {
			$ap           = ! empty( $p['approval'] ) ? json_decode( $p['approval'], true ) : null;
			$out['book'][] = $base( $p ) + array( 'approved' => $ap ? substr( $ap['at'], 0, 10 ) : '', 'delivery' => nap_delivery( $p ) );
		}
		foreach ( $vs as $v ) {
			$day = substr( $v['start_at'], 0, 10 );
			if ( 'planned' !== $v['status'] || $day < $today ) {
				continue;
			}
			$row = $base( $p ) + array( 'visit_id' => (int) $v['id'], 'type' => $v['type'], 'label' => nap_visit_label( $v ), 'when' => nap_visit_when( $v ), 'date' => $day, 'installer_id' => $v['installer_id'] ? (int) $v['installer_id'] : null );
			if ( (int) $v['installer_id'] === $uid ) {
				$row['mine'] = true;
			}
			if ( ! $v['confirmed_at'] ) {
				$out['unconfirmed'][] = $row;
			}
			if ( $day <= $week_end && in_array( $v['type'], array( 'asennus', 'toimitus' ), true ) ) {
				$out['week'][] = $row + array( 'confirmed' => (bool) $v['confirmed_at'] );
			}
		}
	}
	// Kiireellisin ensin: vanhentuneet ja pian vanhenevat tarjoukset, sitten pisimpään odottaneet.
	usort( $out['offers'], function ( $a, $b ) {
		$la = null === $a['left'] ? 999 : $a['left'];
		$lb = null === $b['left'] ? 999 : $b['left'];
		return $la === $lb ? $b['days'] <=> $a['days'] : $la <=> $lb;
	} );
	usort( $out['new'], function ( $a, $b ) {
		return $b['hours'] <=> $a['hours'];
	} );
	foreach ( array( 'unconfirmed', 'week' ) as $k ) {
		usort( $out[ $k ], function ( $a, $b ) {
			return strcmp( $a['date'], $b['date'] );
		} );
	}
	return $out;
}

/* ---------- Myyjän muistutukset avoimesta tarjouksesta ---------- */

add_action( 'nap_hourly', function () {
	$s = nap_settings();
	if ( ! empty( $s['offer_staff_reminders'] ) && (int) current_time( 'G' ) >= 7 ) {
		nap_offer_staff_watch();
	}
	if ( ! empty( $s['review_enabled'] ) && (int) current_time( 'G' ) >= 10 && (int) current_time( 'G' ) < 19 ) {
		nap_review_requests();
	}
}, 22 );

/**
 * Avoin tarjous, johon asiakas ei ole vastannut: muistutus vastuumyyjälle
 *  s5   – ei vastausta N päivään (asetus, oletus 5)
 *  sexp – voimassaolo päättyy 2 päivän sisällä
 *  sx   – voimassaolo päättyi: sähköposti ja tehtävä "soita ja päivitä tarjous"
 * Jokainen lähtee kerran per tarjousversio. Vanhoista tarjouksista ei lähetetä jälkikäteen ryöppyä.
 */
function nap_offer_staff_watch() {
	global $wpdb;
	$rows  = $wpdb->get_results( 'SELECT * FROM ' . nap_table( 'projects' ) . " WHERE offer IS NOT NULL AND offer LIKE '%\"status\":\"sent\"%' AND approval IS NULL AND lost IS NULL AND stage < 6 LIMIT 200", ARRAY_A ); // phpcs:ignore
	$today = current_time( 'Y-m-d' );
	$wait  = max( 2, (int) nap_settings()['offer_staff_days'] );
	$sent  = 0;
	foreach ( $rows as $p ) {
		$offer = nap_get_offer( $p );
		if ( ! $offer || 'sent' !== $offer['status'] ) {
			continue;
		}
		$done = isset( $offer['staff_reminders'] ) ? (array) $offer['staff_reminders'] : array();
		$days = (int) floor( ( strtotime( $today ) - strtotime( substr( $offer['sent_at'], 0, 10 ) ) ) / DAY_IN_SECONDS );
		$left = ! empty( $offer['valid_until'] ) ? (int) floor( ( strtotime( $offer['valid_until'] ) - strtotime( $today ) ) / DAY_IN_SECONDS ) : 999;
		$due  = '';
		if ( $left < 0 ) {
			$due = in_array( 'sx', $done, true ) || $left < -7 ? '' : 'sx';
		} elseif ( $left <= 2 && $days >= 1 && ! in_array( 'sexp', $done, true ) ) {
			$due = 'sexp';
		} elseif ( $days >= $wait && $days <= 30 && ! in_array( 's5', $done, true ) && ! in_array( 'sexp', $done, true ) ) {
			$due = 's5';
		}
		if ( ! $due ) {
			continue;
		}
		$order = array( 's5', 'sexp', 'sx' );
		$offer['staff_reminders'] = array_values( array_unique( array_merge( $done, array_slice( $order, 0, array_search( $due, $order, true ) + 1 ) ) ) );
		nap_update_project( (int) $p['id'], array( 'offer' => $offer ) );

		$c = nap_get_customer( (int) $p['customer_id'] );
		if ( ! $c ) {
			continue;
		}
		$who   = $c['name'] ?: $c['email'];
		$seen  = ! empty( $offer['viewed_at'] ) ? 'Asiakas avasi tarjouksen ' . date_i18n( 'j.n.', strtotime( $offer['viewed_at'] ) ) . '.' : 'Asiakas ei ole vielä avannut tarjousta.';
		$line  = 'Kohde: ' . $p['title'] . ( $p['address'] ? ', ' . $p['address'] : '' ) . ( (float) $p['value'] > 0 ? "\nHinta: " . number_format( (float) $p['value'], 0, ',', ' ' ) . ' €' : '' )
			. ( $c['phone'] ? "\nPuhelin: " . $c['phone'] : '' );
		$until = ! empty( $offer['valid_until'] ) ? date_i18n( 'j.n.Y', strtotime( $offer['valid_until'] ) ) : '';
		if ( 'sx' === $due ) {
			nap_notify_owner( $p, 'Tarjous vanheni: ' . $who, 'Tarjouksen voimassaolo päättyi',
				array( 'Tarjous oli voimassa ' . $until . ' asti, eikä asiakas vastannut siihen.', $seen, $line, 'Soita asiakkaalle ja lähetä tarvittaessa päivitetty tarjous: se saa uuden voimassaoloajan.' ) );
			nap_create_task( array(
				'project_id'  => (int) $p['id'],
				'customer_id' => (int) $c['id'],
				'title'       => 'Tarjous vanheni: soita ja päivitä tarjous',
				'assignee_id' => $p['owner_id'] ?: (int) nap_settings()['default_owner'],
				'due_date'    => nap_next_workday(),
			) );
			nap_log( (int) $c['id'], (int) $p['id'], 'offerwatch', 'Tarjouksen voimassaolo päättyi ilman vastausta. Muistutus ja tehtävä vastuumyyjälle.' );
		} elseif ( 'sexp' === $due ) {
			nap_notify_owner( $p, 'Tarjous vanhenee pian: ' . $who, 'Tarjous vanhenee ' . ( 0 === $left ? 'tänään' : ( 1 === $left ? 'huomenna' : $until ) ),
				array( 'Avoin tarjous on voimassa enää ' . $until . ' asti.', $seen, $line, 'Nyt on hyvä hetki soittaa asiakkaalle.' ) );
			nap_log( (int) $c['id'], (int) $p['id'], 'offerwatch', 'Muistutus vastuumyyjälle: tarjous vanhenee ' . $until );
		} else {
			nap_notify_owner( $p, 'Tarjous odottaa vastausta: ' . $who, 'Tarjous on odottanut ' . $days . ' päivää',
				array( 'Lähetit tarjouksen ' . date_i18n( 'j.n.', strtotime( $offer['sent_at'] ) ) . ', eikä asiakas ole vielä vastannut.', $seen, $line, $until ? 'Tarjous on voimassa ' . $until . ' asti.' : '' ) );
			nap_log( (int) $c['id'], (int) $p['id'], 'offerwatch', 'Muistutus vastuumyyjälle: tarjous odottanut ' . $days . ' päivää' );
		}
		$sent++;
	}
	return $sent;
}

/* ---------- Arvostelupyyntö ---------- */

function nap_review_url() {
	return esc_url_raw( trim( (string) nap_settings()['review_url'] ) );
}

function nap_review_sent( $customer_id ) {
	global $wpdb;
	return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . nap_table( 'events' ) . " WHERE customer_id = %d AND type = 'review'", $customer_id ) );
}

function nap_mail_review( $customer, $project ) {
	$url   = nap_review_url();
	$owner = $project['owner_id'] ? get_userdata( (int) $project['owner_id'] ) : null;
	$job   = 'asennus' === nap_delivery( $project ) ? 'Ikkuna- ja oviremonttisi on nyt valmis' : 'Tilauksesi on nyt toimitettu';
	return nap_mail( $customer['email'], 'Miten onnistuimme?', 'Kiitos, että valitsit meidät',
		array(
			'Hei ' . nap_first_name( $customer['name'] ) . ',',
			$job . '. Kiitos luottamuksesta!',
			'Olisimme kiitollisia, jos ehtisit kirjoittaa meille lyhyen arvostelun Googleen. Se vie noin minuutin, ja se auttaa muita löytämään luotettavan tekijän.',
			'Jos jokin jäi vaivaamaan, vastaa suoraan tähän viestiin tai soita: asennus 045 7830 4746. Hoidamme asian kuntoon.',
		),
		array( 'Kirjoita arvostelu', $url ), $owner ? $owner->display_name . ' <' . $owner->user_email . '>' : null );
}

/**
 * Lähettää arvostelupyynnön. Palauttaa true tai WP_Errorin. Sama asiakas saa pyynnön automaattisesti vain kerran.
 */
function nap_send_review_request( $p, $manual = false ) {
	global $wpdb;
	$c = nap_get_customer( (int) $p['customer_id'] );
	if ( ! nap_review_url() ) {
		return new WP_Error( 'nap', 'Arvostelulinkki puuttuu: Asetukset → Asiakasportaali → Arvostelupyyntö.' );
	}
	if ( ! $c || ! is_email( $c['email'] ) ) {
		return new WP_Error( 'nap', 'Asiakkaalla ei ole sähköpostiosoitetta.' );
	}
	if ( ! $manual ) {
		if ( nap_review_sent( (int) $c['id'] ) ) {
			return new WP_Error( 'nap', 'Arvostelupyyntö on jo lähetetty.' );
		}
		// Avoin huomautus luovutuksesta: hoidetaan ensin, pyydetään arvostelua vasta sitten.
		$open = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . nap_table( 'tasks' ) . ' WHERE customer_id = %d AND done_at IS NULL AND title LIKE %s', $c['id'], 'Luovutuksen huomautukset%' ) );
		if ( $open ) {
			return new WP_Error( 'nap', 'Luovutuksen huomautukset ovat vielä auki.' );
		}
	}
	if ( ! nap_mail_review( $c, $p ) ) {
		return new WP_Error( 'nap', 'Sähköpostin lähetys epäonnistui.' );
	}
	nap_log( (int) $c['id'], (int) $p['id'], 'review', 'Arvostelupyyntö lähetetty asiakkaalle' . ( $manual ? ' (käsin)' : '' ) );
	return true;
}

/** Valmistuneet kohteet: pyyntö N päivän kuluttua valmistumisesta (enintään 30 päivää vanhoille). */
function nap_review_requests() {
	global $wpdb;
	$days = max( 0, (int) nap_settings()['review_days'] );
	$now  = current_time( 'timestamp' );
	$from = gmdate( 'Y-m-d H:i:s', $now - 30 * DAY_IN_SECONDS );
	$to   = gmdate( 'Y-m-d H:i:s', $now - $days * DAY_IN_SECONDS );
	$pids = $wpdb->get_col( $wpdb->prepare( 'SELECT project_id FROM ' . nap_table( 'events' ) . " WHERE type = 'stage' AND text = %s AND project_id IS NOT NULL GROUP BY project_id HAVING MAX(created_at) BETWEEN %s AND %s LIMIT 50", 'Vaihe: ' . NAP_STAGES[6], $from, $to ) );
	$n    = 0;
	foreach ( $pids as $pid ) {
		$p = nap_get_project( (int) $pid );
		if ( $p && 6 === (int) $p['stage'] && true === nap_send_review_request( $p ) ) {
			$n++;
		}
	}
	return $n;
}

/* ---------- Asiakas ei ostanut ---------- */

function nap_lost_reasons() {
	return array(
		'hinta'      => 'Hinta',
		'kilpailija' => 'Valitsi toisen toimijan',
		'siirtyi'    => 'Ei ajankohtainen, hanke siirtyi',
		'tavoitettu' => 'Asiakasta ei tavoitettu',
		'muu'        => 'Muu syy',
	);
}

/**
 * Kohde merkitään menetetyksi: se poistuu myyntiputkesta ja tehtävälistoilta, avoimet tehtävät suljetaan
 * ja asiakkaan tarjousmuistutukset loppuvat. Asiakkaalle ei lähde viestiä. Merkinnän voi perua.
 */
function nap_api_lost( WP_REST_Request $req ) {
	global $wpdb;
	$p = nap_get_project( (int) $req['id'] );
	if ( ! nap_can_see_project( $p ) ) {
		return nap_err( 'Ei oikeutta tähän kohteeseen.' );
	}
	$offer = nap_get_offer( $p );
	if ( $req->get_param( 'undo' ) ) {
		if ( empty( $p['lost'] ) ) {
			return nap_project_out( $p );
		}
		$data = array( 'lost' => null );
		if ( $offer && 'lost' === $offer['status'] ) {
			$offer['status'] = 'sent';
			$data['offer']   = $offer;
		}
		nap_update_project( (int) $p['id'], $data );
		nap_log( (int) $p['customer_id'], (int) $p['id'], 'lost', 'Kohde palautettu myyntiin' );
		return nap_project_out( nap_get_project( (int) $p['id'] ) );
	}
	if ( (int) $p['stage'] >= 6 ) {
		return nap_err( 'Valmista kohdetta ei voi merkitä menetetyksi.', 409 );
	}
	if ( ! empty( $p['lost'] ) ) {
		return nap_err( 'Kohde on jo merkitty: asiakas ei ostanut.', 409 );
	}
	$reasons = nap_lost_reasons();
	$reason  = sanitize_key( (string) $req->get_param( 'reason' ) );
	if ( ! isset( $reasons[ $reason ] ) ) {
		return nap_err( 'Valitse syy.', 400 );
	}
	$me   = wp_get_current_user();
	$note = mb_substr( sanitize_textarea_field( (string) $req->get_param( 'note' ) ), 0, 1000 );
	$data = array( 'lost' => array( 'at' => nap_now(), 'by' => (int) $me->ID, 'by_name' => $me->display_name, 'reason' => $reason, 'reason_label' => $reasons[ $reason ], 'note' => $note ) );
	if ( $offer && 'sent' === $offer['status'] ) {
		$offer['status']      = 'lost'; // tarjous sulkeutuu asiakkaalta ja muistutukset loppuvat
		$offer['answered_at'] = nap_now();
		$data['offer']        = $offer;
	}
	nap_update_project( (int) $p['id'], $data );
	$closed = (int) $wpdb->query( $wpdb->prepare( 'UPDATE ' . nap_table( 'tasks' ) . ' SET done_at = %s WHERE project_id = %d AND done_at IS NULL', nap_now(), $p['id'] ) );
	delete_transient( nap_accept_code_key( $p ) );
	nap_log( (int) $p['customer_id'], (int) $p['id'], 'lost', 'Asiakas ei ostanut. Syy: ' . $reasons[ $reason ] . ( $note ? '. ' . $note : '' ) . ( $closed ? ' Avoimet tehtävät suljettu (' . $closed . ').' : '' ) );
	return nap_project_out( nap_get_project( (int) $p['id'] ) );
}

/* ---------- REST ---------- */

function nap_api_today() {
	return nap_today_data();
}

function nap_api_review( WP_REST_Request $req ) {
	$p = nap_get_project( (int) $req['id'] );
	if ( ! nap_can_see_project( $p ) ) {
		return nap_err( 'Ei oikeutta tähän kohteeseen.' );
	}
	if ( 6 !== (int) $p['stage'] ) {
		return nap_err( 'Arvostelua pyydetään vasta, kun kohde on valmis.', 409 );
	}
	$r = nap_send_review_request( $p, true );
	return is_wp_error( $r ) ? nap_err( $r->get_error_message(), 400 ) : array( 'ok' => true );
}

add_action( 'rest_api_init', function () {
	$perm = function () {
		return current_user_can( 'nap_access' );
	};
	register_rest_route( 'nap/v1', '/today', array( 'methods' => 'GET', 'callback' => 'nap_api_today', 'permission_callback' => $perm ) );
	register_rest_route( 'nap/v1', '/projects/(?P<id>\d+)/lost', array( 'methods' => 'POST', 'callback' => 'nap_api_lost', 'permission_callback' => $perm ) );
	register_rest_route( 'nap/v1', '/projects/(?P<id>\d+)/review', array( 'methods' => 'POST', 'callback' => 'nap_api_review', 'permission_callback' => $perm ) );
} );
