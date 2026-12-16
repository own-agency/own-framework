<?php
defined('ABSPATH') || exit();

/**
 * acf/agenda's calendar style (hooks/calendar.php builds the data). Two parts,
 * because the store replaces them separately: 'nav' (month title and
 * navigation) and 'body' (month grid + day list + legend, or the empty state).
 *
 * No Alpine in here — this HTML also arrives through REST and innerHTML.
 * Every moment in the grid opens a native popover (popover / popovertarget:
 * top layer, Escape and light dismiss for free) that src/js/scripts/
 * agenda-calendar.js anchors next to the item, Outlook-style; without that
 * script it simply opens centred. The grid is hidden below md and when
 * "Lijst" is chosen; the list is the accessible reading order.
 *
 * Colours: each moment carries its category colour as --own-cal-ev (and the
 * text colour for on top of it as --own-cal-ev-text); without a category the
 * CSS falls back to the block's accent colour.
 *
 * $args: month (DateTimeImmutable), label, parsed, weeks, days (moments by
 * start day, from this month on), ongoing (began before this month), nearest,
 * legend, part.
 */

/** @var DateTimeImmutable $month */
$month = $args['month'];
$label = (string) $args['label'];
$parsed = $args['parsed'];
$lanes = OWNFRAMEWORK_AGENDA_CALENDAR_LANES;

if (($args['part'] ?? '') === 'nav') :
    $prev = $month->modify('-1 month');
    $next = $month->modify('+1 month');
    $current = new DateTimeImmutable(current_time('Y-m-01'), wp_timezone());
    ?>
    <div class="own-agenda-cal__nav flex items-center gap-2">
        <a href="<?= esc_url(ownframework_agenda_calendar_url($prev, $parsed)); ?>" data-own-agenda-month="<?= esc_attr($prev->format('Y-m')); ?>" class="own-agenda-page-btn own-agenda-surface inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-white text-gray-900">
            <span class="sr-only"><?php esc_html_e('Vorige maand', 'own-framework'); ?></span>
            <?= ownframework_get_icon('chevron-right', 'w-4 h-4 rotate-180'); ?>
        </a>
        <a href="<?= esc_url(ownframework_agenda_calendar_url($next, $parsed)); ?>" data-own-agenda-month="<?= esc_attr($next->format('Y-m')); ?>" class="own-agenda-page-btn own-agenda-surface inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-white text-gray-900">
            <span class="sr-only"><?php esc_html_e('Volgende maand', 'own-framework'); ?></span>
            <?= ownframework_get_icon('chevron-right', 'w-4 h-4'); ?>
        </a>
        <h2 class="own-agenda-cal__title" aria-live="polite"><?= esc_html($label); ?></h2>
        <?php // Also in the current month: in the list it scrolls to today (src/js/scripts/agenda-filter.js). ?>
        <a href="<?= esc_url(ownframework_agenda_calendar_url($current, $parsed)); ?>" data-own-agenda-month="<?= esc_attr($current->format('Y-m')); ?>" data-own-agenda-today-link class="own-agenda-cal__today<?= $month->format('Y-m') === $current->format('Y-m') ? ' is-current' : ''; ?>"><?php esc_html_e('Vandaag', 'own-framework'); ?></a>
    </div>
    <?php
    return;
endif;

$weeks = $args['weeks'];
$days = $args['days'];
$ongoing = $args['ongoing'] ?? [];

if (!$days && !$ongoing) :
    $filtered = !empty(array_filter($parsed['tax_terms'])) || $parsed['search'] !== '';
    /** @var DateTimeImmutable|null $nearest */
    $nearest = $args['nearest'];
    $empty = [
        /* translators: %s: month and year */
        'title' => sprintf(__('Geen momenten in %s', 'own-framework'), wp_date('F Y', $month->getTimestamp())),
        'text' => $filtered
            ? __('Er zijn deze maand geen momenten die bij je filters passen.', 'own-framework')
            : __('Deze maand staat er niets in de agenda.', 'own-framework'),
    ];
    if ($nearest) {
        $empty['action'] = [
            /* translators: %s: month and year */
            'label' => sprintf(__('Naar %s', 'own-framework'), wp_date('F Y', $nearest->getTimestamp())),
            'url' => ownframework_agenda_calendar_url($nearest, $parsed),
        ];
    } elseif ($filtered) {
        $empty['action'] = [
            'label' => __('Filters wissen', 'own-framework'),
            'alpine' => '$store.agendaFilters.searchQuery = \'\'; $store.agendaFilters.clearTaxonomyFilters()',
        ];
    }
    get_template_part('template-parts/components/empty-state', null, $empty);
    return;
