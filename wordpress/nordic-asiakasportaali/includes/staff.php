<?php
/**
 * Henkilöiden hallinta CRM:ssä (vain osakkaat): uuden henkilön lisäys, roolin vaihto ja pääsyn poisto.
 *  - Uusi henkilö saa sähköpostiin linkin, josta hän asettaa oman salasanansa. Salasanaa ei näe kukaan muu.
 *  - Täällä hallitaan vain Nordicin rooleja (osakas, myyjä, asentaja). WordPressin ylläpitäjien oikeuksiin ei kosketa.
 *  - Omaa roolia ei voi muuttaa, eikä viimeistä osakasta voi poistaa.
 */

defined( 'ABSPATH' ) || exit;

function nap_staff_roles() {
	return array( 'osakas' => 'nordic_osakas', 'myyja' => 'nordic_myyja', 'asentaja' => 'nordic_asentaja' );
}

function nap_staff_row( WP_User $u ) {
	return array(
		'id'    => (int) $u->ID,
		'name'  => $u->display_name,
		'email' => $u->user_email,
		'login' => $u->user_login,
		'role'  => nap_staff_role( $u->ID ),
		'admin' => in_array( 'administrator', (array) $u->roles, true ),
		'me'    => (int) $u->ID === get_current_user_id(),
		'twofa' => nap_user_has_2fa( $u->ID ),
	);
}

function nap_api_staff() {
	$out = array();
	foreach ( get_users( array( 'capability' => 'nap_access', 'orderby' => 'display_name' ) ) as $u ) {
		$out[] = nap_staff_row( $u );
	}
	return $out;
}

/** Montako osakasta jää, jos tämä käyttäjä ei enää ole osakas? */
function nap_other_partners( $except_id ) {
	return count( array_filter( nap_osakkaat(), function ( $u ) use ( $except_id ) {
		return (int) $u->ID !== (int) $except_id;
	} ) );
}

/** Salasanan asetuslinkki: WordPressin oma kertakäyttöinen avain, voimassa vuorokauden. */
function nap_mail_staff_invite( WP_User $u, $new = true ) {
	$key = get_password_reset_key( $u );
	if ( is_wp_error( $key ) ) {
		return false;
	}
	$url   = network_site_url( 'wp-login.php?action=rp&key=' . rawurlencode( $key ) . '&login=' . rawurlencode( $u->user_login ), 'login' );
	$roles = array( 'osakas' => 'osakas', 'myyja' => 'myyjä', 'asentaja' => 'asentaja' );
	return nap_mail( $u->user_email, $new ? 'Tunnuksesi Nordic CRM:ään' : 'Aseta salasana Nordic CRM:ään', $new ? 'Tervetuloa Nordic CRM:ään' : 'Aseta uusi salasana',
		array(
			'Hei ' . nap_first_name( $u->display_name ) . ',',
			$new ? 'sinulle on luotu tunnus Nordic Ikkunat & Ovet Oy:n CRM:ään (rooli: ' . $roles[ nap_staff_role( $u->ID ) ] . ').' : 'tästä voit asettaa uuden salasanan CRM-tunnuksellesi.',
			'Käyttäjätunnus: ' . $u->user_login . "\n" . 'CRM: ' . home_url( '/crm/' ),
			'Aseta oma salasanasi alla olevasta painikkeesta. Linkki on voimassa vuorokauden. Kun salasana on asetettu, kirjaudu osoitteessa ' . home_url( '/crm/' ) . '.',
		),
		array( 'Aseta salasana', $url ) );
}

