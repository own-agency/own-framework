<?php
defined('ABSPATH') || exit();

/**
 * acf/agenda's calendar style (hooks/calendar.php builds the data). Two parts,
 * because the store replaces them separately: 'nav' (month title and
 * navigation) and 'body' (month grid + day list, or the empty state).
 *
 * No Alpine in here — this HTML also arrives through REST and innerHTML.
 * Moments without a page open a native popover (popover / popovertarget:
 * top layer, Escape and light dismiss for free); moments with a page link
 * straight to it. The grid is hidden below md and when "Lijst" is chosen;
 * the list is the accessible reading order, the grid repeats it visually.
 *
 * $args: month (DateTimeImmutable), label, parsed, weeks, days, nearest, part.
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
        <?php if ($month->format('Y-m') !== $current->format('Y-m')) : ?>
            <a href="<?= esc_url(ownframework_agenda_calendar_url($current, $parsed)); ?>" data-own-agenda-month="<?= esc_attr($current->format('Y-m')); ?>" class="own-agenda-cal__today"><?php esc_html_e('Vandaag', 'own-framework'); ?></a>
        <?php endif; ?>
    </div>
    <?php
    return;
endif;

$weeks = $args['weeks'];
$days = $args['days'];

if (!$days) :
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
 * "Hele dag", "14:00–15:30" or the full range for a multi-day moment.
 */
$meta_line = function (array $event): string {
    if ($event['start'] !== $event['end']) {
        return $event['caption'];
    }
    return $event['time_range'] !== '' ? $event['time_range'] . ' ' . __('uur', 'own-framework') : __('Hele dag', 'own-framework');
};

$popover_events = [];
$uid = wp_unique_id('own-agenda-cal-');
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
                $style = sprintf('grid-column:%d / span %d;grid-row:%d', $segment['col'] + 1, $segment['span'], $segment['lane'] + 2);
                $inner = (!$segment['bar'] && $event['time'] !== '' ? '<span class="own-agenda-cal__time">' . esc_html($event['time']) . '</span> ' : '')
                    . '<span class="own-agenda-cal__event-title">' . esc_html($event['title']) . '</span>'
                    . '<span class="sr-only">, ' . esc_html($event['caption']) . '</span>';
                if ($event['url'] !== '') :
                    $classes[] = 'is-link'; ?>
                    <a href="<?= esc_url($event['url']); ?>" class="<?= esc_attr(implode(' ', $classes)); ?>" style="<?= esc_attr($style); ?>" title="<?= esc_attr($event['title']); ?>"><?= $inner; ?></a>
                <?php else :
                    $popover_events[$event['id']] = $event; ?>
                    <button type="button" popovertarget="<?= esc_attr("{$uid}-e{$event['id']}"); ?>" class="<?= esc_attr(implode(' ', $classes)); ?>" style="<?= esc_attr($style); ?>" title="<?= esc_attr($event['title']); ?>"><?= $inner; ?></button>
                <?php endif;
            endforeach; ?>

            <?php foreach ($week['days'] as $index => $day) :
                if (!$day['hidden']) {
                    continue;
                } ?>
                <button type="button" popovertarget="<?= esc_attr("{$uid}-d{$day['ymd']}"); ?>" class="own-agenda-cal__more" style="grid-column:<?= $index + 1; ?>;grid-row:<?= $lanes + 2; ?>">
                    <?= esc_html(sprintf(
                        /* translators: %d: number of hidden moments */
                        __('+%d meer', 'own-framework'),
                        $day['hidden']
                    )); ?>
                </button>
                <div id="<?= esc_attr("{$uid}-d{$day['ymd']}"); ?>" popover class="own-agenda-cal-popover not-prose">
                    <div class="own-agenda-cal-popover__head">
                        <p class="own-agenda-cal-popover__title"><?= esc_html(ucfirst(wp_date('l j F', $day['date']->getTimestamp()))); ?></p>
                        <button type="button" popovertarget="<?= esc_attr("{$uid}-d{$day['ymd']}"); ?>" popovertargetaction="hide" class="own-agenda-cal-popover__close">
                            <span class="sr-only"><?php esc_html_e('Sluiten', 'own-framework'); ?></span>&times;
                        </button>
                    </div>
                    <ul class="own-agenda-cal-popover__list">
                        <?php foreach ($day['events'] as $event) : ?>
                            <li>
                                <?php if ($event['url'] !== '') : ?>
                                    <a href="<?= esc_url($event['url']); ?>" class="own-agenda-cal-popover__item-title is-link"><?= esc_html($event['title']); ?></a>
                                <?php else : ?>
                                    <span class="own-agenda-cal-popover__item-title"><?= esc_html($event['title']); ?></span>
                                <?php endif; ?>
                                <span class="own-agenda-cal-popover__meta"><?= esc_html($meta_line($event)); ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>

    <?php foreach ($popover_events as $event) : ?>
        <div id="<?= esc_attr("{$uid}-e{$event['id']}"); ?>" popover class="own-agenda-cal-popover not-prose">
            <div class="own-agenda-cal-popover__head">
                <p class="own-agenda-cal-popover__title"><?= esc_html($event['title']); ?></p>
                <button type="button" popovertarget="<?= esc_attr("{$uid}-e{$event['id']}"); ?>" popovertargetaction="hide" class="own-agenda-cal-popover__close">
                    <span class="sr-only"><?php esc_html_e('Sluiten', 'own-framework'); ?></span>&times;
                </button>
            </div>
            <p class="own-agenda-cal-popover__meta"><?= esc_html($event['caption']); ?></p>
            <?php if ($event['terms']) : ?>
                <div class="mt-3 flex flex-wrap gap-1.5">
                    <?php foreach ($event['terms'] as $term) : ?>
                        <span class="own-agenda-badge inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium"><?= esc_html($term); ?></span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php if ($event['excerpt'] !== '') : ?>
                <p class="own-agenda-cal-popover__text"><?= esc_html($event['excerpt']); ?></p>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>

