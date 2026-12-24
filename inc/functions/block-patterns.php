<?php
defined('ABSPATH') || exit;

// Hide core's bundled patterns and the ones fetched from the wordpress.org
// directory, so the inserter only shows this theme's own. Template parts and
// user-created patterns in the database are unaffected.
add_action('after_setup_theme', function (): void {
    remove_theme_support('core-block-patterns');
});

// Categories for this theme's own patterns (/patterns). The label says what you
// get: a whole page, or one section of a certain kind. The shared "OWN" prefix
// keeps them together in the inserter, which sorts categories by name.
add_action('init', function (): void {
    $categories = [
        'own-framework-paginas' => 'OWN Hele pagina\'s',
        'own-framework-tekst' => 'OWN Sectie: tekst en beeld',
        'own-framework-kaarten' => 'OWN Sectie: kaarten',
        'own-framework-actueel' => 'OWN Sectie: actueel',
        'own-framework-contact' => 'OWN Sectie: contact en vragen',
    ];
    foreach ($categories as $slug => $label) {
        register_block_pattern_category($slug, ['label' => $label]);
    }
});

// WordPress 7 limits an inserted pattern to text and image editing until the
// editor unlocks it. That hides the settings of the blocks inside (cards, FAQs,
// side navigation, news), so patterns here are plain blocks after inserting.
add_filter('block_editor_settings_all', function (array $settings): array {
    $settings['disableContentOnlyForUnsyncedPatterns'] = true;
    return $settings;
});

// A pattern built around a block of a switched-off content type (developer
// page) would leave only its heading and button on the website, so it is not
// offered. Priority 20: after WordPress registered the theme's patterns (10).
add_action('init', function (): void {
    if (!function_exists('ownframework_post_type_disabled')) {
        return;
    }

    $patterns = [
        'own-framework/vacatures-uitgelicht' => 'vacancy',
        'own-framework/agenda-uitgelicht' => 'agenda',
        'own-framework/tekst-met-veelgestelde-vragen' => 'faq',
    ];
    $registry = WP_Block_Patterns_Registry::get_instance();
    foreach ($patterns as $slug => $post_type) {
        if (ownframework_post_type_disabled($post_type) && $registry->is_registered($slug)) {
            unregister_block_pattern($slug);
        }
    }
}, 20);
