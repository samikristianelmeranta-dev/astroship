<?php
/**
 * Asetukset: Asetukset → Asiakasportaali.
 */

defined( 'ABSPATH' ) || exit;

function nap_settings_defaults() {
	return array(
		'form_ids'       => '',
		'default_owner'  => 0,
		'notify_stage'   => 0,
		'from_name'      => 'Nordic Ikkunat & Ovet Oy',
		'reply_to'       => 'info@ikkunakauppias.fi',
		'staff_notify'   => '',
		'inbox_installers' => 0,
		'twofa'          => 0,
		'auto_tasks'     => 1,
		'auto_watch'     => 1,
		'auto_digest'    => 1,
		'offer_reminders' => 1,
		'offer_staff_reminders' => 1,
		'offer_staff_days' => 5,
		'accept_code'    => 1,
		'review_enabled' => 1,
		'review_days'    => 3,
		'review_url'     => 'https://share.google/GQp4H3j5zkapUQyMK',
		'inbox_enabled'  => 0,
		'inbox_host'     => 'localhost',
		'inbox_port'     => 993,
		'inbox_ssl'      => 1,
		'inbox_user'     => '',
		'inbox_pass'     => '',
		'inbox_suppliers' => '',
		'inbox_months'   => 12,
		'offer_days'     => 14,
		'measure_terms'  => 'Asiakkaan omat mitat: Kun asiakas mittaa itse tai toimittaa mitat meille, tuotteet valmistetaan asiakkaan ilmoittamien mittojen mukaan, ja vastuu mittojen oikeellisuudesta on aina asiakkaalla. Vääristä mitoista johtuvat muutokset ja uudet tuotteet ovat asiakkaan kustannuksella.',
		'contract_terms' => '',
		'terms_url'      => '',
		'cancel_terms'   => 'Ei lakisääteistä peruutusoikeutta: Suurin osa Skaalan toimittamista ikkunoista ja ovista valmistetaan mittatilaustyönä asiakkaan antamien mittojen ja toiveiden mukaan. Kuluttajansuojalain mukaan mittatilaustuotteilla ei ole 14 päivän maksutonta peruutusoikeutta, vaikka kauppa olisi tehty etämyyntinä tai kotimyyntinä (esimerkiksi edustajan käynnillä). Nordic Ikkunat & Ovet Oy toimii Skaalan jälleenmyyjänä.',
	);
}

/** Osakkaat: nimi ja sähköposti. Asetussivun painike luo puuttuvat tunnukset. */
function nap_partners() {
	return apply_filters( 'nap_partners', array(
		array( 'Sami Elmeranta', 'sami@ikkunakauppias.fi' ),
		array( 'Matias Sirkiä', 'matias@ikkunakauppias.fi' ),
		array( 'Jussi Henriksson', 'jussi@ikkunakauppias.fi' ),
		array( 'Anton Hörkkö', 'anton@ikkunakauppias.fi' ),
	) );
}

/**
 * Luo puuttuvat osakastunnukset ja lähettää jokaiselle WordPressin oman
 * "aseta salasana" -linkin. Olemassa olevalle käyttäjälle lisätään vain osakkaan rooli.
 *
 * @return array{created:string[],updated:string[],skipped:string[]}
 */
function nap_create_partner_accounts() {
	$r = array( 'created' => array(), 'updated' => array(), 'skipped' => array() );
	foreach ( nap_partners() as $p ) {
		list( $name, $email ) = $p;
		$user = get_user_by( 'email', $email );
		if ( $user ) {
			if ( user_can( $user, 'nap_all' ) ) {
				$r['skipped'][] = $email;
			} else {
				$user->add_role( 'nordic_osakas' );
				$r['updated'][] = $email;
			}
			continue;
		}
		$login = sanitize_user( strtok( $email, '@' ), true );
		if ( username_exists( $login ) ) {
			$login .= wp_rand( 10, 99 );
		}
		$parts = preg_split( '/\s+/', $name, 2 );
		$id    = wp_insert_user( array(
			'user_login'   => $login,
			'user_email'   => $email,
			'user_pass'    => wp_generate_password( 32, true, true ),
			'display_name' => $name,
			'first_name'   => $parts[0],
			'last_name'    => $parts[1] ?? '',
			'role'         => 'nordic_osakas',
		) );
		if ( is_wp_error( $id ) ) {
			$r['skipped'][] = $email . ' (' . $id->get_error_message() . ')';
			continue;
		}
		wp_new_user_notification( $id, null, 'user' );
		$r['created'][] = $email;
	}
	return $r;
}

