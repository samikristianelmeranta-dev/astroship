<?php
/**
 * Nordicin henkilökunnan rajapinta (/wp-json/nap/v1/...), jota CRM-sovellus käyttää.
 * Kirjautuminen: WordPressin istunto + wp_rest-nonce. Jokainen pyyntö tarkistaa oikeuden
 * kohteen/asiakkaan tasolla (asentaja näkee vain omat kohteensa).
 */

defined( 'ABSPATH' ) || exit;

add_action( 'rest_api_init', function () {
	$ns   = 'nap/v1';
	$perm = function () {
		return current_user_can( 'nap_access' );
	};
	$r = function ( $route, $method, $cb ) use ( $ns, $perm ) {
		register_rest_route( $ns, $route, array( 'methods' => $method, 'callback' => $cb, 'permission_callback' => $perm ) );
	};
	$r( '/bootstrap', 'GET', 'nap_api_bootstrap' );
	$r( '/board', 'GET', 'nap_api_board' );
	$r( '/projects/(?P<id>\d+)', 'POST', 'nap_api_update_project' );
	$r( '/customers', 'GET', 'nap_api_customers' );
	$r( '/customers', 'POST', 'nap_api_create_customer' );
	$r( '/customers/(?P<id>\d+)', 'GET', 'nap_api_customer' );
	$r( '/customers/(?P<id>\d+)', 'POST', 'nap_api_update_customer' );
	$r( '/customers/(?P<id>\d+)/note', 'POST', 'nap_api_note' );
	$r( '/customers/(?P<id>\d+)/invite', 'POST', 'nap_api_invite' );
	register_rest_route( $ns, '/customers/delete', array( 'methods' => 'POST', 'callback' => 'nap_api_delete_customers', 'permission_callback' => function () {
		return current_user_can( 'nap_all' ); // vain osakas poistaa
	} ) );
	$r( '/projects/(?P<id>\d+)/approve', 'POST', 'nap_api_approve' );
	register_rest_route( $ns, '/calc-template', array( 'methods' => 'POST', 'callback' => 'nap_api_save_calc_template', 'permission_callback' => function () {
		return current_user_can( 'nap_all' ); // laskurin yhteinen pohja: vain osakas muuttaa
	} ) );
	$r( '/tasks', 'GET', 'nap_api_tasks' );
	$r( '/tasks', 'POST', 'nap_api_create_task' );
	$r( '/tasks/(?P<id>\d+)', 'POST', 'nap_api_update_task' );
} );

function nap_err( $msg, $code = 403 ) {
	return new WP_Error( 'nap_error', $msg, array( 'status' => $code ) );
}

function nap_user_name( $id ) {
	if ( ! $id ) {
		return '';
	}
	$u = get_userdata( (int) $id );
	return $u ? $u->display_name : '';
}

function nap_project_out( $p, $customer = null ) {
	return array(
		'id'           => (int) $p['id'],
		'customer_id'  => (int) $p['customer_id'],
		'customer'     => $customer ? $customer['name'] : '',
		'title'        => $p['title'],
		'address'      => $p['address'],
		'stage'        => (int) $p['stage'],
		'value'        => (float) $p['value'],
		'owner_id'     => $p['owner_id'] ? (int) $p['owner_id'] : null,
		'installer_id' => $p['installer_id'] ? (int) $p['installer_id'] : null,
		'details'      => (string) $p['details'],
		'delivery'     => nap_delivery( $p ),
		'offer'        => nap_get_offer( $p ),
		'approval'     => ! empty( $p['approval'] ) ? json_decode( $p['approval'], true ) : null,
		'lost'         => ! empty( $p['lost'] ) ? json_decode( $p['lost'], true ) : null,
		'updated_at'   => $p['updated_at'],
	);
}

function nap_api_bootstrap() {
	$me = wp_get_current_user();
	return array(
		'me'     => array( 'id' => (int) $me->ID, 'name' => $me->display_name, 'role' => nap_staff_role( $me->ID ), 'inbox' => nap_can_inbox( $me->ID ), 'twofa' => nap_user_has_2fa( $me->ID ), 'staff' => current_user_can( 'nap_users' ) && current_user_can( 'nap_all' ) ),
		'review' => ! empty( nap_settings()['review_enabled'] ) && '' !== nap_review_url(),
		'users'  => nap_staff_users(),
		'stages' => NAP_STAGES,
		'offer_days' => (int) nap_settings()['offer_days'],
		'deliveries' => nap_deliveries(),
		'lost_reasons' => nap_lost_reasons(),
		'measure_terms' => (string) nap_settings()['measure_terms'],
		'calc_template' => nap_calc_template(),
		'today'  => current_time( 'Y-m-d' ),
	);
}

