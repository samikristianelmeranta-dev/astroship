<?php
/**
 * Nordic Ikkunat & Ovet -teeman toiminnot (versio 2)
 *
 * Versio 2 uudistaa ulkoasun ja tekniikan, mutta sivujen sisältö (tekstit ja
 * HTML-rakenne) säilyy ennallaan. Kaikki sivut tyylitellään nyt yhdestä
 * design-järjestelmästä (style.css). Sivukohtaisia _nordic_page_css-tyylejä ei
 * enää tulosteta, joten teeman voi ottaa käyttöön ilman sivujen uudelleentuontia.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'NORDIC_VERSION', '2.15.2' );

/**
 * Vanhat sivukohtaiset tyylit (_nordic_page_css) saa tarvittaessa takaisin päälle
 * lisäämällä wp-config.php:hen: define( 'NORDIC_LEGACY_PAGE_CSS', true );
 */
if ( ! defined( 'NORDIC_LEGACY_PAGE_CSS' ) ) {
	define( 'NORDIC_LEGACY_PAGE_CSS', false );
}

/**
 * Tarjouslomakkeen Fluent Forms -lomakkeen ID (sama lomake kuin sivuilla).
 * Aluesivustoilla ID valitaan Mukauta → Sivuston alue -kohdasta.
 */
if ( ! defined( 'NORDIC_QUOTE_FORM_ID' ) ) {
	define( 'NORDIC_QUOTE_FORM_ID', 3 );
}

function nordic_quote_form_id() {
	$id = (int) get_theme_mod( 'nordic_quote_form_id', 0 );
	return $id > 0 ? $id : (int) NORDIC_QUOTE_FORM_ID;
}

/* =========================================================================
 * Alueet: sama teema pääsivustolle ja aluesivustoille (alidomainit).
 * Alue valitaan Ulkoasu → Mukauta → Sivuston alue. Oletus on pääsivusto.
 * ========================================================================= */

function nordic_regions() {
	$region_menu = array(
		'/'                          => 'Etusivu',
		'/ikkunat/'                  => 'Ikkunat',
		'/ulko-ovet/'                => 'Ovet',
		'/ikkunaremontit/'           => 'Ikkunaremontit',
		'/oviremontit/'              => 'Oviremontit',
		'/energiansaastolaskuri/'    => 'Energialaskuri',
		'/ikkuna-asennus/'           => 'Ikkuna-asennus',
		'/uudet-ikkunat-vai-huolto/' => 'Uudet ikkunat vai huolto',
		'/yhteystiedot/'             => 'Yhteystiedot',
	);
	return apply_filters( 'nordic_regions', array(
		'varsinais-suomi' => array(
			'label'     => 'Varsinais-Suomi (pääsivusto)',
			'mode'      => 'full',
			'region'    => 'Varsinais-Suomi',
			'area_text' => 'Turku ja Varsinais-Suomi',
			'in_text'   => 'Turussa ja Varsinais-Suomessa',
			'locality'  => 'Turku',
			'cities'    => array_values( nordic_cities() ),
		),
		'uusimaa'         => array(
			'label'     => 'Uusimaa: Helsinki, Espoo ja Vantaa',
			'mode'      => 'region',
			'region'    => 'Uusimaa',
			'area_text' => 'Helsinki, Espoo, Vantaa ja Kauniainen',
			'in_text'   => 'Helsingissä, Espoossa ja Vantaalla',
			'locality'  => 'Helsinki',
			'cities'    => array( 'Helsinki', 'Espoo', 'Vantaa', 'Kauniainen' ),
			'menu'      => $region_menu,
		),
		'meri-lappi'      => array(
			'label'     => 'Meri-Lappi',
			'mode'      => 'region',
			'region'    => 'Lappi',
			'area_text' => 'Kemi, Tornio ja Meri-Lappi',
			'in_text'   => 'Kemissä, Torniossa ja koko Meri-Lapissa',
			'locality'  => 'Kemi',
			'cities'    => array( 'Kemi', 'Tornio', 'Keminmaa', 'Simo', 'Tervola' ),
			'menu'      => $region_menu,
		),
		'satakunta'       => array(
			'label'     => 'Satakunta',
			'mode'      => 'region',
			'region'    => 'Satakunta',
			'area_text' => 'Pori, Rauma ja Satakunta',
			'in_text'   => 'Porissa, Raumalla ja koko Satakunnassa',
			'locality'  => 'Pori',
			'cities'    => array( 'Pori', 'Rauma', 'Ulvila', 'Eurajoki', 'Eura', 'Harjavalta', 'Kokemäki', 'Huittinen', 'Kankaanpää', 'Nakkila' ),
			'menu'      => $region_menu,
		),
	) );
}

function nordic_region() {
	$regions = nordic_regions();
	$key     = (string) get_theme_mod( 'nordic_region', '' );
	if ( '' === $key ) {
		// Ei valittu Mukauta-valikosta: päätellään osoitteesta (esim. uusimaa.ikkunakauppias.fi).
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		foreach ( array( 'uusimaa' => 'uusimaa', 'merilappi' => 'meri-lappi', 'meri-lappi' => 'meri-lappi', 'satakunta' => 'satakunta' ) as $needle => $region ) {
			if ( false !== strpos( $host, $needle ) ) {
				$key = $region;
				break;
			}
		}
	}
	if ( ! isset( $regions[ $key ] ) ) {
		$key = 'varsinais-suomi';
	}
	return array_merge( array( 'key' => $key, 'menu' => array() ), $regions[ $key ] );
}

function nordic_is_regional() {
	$r = nordic_region();
	return 'region' === $r['mode'];
}

function nordic_customize_region( $wp_customize ) {
	$wp_customize->add_section( 'nordic_site', array(
		'title'       => 'Sivuston alue',
		'priority'    => 30,
		'description' => 'Valitse, minkä alueen sivusto tämä on. Valinta muuttaa päävalikon, alatunnisteen ja hakukoneille näkyvän toiminta-alueen.',
	) );
	$choices = array();
	foreach ( nordic_regions() as $key => $r ) {
		$choices[ $key ] = $r['label'];
	}
	$wp_customize->add_setting( 'nordic_region', array( 'default' => nordic_region()['key'], 'sanitize_callback' => function ( $v ) {
		return array_key_exists( $v, nordic_regions() ) ? $v : 'varsinais-suomi';
	} ) );
	$wp_customize->add_control( 'nordic_region', array( 'section' => 'nordic_site', 'label' => 'Alue', 'type' => 'select', 'choices' => $choices ) );
	$wp_customize->add_setting( 'nordic_quote_form_id', array( 'default' => '', 'sanitize_callback' => 'absint' ) );
	$wp_customize->add_control( 'nordic_quote_form_id', array(
		'section'     => 'nordic_site',
		'label'       => 'Tarjouslomakkeen ID (Fluent Forms)',
		'description' => 'Lomakkeen numero lyhytkoodista [fluentform id="X"]. Tyhjä = ' . (int) NORDIC_QUOTE_FORM_ID . '.',
		'type'        => 'number',
	) );
}
add_action( 'customize_register', 'nordic_customize_region' );

/** [nordic_puhelimet] – Myynti- ja Asennus-numerot sivun sisältöön (esim. Yhteystiedot). */
add_shortcode( 'nordic_puhelimet', function () {
	$out = '<ul class="nordic-phones">';
	foreach ( nordic_phones() as $p ) {
		$out .= '<li><strong>' . esc_html( $p['label'] ) . ':</strong> <a href="tel:' . esc_attr( $p['tel'] ) . '" data-phone="' . esc_attr( $p['type'] ) . '">' . esc_html( $p['display'] ) . '</a></li>';
	}
	return $out . '</ul>';
} );

/** [nordic_tarjouslomake] – tarjouslomake sivun sisältöön (yhteystiedot). */
add_shortcode( 'nordic_tarjouslomake', function () {
	return nordic_quote_form_html();
} );

/* =========================================================================
 * Perusasetukset
 * ========================================================================= */

function nordic_setup() {
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'html5', array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' ) );
	add_theme_support( 'automatic-feed-links' );
	add_post_type_support( 'page', 'excerpt' ); // Ote = hakukoneiden kuvaus (meta description)

	register_nav_menus( array(
		'primary'         => __( 'Päävalikko', 'nordic' ),
		'footer_palvelut' => __( 'Alatunniste: Palvelut', 'nordic' ),
		'footer_alueet'   => __( 'Alatunniste: Alueet', 'nordic' ),
	) );
}
add_action( 'after_setup_theme', 'nordic_setup' );

/**
 * Kevyempi <head>: emoji-skriptit, generator-tagi ym. pois (nopeus + siisteys).
 */
function nordic_cleanup_head() {
	remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
	remove_action( 'wp_print_styles', 'print_emoji_styles' );
	remove_action( 'wp_head', 'wp_generator' );
	remove_action( 'wp_head', 'wlwmanifest_link' );
	remove_action( 'wp_head', 'rsd_link' );
	remove_action( 'wp_head', 'wp_shortlink_wp_head' );
	// WordPressin oma canonical korvataan teeman canonicalilla (nordic_head_meta).
	remove_action( 'wp_head', 'rel_canonical' );
}
add_action( 'init', 'nordic_cleanup_head' );

/**
 * Sivuston sisältö on valmiiksi rakennettua HTML:ää, joten wpautop pois
 * (muuten WordPress lisää ylimääräisiä <p>-tageja divien sisään).
 */
remove_filter( 'the_content', 'wpautop' );
remove_filter( 'the_excerpt', 'wpautop' );

/**
 * Otsikon erotin: "Sivu – Nordic Ikkunat & Ovet"
 */
add_filter( 'document_title_separator', function () {
	return '–';
} );

/* =========================================================================
 * Tyylit, fontit ja skriptit
 * ========================================================================= */

function nordic_asset_uri( $path ) {
	return get_template_directory_uri() . '/assets/' . ltrim( $path, '/' );
}

function nordic_scripts() {
	wp_enqueue_style( 'nordic-style', get_stylesheet_uri(), array(), NORDIC_VERSION );
	wp_enqueue_script( 'nordic', nordic_asset_uri( 'js/nordic.js' ), array(), NORDIC_VERSION, array(
		'strategy'  => 'defer',
		'in_footer' => true,
	) );
}
add_action( 'wp_enqueue_scripts', 'nordic_scripts' );

/**
 * Fontit ladataan teeman omista tiedostoista (ei Google Fonts -kutsua):
 * nopeampi ensimmäinen piirto ja GDPR-ystävällisempi.
 * Lisäksi html-elementille "js"-luokka ennen piirtoa, jotta animaatiot
 * eivät välähdä.
 */
function nordic_head_early() {
	echo '<script>document.documentElement.classList.add("js");</script>' . "\n";
	echo '<link rel="preload" href="' . esc_url( nordic_asset_uri( 'fonts/inter.woff2' ) ) . '" as="font" type="font/woff2" crossorigin>' . "\n";
	echo '<link rel="preload" href="' . esc_url( nordic_asset_uri( 'fonts/space-grotesk.woff2' ) ) . '" as="font" type="font/woff2" crossorigin>' . "\n";
	echo '<meta name="theme-color" content="#16303B">' . "\n";

	// Hero-kuvan esilataus (LCP-kuva) — nopeuttaa näkyvää latausta.
	if ( is_singular( 'page' ) ) {
		$hero = nordic_page_hero_image( get_the_ID() );
		if ( $hero && false !== strpos( get_post_field( 'post_content', get_the_ID() ), 'hero-photo' ) ) {
			// Etusivun taustakuva: sama tiedosto kuin CSS:ssä kullakin näytön leveydellä.
			$img = get_template_directory_uri() . '/assets/img/';
			echo '<link rel="preload" as="image" href="' . esc_url( $img . 'ovi-valkoinen-1024.webp' ) . '" media="(max-width: 1024px)" fetchpriority="high">' . "\n";
			echo '<link rel="preload" as="image" href="' . esc_url( $img . nordic_front_hero_file() ) . '" media="(min-width: 1025px)" fetchpriority="high">' . "\n";
		} elseif ( $hero ) {
			$attrs = nordic_image_variant_attrs( $hero );
			echo '<link rel="preload" as="image" href="' . esc_url( $attrs['src'] ) . '"';
			if ( ! empty( $attrs['srcset'] ) ) {
				echo ' imagesrcset="' . esc_attr( $attrs['srcset'] ) . '" imagesizes="' . esc_attr( $attrs['sizes'] ) . '"';
			}
			echo ' fetchpriority="high">' . "\n";
		}
	}
}
add_action( 'wp_head', 'nordic_head_early', 1 );

/**
 * Favicon / sivuston kuvake, jos sivustokuvaketta ei ole asetettu WordPressissä.
 */
function nordic_favicon() {
	if ( function_exists( 'has_site_icon' ) && has_site_icon() ) {
		return;
	}
	echo '<link rel="icon" href="' . esc_url( nordic_asset_uri( 'img/site-icon-512.svg' ) ) . '" type="image/svg+xml">' . "\n";
	echo '<link rel="apple-touch-icon" href="' . esc_url( nordic_asset_uri( 'img/site-icon-512.png' ) ) . '">' . "\n";
}
add_action( 'wp_head', 'nordic_favicon', 2 );

/**
 * Body-luokat: sivun slug ja sivutyyppi tyylittelyä varten.
 */
function nordic_body_class( $classes ) {
	if ( is_singular( 'page' ) ) {
		$slug      = get_post_field( 'post_name', get_the_ID() );
		$classes[] = 'page-slug-' . sanitize_html_class( $slug );
		$classes[] = 'page-type-' . nordic_page_type( $slug );
	}
	if ( nordic_is_regional() ) {
		$classes[] = 'nordic-regional';
	}
	return $classes;
}
add_filter( 'body_class', 'nordic_body_class' );

/* =========================================================================
 * Yritystiedot ja sivujen luokittelu
 * ========================================================================= */

/**
 * Yrityksen perustiedot skeemoja varten.
 * Täytä puhelin ja osoite, kun ne ovat käytettävissä — ne tulostuvat
 * automaattisesti skeemaan, llms.txt-tiedostoon ja alatunnisteeseen.
 */
/**
 * Puhelinnumerot: näkyvät alatunnisteessa, skeemassa, llms.txt:ssä ja
 * lyhytkoodilla [nordic_puhelimet]. tel = kansainvälinen muoto.
 */
function nordic_phones() {
	return apply_filters( 'nordic_phones', array(
		array( 'type' => 'sales', 'label' => 'Myynti', 'display' => '045 7832 5070', 'tel' => '+3584578325070' ),
		array( 'type' => 'installation', 'label' => 'Asennus', 'display' => '045 7830 4746', 'tel' => '+3584578304746' ),
	) );
}

function nordic_business_info() {
	return array(
		'name'            => 'Nordic Ikkunat & Ovet Oy',
		'brand'           => 'Ikkunakauppias.fi',
		'description'     => 'Skaala-ikkunoiden ja -ovien asennus, myynti ja huolto ' . nordic_region()['in_text'] . '.',
		'areaServed'      => array_merge( array( nordic_region()['region'] ), nordic_region()['cities'] ),
		'email'           => 'info@ikkunakauppias.fi',
		'telephone'       => '+3584578325070', // päänumero skeemaa varten (= myynti)
		'phones'          => nordic_phones(),
		'streetAddress'   => '',
		'postalCode'      => '',
		'addressLocality' => nordic_region()['locality'],
		'openingHours'    => 'Mo-Fr 08:00-17:00',
	);
}

/**
 * Artikkeli-tyyppisten opassivujen slugit — näille tulostetaan Article-skeema
 * ja "Lue myös" -nostot.
 */
