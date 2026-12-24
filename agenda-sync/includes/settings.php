<?php
defined('ABSPATH') || exit();

/**
 * Per-site switches and settings.
 *
 *   ownframework_agenda_features        blog option {import: bool, sync: bool},
 *                                       set on the developer page. Absent = both
 *                                       off, so a site never gets either by
 *                                       updating the theme.
 *   ownframework_agenda_sync_settings   blog option, Agenda → Importeren →
 *                                       Instellingen (feed URL, rules).
 */

const OWNFRAMEWORK_AGENDA_FIELD_KEYS = [
    'event_type' => 'field_own9c3d5f1a0001',
    'event_date' => 'field_own9c3d5f1a0002',
    'all_day' => 'field_own9c3d5f1a0003',
    'start_time' => 'field_own9c3d5f1a0004',
    'end_time' => 'field_own9c3d5f1a0005',
    'start_date' => 'field_own9c3d5f1a0006',
    'end_date' => 'field_own9c3d5f1a0007',
    'agenda_has_page' => 'field_own_agenda_has_page',
];

/**
 * @return array{import: bool, sync: bool}
 */
function ownframework_agenda_features(?int $blog_id = null): array
{
    $value = $blog_id && is_multisite()
        ? get_blog_option($blog_id, 'ownframework_agenda_features', [])
        : get_option('ownframework_agenda_features', []);
    $value = (array) $value;

    return [
        'import' => !empty($value['import']),
        'sync' => !empty($value['sync']),
    ];
}

/**
 * A feature only runs while the agenda content type itself is on for the site
 * and SCF is active: the import writes SCF fields.
 */
function ownframework_agenda_feature_enabled(string $feature): bool
{
    if (!function_exists('update_field')) {
        return false;
    }

    if (function_exists('ownframework_post_type_disabled') && ownframework_post_type_disabled(OWNFRAMEWORK_AGENDA_POST_TYPE)) {
        return false;
    }

    return !empty(ownframework_agenda_features()[$feature]);
}

/**
 * title_ranges is on unless switched off: absent means a site that never
 * saved the setting.
 *
 * @return array{feed_url: string, title_times: bool, title_ranges: bool, category_rules: string, skip_words: string}
 */
function ownframework_agenda_sync_settings(): array
{
    $saved = (array) get_option('ownframework_agenda_sync_settings', []);

    return [
        'feed_url' => (string) ($saved['feed_url'] ?? ''),
        'title_times' => !empty($saved['title_times']),
        'title_ranges' => !array_key_exists('title_ranges', $saved) || !empty($saved['title_ranges']),
        'category_rules' => (string) ($saved['category_rules'] ?? ''),
        'skip_words' => (string) ($saved['skip_words'] ?? ''),
    ];
}

function ownframework_agenda_save_sync_settings(array $settings): void
{
    $current = ownframework_agenda_sync_settings();
    $merged = array_merge($current, array_intersect_key($settings, $current));

    update_option('ownframework_agenda_sync_settings', [
        'feed_url' => esc_url_raw(trim((string) $merged['feed_url']), ['https', 'http', 'webcal']),
        'title_times' => (bool) $merged['title_times'],
        'title_ranges' => (bool) $merged['title_ranges'],
        'category_rules' => sanitize_textarea_field((string) $merged['category_rules']),
        'skip_words' => sanitize_textarea_field((string) $merged['skip_words']),
    ], false);
}

/**
 * "vakantie = Vakanties en vrije dagen" per line → [['vakantie', term_id], …].
 * Only existing terms: a typo never creates a category on the live site.
 *
 * @return list<array{0: string, 1: int}>
 */
function ownframework_agenda_category_rules(string $rules): array
{
    $parsed = [];
    foreach (preg_split('/\R/', $rules) as $line) {
        $pair = array_map('trim', explode('=', $line, 2));
        if (count($pair) !== 2 || $pair[0] === '' || $pair[1] === '') {
            continue;
        }
        $term_id = ownframework_agenda_find_term($pair[1]);
        if ($term_id) {
            $parsed[] = [$pair[0], $term_id];
        }
    }

    return $parsed;
}

/**
 * Category names in the rules that don't exist (yet). Shown on the settings
 * page, so a rule never silently does nothing.
 *
 * @return list<string>
 */
function ownframework_agenda_missing_rule_categories(string $rules): array
{
    $missing = [];
    foreach (preg_split('/\R/', $rules) as $line) {
        $pair = array_map('trim', explode('=', $line, 2));
        if (count($pair) === 2 && $pair[0] !== '' && $pair[1] !== '' && !ownframework_agenda_find_term($pair[1])) {
            $missing[mb_strtolower($pair[1])] = $pair[1];
        }
    }

    return array_values($missing);
}

/**
 * Applies the rules to moments that came from a calendar and still have no
 * category — imported ones are never revisited by a sync, and a sync only
 * reaches a feed moment once its own data changes. Locked moments are left
 * alone, like everywhere else.
 *
 * @return int Moments that got a category.
 */
function ownframework_agenda_apply_rules_to_existing(): int
{
    $rules = ownframework_agenda_category_rules(ownframework_agenda_sync_settings()['category_rules']);
    if (!$rules) {
        return 0;
    }

    $ids = get_posts([
        'post_type' => OWNFRAMEWORK_AGENDA_POST_TYPE,
        'post_status' => ['publish', 'draft', 'pending', 'future', 'private'],
        'posts_per_page' => -1,
        'fields' => 'ids',
        'no_found_rows' => true,
        'meta_query' => [['key' => '_agenda_source', 'compare' => 'EXISTS']],
        'tax_query' => [['taxonomy' => 'agenda-categorie', 'operator' => 'NOT EXISTS']],
    ]);

    $count = 0;
    foreach ($ids as $id) {
        if (get_post_meta($id, 'agenda_sync_locked', true)) {
            continue;
        }
        $title = mb_strtolower(get_the_title($id));
        $term_ids = [];
        foreach ($rules as [$word, $term_id]) {
            if (mb_strpos($title, mb_strtolower($word)) !== false) {
                $term_ids[] = $term_id;
            }
        }
        if ($term_ids) {
            wp_set_object_terms($id, array_values(array_unique($term_ids)), 'agenda-categorie');
            $count++;
        }
    }

    return $count;
}

function ownframework_agenda_find_term(string $name): int
{
    foreach (['name', 'slug'] as $field) {
        $term = get_term_by($field, $field === 'slug' ? sanitize_title($name) : $name, 'agenda-categorie');
        if ($term instanceof WP_Term) {
            return (int) $term->term_id;
        }
    }

    return 0;
}

/**
 * Most events one calendar may hold. A school year is a few hundred; far
 * more means a wrong or hostile file, and writing it would run for minutes.
 */
const OWNFRAMEWORK_AGENDA_MAX_EVENTS = 3000;

/**
 * Whether a title contains one of the "niet overnemen" words (case-insensitive).
 */
function ownframework_agenda_title_has_skip_word(string $title, array $words): bool
{
    $title = mb_strtolower($title);
    foreach ($words as $word) {
        if ($word !== '' && mb_strpos($title, $word) !== false) {
            return true;
        }
    }

    return false;
}

/**
 * @return list<string> Lowercased words. On the import screen a title containing one starts unticked; the feed sync leaves it out altogether.
 */
function ownframework_agenda_skip_words(string $words): array
{
    $list = preg_split('/[\n,]+/', mb_strtolower($words));

    return array_values(array_filter(array_map('trim', $list)));
}
