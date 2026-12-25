=== Kipsa Varasto ===
Requires at least: 5.8
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later

Piikkiön Kipsan varastokirjanpito WordPress-lisäosana.

== Asennus ==

1. Kopioi kansio `kipsa-varasto` hakemistoon `wp-content/plugins/` (tai lataa zip kohdasta Lisäosat > Lisää uusi > Lataa lisäosa).
2. Ota lisäosa käyttöön Lisäosat-sivulla.
3. Avaa hallintapaneelin valikosta "Varasto", tai lisää haluamallesi sivulle lyhytkoodi `[kipsa_varasto]`.

== Käyttöoikeudet ==

Varasto näkyy vain kirjautuneille käyttäjille, joilla on oikeus `edit_others_posts`
(päätoimittaja ja ylläpitäjä). Oikeuden voi vaihtaa suodattimella:

    add_filter( 'kipsa_varasto_capability', function () { return 'manage_options'; } );

Jos varasto upotetaan sivulle lyhytkoodilla, sivu kannattaa jättää pois valikoista ja hakukoneista.
Jos sivustolla on välimuistilisäosa, jätä varastosivu välimuistin ulkopuolelle.

== Tiedot ==

Tiedot tallentuvat WordPressin tietokantaan (wp_options, avaimet `kipsa_varasto_*`), joten ne
ovat samat kaikilla laitteilla ja kulkevat sivuston varmuuskopioiden mukana. Lisäosan poistaminen
ei poista tietoja. Asetukset-sivulta voi ladata varmuuskopion ja palauttaa sen.

== Kehitys ==

Lähdekoodi on hakemistossa `src/varasto/`. Tiedostot `assets/app.js` ja `assets/app.css`
rakennetaan komennolla `pnpm build:wp`.