function nordic_article_slugs() {
	return apply_filters( 'nordic_article_slugs', array(
		'kannattaako-ikkunoiden-vaihto',
		'kannattaako-ulko-oven-vaihto',
		'merkit-etta-ikkunat-pitaa-uusia',
		'milloin-ikkunaremontti-kannattaa-aloittaa',
		'kolmilasinen-vai-nelilasinen-ikkuna',
		'ikkunaremontin-vaikutus-asunnon-arvoon',
		'nain-valmistaudut-ikkuna-asennukseen',
		'energiatodistus-ja-ikkunat',
		'taloyhtion-ikkunaremontti-kustannusten-jako',
		'ulko-oven-turvallisuus',
		'ikkunaremontti-vai-kunnostus',
		'kosteusvaurio-ikkunan-ymparilla',
		'ikkunoiden-aanieristys',
		'passiivitalon-ikkunat',
		'ikkunoiden-huolto-ja-hoito',
		'ikkunaremontin-aikataulu',
		'ikkunaremontti-ja-vakuutus',
		'miksi-ikkuna-huurtuu-sisapuolelta',
		'ikkunaremontti-ja-sisailma',
		'ulko-oven-vedontiiviys',
		'ikkunoiden-uv-suoja',
		'vanhojen-ikkunoiden-kierratys',
		'1970-luvun-talon-ikkunaremontti',
		'hirsitalon-ikkunat',
		'rintamamiestalon-ikkunaremontti',
		'miten-valita-oikeat-ikkunat',
		'miten-valita-paras-ulko-ovi',
		'ikkunoiden-ja-ikkunaremontin-hinta',
		'ulko-ovien-ja-oviremontin-hinta',
		'ulko-oven-vaihto-itse-vai-ammattilainen',
		'kotitalousvahennys-ikkuna-ovi',
		'rakennuslupa-ikkuna-ovi-remontti',
		'ikkunaremontin-rahoitus',
		'kannattaako-ikkunoiden-vaihto',
		'ikkunoiden-ja-ovien-vaihto-samalla-kertaa',
		'ikkuna-ja-ovitarjousten-vertailu',
		'ikkunan-ja-ulko-oven-u-arvo',
		'sisaanaukeava-vai-ulosaukeava-ikkuna',
		'palo-ovi-ja-paloikkuna',
		'parveke-ja-terassioven-valinta',
		'ikkunalasit-ja-lasivaihtoehdot',
		'miksi-ikkuna-huurtuu-ulkopuolelta',
		'miten-valita-ikkunat-mokille',
		'edulliset-ikkunat',
		'ikkunoiden-hinta',
		'kesamokki-ymparivuotiseksi-ikkunat-ja-ovet',
		'lapsiturvallinen-ikkuna',
	) );
}

/**
 * Paikkakuntasivujen slug-pääte → paikkakunnan nimi.
 */
function nordic_cities() {
	return array(
		'turku'        => 'Turku',
		'salo'         => 'Salo',
		'naantali'     => 'Naantali',
		'kaarina'      => 'Kaarina',
		'lieto'        => 'Lieto',
		'parainen'     => 'Parainen',
		'masku'        => 'Masku',
		'raisio'       => 'Raisio',
		'paimio'       => 'Paimio',
		'aura-poytya'  => 'Aura ja Pöytyä',
		'halikko'      => 'Halikko',
		'uusikaupunki' => 'Uusikaupunki',
		'laitila'      => 'Laitila',
		'nousiainen'   => 'Nousiainen',
	);
}

/**
 * Palauttaa paikkakunnan nimen paikkakuntasivun slugista, muuten ''.
 */
function nordic_city_from_slug( $slug ) {
	foreach ( array( 'ikkunat-ikkunaremontti-', 'ulko-ovet-oviremontti-' ) as $prefix ) {
		if ( strpos( $slug, $prefix ) === 0 ) {
			$key    = substr( $slug, strlen( $prefix ) );
			$cities = nordic_cities();
			return isset( $cities[ $key ] ) ? $cities[ $key ] : '';
		}
	}
	$huolto = nordic_huolto_info( $slug );
	if ( $huolto && $huolto['city'] ) {
		return nordic_cities()[ $huolto['city'] ];
	}
	// Uudelleen nimetyt paikkakuntasivut (esim. /ikkunasaneeraus-turku/).
	$old = array_search( $slug, nordic_renamed_slugs(), true );
	if ( false !== $old && $old !== $slug ) {
		return nordic_city_from_slug( $old );
	}
	return '';
}

/**
 * Sivut, joiden osoite on vaihdettu: vanha slug => uusi slug. Vanha osoite ohjataan uuteen (301),
 * sisäiset linkit kirjoitetaan uuteen osoitteeseen ja sivutyyppi, murupolku ja skeema toimivat kuten ennen.
 */
function nordic_renamed_slugs() {
	return apply_filters( 'nordic_renamed_slugs', array(
		'ikkunat-ikkunaremontti-turku' => 'ikkunasaneeraus-turku',
	) );
}

/** Sivun nykyinen slug: uusi osoite, jos sivu on nimetty uudelleen ja uusi sivu on julkaistu. */
function nordic_current_slug( $slug ) {
	$map = nordic_renamed_slugs();
	if ( isset( $map[ $slug ] ) ) {
		$page = get_page_by_path( $map[ $slug ] );
		if ( $page && 'publish' === $page->post_status ) {
			return $map[ $slug ];
		}
	}
	return $slug;
}

/**
 * Huoltopalvelut: slug → nimi. Jokaisella on pääsivu (/ikkunahuolto/) ja
 * paikkakuntasivut (/ikkunahuolto-salo/). Yläsivu on /huolto/.
 */
function nordic_huolto_services() {
	return array(
		'ikkunahuolto'            => 'Ikkunahuolto',
		'ovihuolto'               => 'Ovihuolto',
		'ikkunoiden-tiivistys'    => 'Ikkunoiden tiivistys',
		'ovien-tiivistys'         => 'Ovien tiivistys',
		'ikkunoiden-korjaus'      => 'Ikkunoiden korjaus',
		'ikkunapuitteiden-huolto' => 'Ikkunapuitteiden huolto',
	);
}

/**
 * Huoltosivun tiedot slugista: array( 'service' => palvelun slug, 'city' => paikkakunnan avain tai '' ), muuten null.
 */
function nordic_huolto_info( $slug ) {
	$services = nordic_huolto_services();
	if ( isset( $services[ $slug ] ) ) {
		return array( 'service' => $slug, 'city' => '' );
	}
	foreach ( $services as $service => $name ) {
		if ( strpos( $slug, $service . '-' ) === 0 ) {
			$key = substr( $slug, strlen( $service ) + 1 );
			if ( isset( nordic_cities()[ $key ] ) ) {
				return array( 'service' => $service, 'city' => $key );
			}
		}
	}
	return null;
}

/**
 * Sivutyyppi: front | article | city | product | service | utility
 */
function nordic_page_type( $slug ) {
	if ( in_array( $slug, array( 'etusivu-sisalto', 'etusivu-ilman-navigaatiota' ), true ) ) {
		return 'front';
	}
	if ( in_array( $slug, nordic_article_slugs(), true ) ) {
		return 'article';
	}
	if ( nordic_city_from_slug( $slug ) ) {
		return 'city';
	}
	if ( preg_match( '/^(ikkunat-|ovet-|skaala-)/', $slug ) && ! in_array( $slug, array( 'ikkunat-ja-ovet-omakotitaloon', 'ikkunat-ja-ovet-rakennusliikkeille', 'ikkunat-rivitaloon', 'ovet-rivitaloon', 'ovet-ja-ikkunat-mokille', 'skaala-rahoitus' ), true ) ) {
		return 'product';
	}
	if ( in_array( $slug, array( 'sivukartta', 'yhteystiedot', 'energiansaastolaskuri' ), true ) ) {
		return 'utility';
	}
	return 'service';
}

/**
 * Murupolun yläsivu sivun slugin perusteella (sivustolla ei ole WordPressin
 * sivuhierarkiaa, joten hierarkia päätellään osoitteista).
 *
 * @return array|null array( 'slug' => ..., 'name' => ... )
 */
function nordic_parent_for_slug( $slug ) {
	$renamed_from = array_search( $slug, nordic_renamed_slugs(), true );
	if ( false !== $renamed_from && $renamed_from !== $slug ) {
		return nordic_parent_for_slug( $renamed_from );
	}
	$huolto = nordic_huolto_info( $slug );
	if ( $huolto ) {
		// Paikkakuntasivun yläsivu on palvelun pääsivu, palvelun pääsivun yläsivu on Huolto.
		return $huolto['city']
			? array( 'slug' => $huolto['service'], 'name' => nordic_huolto_services()[ $huolto['service'] ] )
			: array( 'slug' => 'huolto', 'name' => 'Huolto' );
	}
	if ( strpos( $slug, 'ikkunat-ikkunaremontti-' ) === 0 ) {
		return array( 'slug' => 'ikkunaremontti', 'name' => 'Ikkunaremontti' );
	}
	if ( strpos( $slug, 'ulko-ovet-oviremontti-' ) === 0 ) {
		return array( 'slug' => 'oviremontti', 'name' => 'Oviremontti' );
	}
	if ( nordic_page_type( $slug ) === 'product' ) {
		if ( strpos( $slug, 'ikkunat-' ) === 0 ) {
			return array( 'slug' => 'ikkunat', 'name' => 'Ikkunat' );
		}
		return array( 'slug' => 'ovet', 'name' => 'Ovet' );
	}
	if ( in_array( $slug, array( 'ikkunaremontti-taloyhtioon' ), true ) ) {
		return array( 'slug' => 'ikkunaremontti', 'name' => 'Ikkunaremontti' );
	}
	if ( in_array( $slug, array( 'oviremontti-taloyhtioon' ), true ) ) {
		return array( 'slug' => 'oviremontti', 'name' => 'Oviremontti' );
	}
	return null;
}

/**
 * Murupolku: array of array( 'name' => ..., 'url' => ... ).
 */
function nordic_breadcrumb_trail( $post_id ) {
	$slug  = get_post_field( 'post_name', $post_id );
	$trail = array(
		array( 'name' => 'Etusivu', 'url' => home_url( '/' ) ),
	);
	// Yläsivut ketjuna (esim. Huolto › Ikkunahuolto), enintään kolme tasoa.
	$parents = array();
	$parent  = nordic_parent_for_slug( $slug );
	for ( $i = 0; $parent && $i < 3; $i++ ) {
		$parent_page = get_page_by_path( $parent['slug'] );
		if ( $parent_page && 'publish' === $parent_page->post_status ) {
			array_unshift( $parents, array( 'name' => $parent['name'], 'url' => get_permalink( $parent_page ) ) );
		}
		$parent = nordic_parent_for_slug( $parent['slug'] );
	}
	$trail   = array_merge( $trail, $parents );
	$trail[] = array( 'name' => nordic_short_title( $post_id ), 'url' => get_permalink( $post_id ) );
	return $trail;
}

/**
 * Lyhyt sivun nimi murupolkuun: H1-otsikko sisällöstä, jos sellainen on,
 * muuten sivun otsikko ilman " — ..."-loppua.
 */
function nordic_short_title( $post_id ) {
	$content = get_post_field( 'post_content', $post_id );
	if ( preg_match( '#<h1[^>]*>(.*?)</h1>#si', $content, $m ) ) {
		$h1 = trim( wp_strip_all_tags( $m[1] ) );
		if ( $h1 ) {
			return html_entity_decode( $h1, ENT_QUOTES, 'UTF-8' );
		}
	}
	$title = get_the_title( $post_id );
	$title = preg_split( '/\s+[—–|]\s+/u', $title );
	return html_entity_decode( $title[0], ENT_QUOTES, 'UTF-8' );
}

/* =========================================================================
 * Kuvat: koot, WebP-versiot ja srcset
 * ========================================================================= */

/**
 * Teeman kuvien mitat ja kevyemmät versiot. Mitat estävät asettelun
 * hyppimisen (CLS) ja WebP/srcset pienentää siirrettävää dataa.
 */
function nordic_image_map() {
	return array(
		'hero-guide.webp'       => array( 'w' => 1400, 'h' => 933, 'webp' => 'hero-guide.webp', 'srcset' => array( 800 => 'hero-guide-800.webp', 1400 => 'hero-guide.webp' ) ),
		'hero-compact.webp'     => array( 'w' => 800, 'h' => 533, 'webp' => 'hero-compact.webp' ),
		'hero.webp'             => array( 'w' => 2048, 'h' => 1152, 'webp' => 'hero.webp', 'srcset' => array( 1024 => 'hero-1024.webp', 2048 => 'hero.webp' ) ),
		'seo-ikkuna.jpg'        => array( 'w' => 1200, 'h' => 800, 'webp' => 'seo-ikkuna.webp', 'srcset' => array( 640 => 'seo-ikkuna-640.webp', 1200 => 'seo-ikkuna.webp' ) ),
		'seo-ovi.jpg'           => array( 'w' => 1200, 'h' => 873, 'webp' => 'seo-ovi.webp', 'srcset' => array( 640 => 'seo-ovi-640.webp', 1200 => 'seo-ovi.webp' ) ),
		'product-portrait.png'  => array( 'w' => 238, 'h' => 504, 'webp' => 'product-portrait.webp' ),
		'ovi-valkoinen.webp'    => array( 'w' => 2000, 'h' => 1334, 'webp' => 'ovi-valkoinen.webp', 'srcset' => array( 640 => 'ovi-valkoinen-640.webp', 1024 => 'ovi-valkoinen-1024.webp', 2000 => 'ovi-valkoinen.webp' ) ),
		'julkisivu-ovet.webp'   => array( 'w' => 1110, 'h' => 740, 'webp' => 'julkisivu-ovet.webp', 'srcset' => array( 640 => 'julkisivu-ovet-640.webp', 1110 => 'julkisivu-ovet.webp' ) ),
	);
}

/**
 * Palauttaa src/srcset/sizes/width/height teeman kuvalle (URL tai tiedostonimi).
 */
function nordic_image_variant_attrs( $url ) {
	$file = basename( wp_parse_url( $url, PHP_URL_PATH ) );
	$map  = nordic_image_map();
	$base = get_template_directory_uri() . '/assets/img/';
	if ( ! isset( $map[ $file ] ) ) {
		return array( 'src' => $url );
	}
	$info  = $map[ $file ];
	$attrs = array(
		'src'    => $base . $info['webp'],
		'width'  => $info['w'],
		'height' => $info['h'],
	);
	if ( ! empty( $info['srcset'] ) ) {
		$set = array();
		foreach ( $info['srcset'] as $w => $f ) {
			$set[] = $base . $f . ' ' . $w . 'w';
		}
		$attrs['srcset'] = implode( ', ', $set );
		$attrs['sizes']  = '(max-width: 900px) 100vw, 50vw';
	}
	return $attrs;
}

/**
 * Ryhmäkuvat (2.6.0): ovisivuilla ja ikkunasivuilla on oma pääkuvansa, jonka
 * teema vaihtaa sivun ylätunnisteeseen automaattisesti. Kuvat voi vaihtaa
 * suodattimella nordic_group_photos.
 */
function nordic_group_photos() {
	return apply_filters( 'nordic_group_photos', array(
		'ovi'    => array( 'file' => 'ovi-valkoinen.webp', 'alt' => 'Valkoinen Skaala-ulko-ovi avattuna aurinkoiselle terassille' ),
		'ikkuna' => array( 'file' => 'julkisivu-ovet.webp', 'alt' => 'Tumma puujulkisivu, jossa uudet ikkunat ja ulko-ovet terassin varrella' ),
	) );
}

/** Etusivun taustakuva. */
function nordic_front_hero_file() {
	return apply_filters( 'nordic_front_hero_file', 'ovi-valkoinen.webp' );
}

/**
 * Sivun kuvaryhmä osoitteen perusteella: 'ovi', 'ikkuna' tai ''.
 * Koskee palvelu-, tuote- ja paikkakuntasivuja (ei oppaita).
 */
function nordic_photo_group( $slug ) {
	if ( ! in_array( nordic_page_type( $slug ), array( 'service', 'product', 'city' ), true ) ) {
		return '';
	}
	if ( preg_match( '/^(ikkuna|uudet-ikkunat)/', $slug ) ) {
		return 'ikkuna';
	}
	if ( preg_match( '/(^|-)(ovet|ovi|oviremontti)(-|$)/', $slug ) ) {
		return 'ovi';
	}
	if ( false !== strpos( $slug, 'ikkun' ) ) {
		return 'ikkuna';
	}
	return '';
}

/**
 * Sivun pääkuva (ensimmäinen kuva sisällössä) — käytetään hero-esilatauksessa,
 * og:image-tagissa ja skeemoissa.
 */
function nordic_page_hero_image( $post_id ) {
	$content = get_post_field( 'post_content', $post_id );
	if ( strpos( $content, 'hero-photo' ) !== false ) {
		return get_template_directory_uri() . '/assets/img/' . nordic_front_hero_file();
	}
	$group = nordic_photo_group( get_post_field( 'post_name', $post_id ) );
	if ( $group && strpos( $content, 'v4hero-media' ) !== false ) {
		return get_template_directory_uri() . '/assets/img/' . nordic_group_photos()[ $group ]['file'];
	}
	if ( preg_match( '#<img[^>]+src="([^"]+)"#i', $content, $m ) ) {
		return $m[1];
	}
	return '';
}

/**
 * og:image -kuva (aina täysikokoinen versio).
 */
function nordic_share_image( $post_id ) {
	$img = nordic_page_hero_image( $post_id );
	if ( ! $img || strpos( $img, 'product-portrait' ) !== false ) {
		$img = get_template_directory_uri() . '/assets/img/hero-guide.webp';
	}
	$attrs = nordic_image_variant_attrs( $img );
	return $attrs;
}