function nap_api_staff_create( WP_REST_Request $req ) {
	$name  = sanitize_text_field( (string) $req->get_param( 'name' ) );
	$email = strtolower( sanitize_email( (string) $req->get_param( 'email' ) ) );
	$role  = sanitize_key( (string) $req->get_param( 'role' ) );
	$roles = nap_staff_roles();
	if ( '' === $name ) {
		return nap_err( 'Anna henkilön nimi.', 400 );
	}
	if ( ! is_email( $email ) ) {
		return nap_err( 'Sähköpostiosoite ei kelpaa.', 400 );
	}
	if ( ! isset( $roles[ $role ] ) ) {
		return nap_err( 'Valitse rooli.', 400 );
	}
	$user = get_user_by( 'email', $email );
	if ( $user ) {
		if ( user_can( $user, 'nap_access' ) ) {
			return nap_err( 'Tällä sähköpostilla on jo pääsy CRM:ään (' . $user->display_name . ').', 409 );
		}
		$user->add_role( $roles[ $role ] ); // olemassa oleva WordPress-tunnus: lisätään vain rooli
		$sent = nap_mail_staff_invite( $user, true );
		return array( 'user' => nap_staff_row( get_userdata( $user->ID ) ), 'existing' => true, 'mailed' => (bool) $sent );
	}
	$login = sanitize_user( strtok( $email, '@' ), true );
	if ( '' === $login || username_exists( $login ) ) {
		$login = ( $login ?: 'nordic' ) . wp_rand( 10, 99 );
	}
	$parts = preg_split( '/\s+/', $name, 2 );
	$id    = wp_insert_user( array(
		'user_login'   => $login,
		'user_email'   => $email,
		'user_pass'    => wp_generate_password( 32, true, true ),
		'display_name' => $name,
		'first_name'   => $parts[0],
		'last_name'    => $parts[1] ?? '',
		'role'         => $roles[ $role ],
	) );
	if ( is_wp_error( $id ) ) {
		return nap_err( 'Tunnuksen luonti epäonnistui: ' . $id->get_error_message(), 400 );
	}
	$user = get_userdata( $id );
	$sent = nap_mail_staff_invite( $user, true );
	return array( 'user' => nap_staff_row( $user ), 'existing' => false, 'mailed' => (bool) $sent );
}

function nap_api_staff_update( WP_REST_Request $req ) {
	$user = get_userdata( (int) $req['id'] );
	if ( ! $user || ! user_can( $user, 'nap_access' ) ) {
		return nap_err( 'Henkilöä ei löytynyt.', 404 );
	}
	if ( $req->get_param( 'resend' ) ) {
		return nap_mail_staff_invite( $user, false ) ? array( 'ok' => true ) : nap_err( 'Sähköpostin lähetys epäonnistui.', 500 );
	}
	if ( (int) $user->ID === get_current_user_id() ) {
		return nap_err( 'Omaa rooliasi et voi muuttaa. Pyydä toista osakasta.', 400 );
	}
	if ( in_array( 'administrator', (array) $user->roles, true ) ) {
		return nap_err( 'Tämä henkilö on WordPressin ylläpitäjä. Hänen oikeutensa muutetaan WordPressin Käyttäjät-sivulla.', 400 );
	}
	$roles  = nap_staff_roles();
	$remove = (bool) $req->get_param( 'remove' );
	$role   = sanitize_key( (string) $req->get_param( 'role' ) );
	if ( ! $remove && ! isset( $roles[ $role ] ) ) {
		return nap_err( 'Valitse rooli.', 400 );
	}
	if ( 'osakas' === nap_staff_role( $user->ID ) && ( $remove || 'osakas' !== $role ) && ! nap_other_partners( $user->ID ) ) {
		return nap_err( 'CRM:ssä pitää olla vähintään yksi osakas.', 400 );
	}
	foreach ( $roles as $wp_role ) {
		$user->remove_role( $wp_role );
	}
	if ( $remove ) {
		// Pääsy pois heti: kirjaudutaan ulos kaikilta laitteilta ja kalenterisyöte lakkaa toimimasta.
		WP_Session_Tokens::get_instance( $user->ID )->destroy_all();
		delete_user_meta( $user->ID, 'nap_ics_token' );
		return array( 'removed' => true );
	}
	$user->add_role( $roles[ $role ] );
	return array( 'user' => nap_staff_row( get_userdata( $user->ID ) ) );
}

add_action( 'rest_api_init', function () {
	$perm = function () {
		return current_user_can( 'nap_users' ) && current_user_can( 'nap_all' );
	};
	register_rest_route( 'nap/v1', '/staff', array( 'methods' => 'GET', 'callback' => 'nap_api_staff', 'permission_callback' => $perm ) );
	register_rest_route( 'nap/v1', '/staff', array( 'methods' => 'POST', 'callback' => 'nap_api_staff_create', 'permission_callback' => $perm ) );
	register_rest_route( 'nap/v1', '/staff/(?P<id>\d+)', array( 'methods' => 'POST', 'callback' => 'nap_api_staff_update', 'permission_callback' => $perm ) );
} );
