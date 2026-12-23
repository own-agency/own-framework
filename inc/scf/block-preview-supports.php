<?php
defined('ABSPATH') || exit();

// Ruimte en kleur houden in de editor — ook na het aanklikken van een block.
//
// SCF haalt de preview van een aangeklikt block opnieuw op via AJAX, buiten
// WP_Block::render() om. get_block_wrapper_attributes() in render.php weet
// dan niet welk block het tekent en laat marge, padding, kleur en uitlijning
// weg, waardoor de sectie in de editor verspringt. Daarom rond elke preview
// zelf zeggen welk block er gerenderd wordt. De website loopt altijd via
// WP_Block::render() en blijft ongemoeid.
//
// Een stapel, omdat een preview andere blocks kan bevatten: na afloop hoort
// de vorige waarde terug. SCF's eigen template-include hangt op prioriteit 10.
function ownframework_preview_block_stack(?array $block = null): void
{
    static $previous = [];

    if ($block !== null) {
        $previous[] = WP_Block_Supports::$block_to_render;
        WP_Block_Supports::$block_to_render = ['blockName' => $block['name'], 'attrs' => $block];
        return;
    }

    WP_Block_Supports::$block_to_render = array_pop($previous);
}

add_action('acf_block_render_template', function (array $block, $content = '', $is_preview = false): void {
    if ($is_preview) {
        ownframework_preview_block_stack($block);
    }
}, 9, 3);

add_action('acf_block_render_template', function (array $block, $content = '', $is_preview = false): void {
    if ($is_preview) {
        ownframework_preview_block_stack();
    }
}, 11, 3);
