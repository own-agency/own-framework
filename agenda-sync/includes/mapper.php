<?php
defined('ABSPATH') || exit();

/**
 * One parsed ICS event (parser.php) → what the agenda CPT stores. Pure: reads
 * settings and terms, writes nothing.
 *
 * @param array{uid: string, summary: string, description: string, location: string, categories: list<string>, status: string, all_day: bool, start: DateTimeImmutable, end: DateTimeImmutable} $event
 * @param array{title_times: bool, category_rules: string} $settings
 * @return array{uid: string, title: string, fields: array<string, string|int>, start: string, end: string, term_ids: list<int>, hash: string}
 */
function ownframework_agenda_map_event(array $event, array $settings): array
{
    $title = $event['summary'] !== '' ? $event['summary'] : __('(zonder titel)', 'own-framework');
    $start_time = '';
    $end_time = '';

    if ($event['all_day']) {
        $first = $event['start'];
        // DTEND of an all-day event is exclusive: 23–24 March is one day.
        $last = $event['end'] > $event['start'] ? $event['end']->modify('-1 day') : $event['start'];
    } else {
        $first = $event['start'];
        // Ending exactly at midnight belongs to the day before.
        $last = $event['end']->format('His') === '000000' && $event['end'] > $event['start']
            ? $event['end']->modify('-1 second')
            : $event['end'];
        if ($first->format('Ymd') === $last->format('Ymd')) {
            $start_time = $first->format('H:i:s');
            $end_time = $event['end'] > $event['start'] ? $event['end']->format('H:i:s') : '';
        }
    }

    // "13.00-15.30u. Toetsinzage" in an all-day item: off unless the site asks.
    if ($settings['title_times'] && $event['all_day'] && $first->format('Ymd') === $last->format('Ymd')) {
        $parsed = ownframework_agenda_split_title_time($title);
        if ($parsed['start'] !== '') {
            $title = $parsed['title'];
            $start_time = $parsed['start'];
            $end_time = $parsed['end'];
        }
    }

    $start = $first->format('Ymd');
    $end = $last->format('Ymd');
    $multi = $start !== $end;
    $timed = !$multi && $start_time !== '';

    // Every date field is written, the unused ones empty, so switching between
    // one day and a period never leaves a stale date behind.
    $fields = [
        'event_type' => $multi ? 'multi' : 'single',
        'event_date' => $multi ? '' : $start,
        'all_day' => $timed ? 0 : 1,
        'start_time' => $timed ? $start_time : '',
        'end_time' => $timed ? $end_time : '',
        'start_date' => $multi ? $start : '',
        'end_date' => $multi ? $end : '',
    ];

    $term_ids = [];
    foreach ($event['categories'] as $name) {
        $term_id = ownframework_agenda_find_term($name);
        if ($term_id) {
            $term_ids[] = $term_id;
        }
    }
    $haystack = mb_strtolower($title);
    foreach (ownframework_agenda_category_rules($settings['category_rules']) as [$word, $term_id]) {
        if (mb_strpos($haystack, mb_strtolower($word)) !== false) {
            $term_ids[] = $term_id;
        }
    }
    $term_ids = array_values(array_unique($term_ids));
    sort($term_ids);

    return [
        'uid' => $event['uid'],
        'title' => $title,
        'fields' => $fields,
        'start' => $start,
        'end' => $end,
        'term_ids' => $term_ids,
        'hash' => md5((string) wp_json_encode([$title, $fields, $term_ids])),
    ];
}

/**
 * Times in H:i:s, the format ACF's time picker stores.
 *
 * Leading time in a title: "13.00-15.30u. Toetsinzage", "8.30u. Herkansingen",
 * "13.00u Inleveren". Anything else is left alone.
 *
 * @return array{title: string, start: string, end: string}
 */
function ownframework_agenda_split_title_time(string $title): array
{
    $pattern = '/^\s*(\d{1,2})[.:](\d{2})(?:\s*-\s*(\d{1,2})[.:](\d{2}))?\s*(?:u(?:ur)?\.?)?\s+(.+)$/u';

    if (!preg_match($pattern, $title, $m) || (int) $m[1] > 23 || (int) $m[2] > 59) {
        return ['title' => $title, 'start' => '', 'end' => ''];
    }

    $end = '';
    if (($m[3] ?? '') !== '' && (int) $m[3] <= 23 && (int) $m[4] <= 59) {
        $end = sprintf('%02d:%s:00', (int) $m[3], $m[4]);
    }

    return [
        'title' => trim($m[5]),
        'start' => sprintf('%02d:%s:00', (int) $m[1], $m[2]),
        'end' => $end,
    ];
}
