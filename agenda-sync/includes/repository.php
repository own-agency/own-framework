<?php
defined('ABSPATH') || exit();

/**
 * Writing mapped events (mapper.php) as agenda posts.
 *
 * Origin is kept in hidden meta, so a manually created moment never has any of
 * it and is never touched by an import or sync:
 *   _agenda_source       'ics-import' or 'ics-feed'
 *   _agenda_source_uid   the event's UID — the key a later run matches on
 *   _agenda_source_hash  what the last write looked like (skip if unchanged)
 *   _agenda_source_seen  unix time of the last run the event was in
 *
 * Who owns what on an existing moment: the source owns title and dates; the
 * categories only while the moment has none; content, image, signup and
 * "Eigen pagina" are the editor's. "Niet meer bijwerken" (agenda_sync_locked,
 * editor-fields.php) stops all of it.
 */

/**
 * Every moment that came from a calendar, by UID, trash included — an editor
 * who threw one away doesn't want the next import to bring it back.
 *
 * @return array<string, array{id: int, status: string, hash: string, locked: bool, source: string, signup: bool, reminder: bool}>
 */
function ownframework_agenda_uid_map(): array
{
    global $wpdb;

    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT p.ID, p.post_status, uid.meta_value AS uid, src.meta_value AS source,
                hash.meta_value AS hash, lck.meta_value AS locked, sig.meta_value AS signup, rem.meta_value AS reminder
         FROM {$wpdb->posts} p
         INNER JOIN {$wpdb->postmeta} uid ON uid.post_id = p.ID AND uid.meta_key = '_agenda_source_uid'
         INNER JOIN {$wpdb->postmeta} src ON src.post_id = p.ID AND src.meta_key = '_agenda_source'
         LEFT JOIN {$wpdb->postmeta} hash ON hash.post_id = p.ID AND hash.meta_key = '_agenda_source_hash'
         LEFT JOIN {$wpdb->postmeta} lck ON lck.post_id = p.ID AND lck.meta_key = 'agenda_sync_locked'
         LEFT JOIN {$wpdb->postmeta} sig ON sig.post_id = p.ID AND sig.meta_key = 'signup_enabled'
         LEFT JOIN {$wpdb->postmeta} rem ON rem.post_id = p.ID AND rem.meta_key = '_own_reminder_enabled'
         WHERE p.post_type = %s AND p.post_status NOT IN ('auto-draft', 'inherit')",
        OWNFRAMEWORK_AGENDA_POST_TYPE
    ));

    $map = [];
    foreach ($rows as $row) {
        $map[(string) $row->uid] = [
            'id' => (int) $row->ID,
            'status' => (string) $row->post_status,
            'hash' => (string) $row->hash,
            'locked' => $row->locked === '1',
            'source' => (string) $row->source,
            'signup' => $row->signup === '1',
            'reminder' => $row->reminder === '1',
        ];
    }

    return $map;
}

/**
 * What applying $mapped would do, without doing it.
 *
 * @param array<string, array> $uid_map ownframework_agenda_uid_map()
 * @return string create | update | unchanged | locked | trashed
 */
function ownframework_agenda_plan(array $mapped, array $uid_map): string
{
    $existing = $uid_map[$mapped['uid']] ?? null;

    if ($existing === null) {
        return 'create';
    }
    if ($existing['status'] === 'trash') {
        return 'trashed';
    }
    if ($existing['locked']) {
        return 'locked';
    }

    return $existing['hash'] === $mapped['hash'] ? 'unchanged' : 'update';
}

/**
 * @param string $source 'ics-import' | 'ics-feed'
 * @return array{action: string, post_id: int}
 */
