<?php
/**
 * Title: Fotogalerij
 * Slug: own-framework/fotogalerij
 * Categories: own-framework-tekst
 * Description: Titel met een slider van foto’s.
 * Keywords: foto, galerij, slider, afbeeldingen
 */

$own_placeholder_url = esc_url(get_template_directory_uri() . '/media/images/placeholder.png');
?>
<!-- wp:acf/afbeeldingen-slider {"title":"Een kijkje bij ons","images":[{"url":"<?php echo $own_placeholder_url; ?>","alt":""},{"url":"<?php echo $own_placeholder_url; ?>","alt":""},{"url":"<?php echo $own_placeholder_url; ?>","alt":""},{"url":"<?php echo $own_placeholder_url; ?>","alt":""}],"name":"acf/afbeeldingen-slider","mode":"preview","style":{"spacing":{"margin":{"top":"var:preset|spacing|xl","bottom":"var:preset|spacing|xl"}}}} /-->