/** Laskurin yhteinen pohja: omat rivit (nimi, yksikkö, hinta, tarvikkeet) ja kaikkien rivien järjestys. */
function nap_calc_template() {
	$t = get_option( 'nap_calc_template' );
	return is_array( $t ) ? $t : array( 'services' => array(), 'order' => array() );
}

function nap_api_save_calc_template( WP_REST_Request $req ) {
	$in  = (array) $req->get_json_params();
	$out = array( 'services' => array(), 'order' => array() );
	foreach ( array_slice( isset( $in['services'] ) && is_array( $in['services'] ) ? $in['services'] : array(), 0, 60 ) as $s ) {
		if ( ! is_array( $s ) || ! isset( $s['id'], $s['name'] ) || ! preg_match( '/^oma-\d{1,6}$/', (string) $s['id'] ) ) {
			continue;
		}
		$name = mb_substr( sanitize_text_field( (string) $s['name'] ), 0, 120 );
		if ( '' === $name ) {
			continue;
		}
		$row = array( 'id' => (string) $s['id'], 'name' => $name );
		foreach ( array( 'unit', 'price', 'mat' ) as $k ) {
			$row[ $k ] = isset( $s[ $k ] ) && is_scalar( $s[ $k ] ) ? mb_substr( sanitize_text_field( (string) $s[ $k ] ), 0, 20 ) : '';
		}
		$out['services'][] = $row;
	}
	foreach ( array_slice( isset( $in['order'] ) && is_array( $in['order'] ) ? $in['order'] : array(), 0, 150 ) as $id ) {
		if ( is_string( $id ) && preg_match( '/^[a-z0-9-]{1,40}$/', $id ) ) {
			$out['order'][] = $id;
		}
	}
	update_option( 'nap_calc_template', $out, false );
	return $out;
}

function nap_api_board() {
	global $wpdb;
	$rows = $wpdb->get_results( 'SELECT p.*, c.name AS cname FROM ' . nap_table( 'projects' ) . ' p JOIN ' . nap_table( 'customers' ) . ' c ON c.id = p.customer_id ORDER BY p.updated_at DESC LIMIT 500', ARRAY_A );
	$out  = array();
	foreach ( $rows as $p ) {
		if ( nap_can_see_project( $p ) ) {
			$out[] = nap_project_out( $p, array( 'name' => $p['cname'] ) );
		}
	}
	return $out;
}

function nap_api_update_project( WP_REST_Request $req ) {
	$p = nap_get_project( (int) $req['id'] );
	if ( ! nap_can_see_project( $p ) ) {
		return nap_err( 'Ei oikeutta tähän kohteeseen.' );
	}
	$data = array();
	foreach ( array( 'title', 'address', 'details', 'value', 'stage', 'installer_id', 'owner_id', 'delivery' ) as $k ) {
		if ( null !== $req->get_param( $k ) ) {
			$data[ $k ] = $req->get_param( $k );
		}
	}
	if ( isset( $data['owner_id'] ) && ! current_user_can( 'nap_all' ) ) {
		unset( $data['owner_id'] ); // vain osakas vaihtaa vastuumyyjää
	}
	foreach ( array( 'owner_id', 'installer_id' ) as $k ) {
		if ( ! empty( $data[ $k ] ) && ! user_can( (int) $data[ $k ], 'nap_access' ) ) {
			return nap_err( 'Valittu henkilö ei ole Nordicin käyttäjä.', 400 );
		}
	}
	$old_stage = (int) $p['stage'];
	nap_update_project( (int) $p['id'], $data );
	$p = nap_get_project( (int) $p['id'] );

	if ( isset( $data['stage'] ) && (int) $p['stage'] !== $old_stage ) {
		$c = nap_get_customer( (int) $p['customer_id'] );
		nap_log( $c['id'], $p['id'], 'stage', 'Vaihe: ' . nap_stage_names( nap_delivery( $p ) )[ (int) $p['stage'] ], true );
		// Vaihe 2 (tarjous) ilmoitetaan tarjouksen omalla viestillä, kun tarjous lähetetään.
		if ( nap_settings()['notify_stage'] && (int) $p['stage'] > $old_stage && 2 !== (int) $p['stage'] && $c['email'] ) {
			if ( nap_mail_stage( $c, $p, home_url( '/oma-kohde/' ) ) ) {
				nap_log( $c['id'], $p['id'], 'mail', 'Asiakkaalle ilmoitettu vaiheesta: ' . NAP_STAGES[ (int) $p['stage'] ] );
			}
		}
		nap_on_stage_change( $p, $old_stage );
	}
	if ( isset( $data['value'] ) ) {
		nap_log( $p['customer_id'], $p['id'], 'edit', 'Kohteen arvo päivitetty: ' . number_format( (float) $p['value'], 0, ',', ' ' ) . ' €' );
	}
	if ( isset( $data['delivery'] ) ) {
		nap_log( $p['customer_id'], $p['id'], 'edit', 'Toimitustapa: ' . nap_deliveries()[ nap_delivery( $p ) ] );
	}
	if ( array_key_exists( 'installer_id', $data ) ) {
		nap_log( $p['customer_id'], $p['id'], 'edit', 'Asentaja: ' . ( nap_user_name( $p['installer_id'] ) ?: 'ei valittu' ) );
	}
	return nap_project_out( $p );
}

