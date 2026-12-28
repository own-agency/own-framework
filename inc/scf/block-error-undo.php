<?php
defined('ABSPATH') || exit();

// Ongedaan maken na het invoegen van blokken — zie block-error-undo.js.
add_action('enqueue_block_editor_assets', function (): void {
    $file = __DIR__ . '/block-error-undo.js';

    wp_enqueue_script(
        'own-block-error-undo',
        get_template_directory_uri() . '/inc/scf/block-error-undo.js',
        ['wp-hooks', 'wp-element'],
        filemtime($file),
        true
    );
});