/* =========================================================================
 * Sisällön muokkaukset tulostusvaiheessa (tekstit pysyvät ennallaan)
 * ========================================================================= */

function nordic_filter_content( $html ) {
	if ( ! is_singular( 'page' ) || ! in_the_loop() || ! is_main_query() ) {
		return $html;
	}
	$post_id = get_the_ID();
	$slug    = get_post_field( 'post_name', $post_id );

	// 1) Sisällön oma <main> → <div>: page.php tarjoaa jo <main>-elementin,
	//    eikä sivulla saa olla kahta main-elementtiä (saavutettavuus + SEO).
	$html = preg_replace( '#^\s*<main(\s[^>]*)?>#i', '<div class="page-content">', $html, 1, $count );
	if ( $count ) {
		$pos = strripos( $html, '</main>' );
		if ( false !== $pos ) {
			$html = substr_replace( $html, '</div>', $pos, strlen( '</main>' ) );
		}
	} else {
		$html = '<div class="page-content">' . $html . '</div>';
	}

	// 1b) Ovi- ja ikkunasivujen pääkuva vaihdetaan ryhmäkuvaan.
	$group = nordic_photo_group( $slug );
	if ( $group ) {
		$photo = nordic_group_photos()[ $group ];
		$html  = preg_replace(
			'#<div class="v4hero-media( portrait)?">\s*<img\b[^>]*>#i',
			'<div class="v4hero-media"><img src="' . esc_url( get_template_directory_uri() . '/assets/img/' . $photo['file'] ) . '" alt="' . esc_attr( $photo['alt'] ) . '">',
			$html,
			1
		);
	}
	// Etusivun nostokuvat: ikkunanosto ja ovinosto saavat uudet kuvat.
	if ( false !== strpos( $html, 'hero-photo' ) ) {
		$photos = nordic_group_photos();
		$html   = str_replace(
			array( '/assets/img/seo-ikkuna.jpg', '/assets/img/seo-ovi.jpg' ),
			array( '/assets/img/' . $photos['ikkuna']['file'], '/assets/img/' . $photos['ovi']['file'] ),
			$html
		);
	}

	// 2) Kuvat: WebP, srcset, mitat, laiska lataus. Ensimmäinen kuva on hero → ladataan heti.
	$index = 0;
	$html  = preg_replace_callback( '#<img\b([^>]*)>#i', function ( $m ) use ( &$index ) {
		$attrs = $m[1];
		$index++;
		if ( preg_match( '#\ssrc="([^"]+)"#i', $attrs, $src ) ) {
			$v = nordic_image_variant_attrs( $src[1] );
			$attrs = str_replace( $src[0], ' src="' . esc_url( $v['src'] ) . '"', $attrs );
			if ( ! empty( $v['srcset'] ) && stripos( $attrs, 'srcset=' ) === false ) {
				$attrs .= ' srcset="' . esc_attr( $v['srcset'] ) . '" sizes="' . esc_attr( $v['sizes'] ) . '"';
			}
			if ( ! empty( $v['width'] ) && stripos( $attrs, 'width=' ) === false ) {
				$attrs .= ' width="' . (int) $v['width'] . '" height="' . (int) $v['height'] . '"';
			}
		}
		$attrs = preg_replace( '#\sloading="[^"]*"#i', '', $attrs );
		if ( 1 === $index ) {
			$attrs .= ' fetchpriority="high" decoding="async"';
		} else {
			$attrs .= ' loading="lazy" decoding="async"';
		}
		return '<img' . $attrs . '>';
	}, $html );

	// 3) Tyhjät CTA-linkit (href="#") avaavat tarjouslomakkeen.
	$html = preg_replace( '#<a class="btn btn-primary" href="\#">#', '<a class="btn btn-primary" href="#tarjous" data-quote>', $html );

	// 4) Luottamuspalkki heron alle (konversio).
	if ( strpos( $html, 'class="v4hero"' ) !== false ) {
		$html = preg_replace( '#(<header class="v4hero">.*?</header>)#s', '$1' . nordic_trust_strip(), $html, 1 );
	}

	// 5) Opassivuille "Lue myös" -nostot sisäisen linkityksen tueksi.
	if ( nordic_page_type( $slug ) === 'article' ) {
		$related = nordic_related_guides_html( $slug );
		if ( $related ) {
			$pos = strpos( $html, '<section class="final-cta"' );
			if ( false !== $pos ) {
				$html = substr_replace( $html, $related, $pos, 0 );
			} else {
				$html .= $related;
			}
		}
	}

	// 6) Nordic CRM -lisäosan lomakkeet (vain jos lisäosa on käytössä).
	if ( 'energiansaastolaskuri' === $slug && shortcode_exists( 'nordic_laskuri_lomake' ) && strpos( $html, 'nordic-crm-laskuri' ) === false ) {
		$html = preg_replace( '#(<div class="cta-band".*?</a>\s*</div>)#s', '$1' . do_shortcode( '[nordic_laskuri_lomake]' ), $html, 1 );
	}
	if ( in_array( $slug, array( 'ikkunat', 'ovet' ), true ) && shortcode_exists( 'nordic_esite_lomake' ) && function_exists( 'nordic_crm_settings' ) ) {
		$crm = nordic_crm_settings();
		if ( ! empty( $crm['esite_url'] ) && strpos( $html, 'nordic-crm-esite' ) === false ) {
			$block = '<section class="esite-cta"><div class="wrap">' . do_shortcode( '[nordic_esite_lomake]' ) . '</div></section>';
			$pos   = strpos( $html, '<section class="seo-summary' );
			$html  = false !== $pos ? substr_replace( $html, $block, $pos, 0 ) : $html . $block;
		}
	}

	return $html;
}
add_filter( 'the_content', 'nordic_filter_content', 20 );

/**
 * Luottamuspalkki: lyhyet faktat, jotka toistuvat sivujen sisällössä.
 */
function nordic_trust_strip() {
	$items = array(
		array( 'shield', 'Valtuutettu Skaala-jälleenmyyjä' ),
		array( 'ruler', 'Ilmainen mittauskäynti' ),
		array( 'doc', 'Kirjallinen, sitoumukseton tarjous' ),
		array( 'flag', 'Valmistettu Suomessa' ),
	);
	$out = '<div class="trust-strip" aria-label="Miksi Nordic Ikkunat &amp; Ovet"><div class="wrap"><ul>';
	foreach ( $items as $item ) {
		$out .= '<li>' . nordic_icon( $item[0] ) . '<span>' . esc_html( $item[1] ) . '</span></li>';
	}
	$out .= '</ul></div></div>';
	return $out;
}

/**
 * Pienet viivaikonit (inline SVG, ei ulkoisia pyyntöjä).
 */
function nordic_icon( $name ) {
	$paths = array(
		'shield' => '<path d="M12 3l7 3v5c0 4.5-3 8.3-7 10-4-1.7-7-5.5-7-10V6l7-3z"/><path d="M9 12l2 2 4-4"/>',
		'ruler'  => '<path d="M3 17L17 3l4 4L7 21z"/><path d="M7 13l2 2M10 10l2 2M13 7l2 2"/>',
		'doc'    => '<path d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5M10 13h6M10 17h6"/>',
		'flag'   => '<path d="M5 21V4M5 4h11l-2 4 2 4H5"/>',
		'arrow'  => '<path d="M5 12h14M13 6l6 6-6 6"/>',
		'phone'  => '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 005 5L15 13l5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2z"/>',
		'mail'   => '<path d="M3 6h18v12H3z"/><path d="M3 7l9 6 9-6"/>',
		'pin'    => '<path d="M12 21s-7-6.2-7-11a7 7 0 0114 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/>',
		'clock'  => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
		'close'  => '<path d="M6 6l12 12M18 6L6 18"/>',
	);
	if ( ! isset( $paths[ $name ] ) ) {
		return '';
	}
	return '<svg class="i i-' . esc_attr( $name ) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
}

/**
 * "Lue myös": kolme seuraavaa opasta listasta (kiertävästi).
 */
function nordic_related_guides_html( $slug ) {
	$slugs = nordic_article_slugs();
	$pos   = array_search( $slug, $slugs, true );
	if ( false === $pos ) {
		return '';
	}
	$cards = '';
	$found = 0;
	for ( $i = 1; $i < count( $slugs ) && $found < 3; $i++ ) {
		$page = get_page_by_path( $slugs[ ( $pos + $i ) % count( $slugs ) ] );
		if ( ! $page || 'publish' !== $page->post_status ) {
			continue;
		}
		$found++;
		$desc   = nordic_meta_description( $page->ID ); // tuontikuvaus, Ote-kenttä tai ensimmäinen kappale
		$cards .= '<article class="type-card related-card"><span class="related-kicker">Opas</span><h3><a href="' . esc_url( get_permalink( $page ) ) . '">' . esc_html( nordic_short_title( $page->ID ) ) . '</a></h3>';
		if ( $desc ) {
			$cards .= '<p>' . esc_html( wp_trim_words( $desc, 18, '…' ) ) . '</p>';
		}
		$cards .= '<span class="card-link" aria-hidden="true">Lue opas &rarr;</span></article>';
	}
	if ( ! $cards ) {
		return '';
	}
	return '<section class="related-guides"><div class="wrap"><div class="section-head"><div class="eyebrow-line"></div><h2>Lue myös</h2></div><div class="types-grid">' . $cards . '</div></div></section>';
}

/* =========================================================================
 * SEO: meta-tagit, canonical, Open Graph ja JSON-LD
 * ========================================================================= */

/**
 * Päällekkäiset sivut: sisällössä on kaksi samanlaista etusivua
 * (etusivu-sisalto ja etusivu-ilman-navigaatiota). Se, jota EI ole asetettu
 * WordPressissä etusivuksi (Asetukset → Lukeminen), on kopio: sen canonical
 * osoittaa etusivulle ja se jätetään pois XML-sivukartasta ja llms.txt:stä.
 */
function nordic_noindex_slugs() {
	$front_id   = (int) get_option( 'page_on_front' );
	$front_slug = $front_id ? get_post_field( 'post_name', $front_id ) : '';
	$copies     = array();
	foreach ( array( 'etusivu-sisalto', 'etusivu-ilman-navigaatiota' ) as $slug ) {
		if ( $slug !== $front_slug ) {
			$copies[] = $slug;
		}
	}
	// Jos etusivua ei ole asetettu kumpaankaan, etusivu-sisalto on pääversio.
	if ( count( $copies ) === 2 ) {
		$copies = array( 'etusivu-ilman-navigaatiota' );
	}
	return $copies;
}

function nordic_meta_description( $post_id ) {
	$desc = get_post_meta( $post_id, '_nordic_meta_description', true );
	if ( ! $desc ) {
		// Uusilla sivuilla kuvaus kirjoitetaan sivun Ote-kenttään.
		$desc = get_post_field( 'post_excerpt', $post_id );
	}
	if ( ! $desc ) {
		// Varakuvaus: ensimmäinen kappale sisällöstä.
		$content = get_post_field( 'post_content', $post_id );
		if ( preg_match( '#<p[^>]*>(.*?)</p>#si', $content, $m ) ) {
			$desc = wp_trim_words( wp_strip_all_tags( $m[1] ), 26, '…' );
		}
	}
	return apply_filters( 'nordic_meta_description', trim( html_entity_decode( (string) $desc, ENT_QUOTES, 'UTF-8' ) ), $post_id );
}

/**
 * Sivut, jotka eivät kuulu hakutuloksiin (noindex) eivätkä sivukarttaan,
 * esim. lomakkeen kiitossivu.
 */
function nordic_hidden_slugs() {
	return apply_filters( 'nordic_hidden_slugs', array( 'kiitos' ) );
}

/**
 * Robots-ohjeet: isot esikatselukuvat ja täydet tekstiotteet sallittu
 * (Google Discover, AI-yhteenvedot). Kopio-etusivu ohjataan canonicalilla
 * etusivulle (ei noindexiä, jotta signaalit eivät ole ristiriidassa).
 */
function nordic_robots( $robots ) {
	// Arkistot ja haku (kategoria, avainsana, kirjoittaja, päivämäärä) toistavat artikkelien sisältöä
	// ja kilpailevat palvelusivujen kanssa: ei hakutuloksiin, mutta linkkejä saa seurata.
	if ( is_category() || is_tag() || is_author() || is_date() || is_search() || ( is_home() && ! is_front_page() ) ) {
		$robots['noindex'] = true;
		$robots['follow']  = true;
		return $robots;
	}
	if ( is_singular( 'page' ) && in_array( get_post_field( 'post_name', get_queried_object_id() ), nordic_hidden_slugs(), true ) ) {
		$robots['noindex'] = true;
		$robots['follow']  = true;
		return $robots;
	}
	$robots['max-image-preview'] = 'large';
	$robots['max-snippet']       = '-1';
	$robots['max-video-preview'] = '-1';
	return $robots;
}
add_filter( 'wp_robots', 'nordic_robots' );