function nap_api_customers( WP_REST_Request $req ) {
	global $wpdb;
	$q    = trim( (string) $req->get_param( 'q' ) );
	$sql  = 'SELECT * FROM ' . nap_table( 'customers' );
	$args = array();
	if ( '' !== $q ) {
		$like = '%' . $wpdb->esc_like( $q ) . '%';
		$sql .= ' WHERE name LIKE %s OR email LIKE %s OR address LIKE %s OR city LIKE %s OR phone LIKE %s';
		$args = array( $like, $like, $like, $like, $like );
	}
	$sql .= ' ORDER BY updated_at DESC LIMIT 300';
	$rows = $args ? $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ) : $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore
	$out  = array();
	foreach ( $rows as $c ) {
		if ( ! nap_can_see_customer( $c ) ) {
			continue;
		}
		$projects = nap_customer_projects( (int) $c['id'] );
		$stage    = $projects ? max( array_map( function ( $p ) { return (int) $p['stage']; }, $projects ) ) : 0;
		$lost     = $projects && ! array_filter( $projects, function ( $p ) { return empty( $p['lost'] ); } ); // kaikki kohteet: ei ostanut
		$out[]    = array( 'lost' => $lost, 'id' => (int) $c['id'], 'name' => $c['name'], 'address' => trim( $c['address'] . ', ' . $c['city'], ', ' ), 'phone' => $c['phone'], 'email' => $c['email'], 'source' => $c['source'], 'stage' => $stage );
	}
	return $out;
}

function nap_api_customer( WP_REST_Request $req ) {
	global $wpdb;
	$c = nap_get_customer( (int) $req['id'] );
	if ( ! nap_can_see_customer( $c ) ) {
		return nap_err( 'Ei oikeutta tähän asiakkaaseen.' );
	}
	$projects = array();
	$seen     = array();
	foreach ( nap_customer_projects( (int) $c['id'] ) as $p ) {
		if ( nap_can_see_project( $p ) ) {
			$projects[] = nap_project_out( $p );
			$seen[]     = (int) $p['id'];
		}
	}
	$all   = current_user_can( 'nap_all' );
	$me    = get_current_user_id();
	// Asentaja näkee vain omien kohteidensa tehtävät ja historian (ei hintoja tai muistiinpanoja muista kohteista).
	$mine  = function ( $row, $user_col ) use ( $all, $seen, $me ) {
		return $all || ( $row['project_id'] ? in_array( (int) $row['project_id'], $seen, true ) : (int) $row[ $user_col ] === $me );
	};
	$tasks = array_values( array_filter( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . nap_table( 'tasks' ) . ' WHERE customer_id = %d AND done_at IS NULL ORDER BY due_date IS NULL, due_date ASC', $c['id'] ), ARRAY_A ), function ( $t ) use ( $mine ) {
		return $mine( $t, 'assignee_id' );
	} ) );
	$refs  = $all ? $wpdb->get_results( $wpdb->prepare( 'SELECT id, name FROM ' . nap_table( 'customers' ) . ' WHERE referred_by = %d', $c['id'] ), ARRAY_A ) : array();
	$by    = $all && $c['referred_by'] ? nap_get_customer( (int) $c['referred_by'] ) : null;
	$events = array_values( array_map( function ( $e ) {
		return array( 'type' => $e['type'], 'text' => $e['text'], 'at' => $e['created_at'], 'by' => nap_user_name( $e['user_id'] ), 'for_customer' => (bool) $e['for_customer'] );
	}, array_filter( nap_customer_events( (int) $c['id'] ), function ( $e ) use ( $mine ) {
		return $mine( $e, 'user_id' );
	} ) ) );
	foreach ( $refs as &$r ) {
		$rp       = nap_customer_projects( (int) $r['id'] );
		$r['stage'] = $rp ? max( array_map( function ( $p ) { return (int) $p['stage']; }, $rp ) ) : 0;
	}
	return array(
		'id'          => (int) $c['id'],
		'name'        => $c['name'],
		'email'       => $c['email'],
		'phone'       => $c['phone'],
		'address'     => $c['address'],
		'city'        => $c['city'],
		'source'      => $c['source'],
		'owner_id'    => $c['owner_id'] ? (int) $c['owner_id'] : null,
		'ref_code'    => $c['ref_code'],
		'referred_by' => $by ? array( 'id' => (int) $by['id'], 'name' => $by['name'] ) : null,
		'referrals'   => $refs,
		'projects'    => $projects,
		'tasks'       => array_map( 'nap_task_out', $tasks ),
		'events'      => $events,
		'visits'      => array_values( array_filter( array_map( function ( $v ) {
			return nap_can_see_visit( $v ) ? nap_visit_out( $v ) : null;
		}, $wpdb->get_results( $wpdb->prepare( 'SELECT v.* FROM ' . nap_table( 'visits' ) . ' v JOIN ' . nap_table( 'projects' ) . ' p ON p.id = v.project_id WHERE p.customer_id = %d ORDER BY v.start_at DESC LIMIT 50', $c['id'] ), ARRAY_A ) ) ) ),
		'created_at'  => $c['created_at'],
	);
}

