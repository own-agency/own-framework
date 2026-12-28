<?php
defined('ABSPATH') || exit();

/**
 * acf/agenda's "Kalender" display style (displayStyle = "calendar"): one
 * month at a time, as a month grid with multi-day moments as continuous bars,
 * or as a list per day (always the list below md, where a 7-column grid is
 * unreadable). The "Kaarten" style (the default) never reaches any of this.
 *
 * Periode and Maand (the cards' facets) don't apply here — navigating months
 * replaces both — so acf/agenda-hero hides them in this style; category and
 * search filters still apply. Markup: parts/calendar.php. Its own REST route,
 * own-agenda/v1/calendar, leaves /filter untouched.
 */

const OWNFRAMEWORK_AGENDA_CALENDAR_LANES = 3;

/**
 * Category colours when a category has none of its own (field "Kleur in de
 * kalender", acf-json/group_own_agenda_categorie_kleur.json). Each passes
 * WCAG AA with white text, and as a 16% tint under its own darkened shade.
 */
const OWNFRAMEWORK_AGENDA_CALENDAR_PALETTE = ['#2563eb', '#c2410c', '#047857', '#7c3aed', '#be185d', '#0e7490', '#b91c1c', '#4d7c0f'];

/**
 * The theme colour picked on a category ("Kleur in de kalender", an
 * own_color_palette field), resolved to its current hex — so a change in
 * Ontwerp carries through, and the text colour on top can be decided from
 * it. White and transparent count as "none": invisible on the calendar.
 */
function ownframework_agenda_term_own_color(WP_Term $term): string
{
    if (!function_exists('get_field')) {
        return '';
    }

    $raw = (string) ownframework_get_field('agenda_categorie_kleur', $term, false);
    if ($raw === '' || in_array($raw, ['transparent', 'white', 'custom:'], true)) {
        return '';
    }
    if ($raw === 'black') {
        return '#000000';
    }
    if (str_starts_with($raw, 'custom:')) {
        $raw = substr($raw, strlen('custom:'));
    }
    if ($raw[0] === '#') {
        $hex = (string) sanitize_hex_color($raw);
    } else {
        $palette = function_exists('ownframework_get_theme_json_colors') ? ownframework_get_theme_json_colors() : [];
        $hex = (string) sanitize_hex_color((string) ($palette[$raw]['color'] ?? ''));
    }

    return strtolower($hex) === '#ffffff' || strtolower($hex) === '#fff' ? '' : $hex;
}

/**
 * A category's own colour, else the palette colour for its place in creation
 * order (term ID order): the first categories get the most distinct colours,
 * a new one takes the next, renaming changes nothing. Only deleting a
 * category shifts the ones created after it — set a colour on a category to
 * pin it.
 */
function ownframework_agenda_term_color(WP_Term $term): string
{
    static $cache = [];
    static $order = null;

    if (!isset($cache[$term->term_id])) {
        $own = ownframework_agenda_term_own_color($term);
        if (!$own) {
            if ($order === null) {
                $ids = get_terms(['taxonomy' => $term->taxonomy, 'hide_empty' => false, 'fields' => 'ids', 'orderby' => 'term_id', 'order' => 'ASC']);
                $order = is_array($ids) ? array_flip(array_map('intval', $ids)) : [];
            }
            $palette = OWNFRAMEWORK_AGENDA_CALENDAR_PALETTE;
            $own = $palette[($order[$term->term_id] ?? $term->term_id) % count($palette)];
        }
        $cache[$term->term_id] = $own;
    }

    return $cache[$term->term_id];
}

function ownframework_agenda_get_configured_display_style(): string
{
    static $style = null;

    if ($style === null) {
        $template = get_block_template(get_stylesheet() . '//archive-agenda', 'wp_template');
        $value = $template && !empty($template->content)
            ? ownframework_agenda_find_block_attr(parse_blocks($template->content), 'acf/agenda', 'displayStyle')
            : null;
        $style = $value === 'calendar' ? 'calendar' : 'cards';
    }

    return $style;
}

/**
 * "2027-03" from ?maand=, else the current month. Bounded so a crafted URL
 * can't send DateTime somewhere odd.
 */