function ownframework_agenda_apply(array $mapped, array $uid_map, string $source, int $run_time): array
{
    $action = ownframework_agenda_plan($mapped, $uid_map);
    $post_id = (int) ($uid_map[$mapped['uid']]['id'] ?? 0);

    // An upload may only change moments this user could edit by hand (the
    // CPT has its own capabilities; publish_agendas alone isn't enough).
    // WP-CLI and the feed sync run without a user and are trusted.
    if ($post_id && $source === 'ics-import' && !(defined('WP_CLI') && WP_CLI) && !current_user_can('edit_post', $post_id)) {
        return ['action' => 'denied', 'post_id' => $post_id];
    }

    if (in_array($action, ['unchanged', 'locked'], true)) {
        update_post_meta($post_id, '_agenda_source_seen', $run_time);
        // A feed takes over an imported moment even when nothing changed, or
        // it could never be removed when it later leaves the feed.
        if ($action === 'unchanged' && $source === 'ics-feed') {
            update_post_meta($post_id, '_agenda_source', $source);
        }
        return ['action' => $action, 'post_id' => $post_id];
    }
    if ($action === 'trashed') {
        return ['action' => $action, 'post_id' => $post_id];
    }

    if ($action === 'create') {
        $post_id = wp_insert_post([
            'post_type' => OWNFRAMEWORK_AGENDA_POST_TYPE,
            'post_status' => 'publish',
            'post_title' => $mapped['title'],
        ], true);
        if (is_wp_error($post_id) || !$post_id) {
            return ['action' => 'error', 'post_id' => 0];
        }
        update_post_meta($post_id, '_agenda_source', $source);
        update_post_meta($post_id, '_agenda_source_uid', $mapped['uid']);
        // Most calendar items are complete with their title; an editor
        // switches the page on for the few that need more.
        update_field(OWNFRAMEWORK_AGENDA_FIELD_KEYS['agenda_has_page'], 0, $post_id);
    } elseif (get_the_title($post_id) !== $mapped['title']) {
        wp_update_post(['ID' => $post_id, 'post_title' => $mapped['title']]);
    }

    foreach ($mapped['fields'] as $name => $value) {
        update_field(OWNFRAMEWORK_AGENDA_FIELD_KEYS[$name], $value, $post_id);
    }
    ownframework_agenda_write_sort_meta($post_id);

    if ($mapped['term_ids'] && !wp_get_object_terms($post_id, 'agenda-categorie', ['fields' => 'ids'])) {
        wp_set_object_terms($post_id, $mapped['term_ids'], 'agenda-categorie');
    }

    // A feed takes over a moment that was imported before, so removal later works.
    update_post_meta($post_id, '_agenda_source', $source);
    update_post_meta($post_id, '_agenda_source_hash', $mapped['hash']);
    update_post_meta($post_id, '_agenda_source_seen', $run_time);

    return ['action' => $action, 'post_id' => (int) $post_id];
}

/**
 * Parse + map a whole calendar and plan every event.
 *
 * @return array{name: string, items: list<array>, skipped: list<array>, too_many?: int} too_many: event count when over OWNFRAMEWORK_AGENDA_MAX_EVENTS (items then empty).
 */
function ownframework_agenda_prepare(string $ics): array
{
    $parsed = ownframework_ics_parse($ics);
    if (count($parsed['events']) > OWNFRAMEWORK_AGENDA_MAX_EVENTS) {
        return ['name' => $parsed['name'], 'items' => [], 'skipped' => [], 'too_many' => count($parsed['events'])];
    }
    $settings = ownframework_agenda_sync_settings();
    $uid_map = ownframework_agenda_uid_map();

    $items = [];
    $seen = [];
    foreach ($parsed['events'] as $event) {
        if ($event['status'] === 'CANCELLED') {
            $parsed['skipped'][] = ['uid' => $event['uid'], 'summary' => $event['summary'], 'reason' => 'cancelled'];
            continue;
        }
        // One UID is one moment. Exports with copied appointments can repeat
        // a UID; planning both would create two posts, one of which no later
        // run could ever find again (the UID map holds one post per UID).
        if (isset($seen[$event['uid']])) {
            $parsed['skipped'][] = ['uid' => $event['uid'], 'summary' => $event['summary'], 'reason' => 'duplicate'];
            continue;
        }
        $seen[$event['uid']] = true;
        $mapped = ownframework_agenda_map_event($event, $settings);
        $mapped['action'] = ownframework_agenda_plan($mapped, $uid_map);
        $items[] = $mapped;
    }

    usort($items, fn (array $a, array $b): int => [$a['start'], $a['title']] <=> [$b['start'], $b['title']]);

    return ['name' => $parsed['name'], 'items' => $items, 'skipped' => $parsed['skipped']];
}

/**
 * Write a list of mapped items in one go.
 *
 * @return array<string, int> Count per action, plus 'error'.
 */
function ownframework_agenda_apply_all(array $items, string $source): array
{
    $counts = ['create' => 0, 'update' => 0, 'unchanged' => 0, 'locked' => 0, 'trashed' => 0, 'denied' => 0, 'error' => 0];
    $uid_map = ownframework_agenda_uid_map();
    $run_time = time();

    wp_defer_term_counting(true);
    foreach ($items as $mapped) {
        $result = ownframework_agenda_apply($mapped, $uid_map, $source, $run_time);
        $counts[$result['action']] = ($counts[$result['action']] ?? 0) + 1;
    }
    wp_defer_term_counting(false);

    return $counts;
}

/**
 * "23 maart 2027" or "19 december 2026 – 3 januari 2027".
 */
function ownframework_agenda_mapped_date_label(array $mapped): string
{
    $start = date_i18n('j F Y', strtotime($mapped['start']));
    $label = $mapped['start'] === $mapped['end'] ? $start : $start . ' – ' . date_i18n('j F Y', strtotime($mapped['end']));

    if (!empty($mapped['fields']['start_time'])) {
        $label .= ', ' . substr($mapped['fields']['start_time'], 0, 5);
        if (!empty($mapped['fields']['end_time'])) {
            $label .= '–' . substr($mapped['fields']['end_time'], 0, 5);
        }
    }

    return $label;
}