/**
 * Käsin syötetty tarjouspyyntö (puhelu, messut, paikan päällä, sähköposti).
 * Uusi asiakas tai uusi kohde olemassa olevalle asiakkaalle (customer_id tai sama sähköposti).
 */
function nap_api_create_customer( WP_REST_Request $req ) {
	$email = sanitize_email( (string) $req->get_param( 'email' ) );
	$name  = sanitize_text_field( (string) $req->get_param( 'name' ) );
	$me    = get_current_user_id();
	$all   = current_user_can( 'nap_all' );

	$customer = null;
	if ( $req->get_param( 'customer_id' ) ) {
		$customer = nap_get_customer( (int) $req->get_param( 'customer_id' ) );
		if ( ! nap_can_see_customer( $customer ) ) {
			return nap_err( 'Ei oikeutta tähän asiakkaaseen.' );
		}
	} elseif ( $email ) {
		if ( ! is_email( $email ) ) {
			return nap_err( 'Sähköpostiosoite ei kelpaa.', 400 );
		}
		$customer = nap_find_customer_by_email( $email );
		if ( $customer && ! nap_can_see_customer( $customer ) && ! $all ) {
			return nap_err( 'Tällä sähköpostilla on jo asiakas. Pyydä osakasta lisäämään kohde.', 409 );
		}
	}
	if ( ! $customer && ! $name ) {
		return nap_err( 'Anna asiakkaan nimi.', 400 );
	}
	if ( ! $customer && ! $email && ! $req->get_param( 'phone' ) ) {
		return nap_err( 'Anna puhelinnumero tai sähköposti.', 400 );
	}

	$source   = sanitize_text_field( (string) $req->get_param( 'source' ) ) ?: 'Muu';
	$owner    = $all ? ( (int) $req->get_param( 'owner_id' ) ?: $me ) : ( (int) nap_settings()['default_owner'] ?: $me );
	$referrer = null;
	if ( $req->get_param( 'referrer_id' ) ) {
		$referrer = nap_get_customer( (int) $req->get_param( 'referrer_id' ) );
		if ( ! nap_can_see_customer( $referrer ) || ( $customer && (int) $referrer['id'] === (int) $customer['id'] ) ) {
			$referrer = null;
		}
	}

	$existing = (bool) $customer;
	if ( $customer ) {
		$cid = (int) $customer['id'];
	} else {
		$cid = nap_create_customer( array(
			'name'        => $name,
			'email'       => $email,
			'phone'       => $req->get_param( 'phone' ),
			'address'     => $req->get_param( 'address' ),
			'city'        => $req->get_param( 'city' ),
			'source'      => $referrer ? 'Suosittelu' : $source,
			'referred_by' => $referrer ? (int) $referrer['id'] : null,
			'owner_id'    => $owner,
		) );
	}
	$c       = nap_get_customer( $cid );
	$address = trim( (string) $req->get_param( 'address' ) . ', ' . (string) $req->get_param( 'city' ), ', ' );
	$message = sanitize_textarea_field( (string) $req->get_param( 'message' ) );
	$measure = sanitize_text_field( (string) $req->get_param( 'measure_date' ) );
	$delivery = nap_delivery( array( 'delivery' => (string) $req->get_param( 'delivery' ) ) );
	$measure = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $measure ) ? $measure : '';
	$pid     = nap_create_project( array(
		'customer_id'  => $cid,
		'title'        => sanitize_text_field( (string) $req->get_param( 'title' ) ) ?: 'Ikkuna- ja oviremontti',
		'address'      => $address ?: trim( $c['address'] . ', ' . $c['city'], ', ' ),
		'stage'        => $measure ? 1 : 0,
		'delivery'     => $delivery,
		'owner_id'     => $existing && $c['owner_id'] ? (int) $c['owner_id'] : $owner,
		'installer_id' => $all ? null : $me,
		'details'      => $message,
	) );
	$by = wp_get_current_user()->display_name;
	nap_log( $cid, $pid, 'request', 'Tarjouspyyntö vastaanotettu (' . $source . ')' . ( $referrer ? ', suositteli ' . $referrer['name'] : '' ), true );
	nap_log( $cid, $pid, 'note', 'Kirjattu käsin: ' . $by . ( $message ? '. ' . $message : '' ) );

	$assignee = $all ? ( $existing && $c['owner_id'] ? (int) $c['owner_id'] : $owner ) : $me;
	$label    = $c['name'] ?: $c['email'];
	if ( $measure ) {
		nap_log( $cid, $pid, 'stage', 'Vaihe: ' . NAP_STAGES[1], true );
		nap_create_task( array( 'project_id' => $pid, 'customer_id' => $cid, 'title' => 'Mittauskäynti: ' . $label, 'assignee_id' => $assignee, 'due_date' => $measure ) );
	} elseif ( 'none' !== $req->get_param( 'task' ) ) {
		nap_create_task( array( 'project_id' => $pid, 'customer_id' => $cid, 'title' => nap_first_task_title( $delivery ) . ': ' . $label, 'assignee_id' => $assignee, 'due_date' => nap_next_workday() ) );
	}

	$sent = false;
	if ( $req->get_param( 'send_link' ) && $c['email'] ) {
		nap_mail_welcome( $c, nap_create_login_link( $cid ), $measure, $delivery );
		nap_log( $cid, $pid, 'mail', 'Kiitosviesti ja Oma kohde -linkki lähetetty asiakkaalle' );
		$sent = true;
	}
	return array( 'id' => $cid, 'project_id' => $pid, 'existing' => $existing, 'mailed' => $sent );
}