function nordic_head_meta() {
	if ( ! is_singular( 'page' ) ) {
		return;
	}

	$post_id  = get_the_ID();
	$slug     = get_post_field( 'post_name', $post_id );
	$type     = nordic_page_type( $slug );
	$is_front = is_front_page() || 'front' === $type;
	$page_url = $is_front ? home_url( '/' ) : get_permalink( $post_id );
	$title    = wp_get_document_title();
	$business = nordic_business_info();
	$desc     = nordic_meta_description( $post_id );
	$image    = nordic_share_image( $post_id );
	$home     = home_url( '/' );

	if ( $desc ) {
		echo '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n";
	}
	echo '<link rel="canonical" href="' . esc_url( $page_url ) . '">' . "\n";

	// Open Graph + Twitter
	echo '<meta property="og:locale" content="fi_FI">' . "\n";
	echo '<meta property="og:type" content="' . ( 'article' === $type ? 'article' : 'website' ) . '">' . "\n";
	echo '<meta property="og:site_name" content="' . esc_attr( $business['brand'] ) . '">' . "\n";
	echo '<meta property="og:title" content="' . esc_attr( $title ) . '">' . "\n";
	if ( $desc ) {
		echo '<meta property="og:description" content="' . esc_attr( $desc ) . '">' . "\n";
	}
	echo '<meta property="og:url" content="' . esc_url( $page_url ) . '">' . "\n";
	echo '<meta property="og:image" content="' . esc_url( $image['src'] ) . '">' . "\n";
	if ( ! empty( $image['width'] ) ) {
		echo '<meta property="og:image:width" content="' . (int) $image['width'] . '">' . "\n";
		echo '<meta property="og:image:height" content="' . (int) $image['height'] . '">' . "\n";
	}
	if ( 'article' === $type ) {
		echo '<meta property="article:published_time" content="' . esc_attr( get_the_date( 'c', $post_id ) ) . '">' . "\n";
		echo '<meta property="article:modified_time" content="' . esc_attr( get_the_modified_date( 'c', $post_id ) ) . '">' . "\n";
	}
	echo '<meta name="twitter:card" content="summary_large_image">' . "\n";

	// ---------- JSON-LD @graph: kaikki entiteetit yhdessä, ristiviittauksin ----------
	$org_id  = $home . '#organization';
	$site_id = $home . '#website';
	$page_id = $page_url . '#webpage';

	$org = array(
		'@type'        => array( 'HomeAndConstructionBusiness', 'LocalBusiness' ),
		'@id'          => $org_id,
		'name'         => $business['name'],
		'alternateName'=> $business['brand'],
		'description'  => $business['description'],
		'url'          => $home,
		'email'        => $business['email'],
		'logo'         => array(
			'@type'  => 'ImageObject',
			'url'    => nordic_asset_uri( 'img/site-icon-512.png' ),
			'width'  => 512,
			'height' => 512,
		),
		'image'        => nordic_asset_uri( 'img/hero-guide.webp' ),
		'areaServed'   => array_merge(
			array( array( '@type' => 'AdministrativeArea', 'name' => nordic_region()['region'] ) ),
			array_map( function ( $city ) {
				return array( '@type' => 'City', 'name' => $city );
			}, nordic_region()['cities'] )
		),
		'address'      => array(
			'@type'           => 'PostalAddress',
			'addressLocality' => $business['addressLocality'],
			'addressRegion'   => nordic_region()['region'],
			'addressCountry'  => 'FI',
		),
		'openingHours' => $business['openingHours'],
		'brand'        => array( '@type' => 'Brand', 'name' => 'Skaala' ),
		'knowsAbout'   => array( 'Ikkunaremontti', 'Oviremontti', 'Ikkunoiden asennus', 'Ulko-ovien asennus', 'Ikkunoiden huolto', 'Skaala-ikkunat', 'Skaala-ovet', 'Kotitalousvähennys' ),
		'sameAs'       => array_values( wp_list_pluck( nordic_social_profiles(), 'url' ) ),
		'employee'     => array_map( function ( $m ) {
			return array( '@type' => 'Person', 'name' => $m['name'], 'jobTitle' => $m['role'], 'image' => nordic_asset_uri( 'img/tiimi/' . $m['key'] . '.webp' ) );
		}, nordic_team() ),
		'hasOfferCatalog' => array(
			'@type'           => 'OfferCatalog',
			'name'            => 'Palvelut',
			'itemListElement' => array_map( function ( $s ) {
				return array( '@type' => 'Offer', 'itemOffered' => array( '@type' => 'Service', 'name' => $s ) );
			}, array( 'Ikkunoiden myynti ja asennus', 'Ulko-ovien myynti ja asennus', 'Ikkunaremontti', 'Oviremontti', 'Ikkunoiden ja ovien huolto', 'Ilmainen mittauskäynti' ) ),
		),
	);
	if ( $business['telephone'] ) {
		$org['telephone'] = $business['telephone'];
	}
	if ( $business['phones'] ) {
		$org['contactPoint'] = array_map( function ( $p ) use ( $business ) {
			return array(
				'@type'             => 'ContactPoint',
				'contactType'       => 'sales' === $p['type'] ? 'sales' : 'technical support',
				'name'              => $p['label'],
				'telephone'         => $p['tel'],
				'email'             => $business['email'],
				'areaServed'        => 'FI',
				'availableLanguage' => 'Finnish',
			);
		}, $business['phones'] );
	}
	if ( $business['streetAddress'] ) {
		$org['address']['streetAddress'] = $business['streetAddress'];
	}
	if ( $business['postalCode'] ) {
		$org['address']['postalCode'] = $business['postalCode'];
	}

	$website = array(
		'@type'      => 'WebSite',
		'@id'        => $site_id,
		'url'        => $home,
		'name'       => $business['brand'],
		'alternateName' => $business['name'],
		'inLanguage' => 'fi-FI',
		'publisher'  => array( '@id' => $org_id ),
	);

	$webpage = array(
		'@type'              => 'WebPage',
		'@id'                => $page_id,
		'url'                => $page_url,
		'name'               => $title,
		'isPartOf'           => array( '@id' => $site_id ),
		'about'              => array( '@id' => $org_id ),
		'inLanguage'         => 'fi-FI',
		'datePublished'      => get_the_date( 'c', $post_id ),
		'dateModified'       => get_the_modified_date( 'c', $post_id ),
		'primaryImageOfPage' => array( '@type' => 'ImageObject', 'url' => $image['src'] ),
	);
	if ( $desc ) {
		$webpage['description'] = $desc;
	}
	if ( 'utility' === $type && 'yhteystiedot' === $slug ) {
		$webpage['@type'] = array( 'WebPage', 'ContactPage' );
	}
	if ( 'meista' === $slug || ( nordic_about_page() && (int) nordic_about_page()->ID === (int) $post_id ) ) {
		$webpage['@type'] = array( 'WebPage', 'AboutPage' );
	}

	$graph = array( $org, $website );

	if ( ! $is_front ) {
		$trail = nordic_breadcrumb_trail( $post_id );
		$items = array();
		foreach ( $trail as $i => $crumb ) {
			$items[] = array(
				'@type'    => 'ListItem',
				'position' => $i + 1,
				'name'     => $crumb['name'],
				'item'     => $crumb['url'],
			);
		}
		$webpage['breadcrumb'] = array( '@id' => $page_url . '#breadcrumb' );
		$graph[]               = array(
			'@type'           => 'BreadcrumbList',
			'@id'             => $page_url . '#breadcrumb',
			'itemListElement' => $items,
		);
	}

	$graph[] = $webpage;

	if ( 'article' === $type ) {
		$graph[] = array(
			'@type'            => 'Article',
			'@id'              => $page_url . '#article',
			'headline'         => nordic_short_title( $post_id ),
			'description'      => $desc,
			'image'            => $image['src'],
			'inLanguage'       => 'fi-FI',
			'datePublished'    => get_the_date( 'c', $post_id ),
			'dateModified'     => get_the_modified_date( 'c', $post_id ),
			'author'           => array( '@id' => $org_id ),
			'publisher'        => array( '@id' => $org_id ),
			'isPartOf'         => array( '@id' => $page_id ),
			'mainEntityOfPage' => array( '@id' => $page_id ),
		);
	}

	if ( in_array( $type, array( 'city', 'service', 'product' ), true ) && ! in_array( $slug, array( 'sivukartta' ), true ) ) {
		$service = array(
			'@type'       => 'Service',
			'@id'         => $page_url . '#service',
			'name'        => nordic_short_title( $post_id ),
			'url'         => $page_url,
			'provider'    => array( '@id' => $org_id ),
			'brand'       => array( '@type' => 'Brand', 'name' => 'Skaala' ),
			'areaServed'  => array( '@type' => 'AdministrativeArea', 'name' => nordic_region()['region'] ),
		);
		if ( $desc ) {
			$service['description'] = $desc;
		}
		$city = nordic_city_from_slug( $slug );
		if ( $city ) {
			$service['areaServed'] = array( '@type' => 'City', 'name' => $city );
		}
		$huolto = nordic_huolto_info( $slug );
		if ( $huolto || 'huolto' === $slug ) {
			// Huolto ei ole Skaalan tuotemyyntiä: merkin tilalle palvelun tyyppi.
			unset( $service['brand'] );
			$service['serviceType'] = $huolto ? nordic_huolto_services()[ $huolto['service'] ] : 'Ikkuna- ja ovihuolto';
		}
		$graph[] = $service;
	}

	echo '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@graph' => $graph ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . '</script>' . "\n";

	// Sivukohtainen skeema (FAQPage), tallennettu tuonnissa valmiina <script>-tagina.
	$schema = get_post_meta( $post_id, '_nordic_schema_json', true );
	if ( ! $schema ) {
		$schema = nordic_faq_schema_from_content( $post_id );
	}
	if ( $schema ) {
		echo $schema . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}
add_action( 'wp_head', 'nordic_head_meta', 5 );

/**
 * FAQPage-skeema sivun omista UKK-lohkoista (<div class="faq-item"><h3>…</h3><p>…</p></div>).
 * Uusille sivuille, joilla ei ole tuonnissa tallennettua skeemaa.
 */
function nordic_faq_schema_from_content( $post_id ) {
	$content = (string) get_post_field( 'post_content', $post_id );
	if ( ! preg_match_all( '#<div class="faq-item"[^>]*>\s*<h3>(.*?)</h3>\s*<p>(.*?)</p>#is', $content, $m, PREG_SET_ORDER ) ) {
		return '';
	}
	$items = array();
	foreach ( $m as $row ) {
		$q = trim( html_entity_decode( wp_strip_all_tags( $row[1] ), ENT_QUOTES, 'UTF-8' ) );
		$a = trim( html_entity_decode( wp_strip_all_tags( $row[2] ), ENT_QUOTES, 'UTF-8' ) );
		if ( $q && $a ) {
			$items[] = array(
				'@type'          => 'Question',
				'name'           => $q,
				'acceptedAnswer' => array( '@type' => 'Answer', 'text' => $a ),
			);
		}
	}
	if ( ! $items ) {
		return '';
	}
	return '<script type="application/ld+json">' . wp_json_encode( array( '@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $items ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . '</script>';
}

/**
 * Vanhat sivukohtaiset tyylit — vain jos NORDIC_LEGACY_PAGE_CSS on päällä.
 */
function nordic_page_css() {
	if ( ! NORDIC_LEGACY_PAGE_CSS || ! is_singular( 'page' ) ) {
		return;
	}
	$css = get_post_meta( get_the_ID(), '_nordic_page_css', true );
	if ( $css ) {
		echo '<style>' . $css . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}
add_action( 'wp_head', 'nordic_page_css', 100 );

/**
 * Kopio-etusivu pois XML-sivukartasta.
 */
function nordic_sitemap_exclude( $args, $post_type ) {
	if ( 'page' !== $post_type ) {
		return $args;
	}
	$exclude = array();
	foreach ( array_merge( nordic_noindex_slugs(), nordic_hidden_slugs() ) as $slug ) {
		$page = get_page_by_path( $slug );
		if ( $page ) {
			$exclude[] = $page->ID;
		}
	}
	if ( $exclude ) {
		$args['post__not_in'] = isset( $args['post__not_in'] ) ? array_merge( (array) $args['post__not_in'], $exclude ) : $exclude;
	}
	return $args;
}
add_filter( 'wp_sitemaps_posts_query_args', 'nordic_sitemap_exclude', 10, 2 );

/* =========================================================================
 * AI-hakukoneet: robots.txt ja /llms.txt
 * ========================================================================= */

/**
 * robots.txt: sivukartta näkyviin ja AI-hakurobotit sallittu nimeltä.
 * (Toimii, kun palvelimen juuressa ei ole erillistä robots.txt-tiedostoa.)
 */
function nordic_robots_txt( $output, $public ) {
	if ( ! $public ) {
		return $output;
	}
	// Sivusto sallii kaikki robotit (myös AI-haut: GPTBot, ClaudeBot, PerplexityBot,
	// Google-Extended ym.), joten erillisiä User-agent-ryhmiä ei tarvita.
	// WordPressin oma sivukartta ilmoitetaan vain, kun se on käytössä. SEO-lisäosa (esim. Slim SEO)
	// korvaa sen omalla osoitteellaan /sitemap.xml ja lisää rivin itse: silloin wp-sitemap.xml antaisi 404.
	if ( strpos( $output, 'Sitemap:' ) === false && has_action( 'init', 'wp_sitemaps_get_server' ) ) {
		$output .= "\nSitemap: " . home_url( '/wp-sitemap.xml' ) . "\n";
	}
	$output .= '# Tiivis kuvaus sivustosta kielimalleille (llms.txt): ' . home_url( '/llms.txt' ) . "\n";
	return $output;
}
add_filter( 'robots_txt', 'nordic_robots_txt', 20, 2 );

/**
 * /llms.txt — koneluettava yhteenveto sivustosta ja sen tärkeimmistä sivuista
 * (llmstxt.org-muoto). Auttaa ChatGPT:tä, Claudea, Perplexityä ym. löytämään
 * ja lainaamaan oikeat sivut. Generoidaan automaattisesti julkaistuista sivuista.
 */
function nordic_llms_txt() {
	$path = wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ); // phpcs:ignore
	$home = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	if ( rtrim( (string) $home, '/' ) . '/llms.txt' !== $path ) {
		return;
	}

	$business = nordic_business_info();
	$pages    = get_pages( array( 'post_status' => 'publish', 'sort_column' => 'menu_order,post_title' ) );
	$groups   = array(
		'service' => array( 'title' => 'Palvelut ja kohderyhmät', 'items' => array() ),
		'product' => array( 'title' => 'Tuotteet (Skaala-ikkunat ja -ovet)', 'items' => array() ),
		'article' => array( 'title' => 'Oppaat ja hinnat', 'items' => array() ),
		'city'    => array( 'title' => 'Paikkakunnat', 'items' => array() ),
		'utility' => array( 'title' => 'Muut', 'items' => array() ),
	);
	foreach ( $pages as $page ) {
		if ( in_array( $page->post_name, array_merge( nordic_noindex_slugs(), nordic_hidden_slugs() ), true ) ) {
			continue;
		}
		$type = nordic_page_type( $page->post_name );
		if ( 'front' === $type ) {
			continue;
		}
		$desc = nordic_meta_description( $page->ID );
		$line = '- [' . nordic_short_title( $page->ID ) . '](' . get_permalink( $page ) . ')' . ( $desc ? ': ' . $desc : '' );
		$groups[ $type ]['items'][] = $line;
	}

	$out  = '# ' . $business['brand'] . ' – ' . $business['name'] . "\n\n";
	$out .= '> ' . $business['description'] . " Valtuutettu Skaala-jälleenmyyjä: Suomessa (Ylihärmässä) mittatilaustyönä valmistetut ikkunat ja ulko-ovet asennettuna tai ilman asennusta.\n\n";
	$out .= "Perustiedot:\n";
	$out .= '- Yritys: ' . $business['name'] . "\n";
	$out .= '- Toiminta-alue: ' . nordic_region()['area_text'] . ' (' . implode( ', ', nordic_region()['cities'] ) . ")\n";
	$out .= "- Palveluaika: arkisin klo 8–17\n";
	$out .= '- Sähköposti: ' . $business['email'] . "\n";
	foreach ( $business['phones'] as $nordic_phone ) {
		$out .= '- Puhelin, ' . strtolower( $nordic_phone['label'] ) . ': ' . $nordic_phone['display'] . "\n";
	}
	foreach ( nordic_social_profiles() as $nordic_sp ) {
		$out .= '- ' . $nordic_sp['label'] . ': ' . $nordic_sp['url'] . "\n";
	}
	$about = function_exists( 'nordic_about_url' ) ? nordic_about_url() : '';
	if ( $about ) {
		$out .= '- Yritys ja tiimi: neljän kokeneen yrittäjän yhteistyöyritys (Jussi Henriksson, Anton Hörkkö, Matias Sirkiä, Sami Elmeranta) — ' . $about . "\n";
	}
	$out .= "- Tarjouspyyntö: ilmainen mittauskäynti ja kirjallinen, sitoumukseton tarjous — " . home_url( '/yhteystiedot/' ) . "\n\n";

	foreach ( $groups as $group ) {
		if ( ! $group['items'] ) {
			continue;
		}
		$out .= '## ' . $group['title'] . "\n\n" . implode( "\n", $group['items'] ) . "\n\n";
	}

	status_header( 200 );
	header( 'Content-Type: text/plain; charset=utf-8' );
	header( 'X-Robots-Tag: noindex' );
	echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	exit;
}
add_action( 'parse_request', 'nordic_llms_txt', 1 );

/* =========================================================================
 * Ylläpidon apurit (ennallaan versiosta 1)
 * ========================================================================= */

function nordic_maybe_set_front_page() {
	$needs_front = ( get_option( 'show_on_front' ) !== 'page' );
	if ( ! $needs_front ) {
		$current_id = (int) get_option( 'page_on_front' );
		if ( ! $current_id || get_post_status( $current_id ) === false ) {
			$needs_front = true;
		}
	}
	if ( $needs_front ) {
		$front = get_page_by_path( 'etusivu-sisalto' );
		if ( $front ) {
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', $front->ID );
		}
	}
}
add_action( 'admin_init', 'nordic_maybe_set_front_page' );

function nordic_maybe_assign_primary_menu() {
	$locations = get_theme_mod( 'nav_menu_locations' );
	if ( empty( $locations['primary'] ) ) {
		$menu = get_term_by( 'name', 'Päävalikko', 'nav_menu' );
		if ( $menu ) {
			$locations['primary'] = $menu->term_id;
			set_theme_mod( 'nav_menu_locations', $locations );
		}
	}
}
add_action( 'admin_init', 'nordic_maybe_assign_primary_menu' );

function nordic_widgets_init() {
	register_sidebar( array(
		'name'          => __( 'Footer', 'nordic' ),
		'id'            => 'footer-1',
		'before_widget' => '<div class="footer-col">',
		'after_widget'  => '</div>',
		'before_title'  => '<h4>',
		'after_title'   => '</h4>',
	) );
}
add_action( 'widgets_init', 'nordic_widgets_init' );

/* =========================================================================
 * Tarjouslomake (modaali) — käytetään sivuilla, joilla ei ole omaa lomaketta
 * ========================================================================= */

function nordic_quote_form_html() {
	$shortcode = '[fluentform id="' . nordic_quote_form_id() . '"]';
	if ( shortcode_exists( 'fluentform' ) ) {
		return do_shortcode( $shortcode );
	}
	return '<p>Lähetä tarjouspyyntö sähköpostilla: <a href="mailto:info@ikkunakauppias.fi">info@ikkunakauppias.fi</a></p>';
}

/**
 * Onko sivun sisällössä jo oma tarjouslomake (etusivu, yhteystiedot)?
 */
function nordic_page_has_form() {
	if ( ! is_singular( 'page' ) ) {
		return false;
	}
	if ( nordic_huolto_form_active() ) {
		return true; // huoltosivulla on oma lomake sivun lopussa
	}
	$content = (string) get_post_field( 'post_content', get_the_ID() );
	return strpos( $content, '[fluentform' ) !== false || strpos( $content, '[nordic_tarjouslomake' ) !== false;
}


/* =========================================================================
 * Tietoturva ja tietosuoja (2.5.0)
 * ========================================================================= */

/** Tietosuojaselosteen osoite: WordPressin tietosuojasivu tai /tietosuojaseloste/. */
function nordic_privacy_url() {
	$url = get_privacy_policy_url();
	return $url ? $url : home_url( '/tietosuojaseloste/' );
}

/**
 * Tietoturvaotsakkeet sivuston sivuille. Eivät estä mitään sivuston omaa
 * toimintoa (Analytics, lomakkeet, chat), mutta estävät sivun upottamisen
 * vieraalle sivustolle (clickjacking) ja tiukentavat selaimen oletuksia.
 * Jos samat otsakkeet asetetaan myös palvelimelle (.htaccess), poista ne
 * toisesta paikasta, ettei niitä lähetetä kahdesti.
 */
add_action( 'send_headers', function () {
	if ( is_admin() || headers_sent() ) {
		return;
	}
	header( 'X-Frame-Options: SAMEORIGIN' );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Referrer-Policy: strict-origin-when-cross-origin' );
	header( 'Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()' );
	header( "Content-Security-Policy: frame-ancestors 'self'; object-src 'none'; base-uri 'self'; upgrade-insecure-requests" );
} );

/**
 * Käyttäjätunnukset piiloon: REST-rajapinnan käyttäjälista ja ?author=N-ohjaus
 * eivät paljasta tunnuksia kirjautumattomille.
 */
add_filter( 'rest_endpoints', function ( $endpoints ) {
	if ( is_user_logged_in() ) {
		return $endpoints;
	}
	foreach ( array_keys( $endpoints ) as $route ) {
		if ( 0 === strpos( $route, '/wp/v2/users' ) ) {
			unset( $endpoints[ $route ] );
		}
	}
	return $endpoints;
} );

add_action( 'template_redirect', function () {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( isset( $_GET['author'] ) || is_author() ) {
		wp_safe_redirect( home_url( '/' ), 301 );
		exit;
	}
}, 1 );

/** XML-RPC pois käytöstä (ei tarvita, yleinen salasanojen arvailureitti). */
add_filter( 'xmlrpc_enabled', '__return_false' );
add_filter( 'wp_headers', function ( $headers ) {
	unset( $headers['X-Pingback'] );
	return $headers;
} );

/**
 * [nordic_sivukartta] – automaattinen sivukartta julkaistuista sivuista
 * ryhmiteltynä. Nimet tulevat sivujen H1-otsikoista, joten sisäiset
 * työnimet sivujen otsikoissa eivät näy kävijöille.
 */
add_shortcode( 'nordic_sivukartta', function () {
	$groups = array(
		'front'   => array( 'Etusivu', array() ),
		'service' => array( 'Palvelut', array() ),
		'product' => array( 'Ikkunat ja ovet', array() ),
		'article' => array( 'Oppaat', array() ),
		'city'    => array( 'Toiminta-alue', array() ),
		'utility' => array( 'Muut sivut', array() ),
	);
	$skip  = array_merge( nordic_noindex_slugs(), nordic_hidden_slugs(), array( 'sivukartta' ) );
	$pages = get_pages( array( 'post_status' => 'publish', 'sort_column' => 'menu_order,post_title' ) );
	foreach ( $pages as $page ) {
		if ( in_array( $page->post_name, $skip, true ) || post_password_required( $page ) ) {
			continue;
		}
		$type = nordic_page_type( $page->post_name );
		if ( (int) get_option( 'page_on_front' ) === (int) $page->ID ) {
			$type = 'front';
		}
		if ( ! isset( $groups[ $type ] ) ) {
			$type = 'utility';
		}
		$groups[ $type ][1][] = '<li><a href="' . esc_url( get_permalink( $page ) ) . '">' . esc_html( nordic_short_title( $page->ID ) ) . '</a></li>';
	}
	$groups['utility'][1][] = '<li><a href="' . esc_url( nordic_privacy_url() ) . '">Tietosuojaseloste</a></li>';
	$out = '<div class="nordic-sitemap">';
	foreach ( $groups as $g ) {
		if ( $g[1] ) {
			$out .= '<h2>' . esc_html( $g[0] ) . '</h2><ul class="bullet">' . implode( '', array_unique( $g[1] ) ) . '</ul>';
		}
	}
	return $out . '</div>';
} );

/**
 * [nordic_artikkelit] – kaikki julkaistut oppaat ja artikkelit kortteina,
 * uusin ensin. Valinnaiset: maara="6" (näytä vain uusimmat), otsikko="…".
 * Mukaan tulevat nordic_article_slugs()-listan sivut sekä sivut, joilla on
 * mukautettu kenttä _nordic_artikkeli (esim. automaattisesti kirjoitetut).
 */
function nordic_article_pages( $limit = -1 ) {
	$by_slug = new WP_Query( array(
		'post_type'      => 'page',
		'post_status'    => 'publish',
		'post_name__in'  => nordic_article_slugs(),
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'no_found_rows'  => true,
	) );
	$by_meta = new WP_Query( array(
		'post_type'      => 'page',
		'post_status'    => 'publish',
		'meta_key'       => '_nordic_artikkeli',
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'no_found_rows'  => true,
	) );
	$ids = array_unique( array_merge( $by_slug->posts, $by_meta->posts ) );
	if ( ! $ids ) {
		return array();
	}
	return get_posts( array(
		'post_type'      => 'page',
		'post__in'       => $ids,
		'orderby'        => 'date',
		'order'          => 'DESC',
		'posts_per_page' => (int) $limit,
	) );
}

add_shortcode( 'nordic_artikkelit', function ( $atts ) {
	$atts  = shortcode_atts( array( 'maara' => -1, 'otsikko' => '' ), $atts );
	$pages = nordic_article_pages( (int) $atts['maara'] > 0 ? (int) $atts['maara'] : -1 );
	if ( ! $pages ) {
		return '';
	}
	$cards = '';
	foreach ( $pages as $page ) {
		$desc   = nordic_meta_description( $page->ID );
		$cards .= '<article class="type-card related-card"><span class="related-kicker">Opas</span><h3><a href="' . esc_url( get_permalink( $page ) ) . '">' . esc_html( nordic_short_title( $page->ID ) ) . '</a></h3>';
		if ( $desc ) {
			$cards .= '<p>' . esc_html( wp_trim_words( $desc, 22, '…' ) ) . '</p>';
		}
		$cards .= '<span class="card-link" aria-hidden="true">Lue opas &rarr;</span></article>';
	}
	$head = $atts['otsikko'] ? '<div class="section-head"><div class="eyebrow-line"></div><h2>' . esc_html( $atts['otsikko'] ) . '</h2></div>' : '';
	return '<div class="nordic-articles">' . $head . '<div class="types-grid">' . $cards . '</div></div>';
} );

/* =========================================================================
 * OP-rahoituslaskuri [nordic_rahoituslaskuri]
 * Ehdot ja luottoesimerkki tulevat OP:lta. Kun OP-prime muuttuu, päivitä korko
 * ja esimerkki: Ulkoasu → Mukauta → OP-rahoitus.
 * ========================================================================= */

const NORDIC_OP_EXAMPLE = '*Rahoitus on kertaluotto, jonka todellinen vuosikorko 7 500 euron luotolle on 11,55 %, kun luoton korko on OP-prime + 6,95 % (9,45 % 5/25), perustamismaksu 0 € ja laskutuspalkkio 7 €/kk. Arvioitu luoton kokonaiskustannus on 10 818,58 €. Laskelma on tehty olettaen, että luotto on nostettu kokonaan, luoton korko sekä maksut ja palkkiot pysyvät samana koko luottoajan ja luotto maksetaan takaisin 127,50 € minimilyhennyksin (1,70 % luoton määrästä) kuukauden välein, jolloin luottoaika on 85 kk. Luoton myöntää OP Yrityspankki Oyj, Gebhardinaukio 1, 00510 Helsinki.
Huomioi korot ja kustannukset ennen kuin otat luoton.';

function nordic_op() {
	$num = function ( $key, $default ) {
		$v = str_replace( ',', '.', (string) get_theme_mod( 'nordic_op_' . $key, '' ) );
		return is_numeric( $v ) ? (float) $v : $default;
	};
	$example = trim( (string) get_theme_mod( 'nordic_op_example', '' ) );
	return array(
		'url'     => (string) get_theme_mod( 'nordic_op_url', '' ),
		'rate'    => $num( 'rate', 9.45 ),
		'fee'     => $num( 'fee', 7 ),
		'min_pct' => $num( 'min_pct', 1.70 ),
		'min'     => (int) $num( 'min', 2500 ),
		'max'     => (int) $num( 'max', 50000 ),
		'example' => '' !== $example ? $example : NORDIC_OP_EXAMPLE,
	);
}

/**
 * Kuukausierä ja kokonaiskustannus valitulla maksuajalla. Sama laskenta kuin
 * laskurin JavaScriptissä: ensimmäinen kuukausi koroton, sitten tasaerä,
 * erä sisältää laskutuspalkkion eikä alita minimilyhennystä.
 *
 * @return array{payment: float, total: float, months: int}
 */
function nordic_op_plan( $amount, $months ) {
	$op     = nordic_op();
	$r      = $op['rate'] / 1200;
	$months = max( 2, (int) $months );
	$amount = (float) $amount;
	$k      = $r > 0 ? ( 1 - pow( 1 + $r, -( $months - 1 ) ) ) / $r : $months - 1;
	$pay    = max( $amount / ( 1 + $k ) + $op['fee'], $amount * $op['min_pct'] / 100 );
	$bal    = $amount;
	$total  = 0;
	$n      = 0;
	while ( $bal > 0.005 && $n < 600 ) {
		$n++;
		if ( $n > 1 ) {
			$bal += $bal * $r;
		}
		$part   = min( $pay - $op['fee'], $bal );
		$bal   -= $part;
		$total += $part + $op['fee'];
	}
	return array( 'payment' => round( $pay ), 'total' => round( $total ), 'months' => $n );
}

/** Arvioitu kuukausierä summalle (null, jos summa ei ole rahoituksen rajoissa). */
function nordic_op_monthly( $amount, $years = 5 ) {
	$op = nordic_op();
	if ( $amount < $op['min'] || $amount > $op['max'] ) {
		return null;
	}
	return nordic_op_plan( $amount, $years * 12 )['payment'];
}

function nordic_op_eur( $v ) {
	return number_format( (float) $v, 0, ',', "\u{00A0}" ) . "\u{00A0}€";
}

function nordic_customize_op( $wp_customize ) {
	$wp_customize->add_section( 'nordic_op', array(
		'title'       => 'OP-rahoitus',
		'priority'    => 31,
		'description' => 'Rahoituslaskurin [nordic_rahoituslaskuri] luvut. Päivitä korko ja luottoesimerkki, kun OP ilmoittaa uudet. Tyhjä kenttä = oletus.',
	) );
	$fields = array(
		'url'     => array( 'OP:n hakemuslinkki', 'Osoite, johon Hae rahoitusta -painike vie. Tyhjä = painike avaa tarjouspyynnön.', 'url' ),
		'rate'    => array( 'Luoton korko % (OP-prime + 6,95)', 'Oletus 9,45', 'text' ),
		'fee'     => array( 'Laskutuspalkkio €/kk', 'Oletus 7', 'text' ),
		'min_pct' => array( 'Minimilyhennys % luoton määrästä', 'Oletus 1,70', 'text' ),
		'min'     => array( 'Pienin rahoitus €', 'Oletus 2 500', 'text' ),
		'max'     => array( 'Suurin rahoitus €', 'Oletus 50 000', 'text' ),
		'example' => array( 'Luottoesimerkki (pakollinen teksti)', 'Tyhjä = OP:n esimerkki 5/2025.', 'textarea' ),
	);
	foreach ( $fields as $key => $f ) {
		$wp_customize->add_setting( 'nordic_op_' . $key, array(
			'default'           => '',
			'sanitize_callback' => 'url' === $f[2] ? 'esc_url_raw' : ( 'textarea' === $f[2] ? 'sanitize_textarea_field' : 'sanitize_text_field' ),
		) );
		$wp_customize->add_control( 'nordic_op_' . $key, array( 'section' => 'nordic_op', 'label' => $f[0], 'description' => $f[1], 'type' => $f[2] ) );
	}
}
add_action( 'customize_register', 'nordic_customize_op' );

function nordic_op_calculator_html() {
	$op   = nordic_op();
	$init = (int) min( $op['max'], max( $op['min'], 10000 ) );
	$plan = nordic_op_plan( $init, 60 );
	$pct  = rtrim( rtrim( number_format( $op['rate'], 2, ',', '' ), '0' ), ',' );
	wp_enqueue_script( 'nordic-op', nordic_asset_uri( 'js/op-laskuri.js' ), array(), NORDIC_VERSION, array( 'strategy' => 'defer', 'in_footer' => true ) );

	$cta = $op['url']
		? '<a class="btn btn-primary" href="' . esc_url( $op['url'] ) . '" target="_blank" rel="noopener">Hae rahoitusta <span class="screen-reader-text">(avautuu OP:n palveluun)</span></a>'
		: '<a class="btn btn-primary" href="#tarjous" data-quote>Kysy rahoituksesta</a>';

	ob_start();
	?>
<section class="op-calc" id="rahoituslaskuri" aria-labelledby="op-calc-h"
  data-rate="<?php echo esc_attr( $op['rate'] ); ?>" data-fee="<?php echo esc_attr( $op['fee'] ); ?>" data-minpct="<?php echo esc_attr( $op['min_pct'] ); ?>">
  <div class="op-calc-head">
    <p class="op-calc-eyebrow">Rahoituslaskuri</p>
    <h2 id="op-calc-h">Hoida hankintasi vaivatta OP:n rahoituksella.</h2>
    <p>Laske itsellesi sopiva kuukausierä laskurilla ja täytä hakemus helposti.</p>
  </div>
  <div class="op-calc-grid">
    <div class="op-calc-inputs">
      <div class="op-field">
        <div class="op-field-top"><label for="op-amount">Rahoitettava summa</label><span class="op-val"><input id="op-amount-n" type="number" inputmode="numeric" min="<?php echo (int) $op['min']; ?>" max="<?php echo (int) $op['max']; ?>" step="100" value="<?php echo (int) $init; ?>" aria-label="Rahoitettava summa euroina"> €</span></div>
        <input id="op-amount" type="range" min="<?php echo (int) $op['min']; ?>" max="<?php echo (int) $op['max']; ?>" step="500" value="<?php echo (int) $init; ?>">
        <div class="op-scale"><span><?php echo esc_html( nordic_op_eur( $op['min'] ) ); ?></span><span><?php echo esc_html( nordic_op_eur( $op['max'] ) ); ?></span></div>
      </div>
      <div class="op-field">
        <div class="op-field-top"><label for="op-years">Maksuaika</label><span class="op-val"><output id="op-years-out" for="op-years">5 vuotta</output></span></div>
        <input id="op-years" type="range" min="1" max="7" step="1" value="5">
        <div class="op-scale"><span>1 v</span><span>7 v</span></div>
      </div>
    </div>
    <div class="op-calc-result" aria-live="polite">
      <p class="op-res-label">Kuukausierä noin</p>
      <p class="op-res-pay"><span id="op-pay"><?php echo esc_html( number_format( $plan['payment'], 0, ',', "\u{00A0}" ) ); ?></span>&nbsp;€<small>/kk</small></p>
      <p class="op-res-sub" id="op-sub">Maksat yhteensä arviolta <?php echo esc_html( nordic_op_eur( $plan['total'] ) ); ?></p>
      <?php echo $cta; // phpcs:ignore ?>
      <p class="op-res-note">Erä sisältää laskutuspalkkion <?php echo esc_html( str_replace( '.', ',', (string) $op['fee'] ) ); ?>&nbsp;€/kk. Laskelma on suuntaa-antava arvio korolla <?php echo esc_html( $pct ); ?>&nbsp;%. Lopulliset ehdot vahvistuvat OP:n luottopäätöksessä.</p>
    </div>
  </div>
  <ul class="op-calc-points">
    <li>Rahoitus <?php echo esc_html( nordic_op_eur( $op['min'] ) . '–' . nordic_op_eur( $op['max'] ) ); ?>.</li>
    <li>Joustava takaisinmaksuaika.</li>
    <li>Korko OP-prime + 6,95&nbsp;%*.</li>
    <li>Laskutuspalkkio <?php echo esc_html( str_replace( '.', ',', (string) $op['fee'] ) ); ?>&nbsp;€/kk.</li>
    <li>Kuukausi korotonta ja kulutonta maksuaikaa.</li>
    <li>Voit maksaa koko luoton kerralla pois ilman lisäkuluja.</li>
    <li>Osuuspankin omistaja-asiakkaana luotosta kertyy OP-bonuksia. Lue lisää <a href="https://www.op.fi/op-bonus" target="_blank" rel="noopener">op.fi/op-bonus</a>.</li>
  </ul>
  <p class="op-calc-example"><?php echo nl2br( esc_html( $op['example'] ) ); // phpcs:ignore ?></p>
</section>
	<?php
	return ob_get_clean();
}
add_shortcode( 'nordic_rahoituslaskuri', 'nordic_op_calculator_html' );

/** Laskuri rahoitussivuille automaattisesti, jos sivulla ei ole lyhytkoodia. */
add_filter( 'the_content', function ( $html ) {
	if ( ! is_page() || ! in_the_loop() || strpos( $html, 'op-calc' ) !== false ) {
		return $html;
	}
	$slug = get_post_field( 'post_name', get_the_ID() );
	if ( ! in_array( $slug, array( 'skaala-rahoitus', 'ikkunaremontin-rahoitus' ), true ) ) {
		return $html;
	}
	$block = '<section class="op-calc-wrap"><div class="wrap">' . nordic_op_calculator_html() . '</div></section>';
	foreach ( array( '<section class="article-body" id="kuukausiera"', '<section class="final-cta"' ) as $anchor ) {
		$pos = strpos( $html, $anchor );
		if ( false !== $pos ) {
			return substr_replace( $html, $block, $pos, 0 );
		}
	}
	return $html . $block;
}, 25 );

/* =========================================================================
 * Tiimi [nordic_tiimi] – osakkaiden kortit Meistä- ja Yhteystiedot-sivuille.
 * Kuvat: assets/img/tiimi/{key}.webp (600 px) ja {key}-300.webp.
 * ========================================================================= */

function nordic_team() {
	return apply_filters( 'nordic_team', array(
		array( 'key' => 'jussi', 'name' => 'Jussi Henriksson', 'role' => 'Asennus ja tarjouslaskenta', 'email' => 'jussi@ikkunakauppias.fi' ),
		array( 'key' => 'anton', 'name' => 'Anton Hörkkö', 'role' => 'Asennus, tarjouslaskenta ja energiatehokkuus', 'email' => 'anton@ikkunakauppias.fi' ),
		array( 'key' => 'matias', 'name' => 'Matias Sirkiä', 'role' => 'Asennus ja myynti', 'email' => 'matias@ikkunakauppias.fi' ),
		array( 'key' => 'sami', 'name' => 'Sami Elmeranta', 'role' => 'Markkinointi ja asiakaspalvelu', 'email' => 'sami@ikkunakauppias.fi' ),
	) );
}

function nordic_team_html( $atts = array() ) {
	$atts = shortcode_atts( array( 'otsikko' => '', 'kuvaus' => '' ), $atts, 'nordic_tiimi' );
	$out  = '';
	if ( $atts['otsikko'] ) {
		$out .= '<div class="section-head"><div class="eyebrow-line"></div><h2>' . esc_html( $atts['otsikko'] ) . '</h2>' . ( $atts['kuvaus'] ? '<p>' . esc_html( $atts['kuvaus'] ) . '</p>' : '' ) . '</div>';
	}
	$out .= '<ul class="team-grid">';
	foreach ( nordic_team() as $m ) {
		$img  = nordic_asset_uri( 'img/tiimi/' . $m['key'] . '.webp' );
		$img2 = nordic_asset_uri( 'img/tiimi/' . $m['key'] . '-300.webp' );
		$out .= '<li class="team-card">'
			. '<img src="' . esc_url( $img ) . '" srcset="' . esc_url( $img2 ) . ' 300w, ' . esc_url( $img ) . ' 600w" sizes="(max-width: 600px) 45vw, 280px" width="600" height="799" loading="lazy" decoding="async" alt="' . esc_attr( $m['name'] ) . '">'
			. '<div class="team-body"><h3>' . esc_html( $m['name'] ) . '</h3><p class="team-role">' . esc_html( $m['role'] ) . '</p>'
			. '<a class="team-mail" href="mailto:' . esc_attr( $m['email'] ) . '"><span class="team-mail-full">' . esc_html( $m['email'] ) . '</span><span class="team-mail-short">Lähetä sähköpostia</span></a></div></li>';
	}
	return $out . '</ul>';
}
add_shortcode( 'nordic_tiimi', 'nordic_team_html' );

/** Yhteystiedot-sivulle tiimi automaattisesti (pääsivusto), jos sivulla ei ole lyhytkoodia. */
add_filter( 'the_content', function ( $html ) {
	if ( ! is_page() || ! in_the_loop() || nordic_is_regional() || strpos( $html, 'team-grid' ) !== false ) {
		return $html;
	}
	if ( 'yhteystiedot' !== get_post_field( 'post_name', get_the_ID() ) ) {
		return $html;
	}
	$block = '<section class="team-wrap" id="tiimi"><div class="wrap">' . nordic_team_html( array( 'otsikko' => 'Tavoitat meidät myös suoraan', 'kuvaus' => 'Sama neljän hengen tiimi hoitaa mittauksen, tarjouksen ja asennuksen. Myynti 045 7832 5070 · Asennus 045 7830 4746.' ) ) . '</div></section>';
	foreach ( array( '<section class="panel-alt"', '<section class="final-cta"' ) as $anchor ) {
		$pos = strpos( $html, $anchor );
		if ( false !== $pos ) {
			return substr_replace( $html, $block, $pos, 0 );
		}
	}
	return $html . $block;
}, 25 );

/** Pyöreät kasvokuvat päällekkäin (etusivun nosto ja alatunniste). */
function nordic_team_faces( $class = '' ) {
	$out = '<span class="team-faces ' . esc_attr( $class ) . '" aria-hidden="true">';
	foreach ( nordic_team() as $m ) {
		$out .= '<img src="' . esc_url( nordic_asset_uri( 'img/tiimi/' . $m['key'] . '-300.webp' ) ) . '" alt="" width="300" height="400" loading="lazy" decoding="async">';
	}
	return $out . '</span>';
}

/**
 * Meistä-sivu: osoite voi olla /meista/ tai otsikosta muodostunut
 * (esim. /meista-nordic-ikkunat-ovet/), joten tunnistetaan myös tiimikorteista.
 */
function nordic_about_page() {
	static $found = null;
	if ( null !== $found ) {
		return $found ?: null;
	}
	$found = false;
	foreach ( array( 'meista', 'tietoa-meista', 'meista-nordic-ikkunat-ovet' ) as $slug ) {
		$page = get_page_by_path( $slug );
		if ( $page && 'publish' === $page->post_status ) {
			$found = $page;
			return $page;
		}
	}
	$pages = get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'numberposts' => 5, 's' => 'nordic_tiimi', 'fields' => 'all' ) );
	foreach ( $pages as $page ) {
		if ( 'yhteystiedot' !== $page->post_name && false !== strpos( $page->post_content, '[nordic_tiimi' ) ) {
			$found = $page;
			return $page;
		}
	}
	return null;
}

/** Meistä-sivun osoite, jos sivu on julkaistu (muuten ''). */
function nordic_about_url() {
	$page = nordic_about_page();
	return $page ? get_permalink( $page ) : '';
}

/** Luo Meistä-sivun kerran teeman mukana tulevasta sisällöstä, jos sitä ei vielä ole (pääsivusto). */
add_action( 'admin_init', function () {
	if ( get_option( 'nordic_about_created' ) || nordic_is_regional() || ! current_user_can( 'publish_pages' ) ) {
		return;
	}
	update_option( 'nordic_about_created', 1 );
	if ( nordic_about_page() || get_page_by_path( 'meista' ) ) {
		return;
	}
	$html = (string) file_get_contents( get_template_directory() . '/content/meista.html' );
	if ( '' === $html ) {
		return;
	}
	wp_insert_post( array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Meistä – Nordic Ikkunat & Ovet',
		'post_name'    => 'meista',
		'post_excerpt' => 'Neljän kokeneen yrittäjän yhteistyöyritys ja valtuutettu Skaala-jälleenmyyjä. Ikkunat ja ovet asennettuna Turussa ja Varsinais-Suomessa.',
		'post_content' => "<!-- wp:html -->\n" . $html . "\n<!-- /wp:html -->",
	) );
} );

