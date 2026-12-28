<?php
defined('ABSPATH') || exit();

/**
 * The theme's patterns mark their buttons with "own-placeholder-link": the
 * editor still has to fill in the link. Until then the website leaves the
 * button out. Only marked buttons without a link are affected; the editor
 * canvas shows them as usual (it never runs render_block).
 */
add_filter('render_block_core/button', function (string $block_content, array $block): string {
    $classes = preg_split('/\s+/', (string) ($block['attrs']['className'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
    if (!in_array('own-placeholder-link', $classes, true)) {
        return $block_content;
    }

    $processor = new WP_HTML_Tag_Processor($block_content);
    if (!$processor->next_tag('a')) {
        return $block_content;
    }

    $href = $processor->get_attribute('href');

    return is_string($href) && trim($href) !== '' ? $block_content : '';
}, 10, 2);