function nap_api_update_customer( WP_REST_Request $req ) {
	$c = nap_get_customer( (int) $req['id'] );
	if ( ! nap_can_see_customer( $c ) ) {
		return nap_err( 'Ei oikeutta tähän asiakkaaseen.' );
	}
	$data = array();
	foreach ( array( 'name', 'email', 'phone', 'address', 'city', 'source' ) as $k ) {
		if ( null !== $req->get_param( $k ) ) {
			$data[ $k ] = $req->get_param( $k );
		}
	}
	if ( null !== $req->get_param( 'owner_id' ) && current_user_can( 'nap_all' ) ) {
		$data['owner_id'] = (int) $req->get_param( 'owner_id' );
	}
	if ( isset( $data['email'] ) && $data['email'] && ! is_email( $data['email'] ) ) {
		return nap_err( 'Sähköpostiosoite ei kelpaa.', 400 );
	}
	nap_update_customer( (int) $c['id'], $data );
	nap_log( $c['id'], null, 'edit', 'Asiakastiedot päivitetty' );
	return nap_api_customer_by_id( (int) $c['id'] );
}

function nap_api_customer_by_id( $id ) {
	$r = new WP_REST_Request( 'GET' );
	$r->set_url_params( array( 'id' => $id ) );
	return nap_api_customer( $r );
}

function nap_api_note( WP_REST_Request $req ) {
	$c    = nap_get_customer( (int) $req['id'] );
	$text = sanitize_textarea_field( (string) $req->get_param( 'text' ) );
	if ( ! nap_can_see_customer( $c ) ) {
		return nap_err( 'Ei oikeutta tähän asiakkaaseen.' );
	}
	if ( '' === $text ) {
		return nap_err( 'Kirjoita muistiinpano.', 400 );
	}
	$pid = (int) $req->get_param( 'project_id' );
	if ( $pid ) {
		$p = nap_get_project( $pid );
		if ( ! nap_can_see_project( $p ) || (int) $p['customer_id'] !== (int) $c['id'] ) {
			return nap_err( 'Ei oikeutta tähän kohteeseen.' );
		}
	}
	nap_log( $c['id'], $pid ?: null, 'note', $text );
	return array( 'ok' => true );
}

function nap_api_invite( WP_REST_Request $req ) {
	$c = nap_get_customer( (int) $req['id'] );
	if ( ! nap_can_see_customer( $c ) ) {
		return nap_err( 'Ei oikeutta tähän asiakkaaseen.' );
	}
	if ( ! is_email( $c['email'] ) ) {
		return nap_err( 'Asiakkaalla ei ole sähköpostiosoitetta.', 400 );
	}
	$ok = nap_mail_login_link( $c, nap_create_login_link( (int) $c['id'] ) );
	nap_log( $c['id'], null, 'mail', 'Oma kohde -kirjautumislinkki lähetetty asiakkaalle' );
	return array( 'ok' => (bool) $ok );
}

/* ---------- Tehtävät ---------- */