endif;

/**
 * Inline custom properties carrying a moment's colour ('' = accent fallback).
 */
$color_style = function (array $event): string {
    return $event['color'] !== ''
        ? '--own-cal-ev:' . $event['color'] . ';--own-cal-ev-text:' . $event['color_text']
        : '';
};

/**
 * "Hele dag", "14:00–15:30 uur" or the full range for a multi-day moment.
 */
$meta_line = function (array $event): string {
    if ($event['start'] !== $event['end']) {
        return $event['caption'];
    }
    return $event['time_range'] !== '' ? $event['time_range'] . ' ' . __('uur', 'own-framework') : __('Hele dag', 'own-framework');
};

$uid = wp_unique_id('own-agenda-cal-');
$popover_events = [];
?>
<div class="own-agenda-cal__grid">
    <div class="own-agenda-cal__weekdays" aria-hidden="true">
        <?php foreach ($weeks[0]['days'] as $day) : ?>
            <span><?= esc_html(wp_date('D', $day['date']->getTimestamp())); ?></span>
        <?php endforeach; ?>
    </div>

    <?php foreach ($weeks as $week) : ?>
        <div class="own-agenda-cal__week">
            <?php foreach ($week['days'] as $index => $day) :
                $classes = ['own-agenda-cal__day'];
                $day['outside'] && $classes[] = 'is-outside';
                $day['today'] && $classes[] = 'is-today';
                $day['weekend'] && $classes[] = 'is-weekend';
                $timestamp = $day['date']->getTimestamp();
                foreach ($day['events'] as $event) {
                    $popover_events[$event['id']] = $event;
                }
                ?>
                <div class="<?= esc_attr(implode(' ', $classes)); ?>" style="grid-column:<?= $index + 1; ?>">
                    <span class="own-agenda-cal__daynum"<?= $day['today'] ? ' aria-current="date"' : ''; ?>>
                        <?= esc_html($day['date']->format('j') === '1' ? wp_date('j M', $timestamp) : $day['date']->format('j')); ?>
                    </span>
                </div>
            <?php endforeach; ?>

            <?php foreach ($week['segments'] as $segment) :
                if ($segment['lane'] >= $lanes) {
                    continue;
                }
                $event = $segment['event'];
                $classes = ['own-agenda-cal__event', $segment['bar'] ? 'own-agenda-cal__event--bar' : 'own-agenda-cal__event--day'];
                $segment['before'] && $classes[] = 'is-before';
                $segment['after'] && $classes[] = 'is-after';
                $style = sprintf('grid-column:%d / span %d;grid-row:%d;', $segment['col'] + 1, $segment['span'], $segment['lane'] + 2) . $color_style($event);
                ?>
                <button type="button" popovertarget="<?= esc_attr("{$uid}-e{$event['id']}"); ?>" class="<?= esc_attr(implode(' ', $classes)); ?>" style="<?= esc_attr($style); ?>" title="<?= esc_attr($event['title']); ?>">
                    <?php if (!$segment['bar'] && $event['time'] !== '') : ?>
                        <span class="own-agenda-cal__time"><?= esc_html($event['time']); ?></span>
                    <?php endif; ?>
                    <span class="own-agenda-cal__event-title"><?= esc_html($event['title']); ?></span>
                    <span class="sr-only">, <?= esc_html($event['caption']); ?></span>
                </button>
            <?php endforeach; ?>

            <?php foreach ($week['days'] as $index => $day) :
                if (!$day['hidden']) {
                    continue;
                }
                $day_id = "{$uid}-d{$day['ymd']}";
                ?>
                <button type="button" popovertarget="<?= esc_attr($day_id); ?>" class="own-agenda-cal__more" style="grid-column:<?= $index + 1; ?>;grid-row:<?= $lanes + 2; ?>">
                    <?= esc_html(sprintf(
                        /* translators: %d: number of hidden moments */
                        __('+%d meer', 'own-framework'),
                        $day['hidden']
                    )); ?>
                </button>
                <div id="<?= esc_attr($day_id); ?>" popover class="own-agenda-cal-popover not-prose" role="dialog" aria-labelledby="<?= esc_attr($day_id); ?>-t">
                    <div class="own-agenda-cal-popover__inner">
                    <div class="own-agenda-cal-popover__head">
                        <p id="<?= esc_attr($day_id); ?>-t" class="own-agenda-cal-popover__title"><?= esc_html(ucfirst(wp_date('l j F', $day['date']->getTimestamp()))); ?></p>
                        <button type="button" popovertarget="<?= esc_attr($day_id); ?>" popovertargetaction="hide" class="own-agenda-cal-popover__close">
                            <span class="sr-only"><?php esc_html_e('Sluiten', 'own-framework'); ?></span>
                            <?= ownframework_get_icon('close', 'w-5 h-5'); ?>
                        </button>
                    </div>
                    <ul class="own-agenda-cal-popover__list">
                        <?php foreach ($day['events'] as $event) : ?>
                            <li>
                                <button type="button" popovertarget="<?= esc_attr("{$uid}-e{$event['id']}"); ?>" class="own-agenda-cal-popover__entry" style="<?= esc_attr($color_style($event)); ?>">
                                    <span class="own-agenda-cal-popover__entry-title"><?= esc_html($event['title']); ?></span>
                                    <span class="own-agenda-cal-popover__entry-meta"><?= esc_html($meta_line($event)); ?></span>
                                </button>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>

    <?php foreach ($popover_events as $event) :
        $pop_id = "{$uid}-e{$event['id']}";
        ?>
        <div id="<?= esc_attr($pop_id); ?>" popover class="own-agenda-cal-popover not-prose" role="dialog" aria-labelledby="<?= esc_attr($pop_id); ?>-t" style="<?= esc_attr($color_style($event)); ?>">
            <div class="own-agenda-cal-popover__inner">
            <div class="own-agenda-cal-popover__head">
                <span class="own-agenda-cal-popover__swatch" aria-hidden="true"></span>
                <p id="<?= esc_attr($pop_id); ?>-t" class="own-agenda-cal-popover__title"><?= esc_html($event['title']); ?></p>
                <button type="button" popovertarget="<?= esc_attr($pop_id); ?>" popovertargetaction="hide" class="own-agenda-cal-popover__close">
                    <span class="sr-only"><?php esc_html_e('Sluiten', 'own-framework'); ?></span>
                    <?= ownframework_get_icon('close', 'w-5 h-5'); ?>
                </button>
            </div>

            <div class="own-agenda-cal-popover__row">
                <?= ownframework_get_icon('clock', 'own-agenda-cal-popover__icon'); ?>
                <div>
                    <p class="own-agenda-cal-popover__strong"><?= esc_html($event['date_label']); ?></p>
                    <p class="own-agenda-cal-popover__meta"><?= esc_html($event['time_label']); ?></p>
                </div>
            </div>

            <?php if ($event['term_list']) : ?>
                <div class="own-agenda-cal-popover__row">
                    <?= ownframework_get_icon('tag', 'own-agenda-cal-popover__icon'); ?>
                    <div class="flex flex-wrap gap-x-3 gap-y-1">
                        <?php foreach ($event['term_list'] as $term) : ?>
                            <span class="own-agenda-cal__legend-item" style="<?= esc_attr('--own-cal-ev:' . $term['color']); ?>"><?= esc_html($term['name']); ?></span>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($event['excerpt'] !== '') : ?>
                <div class="own-agenda-cal-popover__row">
                    <?= ownframework_get_icon('text', 'own-agenda-cal-popover__icon'); ?>
                    <p class="own-agenda-cal-popover__text"><?= esc_html($event['excerpt']); ?></p>
                </div>
            <?php endif; ?>

            <?php if ($event['url'] !== '') : ?>
                <div class="own-agenda-cal-popover__actions">
                    <a href="<?= esc_url($event['url']); ?>" class="own-agenda-cal-popover__link">
                        <?php esc_html_e('Moment bekijken', 'own-framework'); ?>
                        <?= ownframework_get_icon('arrow-right', 'w-4 h-4'); ?>
                    </a>
                </div>
            <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php