function ownframework_agenda_calendar_month(?string $value): DateTimeImmutable
{
    $tz = wp_timezone();

    if (is_string($value) && preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value, $m) && (int) $m[1] >= 2000 && (int) $m[1] <= 2100) {
        return new DateTimeImmutable("{$m[1]}-{$m[2]}-01", $tz);
    }

    return new DateTimeImmutable(current_time('Y-m-01'), $tz);
}

/**
 * Archive URL for a month, keeping the active category/search filters — the
 * no-JS href of the navigation (the store intercepts the click).
 *
 * @param array{search: string, tax_terms: array<string, list<string>>} $parsed
 */
function ownframework_agenda_calendar_url(DateTimeImmutable $month, array $parsed): string
{
    $args = ['maand' => $month->format('Y-m')];
    foreach ($parsed['tax_terms'] as $taxonomy => $terms) {
        if ($terms) {
            $args[$taxonomy] = $terms;
        }
    }
    if ($parsed['search'] !== '') {
        $args['search'] = $parsed['search'];
    }

    $base = get_post_type_archive_link(OWNFRAMEWORK_AGENDA_POST_TYPE) ?: home_url('/');

    return $base . '?' . http_build_query($args);
}

/**
 * @param array{search: string, tax_terms: array<string, list<string>>} $parsed
 */
function ownframework_agenda_calendar_base_args(array $parsed): array
{
    $args = [
        'post_type' => OWNFRAMEWORK_AGENDA_POST_TYPE,
        'post_status' => 'publish',
        'no_found_rows' => true,
        'ignore_sticky_posts' => true,
    ];

    if ($parsed['search'] !== '') {
        $args['s'] = $parsed['search'];
    }
    $tax_query = ownframework_agenda_build_tax_query($parsed['tax_terms']);
    if ($tax_query) {
        $args['tax_query'] = $tax_query;
    }

    return $args;
}

/**
 * Every moment overlapping [$from, $to] (Ymd strings compare correctly as
 * numbers), sorted for display.
 *
 * @return list<array{id: int, title: string, url: string, start: string, end: string, all_day: bool, time: string, time_range: string, caption: string, terms: list<string>, excerpt: string}>
 */