function nap_task_out( $t ) {
	$c = $t['customer_id'] ? nap_get_customer( (int) $t['customer_id'] ) : null;
	return array(
		'id'          => (int) $t['id'],
		'title'       => $t['title'],
		'customer_id' => $t['customer_id'] ? (int) $t['customer_id'] : null,
		'customer'    => $c ? $c['name'] : '',
		'address'     => $c ? trim( $c['address'] . ', ' . $c['city'], ', ' ) : '',
		'project_id'  => $t['project_id'] ? (int) $t['project_id'] : null,
		'assignee_id' => $t['assignee_id'] ? (int) $t['assignee_id'] : null,
		'due_date'    => $t['due_date'],
		'done'        => (bool) $t['done_at'],
	);
}

function nap_can_see_task( $t ) {
	if ( ! $t ) {
		return false;
	}
	if ( current_user_can( 'nap_all' ) || (int) $t['assignee_id'] === get_current_user_id() || (int) $t['created_by'] === get_current_user_id() ) {
		return true;
	}
	return $t['project_id'] && nap_can_see_project( nap_get_project( (int) $t['project_id'] ) );
}

function nap_api_tasks( WP_REST_Request $req ) {
	global $wpdb;
	$rows = $wpdb->get_results( 'SELECT * FROM ' . nap_table( 'tasks' ) . ' WHERE done_at IS NULL OR done_at > DATE_SUB(NOW(), INTERVAL 14 DAY) ORDER BY done_at IS NOT NULL, due_date IS NULL, due_date ASC LIMIT 500', ARRAY_A );
	$out  = array();
	foreach ( $rows as $t ) {
		if ( nap_can_see_task( $t ) ) {
			$out[] = nap_task_out( $t );
		}
	}
	return $out;
}

function nap_api_create_task( WP_REST_Request $req ) {
	$title = sanitize_text_field( (string) $req->get_param( 'title' ) );
	if ( '' === $title ) {
		return nap_err( 'Kirjoita tehtävä.', 400 );
	}
	$cid = (int) $req->get_param( 'customer_id' );
	if ( $cid && ! nap_can_see_customer( nap_get_customer( $cid ) ) ) {
		return nap_err( 'Ei oikeutta tähän asiakkaaseen.' );
	}
	$assignee = (int) $req->get_param( 'assignee_id' ) ?: get_current_user_id();
	if ( ! current_user_can( 'nap_all' ) ) {
		$assignee = get_current_user_id(); // asentaja tekee tehtäviä itselleen
	}
	if ( ! user_can( $assignee, 'nap_access' ) ) {
		return nap_err( 'Valittu henkilö ei ole Nordicin käyttäjä.', 400 );
	}
	$pid = (int) $req->get_param( 'project_id' );
	if ( $pid ) {
		$p = nap_get_project( $pid );
		if ( ! nap_can_see_project( $p ) || ( $cid && (int) $p['customer_id'] !== (int) $cid ) ) {
			return nap_err( 'Ei oikeutta tähän kohteeseen.' );
		}
	}
	$id = nap_create_task( array(
		'title'       => $title,
		'customer_id' => $cid ?: null,
		'project_id'  => $pid ?: null,
		'assignee_id' => $assignee,
		'due_date'    => (string) $req->get_param( 'due_date' ),
	) );
	if ( $cid ) {
		nap_log( $cid, null, 'task', 'Tehtävä: ' . $title . ' (' . nap_user_name( $assignee ) . ')' );
	}
	return nap_task_out( nap_get_task( $id ) );
}

function nap_api_update_task( WP_REST_Request $req ) {
	global $wpdb;
	$t = nap_get_task( (int) $req['id'] );
	if ( ! nap_can_see_task( $t ) ) {
		return nap_err( 'Ei oikeutta tähän tehtävään.' );
	}
	if ( null !== $req->get_param( 'done' ) ) {
		$done = rest_sanitize_boolean( $req->get_param( 'done' ) );
		$wpdb->update( nap_table( 'tasks' ), array( 'done_at' => $done ? nap_now() : null ), array( 'id' => (int) $t['id'] ) );
		if ( $done && $t['customer_id'] ) {
			nap_log( $t['customer_id'], $t['project_id'], 'task', 'Tehty: ' . $t['title'] );
		}
	}
	return nap_task_out( nap_get_task( (int) $t['id'] ) );
}

/* ---------- Tarjouksen hyväksyntä asiakkaan puolesta ---------- */

function nap_approval_methods() {
	return array(
		'puhelin'    => 'puhelimessa',
		'paikan'     => 'paikan päällä',
		'sahkoposti' => 'sähköpostilla',
		'viesti'     => 'WhatsAppissa tai tekstiviestillä',
		'paperi'     => 'allekirjoittamalla paperisen tarjouksen',
		'portaali'   => 'Oma kohde -sivulla',
	);
}

function nap_payment_methods() {
	return array(
		'holvi'    => 'Lasku (Holvi)',
		'rahoitus' => 'Skaala-rahoitus (OP)',
		'auki'     => 'Ei vielä sovittu',
	);
}

