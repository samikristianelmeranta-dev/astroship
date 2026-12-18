<?php
/**
 * Varapohja: yksittäinen artikkeli, arkistot (kategoria, avainsana, kirjoittaja, päivämäärä, haku) ja 404.
 * Sivusto koostuu pääosin sivuista (Pages).
 *
 * Arkistoissa näytetään vain otsikko ja lyhyt ote jokaisesta artikkelista, ei koko tekstiä:
 * muuten sama sisältö olisi usealla osoitteella. Arkistot on lisäksi merkitty noindex-ohjeella (functions.php).
 */

get_header();
$nordic_is_list = ! is_singular() && have_posts();
?>

<main id="main-content" tabindex="-1">
  <section class="fallback">
    <div class="wrap">
      <?php if ( $nordic_is_list ) : ?>
        <div class="prose">
          <h1><?php echo esc_html( is_search() ? 'Haun tulokset: ' . get_search_query() : wp_strip_all_tags( get_the_archive_title() ) ); ?></h1>
          <ul class="archive-list">
            <?php while ( have_posts() ) : the_post(); ?>
              <li>
                <h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
                <p><?php echo esc_html( wp_trim_words( wp_strip_all_tags( strip_shortcodes( get_the_excerpt() ) ), 32, '…' ) ); ?></p>
              </li>
            <?php endwhile; ?>
          </ul>
          <?php the_posts_pagination( array( 'mid_size' => 1, 'prev_text' => 'Edellinen', 'next_text' => 'Seuraava' ) ); ?>
        </div>
      <?php elseif ( have_posts() ) : ?>
        <?php while ( have_posts() ) : the_post(); ?>
          <article class="prose">
            <h1><?php the_title(); ?></h1>
            <?php the_content(); ?>
          </article>
        <?php endwhile; ?>
      <?php else : ?>
        <div class="fallback-404">
          <p class="eyebrow">404</p>
          <h1><?php esc_html_e( 'Sivua ei löytynyt', 'nordic' ); ?></h1>
          <p><?php esc_html_e( 'Etsimääsi sisältöä ei valitettavasti löytynyt.', 'nordic' ); ?></p>
          <div class="cta-row">
            <a class="btn btn-primary" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Palaa etusivulle', 'nordic' ); ?></a>
            <a class="btn btn-ghost" href="<?php echo esc_url( home_url( '/sivukartta/' ) ); ?>"><?php esc_html_e( 'Sivukartta', 'nordic' ); ?></a>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </section>
</main>

<?php
get_footer();