function ownframework_agenda_calendar_events(string $from, string $to, array $parsed): array
{
    $query = new WP_Query(ownframework_agenda_calendar_base_args($parsed) + [
        'posts_per_page' => 500,
        'meta_key' => 'agenda_sort_start',
        'orderby' => 'meta_value',
        'order' => 'ASC',
        'meta_query' => [
            'relation' => 'AND',
            ['key' => 'agenda_sort_start', 'value' => $to, 'compare' => '<=', 'type' => 'NUMERIC'],
            ['key' => 'agenda_sort_end', 'value' => $from, 'compare' => '>=', 'type' => 'NUMERIC'],
        ],
    ]);

    $events = [];
    foreach ($query->posts as $post) {
        $id = (int) $post->ID;
        $start = (string) get_post_meta($id, 'agenda_sort_start', true);
        $end = (string) get_post_meta($id, 'agenda_sort_end', true) ?: $start;
        if (!preg_match('/^\d{8}$/', $start)) {
            continue;
        }

        $has_page = ownframework_agenda_has_page($id);
        $multi = (ownframework_get_field('event_type', $id) ?: 'single') === 'multi';
        $start_time = !$multi && !ownframework_get_field('all_day', $id) ? (string) ownframework_get_field('start_time', $id) : '';
        $end_time = $start_time !== '' ? (string) ownframework_get_field('end_time', $id) : '';
        $terms = get_the_terms($id, 'agenda-categorie');
        $terms = is_array($terms) ? $terms : [];
        // A moment takes its first category's colour; none = the block's
        // accent colour (CSS fallback when "color" is empty).
        $color = $terms ? ownframework_agenda_term_color($terms[0]) : '';
        $timestamp = (new DateTimeImmutable($start, wp_timezone()))->getTimestamp();
        $days = (int) (new DateTimeImmutable(max($start, $end)))->diff(new DateTimeImmutable($start))->days + 1;

        if ($days > 1) {
            $date_label = ownframework_agenda_format_date($id);
            /* translators: %d: number of days */
            $time_label = sprintf(_n('%d dag', '%d dagen', $days, 'own-framework'), $days);
        } else {
            $date_label = ucfirst(wp_date('l j F Y', $timestamp));
            if ($start_time !== '' && $end_time !== '') {
                /* translators: 1: start time, 2: end time */
                $time_label = sprintf(__('%1$s tot %2$s', 'own-framework'), substr($start_time, 0, 5), substr($end_time, 0, 5));
            } elseif ($start_time !== '') {
                /* translators: %s: start time */
                $time_label = sprintf(__('Vanaf %s', 'own-framework'), substr($start_time, 0, 5));
            } else {
                $time_label = __('Hele dag', 'own-framework');
            }
        }

        $events[] = [
            'id' => $id,
            'title' => get_the_title($id),
            'url' => $has_page ? (string) get_permalink($id) : '',
            'start' => $start,
            'end' => max($start, $end),
            'all_day' => $start_time === '',
            'time' => substr($start_time, 0, 5),
            'time_range' => $start_time !== '' ? substr($start_time, 0, 5) . ($end_time !== '' ? '–' . substr($end_time, 0, 5) : '') : '',
            'caption' => ownframework_agenda_format_date($id),
            'terms' => wp_list_pluck($terms, 'name'),
            'term_list' => array_map(fn (WP_Term $term): array => ['name' => $term->name, 'color' => ownframework_agenda_term_color($term)], $terms),
            'color' => $color,
            'color_text' => $color !== '' && function_exists('ownframework_color_is_light') && ownframework_color_is_light($color) ? '#111827' : '#ffffff',
            'date_label' => $date_label,
            'time_label' => $time_label,
            // Only for moments without a page: the text has nowhere else to go.
            // The window shows it for every moment; for one with a page it is
            // a teaser (its own excerpt when set), the page has the rest.
            // Never for a password-protected moment: this also goes out
            // through the public REST route.
            'excerpt' => post_password_required($post) ? '' : wp_trim_words(wp_strip_all_tags(strip_shortcodes($post->post_excerpt !== '' ? $post->post_excerpt : $post->post_content)), $has_page ? 25 : 40),
        ];
    }

    // All-day and multi-day first, then by time, then title — a day reads
    // "Kerstvakantie" before "14:00 Kerstconcert".
    usort($events, fn (array $a, array $b): int => [$a['start'], $a['all_day'] ? 0 : 1, $a['time'], $a['title']]
        <=> [$b['start'], $b['all_day'] ? 0 : 1, $b['time'], $b['title']]);

    return $events;
}

/**
 * Month grid data: weeks Monday–Sunday covering the month, each event cut
 * into one segment per week and given a lane (row) so overlapping moments
 * stack instead of colliding. Segments beyond the visible lanes are counted
 * per day ("+2 meer").
 *
 * @return list<array{days: list<array>, segments: list<array>}>
 */