/**
 * One moment in the list (also used by the "Loopt nog" block).
 */
$list_item = function (array $event) use ($color_style, $meta_line): void {
    $tag = $event['url'] !== '' ? 'a' : 'div';
    $style = $color_style($event);
    ?>
                        <li>
                            <<?= $tag; ?> class="own-agenda-cal__item own-agenda-surface<?= $tag === 'a' ? ' is-link' : ''; ?>"<?= $tag === 'a' ? ' href="' . esc_url($event['url']) . '"' : ''; ?><?= $style !== '' ? ' style="' . esc_attr($style) . '"' : ''; ?>>
                                <div class="min-w-0 flex-1">
                                    <p class="own-agenda-cal__item-title"><?= esc_html($event['title']); ?></p>
                                    <p class="own-agenda-cal__item-meta"><?= esc_html($meta_line($event)); ?></p>
                                    <?php if ($event['excerpt'] !== '') : ?>
                                        <p class="own-agenda-cal__item-text"><?= esc_html($event['excerpt']); ?></p>
                                    <?php endif; ?>
                                    <?php if ($event['term_list']) : ?>
                                        <div class="mt-2 flex flex-wrap gap-x-3 gap-y-1">
                                            <?php foreach ($event['term_list'] as $term) : ?>
                                                <span class="own-agenda-cal__legend-item" style="<?= esc_attr('--own-cal-ev:' . $term['color']); ?>"><?= esc_html($term['name']); ?></span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <?php if ($tag === 'a') : ?>
                                    <span class="own-agenda-cal__item-arrow" aria-hidden="true"><?= ownframework_get_icon('chevron-right', 'w-4 h-4'); ?></span>
                                <?php endif; ?>
                            </<?= $tag; ?>>
                        </li>
    <?php
};

