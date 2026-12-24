<?php
/**
 * Title: Tekst met veelgestelde vragen
 * Slug: own-framework/tekst-met-veelgestelde-vragen
 * Categories: own-framework-contact
 * Description: Introductie links, uitklapbare vragen rechts, op een gekleurde achtergrond.
 * Keywords: faq, vragen
 */
?>
<!-- wp:columns {"align":"wide","style":{"spacing":{"margin":{"top":"var:preset|spacing|xl","bottom":"var:preset|spacing|xl"},"padding":{"top":"var:preset|spacing|xl","bottom":"var:preset|spacing|xl"}}},"backgroundColor":"contrast","textColor":"base"} -->
<div class="wp-block-columns alignwide has-base-color has-contrast-background-color has-text-color has-background" style="margin-top:var(--wp--preset--spacing--xl);margin-bottom:var(--wp--preset--spacing--xl);padding-top:var(--wp--preset--spacing--xl);padding-bottom:var(--wp--preset--spacing--xl)"><!-- wp:column -->
<div class="wp-block-column"><!-- wp:heading {"align":"wide"} -->
<h2 class="wp-block-heading alignwide">Veelgestelde vragen</h2>
<!-- /wp:heading -->

<!-- wp:paragraph {"align":"wide"} -->
<p class="alignwide">Korte, heldere tekst die uitlegt wat de bezoeker hier vindt en waarom dit relevant is.</p>
<!-- /wp:paragraph -->

<!-- wp:buttons {"align":"wide"} -->
<div class="wp-block-buttons alignwide"><!-- wp:button {"className":"own-placeholder-link"} -->
<div class="wp-block-button own-placeholder-link"><a class="wp-block-button__link wp-element-button">Stel je vraag</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:column -->

<!-- wp:column -->
<div class="wp-block-column"><!-- wp:acf/faqs {"name":"acf/faqs","mode":"preview","textColor":"base"} /--></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->