add_action( 'admin_post_nap_create_partners', function () {
	if ( ! current_user_can( 'create_users' ) ) {
		wp_die( 'Ei oikeutta.' );
	}
	check_admin_referer( 'nap_create_partners' );
	$r = nap_create_partner_accounts();
	set_transient( 'nap_partner_result_' . get_current_user_id(), $r, 300 );
	wp_safe_redirect( admin_url( 'options-general.php?page=nordic-asiakasportaali&partners=1' ) );
	exit;
} );

function nap_settings() {
	$s = wp_parse_args( (array) get_option( 'nap_settings', array() ), nap_settings_defaults() );
	// Tarjouslomakkeiden tunnukset: oletuksena samat kuin Nordic CRM -lisäosassa.
	if ( '' === trim( (string) $s['form_ids'] ) && function_exists( 'nordic_crm_settings' ) ) {
		$crm            = nordic_crm_settings();
		$s['form_ids']  = isset( $crm['quote_form_ids'] ) ? (string) $crm['quote_form_ids'] : '';
	}
	return $s;
}

add_action( 'admin_menu', function () {
	add_options_page( 'Asiakasportaali', 'Asiakasportaali', 'nap_users', 'nordic-asiakasportaali', 'nap_settings_page' );
} );

add_filter( 'plugin_action_links_' . plugin_basename( NAP_FILE ), function ( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=nordic-asiakasportaali' ) ) . '">Asetukset</a>' );
	array_unshift( $links, '<a href="' . esc_url( home_url( '/crm/' ) ) . '">Avaa CRM</a>' );
	return $links;
} );

add_action( 'admin_init', function () {
	register_setting( 'nap_settings', 'nap_settings', array(
		'type'              => 'array',
		'sanitize_callback' => function ( $in ) {
			$d = nap_settings_defaults();
			return array(
				'form_ids'      => preg_replace( '/[^0-9,]/', '', (string) ( $in['form_ids'] ?? '' ) ),
				'default_owner' => absint( $in['default_owner'] ?? 0 ),
				'notify_stage'  => empty( $in['notify_stage'] ) ? 0 : 1,
				'from_name'     => sanitize_text_field( $in['from_name'] ?? $d['from_name'] ),
				'reply_to'      => sanitize_email( $in['reply_to'] ?? $d['reply_to'] ),
				'staff_notify'  => sanitize_text_field( $in['staff_notify'] ?? '' ),
				'inbox_installers' => empty( $in['inbox_installers'] ) ? 0 : 1,
				'twofa'         => empty( $in['twofa'] ) ? 0 : 1,
				'auto_tasks'    => empty( $in['auto_tasks'] ) ? 0 : 1,
				'auto_watch'    => empty( $in['auto_watch'] ) ? 0 : 1,
				'auto_digest'   => empty( $in['auto_digest'] ) ? 0 : 1,
				'offer_reminders' => empty( $in['offer_reminders'] ) ? 0 : 1,
				'offer_staff_reminders' => empty( $in['offer_staff_reminders'] ) ? 0 : 1,
				'offer_staff_days' => max( 2, min( 30, absint( $in['offer_staff_days'] ?? 5 ) ) ),
				'accept_code'   => empty( $in['accept_code'] ) ? 0 : 1,
				'review_enabled' => empty( $in['review_enabled'] ) ? 0 : 1,
				'review_days'   => max( 0, min( 30, absint( $in['review_days'] ?? 3 ) ) ),
				'review_url'    => esc_url_raw( $in['review_url'] ?? '' ),
				'inbox_enabled' => empty( $in['inbox_enabled'] ) ? 0 : 1,
				'inbox_host'    => sanitize_text_field( $in['inbox_host'] ?? 'localhost' ) ?: 'localhost',
				'inbox_port'    => absint( $in['inbox_port'] ?? 993 ) ?: 993,
				'inbox_ssl'     => empty( $in['inbox_ssl'] ) ? 0 : 1,
				'inbox_user'    => sanitize_email( $in['inbox_user'] ?? '' ),
				// Tyhjä kenttä säilyttää tallennetun salasanan.
				'inbox_pass'    => '' !== (string) ( $in['inbox_pass'] ?? '' ) ? (string) $in['inbox_pass'] : (string) nap_settings()['inbox_pass'],
				'inbox_suppliers' => sanitize_text_field( $in['inbox_suppliers'] ?? '' ),
				'inbox_months'  => max( 1, min( 60, absint( $in['inbox_months'] ?? 12 ) ) ),
				'offer_days'    => max( 1, min( 365, absint( $in['offer_days'] ?? 14 ) ) ),
				'cancel_terms'  => sanitize_textarea_field( $in['cancel_terms'] ?? $d['cancel_terms'] ),
				'contract_terms' => sanitize_textarea_field( $in['contract_terms'] ?? '' ),
				'terms_url'     => esc_url_raw( $in['terms_url'] ?? '' ),
				'measure_terms' => sanitize_textarea_field( $in['measure_terms'] ?? $d['measure_terms'] ),
			);
		},
	) );
} );

