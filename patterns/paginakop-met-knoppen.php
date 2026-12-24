<?php
/**
 * Title: Paginakop met knoppen
 * Slug: own-framework/paginakop-met-knoppen
 * Categories: own-framework-tekst
 * Description: Gekleurde kop met titel, intro en twee knoppen, bedoeld voor de homepage.
 * Keywords: hero, homepage, kop
 * Inserter: no
 */
?>
<!-- wp:acf/hero {"name":"acf/hero","mode":"preview","lock":{"move":true,"remove":true},"backgroundColor":"primary","textColor":"base"} -->
<!-- wp:heading {"level":1,"align":"wide","textColor":"base"} -->
<h1 class="wp-block-heading alignwide has-base-color has-text-color">Titel van de homepage</h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"align":"wide","textColor":"base"} -->
<p class="alignwide has-base-color has-text-color">Korte, heldere tekst die uitlegt wat de bezoeker hier vindt en waarom dit relevant is.</p>
<!-- /wp:paragraph -->

<!-- wp:buttons {"align":"wide"} -->
<div class="wp-block-buttons alignwide"><!-- wp:button {"className":"own-placeholder-link"} -->
<div class="wp-block-button own-placeholder-link"><a class="wp-block-button__link wp-element-button">Belangrijkste actie</a></div>
<!-- /wp:button -->

<!-- wp:button {"className":"is-style-secondary own-placeholder-link"} -->
<div class="wp-block-button is-style-secondary own-placeholder-link"><a class="wp-block-button__link wp-element-button">Tweede actie</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons -->
<!-- /wp:acf/hero -->
