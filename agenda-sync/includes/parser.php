<?php
defined('ABSPATH') || exit();

/**
 * ICS (RFC 5545) → plain event arrays. Deliberately small: only VEVENT and
 * only the properties the agenda CPT can show. No third-party library, so the
 * theme's vendor/ can never clash with a plugin that bundles its own copy.
 *
 * Recurring events (RRULE/RDATE) are not expanded: they are returned under
 * "skipped" so the import screen and the sync log can say so. An override of
 * one occurrence (RECURRENCE-ID) is skipped with them.
 */

/**
 * @return array{
 *     name: string,
 *     events: list<array{uid: string, summary: string, description: string, location: string, categories: list<string>, status: string, all_day: bool, start: DateTimeImmutable, end: DateTimeImmutable}>,
 *     skipped: list<array{uid: string, summary: string, reason: string}>
 * }
 */
function ownframework_ics_parse(string $ics): array
{
    $result = ['name' => '', 'events' => [], 'skipped' => []];

    // Unfold: a CRLF (or LF) followed by one space or tab continues the line.
    $ics = str_replace(["\r\n", "\r"], "\n", $ics);
    $ics = preg_replace("/\n[ \t]/", '', $ics);

    $event = null;
    $depth = 0; // nested components inside a VEVENT (VALARM) are ignored

    foreach (explode("\n", $ics) as $line) {
        if ($line === '') {
            continue;
        }

        $property = ownframework_ics_parse_line($line);
        if ($property === null) {
            continue;
        }

        if ($property['name'] === 'BEGIN') {
            if ($event !== null) {
                $depth++;
            } elseif (strtoupper($property['value']) === 'VEVENT') {
                $event = [];
            }
            continue;
        }

        if ($property['name'] === 'END') {
            if ($event === null) {
                continue;
            }
            if ($depth > 0) {
                $depth--;
                continue;
            }
            if (strtoupper($property['value']) === 'VEVENT') {
                ownframework_ics_finish_event($event, $result);
                $event = null;
            }
            continue;
        }

        if ($event === null) {
            if ($property['name'] === 'X-WR-CALNAME') {
                $result['name'] = ownframework_ics_unescape($property['value']);
            }
            continue;
        }

        if ($depth === 0) {
            // First occurrence wins, except CATEGORIES which may repeat.
            if ($property['name'] === 'CATEGORIES') {
                $event['CATEGORIES'][] = $property;
            } elseif (!isset($event[$property['name']])) {
                $event[$property['name']] = $property;
            }
        }
    }

    return $result;
}

/**
 * "DTSTART;TZID=W. Europe Standard Time:20270115T083000" →
 * ['name' => 'DTSTART', 'params' => ['TZID' => '…'], 'value' => '20270115T083000']
 *
 * @return array{name: string, params: array<string, string>, value: string}|null
 */
function ownframework_ics_parse_line(string $line): ?array
{
    // The first ':' outside a quoted parameter value separates name/params from value.
    $in_quotes = false;
    $split = null;
    $length = strlen($line);
    for ($i = 0; $i < $length; $i++) {
        $char = $line[$i];
        if ($char === '"') {
            $in_quotes = !$in_quotes;
        } elseif ($char === ':' && !$in_quotes) {
            $split = $i;
            break;
        }
    }
    if ($split === null) {
        return null;
    }

    $head = substr($line, 0, $split);
    $value = substr($line, $split + 1);

    $parts = explode(';', $head);
    $name = strtoupper(trim((string) array_shift($parts)));
    $params = [];
    foreach ($parts as $part) {
        $pair = explode('=', $part, 2);
        if (count($pair) === 2) {
            $params[strtoupper(trim($pair[0]))] = trim($pair[1], '"');
        }
    }

    return ['name' => $name, 'params' => $params, 'value' => $value];
}

function ownframework_ics_unescape(string $value): string
{
    $value = strtr($value, ['\\n' => "\n", '\\N' => "\n", '\\,' => ',', '\\;' => ';', '\\\\' => '\\']);

    return trim($value);
}

/**
 * @param array<string, mixed> $event Raw properties of one VEVENT.
 */