/** Etusivulle "Tekijät"-nosto Meistä-sivulle (pääsivusto). */
add_filter( 'the_content', function ( $html ) {
	if ( ! in_the_loop() || nordic_is_regional() || strpos( $html, 'about-band' ) !== false ) {
		return $html;
	}
	$slug = (string) get_post_field( 'post_name', get_the_ID() );
	if ( ! is_front_page() && 'front' !== nordic_page_type( $slug ) ) {
		return $html;
	}
	$url = nordic_about_url();
	if ( ! $url ) {
		return $html;
	}
	$block = '<section class="about-band-wrap"><div class="wrap"><a class="about-band" href="' . esc_url( $url ) . '">'
		. nordic_team_faces()
		. '<span class="about-band-text"><span class="about-band-eyebrow">Tekijät</span>'
		. '<span class="about-band-title">Neljä kokenutta yrittäjää – sama tiimi mittauksesta asennukseen</span>'
		. '<span class="about-band-sub">Vuosikymmenten kokemus rakentamisesta. Tutustu meihin ja tarinaamme.</span></span>'
		. '<span class="btn btn-pine about-band-btn">Tutustu meihin <svg class="i" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></span>'
		. '</a></div></section>';
	foreach ( array( '<section class="seo-summary', '<section class="contact"', '<section class="final-cta"' ) as $anchor ) {
		$pos = strpos( $html, $anchor );
		if ( false !== $pos ) {
			return substr_replace( $html, $block, $pos, 0 );
		}
	}
	return $html . $block;
}, 26 );

