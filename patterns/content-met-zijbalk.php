<?php
/**
 * Title: Content met zijbalk
 * Slug: own-framework/content-met-zijbalk
 * Categories: own-framework-tekst
 * Description: Tekst links, navigatie naar onderliggende pagina’s rechts.
 * Keywords: zijbalk, navigatie, tekst, informatie
 */
?>
<!-- wp:columns {"align":"wide","style":{"spacing":{"margin":{"top":"var:preset|spacing|xl","bottom":"var:preset|spacing|xl"}}}} -->
<div class="wp-block-columns alignwide" style="margin-top:var(--wp--preset--spacing--xl);margin-bottom:var(--wp--preset--spacing--xl)"><!-- wp:column {"width":"66.66%"} -->
<div class="wp-block-column" style="flex-basis:66.66%"><!-- wp:heading {"align":"wide"} -->
<h2 class="wp-block-heading alignwide">Titel van deze pagina</h2>
<!-- /wp:heading -->

<!-- wp:paragraph {"align":"wide"} -->
<p class="alignwide">Korte, heldere tekst die uitlegt wat de bezoeker hier vindt en waarom dit relevant is.</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":3,"align":"wide"} -->
<h3 class="wp-block-heading alignwide">Tussenkop</h3>
<!-- /wp:heading -->

<!-- wp:paragraph {"align":"wide"} -->
<p class="alignwide">Korte, heldere tekst die uitlegt wat de bezoeker hier vindt en waarom dit relevant is.</p>
<!-- /wp:paragraph -->

<!-- wp:list {"align":"wide"} -->
<ul class="wp-block-list alignwide"><!-- wp:list-item -->
<li>Eerste punt</li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li>Tweede punt</li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li>Derde punt</li>
<!-- /wp:list-item --></ul>
<!-- /wp:list --></div>
<!-- /wp:column -->

<!-- wp:column {"width":"33.33%","style":{"position":{"type":"sticky","top":"0px"}}} -->
<div class="wp-block-column" style="flex-basis:33.33%"><!-- wp:acf/zijbalk-navigatie {"name":"acf/zijbalk-navigatie","align":"wide","mode":"preview"} -->
<!-- wp:heading {"level":3,"align":"wide"} -->
<h3 class="wp-block-heading alignwide">In dit onderdeel</h3>
<!-- /wp:heading -->
<!-- /wp:acf/zijbalk-navigatie --></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->