$today = current_time('Ymd');
$today_anchor_set = false;
?>

<ol class="own-agenda-cal__list">
    <?php if ($ongoing) : ?>
        <li class="own-agenda-cal__list-ongoing">
            <p class="own-agenda-cal__list-ongoing-label"><?php esc_html_e('Loopt nog', 'own-framework'); ?></p>
            <ul class="own-agenda-cal__list-items">
                <?php foreach ($ongoing as $event) {
                    $list_item($event);
                } ?>
            </ul>
        </li>
    <?php endif; ?>
    <?php foreach ($days as $ymd => $day) :
        $timestamp = $day['date']->getTimestamp();
        // Ymd array keys come back as ints, so compare as strings.
        $is_today = (string) $ymd === $today;
        // "Vandaag" scrolls here: today, or the first day after it that has
        // something (only within the current month).
        $is_anchor = !$today_anchor_set && (string) $ymd >= $today && $month->format('Ym') === substr($today, 0, 6);
        $today_anchor_set = $today_anchor_set || $is_anchor;
        ?>
        <li class="own-agenda-cal__list-day<?= $is_today ? ' is-today' : ''; ?>"<?= $is_anchor ? ' data-own-agenda-today' : ''; ?>>
            <div class="own-agenda-cal__list-date" aria-hidden="true">
                <span class="own-agenda-cal__list-weekday"><?= esc_html(wp_date('D', $timestamp)); ?></span>
                <span class="own-agenda-cal__list-daynum"><?= esc_html($day['date']->format('j')); ?></span>
                <span class="own-agenda-cal__list-month"><?= esc_html(wp_date('M', $timestamp)); ?></span>
            </div>
            <div class="min-w-0 flex-1">
                <p class="sr-only"><?= esc_html(wp_date('l j F', $timestamp)); ?></p>
                <ul class="own-agenda-cal__list-items">
                    <?php foreach ($day['events'] as $event) {
                        $list_item($event);
                    } ?>
                </ul>
            </div>
        </li>
    <?php endforeach; ?>
</ol>

<?php
// A long month in the list: the next/previous month without scrolling back
// up. Same data-own-agenda-month links as the nav, so the store handles them.
$prev = $month->modify('-1 month');
$next = $month->modify('+1 month');
?>
<nav class="own-agenda-cal__list-nav" aria-label="<?php esc_attr_e('Andere maand', 'own-framework'); ?>">
    <a href="<?= esc_url(ownframework_agenda_calendar_url($prev, $parsed)); ?>" data-own-agenda-month="<?= esc_attr($prev->format('Y-m')); ?>" class="own-agenda-cal__list-nav-link">
        <?= ownframework_get_icon('chevron-right', 'w-4 h-4 rotate-180'); ?>
        <span><?= esc_html(ucfirst(wp_date('F Y', $prev->getTimestamp()))); ?></span>
    </a>
    <a href="<?= esc_url(ownframework_agenda_calendar_url($next, $parsed)); ?>" data-own-agenda-month="<?= esc_attr($next->format('Y-m')); ?>" class="own-agenda-cal__list-nav-link">
        <span><?= esc_html(ucfirst(wp_date('F Y', $next->getTimestamp()))); ?></span>
        <?= ownframework_get_icon('chevron-right', 'w-4 h-4'); ?>
    </a>
</nav>

<?php if ($args['legend']) : ?>
    <ul class="own-agenda-cal__legend" aria-label="<?php esc_attr_e('Kleuren per categorie', 'own-framework'); ?>">
        <?php foreach ($args['legend'] as $name => $color) : ?>
            <li class="own-agenda-cal__legend-item" style="<?= esc_attr('--own-cal-ev:' . $color); ?>"><?= esc_html($name); ?></li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
