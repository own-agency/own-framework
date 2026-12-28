<?php
/**
 * Title: Content met afbeelding rechts
 * Slug: own-framework/content-met-afbeelding-rechts
 * Categories: own-framework-tekst
 * Description: Titel, tekst en een knop links van een afbeelding.
 * Keywords: content, afbeelding, media, tekst
 */

$own_placeholder_url = esc_url(get_template_directory_uri() . '/media/images/placeholder.png');
?>
<!-- wp:media-text {"align":"wide","mediaPosition":"right","mediaType":"image","style":{"spacing":{"margin":{"top":"var:preset|spacing|xl","bottom":"var:preset|spacing|xl"}}}} -->
<div class="wp-block-media-text alignwide has-media-on-the-right is-stacked-on-mobile" style="margin-top:var(--wp--preset--spacing--xl);margin-bottom:var(--wp--preset--spacing--xl)"><div class="wp-block-media-text__content"><!-- wp:heading {"align":"wide"} -->
<h2 class="wp-block-heading alignwide">Titel van deze sectie</h2>
<!-- /wp:heading -->

<!-- wp:paragraph {"align":"wide"} -->
<p class="alignwide">Korte, heldere tekst die uitlegt wat de bezoeker hier vindt en waarom dit relevant is.</p>
<!-- /wp:paragraph -->

<!-- wp:buttons {"align":"wide"} -->
<div class="wp-block-buttons alignwide"><!-- wp:button {"className":"own-placeholder-link"} -->
<div class="wp-block-button own-placeholder-link"><a class="wp-block-button__link wp-element-button">Meer informatie</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div><figure class="wp-block-media-text__media"><img src="<?php echo $own_placeholder_url; ?>" alt=""/></figure></div>
<!-- /wp:media-text -->