function nap_settings_page() {
	$s     = nap_settings();
	$staff = nap_staff_users();
	?>
	<div class="wrap">
		<h1>Asiakasportaali</h1>
		<p>Nordicin CRM: <a href="<?php echo esc_url( home_url( '/crm/' ) ); ?>"><?php echo esc_html( home_url( '/crm/' ) ); ?></a> · Asiakkaan portaali: <code><?php echo esc_html( home_url( '/oma-kohde/' ) ); ?></code></p>
		<form method="post" action="options.php">
			<?php settings_fields( 'nap_settings' ); ?>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="nap_form_ids">Tarjouslomakkeet</label></th>
					<td><input id="nap_form_ids" name="nap_settings[form_ids]" value="<?php echo esc_attr( $s['form_ids'] ); ?>" class="regular-text">
					<p class="description">Fluent Forms -lomakkeiden ID:t pilkulla eroteltuna (Fluent Forms → Forms → ID-sarake). Jokaisesta lähetyksestä tulee asiakas ja kohde. Tyhjänä käytetään Nordic CRM:n asetusta.</p></td></tr>
				<tr><th scope="row"><label for="nap_owner">Uuden tarjouspyynnön vastuumyyjä</label></th>
					<td><select id="nap_owner" name="nap_settings[default_owner]"><option value="0">Ei valittu</option>
					<?php foreach ( $staff as $u ) : if ( 'osakas' !== $u['role'] ) continue; ?>
						<option value="<?php echo (int) $u['id']; ?>" <?php selected( (int) $s['default_owner'], $u['id'] ); ?>><?php echo esc_html( $u['name'] ); ?></option>
					<?php endforeach; ?></select>
					<p class="description">Saa tehtävän "Soita ja sovi mittaus" jokaisesta uudesta tarjouspyynnöstä.</p></td></tr>
				<tr><th scope="row">Ilmoitukset asiakkaalle</th>
					<td><label><input type="checkbox" name="nap_settings[notify_stage]" value="1" <?php checked( $s['notify_stage'] ); ?>> Lähetä asiakkaalle sähköposti, kun kohde siirtyy seuraavaan vaiheeseen</label></td></tr>
				<tr><th scope="row">Kaksivaiheinen kirjautuminen</th>
					<td><label><input type="checkbox" name="nap_settings[twofa]" value="1" <?php checked( $s['twofa'] ); ?>> Lisäturva: henkilökunta ja ylläpitäjät vahvistavat kirjautumisen sähköpostiin tulevalla koodilla</label>
					<p class="description">Ei asennettavaa eikä erillistä sovellusta. "Muista tämä laite" ohittaa koodin samalla selaimella <?php echo (int) NAP_2FA_TRUST_DAYS; ?> päivän ajan. Jos sähköposti ei jostain syystä lähde, kirjautuminen onnistuu ilman koodia, jotta ketään ei lukita ulos.</p></td></tr>
				<tr><th scope="row">Automaatiot</th>
					<td><label><input type="checkbox" name="nap_settings[auto_tasks]" value="1" <?php checked( $s['auto_tasks'] ); ?>> Vaiheen vaihto luo seuraavat tehtävät (esim. Hyväksytty → "Tilaa tuotteet Skaalalta")</label><br>
					<label><input type="checkbox" name="nap_settings[auto_watch]" value="1" <?php checked( $s['auto_watch'] ); ?>> Liidivahti: muistutus, jos tarjouspyyntöön ei ole reagoitu 24 tunnissa, ja 48 tunnin jälkeen muille osakkaille</label><br>
					<label><input type="checkbox" name="nap_settings[auto_digest]" value="1" <?php checked( $s['auto_digest'] ); ?>> Aamukooste arkiaamuisin klo 7 (omat tehtävät, uudet tarjouspyynnöt, maanantaisin jumissa olevat kohteet)</label>
					<p class="description">Tarkka ajoitus: cPanel → Cron Jobs → kerran tunnissa <code>wget -q -O /dev/null <?php echo esc_html( site_url( 'wp-cron.php?doing_wp_cron' ) ); ?></code></p></td></tr>
				<tr><th scope="row">Tarjoukset</th>
					<td><label>Voimassa oletuksena <input type="number" min="1" max="365" name="nap_settings[offer_days]" value="<?php echo (int) $s['offer_days']; ?>" style="width:70px"> päivää</label><br>
					<label><input type="checkbox" name="nap_settings[offer_reminders]" value="1" <?php checked( $s['offer_reminders'] ); ?>> Muistuta asiakasta avoimesta tarjouksesta 3 ja 7 päivän kohdalla sekä 2 päivää ennen voimassaolon päättymistä</label><br>
					<label><input type="checkbox" name="nap_settings[offer_staff_reminders]" value="1" <?php checked( ! empty( $s['offer_staff_reminders'] ) ); ?>> Muistuta vastuumyyjää, kun asiakas ei ole vastannut tarjoukseen <input type="number" min="2" max="30" name="nap_settings[offer_staff_days]" value="<?php echo (int) $s['offer_staff_days']; ?>" style="width:60px"> päivään, kun tarjous on vanhenemassa (2 pv) ja kun se on vanhentunut</label><br>
					<label><input type="checkbox" name="nap_settings[accept_code]" value="1" <?php checked( ! empty( $s['accept_code'] ) ); ?>> Asiakas vahvistaa tarjouksen hyväksynnän sähköpostiin tulevalla kertakoodilla</label>
					<p class="description">Hyväksynnästä tallentuu todiste: hyväksyjän nimi, sähköposti, kellonaika, IP-osoite ja tarjouksen versio. Jos asiakkaalla ei ole sähköpostia, hyväksyntä toimii ilman koodia.</p></td></tr>
				<tr><th scope="row">Arvostelupyyntö</th>
					<td><label><input type="checkbox" name="nap_settings[review_enabled]" value="1" <?php checked( ! empty( $s['review_enabled'] ) ); ?>> Pyydä asiakkaalta Google-arvostelua <input type="number" min="0" max="30" name="nap_settings[review_days]" value="<?php echo (int) $s['review_days']; ?>" style="width:60px"> päivää kohteen valmistumisen jälkeen</label>
					<p><label>Arvostelulinkki <input name="nap_settings[review_url]" type="url" value="<?php echo esc_attr( $s['review_url'] ); ?>" class="regular-text" placeholder="https://g.page/r/…/review"></label></p>
					<p class="description">Suora linkki löytyy Googlen yritysprofiilista kohdasta "Pyydä arvosteluja". Sama asiakas saa pyynnön vain kerran, eikä sitä lähetetä, jos luovutuksen huomautukset ovat vielä auki. Tyhjällä linkillä pyyntöjä ei lähetetä.</p></td></tr>
				<tr><th scope="row">Saapuneet (sähköposti)</th>
					<td><label><input type="checkbox" name="nap_settings[inbox_enabled]" value="1" <?php checked( $s['inbox_enabled'] ); ?>> Hae keräyslaatikon viestit CRM:ään viiden minuutin välein ja tunnista viestin tyyppi</label>
					<p class="description">cPanel → Email Accounts: luo laatikko (esim. crm@ikkunakauppias.fi). cPanel → Forwarders: ohjaa myynti@ ja info@ myös tähän laatikkoon. CRM poistaa haetut viestit keräyslaatikosta; alkuperäiset jäävät myynti@- ja info@-laatikoihin.</p>
					<p><label>Keräyslaatikko <input name="nap_settings[inbox_user]" type="email" value="<?php echo esc_attr( $s['inbox_user'] ); ?>" class="regular-text" placeholder="crm@ikkunakauppias.fi"></label></p>
					<p><label>Salasana <input name="nap_settings[inbox_pass]" type="password" autocomplete="new-password" class="regular-text" placeholder="<?php echo esc_attr( $s['inbox_pass'] || defined( 'NAP_MAIL_PASS' ) ? 'Tallennettu – jätä tyhjäksi, niin salasana säilyy' : '' ); ?>"></label></p>
					<p><label>Palvelin <input name="nap_settings[inbox_host]" value="<?php echo esc_attr( $s['inbox_host'] ); ?>" style="width:200px"></label>
					<label>Portti <input name="nap_settings[inbox_port]" type="number" value="<?php echo (int) $s['inbox_port']; ?>" style="width:80px"></label>
					<label><input type="checkbox" name="nap_settings[inbox_ssl]" value="1" <?php checked( $s['inbox_ssl'] ); ?>> SSL</label></p>
					<p><label>Toimittajien verkkotunnukset <input name="nap_settings[inbox_suppliers]" value="<?php echo esc_attr( $s['inbox_suppliers'] ); ?>" class="regular-text" placeholder="esim. tukku.fi, kuljetus.fi"></label></p>
					<p><label>Säilytä viestit <input name="nap_settings[inbox_months]" type="number" min="1" max="60" value="<?php echo (int) $s['inbox_months']; ?>" style="width:70px"> kuukautta</label> <span class="description">Roskaposti, uutiskirjeet ja sivuston ilmoitukset poistetaan 30 päivän jälkeen.</span></p>
					<?php if ( nap_inbox_missing() && ( $s['inbox_enabled'] || $s['inbox_user'] ) ) : ?><p><b style="color:#b23b2e">Puuttuu: <?php echo esc_html( implode( ', ', nap_inbox_missing() ) ); ?></b></p><?php elseif ( nap_inbox_ready() ) : ?><p style="color:#2c7a4e"><b>✓ Saapuneet on käytössä.</b></p><?php endif; ?>
					<?php $ist = get_option( 'nap_inbox_status' ); if ( $ist ) : ?><p class="description">Viimeisin haku <?php echo esc_html( mysql2date( 'j.n. H:i', $ist['at'] ) ); ?>: <?php echo $ist['ok'] ? esc_html( $ist['msg'] ) : '<b style="color:#b23b2e">' . esc_html( $ist['msg'] ) . '</b>'; // phpcs:ignore ?></p><?php endif; ?></td></tr>
				<tr><th scope="row"><label for="nap_cterms">Sopimusehdot</label></th>
					<td><textarea id="nap_cterms" name="nap_settings[contract_terms]" rows="6" class="large-text" placeholder="esim. toimitusehdot, maksuehdot, takuu ja asennuksen valmistelu"><?php echo esc_textarea( $s['contract_terms'] ); ?></textarea>
					<p><label>tai linkki sopimusehtoihin (PDF tai sivu) <input name="nap_settings[terms_url]" type="url" value="<?php echo esc_attr( $s['terms_url'] ); ?>" class="regular-text" placeholder="https://ikkunakauppias.fi/…/sopimusehdot.pdf"></label></p>
					<p class="description">Lähtevät asiakkaalle, kun asennus- tai toimituspäivä kuitataan CRM:ssä varmistuneeksi (yhdessä peruutusehtojen kanssa).</p></td></tr>
				<tr><th scope="row"><label for="nap_terms">Peruutusehdot</label></th>
					<td><textarea id="nap_terms" name="nap_settings[cancel_terms]" rows="4" class="large-text"><?php echo esc_textarea( $s['cancel_terms'] ); ?></textarea>
					<p class="description">Näkyy tarjoussivulla ennen hyväksyntää ja asennus- tai toimituspäivän vahvistuksessa. Tyhjänä ei näytetä.</p></td></tr>
				<tr><th scope="row"><label for="nap_mterms">Ehto: asiakkaan omat mitat</label></th>
					<td><textarea id="nap_mterms" name="nap_settings[measure_terms]" rows="3" class="large-text"><?php echo esc_textarea( $s['measure_terms'] ); ?></textarea>
					<p class="description">Näkyy kiitosviestissä, tarjoussivulla ja toimituspäivän vahvistuksessa, kun toimitustapa on "Vain tuotteet, asiakas mittaa itse".</p></td></tr>
				<tr><th scope="row"><label for="nap_from">Lähettäjän nimi</label></th>
					<td><input id="nap_from" name="nap_settings[from_name]" value="<?php echo esc_attr( $s['from_name'] ); ?>" class="regular-text"></td></tr>
				<tr><th scope="row"><label for="nap_reply">Vastausosoite</label></th>
					<td><input id="nap_reply" type="email" name="nap_settings[reply_to]" value="<?php echo esc_attr( $s['reply_to'] ); ?>" class="regular-text"></td></tr>
				<tr><th scope="row"><label for="nap_staff">Ilmoitus uusista tarjouspyynnöistä</label></th>
					<td><input id="nap_staff" name="nap_settings[staff_notify]" value="<?php echo esc_attr( $s['staff_notify'] ); ?>" class="regular-text" placeholder="esim. info@ikkunakauppias.fi">
					<p class="description">Valinnainen. Sähköpostiosoitteet pilkulla eroteltuna.</p></td></tr>
				<tr><th scope="row">Saapuneet (info@ ja myynti@)</th>
					<td><label><input type="checkbox" name="nap_settings[inbox_installers]" value="1" <?php checked( ! empty( $s['inbox_installers'] ) ); ?>> Näytä Saapuneet myös asentajille</label>
					<p class="description">Osakkaat ja myyjät (rooli "Nordic: myyjä") näkevät Saapuneet aina. Viestien pysyvä poisto on vain osakkailla.</p></td></tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<h2>Käyttäjät</h2>
		<?php
		$res = isset( $_GET['partners'] ) ? get_transient( 'nap_partner_result_' . get_current_user_id() ) : false; // phpcs:ignore
		if ( $res ) :
			delete_transient( 'nap_partner_result_' . get_current_user_id() ); ?>
			<div class="notice notice-success"><p>
				<?php if ( $res['created'] ) echo 'Luotu ja salasanalinkki lähetetty: ' . esc_html( implode( ', ', $res['created'] ) ) . '<br>'; ?>
				<?php if ( $res['updated'] ) echo 'Osakkaan rooli lisätty: ' . esc_html( implode( ', ', $res['updated'] ) ) . '<br>'; ?>
				<?php if ( $res['skipped'] ) echo 'Ei muutoksia: ' . esc_html( implode( ', ', $res['skipped'] ) ); ?>
			</p></div>
		<?php endif; ?>
		<?php if ( current_user_can( 'create_users' ) ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0 0 16px">
			<input type="hidden" name="action" value="nap_create_partners">
			<?php wp_nonce_field( 'nap_create_partners' ); ?>
			<p>Osakkaat: <?php echo esc_html( implode( ', ', array_map( function ( $p ) { return $p[0] . ' (' . $p[1] . ')'; }, nap_partners() ) ) ); ?></p>
			<?php submit_button( 'Luo puuttuvat osakastunnukset', 'secondary', 'submit', false ); ?>
			<p class="description">Jokainen saa sähköpostiin linkin oman salasanan asettamiseen. Olemassa olevaan tunnukseen lisätään vain osakkaan rooli.</p>
		</form>
		<?php endif; ?>
		<p>Lisää henkilöt, vaihda rooli tai poista pääsy suoraan CRM:ssä: <a href="<?php echo esc_url( home_url( '/crm/#henkilot' ) ); ?>">CRM → Henkilöt</a>.</p>
		<table class="widefat striped" style="max-width:720px"><thead><tr><th>Nimi</th><th>Rooli</th><th>Kaksivaiheinen</th></tr></thead><tbody>
		<?php foreach ( $staff as $u ) : ?>
			<tr><td><?php echo esc_html( $u['name'] ); ?></td><td><?php echo esc_html( 'osakas' === $u['role'] ? 'Osakas' : ( 'myyja' === $u['role'] ? 'Myyjä' : 'Asentaja' ) ); ?></td>
			<td><?php echo $u['twofa'] ? 'Käytössä (2FA-lisäosa)' : ( $s['twofa'] ? 'Käytössä (sähköpostikoodi)' : 'Ei käytössä (käyttäjänimi + salasana)' ); // phpcs:ignore ?></td></tr>
		<?php endforeach; ?>
		</tbody></table>
	</div>
	<?php
}
