<?php
defined('ABSPATH') || exit();

// Een hele-pagina-patroon op een al gevulde pagina brengt een tweede hero mee;
// "multiple": false houdt dat niet tegen bij patronen — zie keep-single-hero.js.
add_action('enqueue_block_editor_assets', function (): void {
    $file = __DIR__ . '/keep-single-hero.js';

    wp_enqueue_script(
        'own-keep-single-hero',
        get_template_directory_uri() . '/blocks/hero/hooks/keep-single-hero.js',
        ['wp-data', 'wp-block-editor', 'wp-notices'],
        filemtime($file),
        true
    );
});