/**
 * Myyjä tai asentaja kirjaa, että asiakas hyväksyi tarjouksen (puhelimessa, paikan päällä tms.).
 * Kohde siirtyy vaiheeseen Hyväksytty, hyväksynnän tiedot tallentuvat ja asiakas saa halutessaan vahvistuksen.
 */
function nap_api_approve( WP_REST_Request $req ) {
	$p = nap_get_project( (int) $req['id'] );
	if ( ! nap_can_see_project( $p ) ) {
		return nap_err( 'Ei oikeutta tähän kohteeseen.' );
	}
	$me = wp_get_current_user();
	$r  = nap_record_approval( $p, array(
		'value'   => $req->get_param( 'value' ),
		'how'     => (string) $req->get_param( 'how' ),
		'payment' => (string) $req->get_param( 'payment' ),
		'note'    => (string) $req->get_param( 'note' ),
		'by'      => (int) $me->ID,
		'by_name' => $me->display_name,
		'confirm' => (bool) $req->get_param( 'confirm' ),
	) );
	return is_wp_error( $r ) ? nap_err( $r->get_error_message(), (int) $r->get_error_data() ?: 400 ) : nap_project_out( $r );
}

/**
 * Tallentaa tarjouksen hyväksynnän: henkilökunta asiakkaan puolesta (by > 0) tai asiakas itse Oma kohde -sivulla (by = 0).
 * Palauttaa päivitetyn kohteen tai WP_Errorin.
 */
function nap_record_approval( $p, $args ) {
	if ( ! empty( $p['approval'] ) ) {
		return new WP_Error( 'nap', 'Tarjous on jo merkitty hyväksytyksi.', 409 );
	}
	$value   = (float) str_replace( array( ' ', ',' ), array( '', '.' ), (string) $args['value'] );
	$how     = (string) $args['how'];
	$methods = nap_approval_methods();
	$pays    = nap_payment_methods();
	// Laskutus hoidetaan CRM:n ulkopuolella: maksutapaa ei enää kysytä (vanhat kirjaukset säilyvät).
	$payment = isset( $pays[ (string) ( $args['payment'] ?? '' ) ] ) ? (string) $args['payment'] : 'auki';
	$in_pdf = ! empty( $args['price_in_pdf'] ); // asiakas hyväksyi PDF-tarjouksen: hinta on PDF:ssä
	if ( $value <= 0 && ! $in_pdf ) {
		return new WP_Error( 'nap', 'Anna hyväksytty hinta.', 400 );
	}
	if ( ! isset( $methods[ $how ] ) ) {
		return new WP_Error( 'nap', 'Valitse, miten asiakas hyväksyi.', 400 );
	}
	$staff    = (int) $args['by'] > 0;
	$approval = array(
		'at'        => nap_now(),
		'by'        => (int) $args['by'],
		'by_name'   => (string) $args['by_name'],
		'how'       => $how,
		'how_label' => $methods[ $how ],
		'payment'   => $payment,
		'pay_label' => $pays[ $payment ],
		'value'     => max( 0, $value ),
		'price_in_pdf' => $in_pdf,
		'note'      => sanitize_textarea_field( (string) ( $args['note'] ?? '' ) ),
	);
	if ( ! empty( $args['verify'] ) && is_array( $args['verify'] ) ) {
		$approval['verify'] = $args['verify']; // sähköpostikoodilla vahvistettu hyväksyntä: todiste talteen
	}
	$old  = (int) $p['stage'];
	$data = array(
		'stage'    => max( 3, $old ),
		'approval' => $approval,
		'lost'     => null, // hyväksyntä kumoaa merkinnän "asiakas ei ostanut"
	);
	if ( $value > 0 ) {
		$data['value'] = $value;
	}
	$offer = nap_get_offer( $p );
	if ( $offer ) {
		$offer['status']      = 'accepted';
		$offer['answered_at'] = nap_now();
		$data['offer']        = $offer;
	}
	nap_update_project( (int) $p['id'], $data );
	$p   = nap_get_project( (int) $p['id'] );
	$c   = nap_get_customer( (int) $p['customer_id'] );
	$eur = number_format( $value, 0, ',', ' ' ) . ' €';

	nap_log( $c['id'], $p['id'], 'approval', 'Tarjous hyväksytty' . ( $in_pdf ? '' : ' (' . $eur . ')' ), true );
	nap_log( $c['id'], $p['id'], 'approval', ( $staff ? 'Hyväksytty asiakkaan puolesta: asiakas hyväksyi ' . $methods[ $how ] . ', kirjasi ' . $approval['by_name'] : 'Asiakas hyväksyi tarjouksen Oma kohde -sivulla' )
		. '.' . ( 'auki' !== $payment ? ' Maksutapa: ' . $pays[ $payment ] . '.' : '' ) . ( $approval['note'] ? ' ' . $approval['note'] : '' ) );
	if ( ! empty( $approval['verify'] ) ) {
		$vf = $approval['verify'];
		nap_log( $c['id'], $p['id'], 'approval', 'Hyväksyntä vahvistettu sähköpostikoodilla. Hyväksyjä: ' . $vf['name'] . ', sähköposti: ' . $vf['email'] . ', IP-osoite: ' . ( $vf['ip'] ?: 'ei tiedossa' )
			. ', tarjouksen versio ' . (int) $vf['offer_version'] . ( $vf['file_sha256'] ? ', PDF:n tiiviste ' . substr( $vf['file_sha256'], 0, 16 ) . '…' : '' ) . '.' );
	}
	if ( $old < 3 ) {
		nap_on_stage_change( $p, $old );
	}
	if ( 'rahoitus' === $payment ) {
		nap_create_task( array(
			'project_id'  => $p['id'],
			'customer_id' => $c['id'],
			'title'       => 'Hoida Skaala-rahoituksen hakemus (OP)',
			'assignee_id' => $p['owner_id'] ?: ( $staff ? (int) $args['by'] : (int) nap_settings()['default_owner'] ),
			'due_date'    => nap_next_workday(),
		) );
	}
	if ( ! empty( $args['confirm'] ) && $c['email'] ) {
		if ( nap_mail_approval( $c, $p, $approval, nap_create_login_link( (int) $c['id'] ) ) ) {
			nap_log( $c['id'], $p['id'], 'mail', 'Vahvistus hyväksynnästä lähetetty asiakkaalle' );
		}
	}
	if ( ! $staff ) {
		nap_notify_owner( $p, 'Tarjous hyväksytty: ' . $c['name'], 'Asiakas hyväksyi tarjouksen',
			array( $c['name'] . ' hyväksyi tarjouksen Oma kohde -sivulla.', 'Kohde: ' . $p['title'] . ( $p['address'] ? ', ' . $p['address'] : '' ), ( $value > 0 ? 'Hinta: ' . $eur : 'Hinta: tarjouksen (PDF) mukaan' ), 'Seuraavaksi: sovi ' . ( 'asennus' === nap_delivery( $p ) ? 'asennuspäivä' : 'toimituspäivä' ) . ' ja kuittaa se CRM:ssä varmistuneeksi.' ) );
	}
	return $p;
}

