<?php
defined('ABSPATH') || exit();

/**
 * One parsed ICS event (parser.php) → what the agenda CPT stores. Pure: reads
 * settings and terms, writes nothing.
 *
 * @param array{uid: string, summary: string, description: string, location: string, categories: list<string>, status: string, all_day: bool, start: DateTimeImmutable, end: DateTimeImmutable} $event
 * @param array{title_times: bool, title_ranges: bool, category_rules: string} $settings
 * @return array{uid: string, title: string, fields: array<string, string|int>, start: string, end: string, term_ids: list<int>, hash: string}
 */
function ownframework_agenda_map_event(array $event, array $settings): array
{
    // Titles are plain text. WordPress filters a title on save only for users
    // without unfiltered_html, so a super admin's import would otherwise store
    // whatever markup the external calendar holds.
    $title = sanitize_text_field($event['summary']);
    if ($title === '') {
        $title = __('(zonder titel)', 'own-framework');
    }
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
        // An evening that runs past midnight (a party 20:00–01:00) is one
        // evening, not a two-day period: keep it on its start day, with times.
        $overnight = $first->format('Ymd') !== $last->format('Ymd')
            && $event['end']->getTimestamp() - $event['start']->getTimestamp() < DAY_IN_SECONDS
            && $event['end']->format('Ymd') === $first->modify('+1 day')->format('Ymd')
            && $event['end']->format('H:i:s') <= '06:00:00';
        if ($overnight) {
            $last = $first;
        }
        if ($first->format('Ymd') === $last->format('Ymd')) {
            $start_time = $first->format('H:i:s');
            $end_time = $event['end'] > $event['start'] ? $event['end']->format('H:i:s') : '';
        }
    }

    // "Kerstvakantie t/m 3 januari 2027" entered as one all-day item: many
    // school calendars put a period's end only in the title. Becomes a real
    // period, with the end date out of the title.
    if (!empty($settings['title_ranges']) && $event['all_day'] && $first->format('Ymd') === $last->format('Ymd')) {
        $range = ownframework_agenda_split_title_range($title, $first);
        if ($range['end'] !== null) {
            $title = $range['title'];
            $last = $range['end'];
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

/**
 * End date written in a title: "t/m 3 januari 2027", "t/m 28-2", "(t/m 9-5)",
 * "tot en met vrijdag 3 jan". Without a year: the first such date on or after
 * $start (a "t/m 3-1" from 19 December is next January). Ignored when it
 * isn't after $start or lies more than 120 days on (more likely a typo or a
 * reference to something else than a period of this item).
 *
 * @return array{title: string, end: DateTimeImmutable|null} title without the "t/m …" part.
 */
function ownframework_agenda_split_title_range(string $title, DateTimeImmutable $start): array
{
    $none = ['title' => $title, 'end' => null];
    $months = [
        'januari' => 1, 'jan' => 1, 'februari' => 2, 'feb' => 2, 'maart' => 3, 'mrt' => 3, 'mar' => 3,
        'april' => 4, 'apr' => 4, 'mei' => 5, 'juni' => 6, 'jun' => 6, 'juli' => 7, 'jul' => 7,
        'augustus' => 8, 'aug' => 8, 'september' => 9, 'sep' => 9, 'sept' => 9, 'oktober' => 10,
        'okt' => 10, 'november' => 11, 'nov' => 11, 'december' => 12, 'dec' => 12,
    ];
    $weekday = '(?:(?:maandag|dinsdag|woensdag|donderdag|vrijdag|zaterdag|zondag|ma|di|wo|do|vr|za|zo)\.?\s+)?';
    $pattern = '~\s*[(\[]?\s*(?:t/m|t\.m\.|tot\s+en\s+met)\s+' . $weekday
        . '(\d{1,2})(?:\s*[-/.]\s*(\d{1,2})(?:\s*[-/.]\s*(\d{4}|\d{2}))?|\s+([[:alpha:]]+)\.?(?:\s+(\d{4}))?)\s*[)\]]?~iu';

    if (!preg_match($pattern, $title, $m, PREG_OFFSET_CAPTURE)) {
        return $none;
    }

    $day = (int) $m[1][0];
    if (($m[2][0] ?? '') !== '' && $m[2][1] >= 0) {
        $month = (int) $m[2][0];
        $year = ($m[3][0] ?? '') !== '' && $m[3][1] >= 0 ? (int) $m[3][0] : 0;
    } else {
        $month = $months[mb_strtolower($m[4][0] ?? '')] ?? 0;
        $year = ($m[5][0] ?? '') !== '' && $m[5][1] >= 0 ? (int) $m[5][0] : 0;
    }
    if ($year > 0 && $year < 100) {
        $year += 2000;
    }

    $start_year = (int) $start->format('Y');
    $candidates = $year > 0 ? [$year] : [$start_year, $start_year + 1];
    $end = null;
    foreach ($candidates as $candidate) {
        if (!checkdate($month, $day, $candidate)) {
            continue;
        }
        $date = $start->setDate($candidate, $month, $day);
        if ($date->format('Ymd') > $start->format('Ymd')) {
            $end = $date;
            break;
        }
    }
    if ($end === null || (int) $start->diff($end)->days > 120) {
        return $none;
    }

    $clean = trim(substr_replace($title, ' ', $m[0][1], strlen($m[0][0])));
    $clean = trim((string) preg_replace('/\s{2,}/u', ' ', $clean), " \t-–:,");

    return ['title' => $clean !== '' ? $clean : $title, 'end' => $end];
}