/* =========================================================================
 * Poistumisikkuna (exit intent). Päälle/pois: Mukauta → Sivuston alue.
 * ========================================================================= */

function nordic_exit_popup_enabled() {
	if ( ! get_theme_mod( 'nordic_exit_popup', 1 ) || is_user_logged_in() || ! is_singular( 'page' ) && ! is_front_page() ) {
		return false;
	}
	$slug = (string) get_post_field( 'post_name', get_queried_object_id() );
	return ! in_array( $slug, array( 'yhteystiedot', 'kiitos', 'tietosuojaseloste', 'evasteet' ), true );
}

add_action( 'wp_enqueue_scripts', function () {
	if ( nordic_exit_popup_enabled() ) {
		wp_enqueue_script( 'nordic-exit', nordic_asset_uri( 'js/exit-intent.js' ), array( 'nordic' ), NORDIC_VERSION, array( 'strategy' => 'defer', 'in_footer' => true ) );
	}
}, 20 );

add_action( 'customize_register', function ( $wp_customize ) {
	$wp_customize->add_setting( 'nordic_exit_popup', array( 'default' => 1, 'sanitize_callback' => 'absint' ) );
	$wp_customize->add_control( 'nordic_exit_popup', array(
		'section'     => 'nordic_site',
		'label'       => 'Poistumisikkuna (tiimin kuva ja maksuton käynti)',
		'description' => 'Näytetään kävijälle enintään kerran 14 päivässä, kun hän on poistumassa sivulta. Ei näy kirjautuneille eikä yhteystieto- ja kiitossivuilla.',
		'type'        => 'checkbox',
	) );
}, 20 );

/* =========================================================================
 * SEO ja AI-näkyvyys (2.10.0)
 * ========================================================================= */

/** Someprofiilit: skeeman sameAs, alatunniste ja llms.txt. Muokattavissa Mukauta → Sivuston alue. */
function nordic_social_profiles() {
	$defaults = array(
		'facebook'  => array( 'Facebook', 'https://www.facebook.com/profile.php?id=61594844174657' ),
		'instagram' => array( 'Instagram', 'https://www.instagram.com/ikkunakauppias.fi/' ),
		'google'    => array( 'Google', 'https://share.google/GQp4H3j5zkapUQyMK' ),
	);
	$out = array();
	foreach ( $defaults as $key => $d ) {
		$url = trim( (string) get_theme_mod( 'nordic_social_' . $key, $d[1] ) );
		if ( $url ) {
			$out[ $key ] = array( 'label' => $d[0], 'url' => $url );
		}
	}
	return apply_filters( 'nordic_social_profiles', $out );
}

add_action( 'customize_register', function ( $wp_customize ) {
	foreach ( array( 'facebook' => 'Facebook-sivu', 'instagram' => 'Instagram', 'google' => 'Google-yritysprofiili' ) as $key => $label ) {
		$wp_customize->add_setting( 'nordic_social_' . $key, array( 'default' => nordic_social_profiles()[ $key ]['url'] ?? '', 'sanitize_callback' => 'esc_url_raw' ) );
		$wp_customize->add_control( 'nordic_social_' . $key, array( 'section' => 'nordic_site', 'label' => $label . ' (osoite)', 'type' => 'url' ) );
	}
}, 30 );

/** Kirjoittaja- ja kategoria-arkistot pois XML-sivukartasta (sivustolla ei käytetä niitä). */
add_filter( 'wp_sitemaps_add_provider', function ( $provider, $name ) {
	return in_array( $name, array( 'users', 'taxonomies' ), true ) ? false : $provider;
}, 10, 2 );

// Varmistus: taksonomioiden sivukartta tyhjäksi, vaikka jokin lisäosa ottaisi sen takaisin käyttöön.
add_filter( 'wp_sitemaps_taxonomies', '__return_empty_array' );

// Sama Slim SEO -lisäosan sivukartalle (/sitemap.xml): arkistot ovat noindex, joten ne eivät kuulu sivukarttaan,
// eivätkä kopio-etusivu ja kiitossivu.
add_filter( 'slim_seo_sitemap_taxonomies', '__return_empty_array' );
add_filter( 'slim_seo_sitemap_post_ignore', function ( $ignore, $post ) {
	return $ignore || ( 'page' === $post->post_type && in_array( $post->post_name, array_merge( nordic_noindex_slugs(), nordic_hidden_slugs() ), true ) );
}, 10, 2 );

/** Arkiston otsikko ilman etuliitettä "Kategoria:" tai "Avainsana:". */
add_filter( 'get_the_archive_title_prefix', '__return_empty_string' );

/** Pitkissä otsikoissa ei loppuliitettä "– Nordic Ikkunat & Ovet", ettei Google katkaise otsikkoa. */
add_filter( 'document_title_parts', function ( $parts ) {
	if ( ! empty( $parts['title'] ) && ! empty( $parts['site'] ) && ! is_front_page()
		&& mb_strlen( wp_strip_all_tags( $parts['title'] ) . ' – ' . $parts['site'] ) > 62 ) {
		unset( $parts['site'] );
	}
	return $parts;
} );

/**
 * Lyhyemmät hakukonekuvaukset sivuille, joiden ote on yli 160 merkkiä tai
 * vanhentunut. Käytetään vain, jos sivun oma kuvaus on liian pitkä tai
 * sisältää vanhentuneen sanamuodon, joten sivulle itse kirjoitettu hyvä ote voittaa.
 */
function nordic_description_fixes() {
	return array(
		'front'                              => 'Skaala-ikkunat ja -ovet asennettuna Turussa ja Varsinais-Suomessa. Mittatilaustyönä Suomessa valmistetut tuotteet, ilmainen mittaus ja tarjous.',
		'energiansaastolaskuri'              => 'Laske, paljonko säästät vuodessa lämmityskuluissa uusilla, energiatehokkailla ikkunoilla ja ovilla. Ilmainen energiansäästölaskuri.',
		'huolto'                             => 'Ikkuna- ja ovihuolto, tiivistykset ja säädöt Turussa ja Varsinais-Suomessa. Edullinen vaihtoehto ikkuna- tai oviremontille. Pyydä ilmainen tarjous.',
		'ikkunaremontti-ja-sisailma'         => 'Miten ikkunaremontti vaikuttaa sisäilmaan? Vetoisuuden, kosteuden ja ilmanvaihdon yhteys sekä miten uudet ikkunat parantavat asumisterveyttä.',
		'ikkunat-ja-ovet-rakennusliikkeille' => 'Skaala-ikkunat ja -ovet rakennusliikkeille, talotehtaille ja urakoitsijoille. Yritysasiakashinnat ja aikataulutetut toimitukset Varsinais-Suomessa.',
		'ikkunoiden-ja-ikkunaremontin-hinta' => 'Paljonko ikkunat ja ikkunaremontti maksavat 2026? Yksittäisen ikkunan ja koko talon hinta, kotitalousvähennys ja vinkit hinnan pienentämiseen.',
		'oviremontti-taloyhtioon'            => 'Taloyhtiön oviremontti alusta loppuun: tarvekartoitus, tarjous, yhtiökokouksen päätös, toteutus ja asukasviestintä. Turku ja Varsinais-Suomi.',
		'miten-valita-ikkunat-mokille'       => 'Mökin ikkunoiden pitää kestää kosteutta ja lämpötilan vaihtelua. Näin valitset ikkunat kylmään tai lämpimään mökkiin ja säilytät järvinäkymän.',
		'edulliset-ikkunat'                  => 'Mistä saa edullisia ikkunoita ja milloin halvin hinta tulee kalliiksi? Vertailussa verkkokauppa, jälleenmyyjä, rautakauppa ja käytetyt ikkunat.',
		'ikkunoiden-hinta'                   => 'Mitä uusi ikkuna maksaa ilman asennusta ja asennettuna? Suuntaa-antavat hinnat koon ja mallin mukaan, hinnan muodostuminen ja laskuesimerkki.',
		'oppaat-ja-artikkelit'               => 'Oppaita ikkunoiden ja ulko-ovien valintaan, hintoihin, remontin suunnitteluun ja huoltoon. Kirjoittanut valtuutettu Skaala-jälleenmyyjä.',
		'skaala-rahoitus'                    => 'Ikkunat ja ulko-ovet asennettuna OP:n rahoituksella: 2 500–50 000 €, joustava maksuaika ja kuukausi korotonta. Laske kuukausierä laskurilla.',
		'meista'                             => 'Neljän kokeneen yrittäjän yhteistyöyritys ja valtuutettu Skaala-jälleenmyyjä. Ikkunat ja ovet asennettuna Turussa ja Varsinais-Suomessa.',
		'tietoa-meista'                      => 'Neljän kokeneen yrittäjän yhteistyöyritys ja valtuutettu Skaala-jälleenmyyjä. Ikkunat ja ovet asennettuna Turussa ja Varsinais-Suomessa.',
	);
}

