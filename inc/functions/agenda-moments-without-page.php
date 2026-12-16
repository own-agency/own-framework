<?php
defined('ABSPATH') || exit();

/**
 * Agenda moments with "Eigen pagina" switched off (acf-json/
 * group_own_agenda_weergave.json, ownframework_agenda_has_page()) only exist
 * in the overview: their card is not a link (blocks/agenda/parts/card.php),
 * and the single URL, the sitemap and site search leave them out, so a
 * school's year calendar doesn't become hundreds of empty pages in Google.
 *
 * Every hook here is a no-op on a site where no moment has the field off.
 */

// Redirect, not a 404: an old link or a shared URL still lands somewhere
// useful. 302 because the editor can switch the page back on at any time.
// A preview stays reachable for whoever may edit the post — "preview" is a
// public query var, so anyone else adding ?preview=true is redirected too.
add_action('template_redirect', function (): void {
    if (!is_singular(OWNFRAMEWORK_AGENDA_POST_TYPE)) {
        return;
    }

    $post_id = (int) get_queried_object_id();
    if ($post_id === 0 || ownframework_agenda_has_page($post_id)) {
        return;
    }
    if (is_preview() && current_user_can('edit_post', $post_id)) {
        return;
    }

    $target = get_post_type_archive_link(OWNFRAMEWORK_AGENDA_POST_TYPE) ?: home_url('/');
    wp_safe_redirect($target, 302);
    exit();
});

// Only reached when the redirect above didn't run (a preview).
add_filter('wp_robots', function (array $robots): array {
    if (is_singular(OWNFRAMEWORK_AGENDA_POST_TYPE) && !ownframework_agenda_has_page((int) get_queried_object_id())) {
        $robots['noindex'] = true;
    }
    return $robots;
});

add_filter('wp_sitemaps_posts_query_args', function (array $args, string $post_type): array {
    if ($post_type !== OWNFRAMEWORK_AGENDA_POST_TYPE) {
        return $args;
    }

    $exclude = ownframework_agenda_ids_without_page();
    if ($exclude) {
        $args['post__not_in'] = array_merge((array) ($args['post__not_in'] ?? []), $exclude);
    }

    return $args;
}, 10, 2);

add_action('pre_get_posts', function (WP_Query $query): void {
    if (is_admin() || !$query->is_main_query() || !$query->is_search()) {
        return;
    }

    $exclude = ownframework_agenda_ids_without_page();
    if ($exclude) {
        $query->set('post__not_in', array_merge((array) $query->get('post__not_in'), $exclude));
    }
});