function ownframework_ics_finish_event(array $event, array &$result): void
{
    $uid = isset($event['UID']) ? trim($event['UID']['value']) : '';
    $summary = isset($event['SUMMARY']) ? ownframework_ics_unescape($event['SUMMARY']['value']) : '';

    if (isset($event['RRULE']) || isset($event['RDATE']) || isset($event['RECURRENCE-ID'])) {
        // A whole series that is cancelled is gone, not merely unreadable:
        // the sync may take it off the site. A cancelled single occurrence
        // (RECURRENCE-ID) says nothing about the series.
        $cancelled = !isset($event['RECURRENCE-ID'])
            && strtoupper(trim($event['STATUS']['value'] ?? '')) === 'CANCELLED';
        $result['skipped'][] = ['uid' => $uid, 'summary' => $summary, 'reason' => $cancelled ? 'cancelled' : 'recurring'];
        return;
    }
    if ($uid === '' || !isset($event['DTSTART'])) {
        $result['skipped'][] = ['uid' => $uid, 'summary' => $summary, 'reason' => 'incomplete'];
        return;
    }

    $start = ownframework_ics_parse_date($event['DTSTART']);
    if ($start === null) {
        $result['skipped'][] = ['uid' => $uid, 'summary' => $summary, 'reason' => 'incomplete'];
        return;
    }

    $end = isset($event['DTEND']) ? ownframework_ics_parse_date($event['DTEND']) : null;
    if ($end === null && isset($event['DURATION'])) {
        try {
            $end = ['date' => $start['date']->add(new DateInterval(ltrim($event['DURATION']['value'], '+'))), 'all_day' => $start['all_day']];
        } catch (Exception $e) {
            $end = null;
        }
    }
    if ($end === null || $end['date'] < $start['date']) {
        // RFC 5545: no end means one day for a date, an instant for a time.
        $end = ['date' => $start['all_day'] ? $start['date']->modify('+1 day') : $start['date'], 'all_day' => $start['all_day']];
    }

    $categories = [];
    foreach ($event['CATEGORIES'] ?? [] as $property) {
        // Commas separate values; an escaped "\," is part of a value.
        foreach (preg_split('/(?<!\\\\),/', $property['value']) as $category) {
            $category = ownframework_ics_unescape($category);
            if ($category !== '') {
                $categories[] = $category;
            }
        }
    }

    $result['events'][] = [
        'uid' => $uid,
        'summary' => $summary,
        'description' => isset($event['DESCRIPTION']) ? ownframework_ics_unescape($event['DESCRIPTION']['value']) : '',
        'location' => isset($event['LOCATION']) ? ownframework_ics_unescape($event['LOCATION']['value']) : '',
        'categories' => array_values(array_unique($categories)),
        'status' => isset($event['STATUS']) ? strtoupper(trim($event['STATUS']['value'])) : '',
        'all_day' => $start['all_day'],
        'start' => $start['date'],
        'end' => $end['date'],
    ];
}

/**
 * A DATE ("20270323") or DATE-TIME ("20270323T083000", "…Z", or with TZID).
 * Times come back in the site's own timezone, so "08:30" is what a visitor
 * on the site expects to read.
 *
 * @param array{name: string, params: array<string, string>, value: string} $property
 * @return array{date: DateTimeImmutable, all_day: bool}|null
 */
function ownframework_ics_parse_date(array $property): ?array
{
    $value = trim($property['value']);
    $site_tz = wp_timezone();

    if (($property['params']['VALUE'] ?? '') === 'DATE' || preg_match('/^\d{8}$/', $value)) {
        $date = DateTimeImmutable::createFromFormat('!Ymd', substr($value, 0, 8), $site_tz);
        return $date ? ['date' => $date, 'all_day' => true] : null;
    }

    if (!preg_match('/^(\d{8}T\d{4,6})(Z?)$/', $value, $match)) {
        return null;
    }

    $stamp = str_pad($match[1], 15, '0');
    if ($match[2] === 'Z') {
        $tz = new DateTimeZone('UTC');
    } elseif (!empty($property['params']['TZID'])) {
        $tz = ownframework_ics_timezone($property['params']['TZID']) ?? $site_tz;
    } else {
        $tz = $site_tz; // floating time: read as local
    }

    $date = DateTimeImmutable::createFromFormat('Ymd\THis', $stamp, $tz);

    return $date ? ['date' => $date->setTimezone($site_tz), 'all_day' => false] : null;
}

/**
 * Outlook/Exchange writes Windows zone names ("W. Europe Standard Time").
 * The common ones for Dutch schools map to IANA; anything else is tried as
 * IANA and otherwise left to the caller's fallback.
 */
function ownframework_ics_timezone(string $tzid): ?DateTimeZone
{
    $windows = [
        'W. Europe Standard Time' => 'Europe/Amsterdam',
        'Romance Standard Time' => 'Europe/Paris',
        'Central Europe Standard Time' => 'Europe/Budapest',
        'Central European Standard Time' => 'Europe/Warsaw',
        'GMT Standard Time' => 'Europe/London',
        'UTC' => 'UTC',
        'Coordinated Universal Time' => 'UTC',
    ];

    $name = $windows[$tzid] ?? $tzid;

    try {
        return new DateTimeZone($name);
    } catch (Exception $e) {
        return null;
    }
}