/**
 * Poistaa asiakkaat kaikkine tietoineen (roskapostina tullut tai testi): kohteet, tehtävät,
 * historia, käynnit, kuvat, tarjous-PDF:t ja kirjautumislinkit. Saapuneiden viestien liitos puretaan.
 */
function nap_delete_customer( $cid ) {
	global $wpdb;
	$c = nap_get_customer( (int) $cid );
	if ( ! $c ) {
		return false;
	}
	foreach ( nap_customer_projects( (int) $c['id'] ) as $p ) {
		$offer = nap_get_offer( $p );
		if ( $offer && ! empty( $offer['file'] ) ) {
			@unlink( nap_private_dir() . '/' . basename( (string) $offer['file'] ) ); // phpcs:ignore
		}
	}
	foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT file FROM ' . nap_table( 'files' ) . ' WHERE customer_id = %d', $c['id'] ) ) as $f ) {
		@unlink( nap_private_dir() . '/files/' . basename( (string) $f ) ); // phpcs:ignore
	}
	$pids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . nap_table( 'projects' ) . ' WHERE customer_id = %d', $c['id'] ) ) );
	foreach ( $pids as $pid ) {
		$wpdb->delete( nap_table( 'visits' ), array( 'project_id' => $pid ) );
	}
	foreach ( array( 'files', 'tasks', 'events', 'tokens', 'projects' ) as $tbl ) {
		$wpdb->delete( nap_table( $tbl ), array( 'customer_id' => (int) $c['id'] ) );
	}
	$wpdb->update( nap_table( 'inbox' ), array( 'customer_id' => null, 'project_id' => null ), array( 'customer_id' => (int) $c['id'] ) );
	$wpdb->update( nap_table( 'customers' ), array( 'referred_by' => null ), array( 'referred_by' => (int) $c['id'] ) );
	return (bool) $wpdb->delete( nap_table( 'customers' ), array( 'id' => (int) $c['id'] ) );
}

function nap_api_delete_customers( WP_REST_Request $req ) {
	$ids = array_slice( array_filter( array_map( 'intval', (array) $req->get_param( 'ids' ) ) ), 0, 500 );
	if ( ! $ids ) {
		return nap_err( 'Valitse poistettavat asiakkaat.', 400 );
	}
	$n = 0;
	foreach ( $ids as $id ) {
		$n += nap_delete_customer( $id ) ? 1 : 0;
	}
	return array( 'poistettu' => $n );
}
