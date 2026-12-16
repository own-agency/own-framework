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
 * A feature only runs while the agenda content type itself is on for the site.
 */
function ownframework_agenda_feature_enabled(string $feature): bool
{
    if (function_exists('ownframework_post_type_disabled') && ownframework_post_type_disabled(OWNFRAMEWORK_AGENDA_POST_TYPE)) {
        return false;
    }

    return !empty(ownframework_agenda_features()[$feature]);
}

/**
 * @return array{feed_url: string, title_times: bool, category_rules: string, skip_words: string}
 */
function ownframework_agenda_sync_settings(): array
{
    $saved = (array) get_option('ownframework_agenda_sync_settings', []);

    return [
        'feed_url' => (string) ($saved['feed_url'] ?? ''),
        'title_times' => !empty($saved['title_times']),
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
 * @return list<string> Lowercased words; a title containing one starts unticked on the import screen.
 */
function ownframework_agenda_skip_words(string $words): array
{
    $list = preg_split('/[\n,]+/', mb_strtolower($words));

    return array_values(array_filter(array_map('trim', $list)));
}