add_filter( 'nordic_meta_description', function ( $desc, $post_id ) {
	$slug  = (int) get_option( 'page_on_front' ) === (int) $post_id ? 'front' : (string) get_post_field( 'post_name', $post_id );
	$fixes = nordic_description_fixes();
	if ( isset( $fixes[ $slug ] ) && ( mb_strlen( $desc ) > 160 || '' === $desc || preg_match( '/Turun seudulla|Maskusta/u', $desc ) ) ) {
		return $fixes[ $slug ];
	}
	if ( mb_strlen( $desc ) > 160 ) {
		// Muut liian pitkät: katkaistaan sanan kohdalta.
		$desc = rtrim( mb_substr( $desc, 0, 156 ) );
		$desc = preg_replace( '/\s+\S*$/u', '', $desc ) . '…';
	}
	return $desc;
}, 10, 2 );

function nordic_social_icon( $key ) {
	$paths = array(
		'facebook'  => '<path d="M14 8.5V6.8c0-.8.5-1.3 1.3-1.3H17V2.2h-2.6C11.6 2.2 10.4 4 10.4 6.5v2H8v3.3h2.4V22h3.6V11.8h2.7l.4-3.3H14z" fill="currentColor"/>',
		'instagram' => '<rect x="3" y="3" width="18" height="18" rx="5" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="12" r="4.2" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="17.3" cy="6.7" r="1.2" fill="currentColor"/>',
		'google'    => '<path d="M21.6 12.2c0-.7-.1-1.4-.2-2H12v3.8h5.4a4.6 4.6 0 0 1-2 3v2.5h3.2c1.9-1.7 3-4.3 3-7.3z" fill="currentColor"/><path d="M12 22c2.7 0 5-.9 6.6-2.4l-3.2-2.5c-.9.6-2 1-3.4 1-2.6 0-4.8-1.8-5.6-4.1H3.1v2.6A10 10 0 0 0 12 22z" fill="currentColor" opacity=".8"/><path d="M6.4 14c-.2-.6-.3-1.3-.3-2s.1-1.4.3-2V7.4H3.1a10 10 0 0 0 0 9.2L6.4 14z" fill="currentColor" opacity=".6"/><path d="M12 6c1.5 0 2.8.5 3.8 1.5l2.9-2.9A10 10 0 0 0 3.1 7.4L6.4 10C7.2 7.7 9.4 6 12 6z" fill="currentColor" opacity=".9"/>',
	);
	return '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false">' . ( $paths[ $key ] ?? '' ) . '</svg>';
}

/* =========================================================================
 * Etusivun nostot: asiakaslupaus (tiimin kuvat taustalla) ja
 * energiatehokkaat ikkunat ja ovet (ikkunakuva). Pääsivusto.
 * ========================================================================= */

function nordic_front_promos_html() {
	$photos = '';
	foreach ( nordic_team() as $m ) {
		$photos .= '<img src="' . esc_url( nordic_asset_uri( 'img/tiimi/' . $m['key'] . '.webp' ) ) . '" alt="" width="600" height="799" loading="lazy" decoding="async">';
	}
	$about = nordic_about_url();
	return '<section class="promo-duo-wrap"><div class="wrap"><div class="promo-duo">'
		. '<div class="promo promo-promise">'
		. '<div class="promo-photos" aria-hidden="true">' . $photos . '</div>'
		. '<div class="promo-content">'
		. '<h2>Asiakaslupauksemme</h2>'
		. '<p>Mittaamme, asennamme ja viimeistelemme kotisi ikkunat ja ovet itse – kohde kerrallaan, paremman energiatehokkuuden puolesta. Otamme vastuun jokaisesta työstä ensikäynnistä luovutukseen.</p>'
		. '<a class="btn btn-primary" href="#tarjous" data-quote>Pyydä tarjous</a>'
		. ( $about ? '<a class="promo-sub-link" href="' . esc_url( $about ) . '">Tutustu meihin</a>' : '' )
		. '</div></div>'
		. '<div class="promo promo-energy">'
		. '<img class="promo-window" src="' . esc_url( nordic_asset_uri( 'img/ikkuna-render.webp' ) ) . '" alt="" width="300" height="369" loading="lazy" decoding="async">'
		. '<div class="promo-content">'
		. '<h2>Energiatehokkaat ikkunat ja ovet asennettuna</h2>'
		. '<p>Uudet ikkunat ja ovet ovat investointi, joka näkyy lämmityslaskussa ja asumismukavuudessa vuosikymmeniä. Kotimaiset Skaala-tuotteet valmistetaan mittatilaustyönä Ylihärmässä, ja ne sopivat yhtä hyvin remonttiin kuin uudiskohteeseen.</p>'
		. '<p>Saat tuotteet ja asennuksen samalta tiimiltä, joka vastaa työstä mittauksesta luovutukseen.</p>'
		. '</div></div>'
		. '</div></div></section>'
		. nordic_front_links_html();
}

/**
 * Etusivun "Hyvä tietää" -nosto: linkit Verohallinnon kotitalousvähennysohjeeseen ja valmistajan sivuille.
 * Osoitteet yhdessä paikassa, jotta ne on helppo päivittää, jos kohdesivu muuttuu.
 */
function nordic_external_links() {
	return apply_filters( 'nordic_external_links', array(
		'vero'   => 'https://www.vero.fi/henkiloasiakkaat/vahennykset/kotitalousvahennys/',
		'skaala' => 'https://www.skaala.com/',
	) );
}

function nordic_front_links_html() {
	$l = nordic_external_links();
	return '<section class="front-facts"><div class="wrap">'
		. '<div class="section-head"><div class="eyebrow-line"></div><h2>Hyvä tietää ennen remonttia</h2></div>'
		. '<div class="types-grid">'
		. '<article class="type-card"><h3>Kotitalousvähennys remontin työstä</h3>'
		. '<p>Ikkuna- ja oviremontin asennustyöstä voi saada kotitalousvähennystä. Erittelemme työn osuuden tarjoukseen ja laskuun valmiiksi. Ajantasaiset ehdot ja enimmäismäärät löydät Verohallinnon sivuilta.</p>'
		. '<a class="card-link" href="' . esc_url( $l['vero'] ) . '" target="_blank" rel="noopener">Verohallinto: kotitalousvähennys &rarr;</a></article>'
		. '<article class="type-card"><h3>Kotimaiset Skaala-ikkunat ja -ovet</h3>'
		. '<p>Olemme valtuutettu Skaala-jälleenmyyjä. Tuotteet valmistetaan mittatilaustyönä Ylihärmässä. Mallistoon ja teknisiin tietoihin voit tutustua valmistajan sivuilla.</p>'
		. '<a class="card-link" href="' . esc_url( $l['skaala'] ) . '" target="_blank" rel="noopener">Skaalan sivut: skaala.com &rarr;</a></article>'
		. '</div></div></section>';
}

add_filter( 'the_content', function ( $html ) {
	if ( ! in_the_loop() || nordic_is_regional() || strpos( $html, 'promo-duo' ) !== false ) {
		return $html;
	}
	$slug = (string) get_post_field( 'post_name', get_the_ID() );
	if ( ! is_front_page() && 'front' !== nordic_page_type( $slug ) ) {
		return $html;
	}
	$block = nordic_front_promos_html();
	foreach ( array( '<section class="about-band-wrap"', '<section class="seo-summary', '<section class="contact"', '<section class="final-cta"' ) as $anchor ) {
		$pos = strpos( $html, $anchor );
		if ( false !== $pos ) {
			return substr_replace( $html, $block, $pos, 0 );
		}
	}
	return $html . $block;
}, 27 );

/* =========================================================================
 * Referenssit [nordic_referenssit] (2.12.0)
 * Uusi kohde: lisää rivi nordic_references()-listaan ja kuvat kansioon
 * assets/img/referenssit/ (iso: nimi.webp, pieni: nimi-800.webp).
 * ========================================================================= */

function nordic_references() {
	return apply_filters( 'nordic_references', array(
		array(
			'id'      => 'yllas-uudiskohde',
			'title'   => 'Uudiskohde Ylläksellä',
			'place'   => 'Ylläs, Lappi',
			'type'    => 'Uudiskohde',
			'work'    => 'Kaikki ikkunat ja ovet asennettuna',
			'text'    => array(
				'Ylläksen uudiskohteeseen toimitimme ja asensimme kaikki ikkunat ja ovet. Suuret lasipinnat avaavat näkymän ympäröivään männikköön, ja tummat karmit sopivat mustaksi käsiteltyyn pystypaneloituun julkisivuun.',
				'Lapin olosuhteissa ikkunoilta vaaditaan paljon: kova pakkanen, lumi ja suuret lämpötilaerot. Mittatilaustyönä valmistetut Skaala-ikkunat ja huolellinen asennus pitävät rakenteen tiiviinä ja lämpimänä myös suurissa lasipinnoissa.',
			),
			'images'  => array(
				array( 'yllas-1', 'Suuret maisemaikkunat ja lasiovet tummilla karmeilla Ylläksen uudiskohteessa', 2000, 1500 ),
				array( 'yllas-2', 'Lasiovi ja suuri kiinteä ikkuna sisäänkäynnin vieressä', 2000, 1500 ),
				array( 'yllas-3', 'Lasiseinät talon kulmauksessa männikön keskellä', 1500, 2000 ),
				array( 'yllas-4', 'Kolme suurta ikkunaa rinnakkain mustassa julkisivussa', 2000, 1500 ),
			),
		),
		array(
			'id'       => 'turku-moisio-uudiskohde',
			'title'    => 'Uudiskohde Moisiossa, Turussa',
			'place'    => 'Moisio, Turku',
			'type'     => 'Uudiskohde',
			'work'     => 'Ikkunoiden ja ovien asennus',
			'products' => 'Asiakkaan tilaamat',
			'text'     => array(
				'Turun Moisiossa asensimme uudiskohteeseen asiakkaan itse tilaamat ikkunat ja ovet. Asennus onnistuu, vaikka tuotteet olisi hankittu muualta: huolehdimme karmien suoruudesta, tiivistyksestä ja säädöistä, jotta ikkunat ja ovet toimivat niin kuin pitää.',
				'Huolellinen asennus ratkaisee, pysyykö ikkuna tiiviinä ja vedottomana vuosikymmeniä. Asennustyöstä saa myös kotitalousvähennystä.',
			),
			'images'   => array(
				array( 'moisio-1', 'Asennettu ikkuna harmaassa julkisivussa valkoisin vuorilaudoin', 1500, 2000 ),
				array( 'moisio-2', 'Asennettu lasiovi keittiössä', 1200, 1600 ),
				array( 'moisio-3', 'Kaksi rinnakkaista ikkunaa sisältä', 1600, 1200 ),
			),
		),
	) );
}

function nordic_references_html() {
	$out = '<div class="refs">';
	foreach ( nordic_references() as $r ) {
		$imgs = '';
		foreach ( $r['images'] as $i => $im ) {
			$full  = nordic_asset_uri( 'img/referenssit/' . $im[0] . '.webp' );
			$small = nordic_asset_uri( 'img/referenssit/' . $im[0] . '-800.webp' );
			$imgs .= '<a class="ref-photo' . ( 0 === $i ? ' ref-photo--main' : '' ) . '" href="' . esc_url( $full ) . '" data-ref-full="' . esc_url( $full ) . '" data-ref-caption="' . esc_attr( $im[1] ) . '">'
				. '<img src="' . esc_url( $small ) . '" srcset="' . esc_url( $small ) . ' 800w, ' . esc_url( $full ) . ' 1600w" sizes="(max-width: 760px) 100vw, 50vw" width="' . (int) $im[2] . '" height="' . (int) $im[3] . '" alt="' . esc_attr( $im[1] ) . '" loading="' . ( 0 === $i ? 'eager' : 'lazy' ) . '" decoding="async"></a>';
		}
		$out .= '<article class="ref" id="' . esc_attr( $r['id'] ) . '">'
			. '<div class="ref-gallery">' . $imgs . '</div>'
			. '<div class="ref-body"><p class="ref-eyebrow">' . esc_html( $r['type'] . ' · ' . $r['place'] ) . '</p><h2>' . esc_html( $r['title'] ) . '</h2>'
			. implode( '', array_map( function ( $p ) { return '<p>' . esc_html( $p ) . '</p>'; }, $r['text'] ) )
			. '<dl class="ref-facts"><div><dt>Kohde</dt><dd>' . esc_html( $r['type'] ) . '</dd></div><div><dt>Paikka</dt><dd>' . esc_html( $r['place'] ) . '</dd></div><div><dt>Työ</dt><dd>' . esc_html( $r['work'] ) . '</dd></div><div><dt>Tuotteet</dt><dd>' . esc_html( $r['products'] ?? 'Skaala' ) . '</dd></div></dl>'
			. '</div></article>';
	}
	wp_enqueue_script( 'nordic-refs', nordic_asset_uri( 'js/referenssit.js' ), array(), NORDIC_VERSION, array( 'strategy' => 'defer', 'in_footer' => true ) );
	return $out . '</div>';
}
add_shortcode( 'nordic_referenssit', 'nordic_references_html' );

function nordic_references_page() {
	$page = get_page_by_path( 'referenssit' );
	return $page && 'publish' === $page->post_status ? $page : null;
}

/** Luo Referenssit-sivun kerran teeman mukana tulevasta sisällöstä (pääsivusto). */
add_action( 'admin_init', function () {
	if ( get_option( 'nordic_refs_created' ) || nordic_is_regional() || ! current_user_can( 'publish_pages' ) ) {
		return;
	}
	update_option( 'nordic_refs_created', 1 );
	if ( get_page_by_path( 'referenssit' ) ) {
		return;
	}
	$html = (string) file_get_contents( get_template_directory() . '/content/referenssit.html' );
	if ( '' === $html ) {
		return;
	}
	wp_insert_post( array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Referenssit – toteutetut ikkuna- ja ovikohteet',
		'post_name'    => 'referenssit',
		'post_excerpt' => 'Toteutettuja ikkuna- ja ovikohteitamme: uudiskohteet ja remontit kuvineen. Skaala-ikkunat ja -ovet asennettuna.',
		'post_content' => "<!-- wp:html -->\n" . $html . "\n<!-- /wp:html -->",
	) );
} );

/** Referenssit päävalikkoon ennen Yhteystietoja, jos sitä ei ole lisätty valikkoon itse. */
add_filter( 'wp_nav_menu_items', function ( $items, $args ) {
	$page = nordic_references_page();
	if ( ! $page || nordic_is_regional() || 'primary' !== ( $args->theme_location ?? '' ) || false !== strpos( $items, '/referenssit/' ) ) {
		return $items;
	}
	$current = is_page( $page->ID );
	$li      = '<li class="menu-item' . ( $current ? ' current-menu-item' : '' ) . '"><a href="' . esc_url( get_permalink( $page ) ) . '"' . ( $current ? ' aria-current="page"' : '' ) . '>Referenssit</a></li>';
	$at = strpos( $items, '/yhteystiedot/' );
	$pos = false !== $at ? strrpos( substr( $items, 0, $at ), '<li' ) : false;
	return false !== $pos ? substr_replace( $items, $li, $pos, 0 ) : $items . $li;
}, 10, 2 );