function ownframework_agenda_calendar_weeks(DateTimeImmutable $month, array $events): array
{
    $last = $month->modify('last day of this month');
    $grid_start = $month->modify('-' . ((int) $month->format('N') - 1) . ' days');
    $grid_end = $last->modify('+' . (7 - (int) $last->format('N')) . ' days');
    $today = current_time('Ymd');

    $weeks = [];
    for ($week_start = $grid_start; $week_start <= $grid_end; $week_start = $week_start->modify('+7 days')) {
        $ws = $week_start->format('Ymd');
        $we = $week_start->modify('+6 days')->format('Ymd');

        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $day = $week_start->modify("+{$i} days");
            $days[] = [
                'date' => $day,
                'ymd' => $day->format('Ymd'),
                'outside' => $day->format('m') !== $month->format('m'),
                'today' => $day->format('Ymd') === $today,
                'weekend' => $i >= 5,
                'hidden' => 0,
                'events' => [],
            ];
        }

        $segments = [];
        foreach ($events as $event) {
            if ($event['end'] < $ws || $event['start'] > $we) {
                continue;
            }
            $seg_start = max($event['start'], $ws);
            $seg_end = min($event['end'], $we);
            $col = (int) (new DateTimeImmutable($seg_start))->diff(new DateTimeImmutable($ws))->days;
            $span = (int) (new DateTimeImmutable($seg_end))->diff(new DateTimeImmutable($seg_start))->days + 1;

            $segments[] = [
                'event' => $event,
                'col' => $col,
                'span' => $span,
                'before' => $event['start'] < $ws,
                'after' => $event['end'] > $we,
                // Only a span of days is a bar; single days stay light so
                // vacations and test weeks stand out in a busy month.
                'bar' => $event['start'] !== $event['end'],
            ];
            for ($d = $col; $d < $col + $span; $d++) {
                $days[$d]['events'][] = $event;
            }
        }

        // Spans of days first (longest first), so a vacation or test week
        // claims the top lanes and single days fill in around it; the sort is
        // stable, so same-day moments keep their time order.
        usort($segments, fn (array $a, array $b): int => [$a['bar'] ? 0 : 1, $a['col'], -$a['span']] <=> [$b['bar'] ? 0 : 1, $b['col'], -$b['span']]);

        // Per-day lane occupancy. A segment takes the lowest lane free on all
        // its days; when none of the visible lanes is, it is cut into pieces
        // per run of days that do have a free lane, and only the days without
        // one count towards "+n meer" — otherwise a test week starting on one
        // busy day would vanish from the whole week.
        $lanes = OWNFRAMEWORK_AGENDA_CALENDAR_LANES;
        $taken = array_fill(0, $lanes, array_fill(0, 7, false));
        $placed = [];
        foreach ($segments as $segment) {
            $first = $segment['col'];
            $last = $segment['col'] + $segment['span'] - 1;

            for ($lane = 0; $lane < $lanes; $lane++) {
                if (!in_array(true, array_slice($taken[$lane], $first, $segment['span']), true)) {
                    break;
                }
            }
            if ($lane < $lanes) {
                array_splice($taken[$lane], $first, $segment['span'], array_fill(0, $segment['span'], true));
                $placed[] = $segment + ['lane' => $lane];
                continue;
            }

            $d = $first;
            while ($d <= $last) {
                $lane = 0;
                while ($lane < $lanes && $taken[$lane][$d]) {
                    $lane++;
                }
                if ($lane === $lanes) {
                    $days[$d]['hidden']++;
                    $d++;
                    continue;
                }
                $run_start = $d;
                while ($d <= $last && !$taken[$lane][$d]) {
                    $taken[$lane][$d] = true;
                    $d++;
                }
                $placed[] = array_merge($segment, [
                    'col' => $run_start,
                    'span' => $d - $run_start,
                    'before' => $segment['before'] || $run_start > $first,
                    'after' => $segment['after'] || $d - 1 < $last,
                    'lane' => $lane,
                ]);
            }
        }
        $segments = $placed;

        $weeks[] = ['days' => $days, 'segments' => $segments];
    }

    return $weeks;
}

/**
 * The list view: every in-month day that has something, a multi-day moment
 * once, on its first day within the month.
 *
 * @return array<string, array{date: DateTimeImmutable, events: list<array>}>
 */
function ownframework_agenda_calendar_days(DateTimeImmutable $month, array $events): array
{
    $first = $month->format('Ymd');
    $days = [];

    foreach ($events as $event) {
        $key = max($event['start'], $first);
        $days[$key] ??= ['date' => new DateTimeImmutable($key, wp_timezone()), 'events' => []];
        $days[$key]['events'][] = $event;
    }
    ksort($days);

    return $days;
}

/**
 * The nearest month after (or else before) $month that has a moment, for the
 * empty state. Null when the agenda has nothing either way.
 */
