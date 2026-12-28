<?php
defined('ABSPATH') || exit();

/**
 * SCF looks for acf-json/ in the active theme only. With a child theme that
 * would drop this theme's post types, taxonomies, options pages and fields.
 *
 * Parent first: for the same key the later path wins, so a child theme can
 * still override a single file. Saving stays where SCF puts it (the active
 * theme): a file written into this theme would be lost at the next update.
 */
add_filter('acf/settings/load_json', function (array $paths): array {
    if (get_template_directory() === get_stylesheet_directory()) {
        return $paths;
    }

    $parent = get_template_directory() . '/acf-json';

    return array_merge([$parent], array_values(array_diff($paths, [$parent])));
});