/** Päävalikon kohta "Ulko-ovet" näytetään muodossa "Ovet" (myös WordPressissä tehdyssä valikossa). */
add_filter( 'nav_menu_item_title', function ( $title, $item, $args ) {
	return 'primary' === ( $args->theme_location ?? '' ) && 'Ulko-ovet' === trim( wp_strip_all_tags( $title ) ) ? 'Ovet' : $title;
}, 10, 3 );

/* =========================================================================
 * Huoltosivut: /huolto/ ja sen alle kuuluvat palvelu- ja paikkakuntasivut
 * ========================================================================= */

/**
 * Luo tai päivittää huoltosivut teeman sisällöstä (content/huolto-sivut.json ja content/huolto.html).
 *
 * @param string $mode missing = luo vain puuttuvat sivut, hub = korvaa Huolto-sivun sisällön,
 *                     all = korvaa kaikkien huoltosivujen sisällön.
 * @return array( created, updated, skipped )
 */
function nordic_huolto_import( $mode = 'missing' ) {
	$res  = array( 'created' => 0, 'updated' => 0, 'skipped' => 0 );
	$dir  = get_template_directory() . '/content/';
	$data = json_decode( (string) file_get_contents( $dir . 'huolto-sivut.json' ), true );
	if ( ! is_array( $data ) || empty( $data['pages'] ) ) {
		return $res;
	}
	$pages   = $data['pages'];
	$pages[] = array(
		'slug'    => 'huolto',
		'title'   => $data['hub']['title'],
		'meta'    => $data['hub']['meta'],
		'content' => (string) file_get_contents( $dir . 'huolto.html' ),
		'hub'     => true,
	);
	kses_remove_filters(); // teeman oma HTML: luokat ja ankkurit säilyvät
	foreach ( $pages as $p ) {
		if ( empty( $p['slug'] ) || empty( $p['content'] ) ) {
			continue;
		}
		$is_hub   = ! empty( $p['hub'] );
		$existing = get_page_by_path( $p['slug'] );
		$post     = array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_name'    => $p['slug'],
			'post_title'   => $p['title'],
			'post_excerpt' => $p['meta'],
			'post_content' => "<!-- wp:html -->\n" . $p['content'] . "\n<!-- /wp:html -->",
		);
		if ( ! $existing ) {
			$id = wp_insert_post( wp_slash( $post ) );
			if ( $id && ! is_wp_error( $id ) ) {
				$res['created']++;
			}
		} elseif ( 'all' === $mode || ( 'hub' === $mode && $is_hub ) ) {
			$post['ID']          = $existing->ID;
			$post['post_status'] = $existing->post_status;
			wp_update_post( wp_slash( $post ) );
			delete_post_meta( $existing->ID, '_nordic_schema_json' ); // UKK-skeema luetaan uudesta sisällöstä
			$res['updated']++;
		} else {
			$res['skipped']++;
		}
	}
	kses_init_filters();
	return $res;
}

/** Luo puuttuvat huoltosivut kerran teeman päivityksen jälkeen (pääsivusto). Olemassa oleviin sivuihin ei kosketa. */
add_action( 'admin_init', function () {
	if ( '1' === get_option( 'nordic_huolto_created' ) || nordic_is_regional() || ! current_user_can( 'publish_pages' ) ) {
		return;
	}
	update_option( 'nordic_huolto_created', '1' );
	nordic_huolto_import( 'missing' );
} );

add_action( 'admin_menu', function () {
	if ( ! nordic_is_regional() ) {
		add_theme_page( 'Huoltosivut', 'Huoltosivut', 'manage_options', 'nordic-huolto', 'nordic_huolto_admin_page' );
	}
} );

function nordic_huolto_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$msg = '';
	if ( isset( $_POST['nordic_huolto'] ) && check_admin_referer( 'nordic_huolto' ) ) {
		$mode = sanitize_key( wp_unslash( $_POST['nordic_huolto'] ) );
		if ( 'all' === $mode && empty( $_POST['nordic_confirm'] ) ) {
			$msg = 'Sivuja ei muutettu: rastita vahvistus, jos haluat korvata kaikkien huoltosivujen sisällön.';
		} elseif ( in_array( $mode, array( 'missing', 'hub', 'all' ), true ) ) {
			$r   = nordic_huolto_import( $mode );
			$msg = sprintf( 'Valmis. Luotu %d, päivitetty %d, ennallaan %d sivua.', $r['created'], $r['updated'], $r['skipped'] );
		}
	}
	$data    = json_decode( (string) file_get_contents( get_template_directory() . '/content/huolto-sivut.json' ), true );
	$slugs   = array_merge( array( 'huolto' ), wp_list_pluck( isset( $data['pages'] ) ? $data['pages'] : array(), 'slug' ) );
	$missing = 0;
	foreach ( $slugs as $slug ) {
		if ( ! get_page_by_path( $slug ) ) {
			$missing++;
		}
	}
	echo '<div class="wrap"><h1>Huoltosivut</h1>';
	if ( $msg ) {
		echo '<div class="notice notice-success"><p>' . esc_html( $msg ) . '</p></div>';
	}
	echo '<p>Teemassa on Huolto-sivu, 6 palvelusivua ja 48 paikkakuntasivua. Näistä puuttuu WordPressistä ' . (int) $missing . '.</p>';
	echo '<form method="post">';
	wp_nonce_field( 'nordic_huolto' );
	echo '<h2>Luo puuttuvat sivut</h2><p>Luo ne huoltosivut, joita ei vielä ole. Olemassa oleviin sivuihin ei kosketa.</p>';
	echo '<p><button class="button button-primary" name="nordic_huolto" value="missing">Luo puuttuvat sivut</button></p>';
	echo '<h2>Päivitä Huolto-sivun sisältö</h2><p>Korvaa sivun <code>/huolto/</code> sisällön, otsikon ja otteen teeman uudella, laajemmalla versiolla. Sivun nykyinen sisältö jää WordPressin versiohistoriaan.</p>';
	echo '<p><button class="button" name="nordic_huolto" value="hub">Päivitä Huolto-sivun sisältö</button></p>';
	echo '<h2>Palauta kaikki huoltosivut teeman sisältöön</h2><p>Korvaa kaikkien huoltosivujen sisällön teeman versiolla. <strong>WordPressissä tehdyt muokkaukset näihin sivuihin katoavat.</strong></p>';
	echo '<p><label><input type="checkbox" name="nordic_confirm" value="1"> Ymmärrän, että muokkaukseni korvataan</label></p>';
	echo '<p><button class="button" name="nordic_huolto" value="all">Palauta kaikki huoltosivut</button></p>';
	echo '</form></div>';
}

/** Huolto päävalikkoon Oviremontin jälkeen, jos sitä ei ole lisätty valikkoon itse (pääsivusto). */
add_filter( 'wp_nav_menu_items', function ( $items, $args ) {
	if ( nordic_is_regional() || 'primary' !== ( $args->theme_location ?? '' ) || false !== strpos( $items, '/huolto/' ) ) {
		return $items;
	}
	$page = get_page_by_path( 'huolto' );
	if ( ! $page || 'publish' !== $page->post_status ) {
		return $items;
	}
	$slug    = is_page() ? (string) get_post_field( 'post_name', get_queried_object_id() ) : '';
	$current = 'huolto' === $slug;
	$inside  = (bool) nordic_huolto_info( $slug );
	$li      = '<li class="menu-item' . ( $current ? ' current-menu-item' : ( $inside ? ' current-menu-ancestor' : '' ) ) . '"><a href="' . esc_url( get_permalink( $page ) ) . '"' . ( $current ? ' aria-current="page"' : '' ) . '>Huolto</a></li>';
	// Paikka: Oviremontin jälkeen, muuten ennen Referenssejä tai Yhteystietoja, muuten loppuun.
	$at = strpos( $items, '/oviremontti/' );
	if ( false !== $at ) {
		$end = strpos( $items, '</li>', $at );
		if ( false !== $end ) {
			return substr_replace( $items, $li, $end + 5, 0 );
		}
	}
	foreach ( array( '/referenssit/', '/yhteystiedot/' ) as $needle ) {
		$at = strpos( $items, $needle );
		if ( false !== $at ) {
			$pos = strrpos( substr( $items, 0, $at ), '<li' );
			if ( false !== $pos ) {
				return substr_replace( $items, $li, $pos, 0 );
			}
		}
	}
	return $items . $li;
}, 9, 2 );

/**
 * Huoltosivuilla (Huolto, palvelu- ja paikkakuntasivut) käytetään omaa huoltolomaketta,
 * kun CRM-lisäosan lyhytkoodi [nap_huoltolomake] on käytössä. Muuten sivuilla on tavallinen tarjouslomake.
 */
function nordic_huolto_form_active() {
	if ( nordic_is_regional() || ! is_singular( 'page' ) || ! shortcode_exists( 'nap_huoltolomake' ) ) {
		return false;
	}
	$slug = (string) get_post_field( 'post_name', get_queried_object_id() );
	return 'huolto' === $slug || (bool) nordic_huolto_info( $slug );
}

/** Korvaa huoltosivun lopun tarjousosion huoltolomakkeella. Painikkeet "Pyydä tarjous" vierittävät lomakkeeseen. */
add_filter( 'the_content', function ( $html ) {
	if ( ! in_the_loop() || ! nordic_huolto_form_active() || false !== strpos( $html, 'nap-hf' ) ) {
		return $html;
	}
	$form = '<section class="final-cta" id="tarjous"><div class="wrap">'
		. '<h2>Pyydä ilmainen huoltokartoitus</h2>'
		. '<p>Vastaa muutamaan kysymykseen, niin osaamme varata kartoitukseen oikean ajan ja tarvikkeet. Vastaamme viimeistään seuraavana arkipäivänä.</p>'
		. '<div class="huolto-form-wrap">' . do_shortcode( '[nap_huoltolomake]' ) . '</div>'
		. '</div></section>';
	$out = preg_replace_callback( '#<section class="final-cta" id="tarjous">.*?</section>#s', function () use ( $form ) {
		return $form;
	}, $html, 1, $count );
	return $count ? $out : $html . $form;
}, 12 );

/**
 * Yhteystiedot-sivulle yleinen yhteydenottolomake (pääsivusto), kun CRM-lisäosan lyhytkoodi
 * [nap_yhteydenotto] on käytössä eikä sivulle ole lisätty sitä itse. Lomake tulee ennen sivun viimeistä osiota.
 */
add_filter( 'the_content', function ( $html ) {
	if ( ! is_page() || ! in_the_loop() || nordic_is_regional() || ! shortcode_exists( 'nap_yhteydenotto' ) ) {
		return $html;
	}
	if ( 'yhteystiedot' !== get_post_field( 'post_name', get_the_ID() ) || false !== strpos( $html, 'nap-cf' ) ) {
		return $html;
	}
	$block = '<section class="article-body contact-message" id="laheta-viesti"><div class="wrap">'
		. '<h2>Lähetä meille viesti</h2>'
		. '<p>Kysy mitä tahansa ikkunoista, ovista, huollosta tai käynnissä olevasta remontista. Tarjouspyynnön voit jättää Pyydä tarjous -painikkeesta.</p>'
		. do_shortcode( '[nap_yhteydenotto]' )
		. '</div></section>';
	foreach ( array( '<section class="final-cta"', '<section class="contact' ) as $anchor ) {
		$pos = strrpos( $html, $anchor );
		if ( false !== $pos ) {
			return substr_replace( $html, $block, $pos, 0 );
		}
	}
	return $html . $block;
}, 13 );

/* =========================================================================
 * Asiakaslupaus-banneri (2.14.0)
 * ========================================================================= */

/**
 * Banneri näytetään pääsivustolla kirjautumattomille kävijöille. Ei yhteystieto-, kiitos- eikä tietosuojasivuilla
 * eikä Meistä-sivulla, jonne banneri itse ohjaa.
 */
function nordic_promise_banner_enabled() {
	if ( ! get_theme_mod( 'nordic_promise_banner', 1 ) || nordic_is_regional() || is_user_logged_in() || ( ! is_singular( 'page' ) && ! is_front_page() ) ) {
		return false;
	}
	$about = nordic_about_page();
	if ( $about && (int) $about->ID === (int) get_queried_object_id() ) {
		return false;
	}
	$slug = (string) get_post_field( 'post_name', get_queried_object_id() );
	return ! in_array( $slug, array( 'yhteystiedot', 'kiitos', 'tietosuojaseloste', 'evasteet' ), true );
}

add_action( 'wp_enqueue_scripts', function () {
	if ( nordic_promise_banner_enabled() ) {
		wp_enqueue_script( 'nordic-promise', nordic_asset_uri( 'js/promise-banner.js' ), array( 'nordic' ), NORDIC_VERSION, array( 'strategy' => 'defer', 'in_footer' => true ) );
	}
}, 20 );

add_action( 'customize_register', function ( $wp_customize ) {
	$wp_customize->add_setting( 'nordic_promise_banner', array( 'default' => 1, 'sanitize_callback' => 'absint' ) );
	$wp_customize->add_control( 'nordic_promise_banner', array(
		'section'     => 'nordic_site',
		'label'       => 'Asiakaslupaus-banneri (20 sekunnin jälkeen)',
		'description' => 'Pieni kortti sivun alakulmassa, kun kävijä on ollut sivustolla yli 20 sekuntia. Kävijä voi sulkea sen, ja suljettu banneri pysyy poissa 14 päivää. Ei näy kirjautuneille.',
		'type'        => 'checkbox',
	) );
}, 21 );

/* =========================================================================
 * Osoitteenmuutokset (2.15.0): /ikkunat-ikkunaremontti-turku/ → /ikkunasaneeraus-turku/
 * ========================================================================= */

/** Vanha osoite ohjataan pysyvästi uuteen, kun uusi sivu on julkaistu. */
add_action( 'template_redirect', function () {
	if ( is_admin() || nordic_is_regional() ) {
		return;
	}
	$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) : ''; // phpcs:ignore
	$base = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	$slug = trim( substr( $path, strlen( rtrim( $base, '/' ) ) ), '/' );
	$map  = nordic_renamed_slugs();
	if ( ! isset( $map[ $slug ] ) || nordic_current_slug( $slug ) === $slug ) {
		return;
	}
	wp_safe_redirect( get_permalink( get_page_by_path( $map[ $slug ] ) ), 301 );
	exit;
}, 1 );

/** Sisäiset linkit vanhaan osoitteeseen kirjoitetaan uuteen kaikilla sivuilla, joten yksikään linkki ei kulje ohjauksen kautta. */
add_filter( 'the_content', function ( $html ) {
	foreach ( nordic_renamed_slugs() as $old => $new ) {
		if ( false !== strpos( $html, '/' . $old . '/' ) && nordic_current_slug( $old ) === $new ) {
			$html = str_replace( '/' . $old . '/', '/' . $new . '/', $html );
		}
	}
	return $html;
}, 30 );

/**
 * Turun ikkunasivu: osoite, otsikko, kuvaus ja sisältö päivitetään kerran teeman mukana tulevaan
 * Ikkunasaneeraus-versioon. Sivu pysyy samana (sama ID), ja vanha sisältö jää versiohistoriaan.
 */
add_action( 'admin_init', function () {
	if ( get_option( 'nordic_turku_saneeraus' ) || nordic_is_regional() || ! current_user_can( 'publish_pages' ) ) {
		return;
	}
	update_option( 'nordic_turku_saneeraus', 1 );
	$html = (string) file_get_contents( get_template_directory() . '/content/ikkunasaneeraus-turku.html' );
	if ( '' === $html || get_page_by_path( 'ikkunasaneeraus-turku' ) ) {
		return;
	}
	$old  = get_page_by_path( 'ikkunat-ikkunaremontti-turku' );
	$post = array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_name'    => 'ikkunasaneeraus-turku',
		'post_title'   => 'Ikkunasaneeraus Turku – ikkunoiden vaihto ja kunnostus',
		'post_excerpt' => 'Ikkunasaneeraus Turussa avaimet käteen: ikkunoiden vaihto tai kunnostus omakotitaloihin ja taloyhtiöihin. Ilmainen mittaus, Skaala-ikkunat asennettuna.',
		'post_content' => "<!-- wp:html -->\n" . $html . "\n<!-- /wp:html -->",
	);
	kses_remove_filters();
	if ( $old ) {
		$post['ID']          = $old->ID;
		$post['post_status'] = $old->post_status;
		wp_update_post( wp_slash( $post ) );
		delete_post_meta( $old->ID, '_nordic_schema_json' ); // UKK-skeema luetaan uudesta sisällöstä
	} else {
		wp_insert_post( wp_slash( $post ) );
	}
	kses_init_filters();
} );