<ol class="own-agenda-cal__list">
    <?php foreach ($days as $ymd => $day) :
        $timestamp = $day['date']->getTimestamp();
        $is_today = $ymd === current_time('Ymd');
        ?>
        <li class="own-agenda-cal__list-day<?= $is_today ? ' is-today' : ''; ?>">
            <div class="own-agenda-cal__list-date" aria-hidden="true">
                <span class="own-agenda-cal__list-weekday"><?= esc_html(wp_date('D', $timestamp)); ?></span>
                <span class="own-agenda-cal__list-daynum"><?= esc_html($day['date']->format('j')); ?></span>
                <span class="own-agenda-cal__list-month"><?= esc_html(wp_date('M', $timestamp)); ?></span>
            </div>
            <div class="min-w-0 flex-1">
                <p class="sr-only"><?= esc_html(wp_date('l j F', $timestamp)); ?></p>
                <ul class="own-agenda-cal__list-items">
                    <?php foreach ($day['events'] as $event) :
                        $tag = $event['url'] !== '' ? 'a' : 'div';
                        ?>
                        <li>
                            <<?= $tag; ?> class="own-agenda-cal__item own-agenda-surface<?= $tag === 'a' ? ' is-link' : ''; ?>"<?= $tag === 'a' ? ' href="' . esc_url($event['url']) . '"' : ''; ?>>
                                <div class="min-w-0 flex-1">
                                    <p class="own-agenda-cal__item-title"><?= esc_html($event['title']); ?></p>
                                    <p class="own-agenda-cal__item-meta"><?= esc_html($meta_line($event)); ?></p>
                                    <?php if ($event['excerpt'] !== '') : ?>
                                        <p class="own-agenda-cal__item-text"><?= esc_html($event['excerpt']); ?></p>
                                    <?php endif; ?>
                                    <?php if ($event['terms']) : ?>
                                        <div class="mt-2 flex flex-wrap gap-1.5">
                                            <?php foreach ($event['terms'] as $term) : ?>
                                                <span class="own-agenda-badge inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium"><?= esc_html($term); ?></span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <?php if ($tag === 'a') : ?>
                                    <span class="own-agenda-cal__item-arrow" aria-hidden="true"><?= ownframework_get_icon('chevron-right', 'w-4 h-4'); ?></span>
                                <?php endif; ?>
                            </<?= $tag; ?>>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </li>
    <?php endforeach; ?>
</ol>