function ownframework_agenda_calendar_nearest_month(DateTimeImmutable $month, array $parsed): ?DateTimeImmutable
{
    $after = $month->modify('last day of this month')->format('Ymd');
    $before = $month->format('Ymd');

    foreach ([['>', $after, 'ASC', 'agenda_sort_start'], ['<', $before, 'DESC', 'agenda_sort_end']] as [$compare, $value, $order, $key]) {
        $query = new WP_Query(ownframework_agenda_calendar_base_args($parsed) + [
            'posts_per_page' => 1,
            'fields' => 'ids',
            'meta_key' => $key,
            'orderby' => 'meta_value',
            'order' => $order,
            'meta_query' => [['key' => $key, 'value' => $value, 'compare' => $compare, 'type' => 'NUMERIC']],
        ]);
        if ($query->posts) {
            $ymd = (string) get_post_meta((int) $query->posts[0], $key, true);
            return new DateTimeImmutable(substr($ymd, 0, 4) . '-' . substr($ymd, 4, 2) . '-01', wp_timezone());
        }
    }

    return null;
}

/**
 * The categories shown this month, with their colours, in name order.
 *
 * @return array<string, string> name => colour
 */
function ownframework_agenda_calendar_legend(array $events): array
{
    $legend = [];
    foreach ($events as $event) {
        foreach ($event['term_list'] as $term) {
            $legend[$term['name']] ??= $term['color'];
        }
    }
    ksort($legend, SORT_NATURAL | SORT_FLAG_CASE);

    return $legend;
}

/**
 * @return array{html: string, nav_html: string, month: string, label: string, count: int}
 */
function ownframework_agenda_render_calendar(DateTimeImmutable $month, array $parsed): array
{
    $last = $month->modify('last day of this month');
    $grid_start = $month->modify('-' . ((int) $month->format('N') - 1) . ' days');
    $grid_end = $last->modify('+' . (7 - (int) $last->format('N')) . ' days');

    $events = ownframework_agenda_calendar_events($grid_start->format('Ymd'), $grid_end->format('Ymd'), $parsed);
    $in_month = array_values(array_filter(
        $events,
        fn (array $event): bool => $event['end'] >= $month->format('Ymd') && $event['start'] <= $last->format('Ymd')
    ));

    // In the list, a period that began before this month is shown apart
    // ("Loopt nog") instead of on the 1st, where it would look as if it
    // starts then. The grid draws it as a bar from the first column anyway.
    $first = $month->format('Ymd');
    $ongoing = array_values(array_filter($in_month, fn (array $event): bool => $event['start'] < $first));
    $starting = array_values(array_filter($in_month, fn (array $event): bool => $event['start'] >= $first));

    $label = ucfirst(wp_date('F Y', $month->getTimestamp()));
    $args = [
        'month' => $month,
        'label' => $label,
        'parsed' => $parsed,
        'weeks' => $in_month ? ownframework_agenda_calendar_weeks($month, $events) : [],
        'days' => ownframework_agenda_calendar_days($month, $starting),
        'ongoing' => $ongoing,
        'nearest' => $in_month ? null : ownframework_agenda_calendar_nearest_month($month, $parsed),
        'legend' => ownframework_agenda_calendar_legend($in_month),
    ];

    ob_start();
    get_template_part('blocks/agenda/parts/calendar', null, $args + ['part' => 'nav']);
    $nav = ob_get_clean();

    ob_start();
    get_template_part('blocks/agenda/parts/calendar', null, $args + ['part' => 'body']);
    $html = ob_get_clean();

    return ['html' => $html, 'nav_html' => $nav, 'month' => $month->format('Y-m'), 'label' => $label, 'count' => count($in_month)];
}

add_action('rest_api_init', function (): void {
    register_rest_route('own-agenda/v1', '/calendar', [
        'methods' => WP_REST_Server::READABLE,
        'callback' => function (WP_REST_Request $request): WP_REST_Response {
            $parsed = ownframework_agenda_parse_params($request->get_params());
            $rendered = ownframework_agenda_render_calendar(ownframework_agenda_calendar_month($request->get_param('maand')), $parsed);

            return new WP_REST_Response(['success' => true] + $rendered);
        },
        'permission_callback' => 'ownframework_agenda_rest_available',
        'args' => [
            'maand' => ['type' => 'string'],
            'search' => ['type' => 'string'],
        ],
    ]);
});
