<?php
defined('ABSPATH') || exit();

/**
 * The feed: fetch the school's calendar link every hour and keep the agenda
 * in step with it.
 *
 * Safety, in order:
 *   - one run at a time (lock), the URL only through wp_safe_remote_get()
 *   - a failed fetch, a non-calendar answer, an empty calendar or one with
 *     less than half the events of the last good run → stop, change nothing
 *   - removal only for moments that came from the feed, never when locked,
 *     with signup or with a reminder, never for a moment already in the past,
 *     and only to the trash
 *
 * Cron: one event per site (ownframework_agenda_sync), only while "Agenda-
 * koppeling" is on and a feed URL is set. Scheduled and removed when either
 * changes; admin_init repairs it if it went missing. A server cron can run
 * `wp own-agenda sync` instead (see own-event-reminders' README for the same
 * DISABLE_WP_CRON setup).
 */

const OWNFRAMEWORK_AGENDA_SYNC_HOOK = 'ownframework_agenda_sync';
const OWNFRAMEWORK_AGENDA_SYNC_LOG = 'ownframework_agenda_sync_log';
const OWNFRAMEWORK_AGENDA_SYNC_LAST_COUNT = 'ownframework_agenda_sync_last_count';
const OWNFRAMEWORK_AGENDA_SYNC_MAX_BYTES = 5 * MB_IN_BYTES;

add_action(OWNFRAMEWORK_AGENDA_SYNC_HOOK, function (): void {
    if (ownframework_agenda_feature_enabled('sync')) {
        ownframework_agenda_run_sync();
    }
});

function ownframework_agenda_sync_should_be_scheduled(): bool
{
    return ownframework_agenda_feature_enabled('sync') && ownframework_agenda_sync_settings()['feed_url'] !== '';
}

function ownframework_agenda_sync_reschedule(): void
{
    $next = wp_next_scheduled(OWNFRAMEWORK_AGENDA_SYNC_HOOK);

    if (ownframework_agenda_sync_should_be_scheduled()) {
        if (!$next) {
            wp_schedule_event(time() + MINUTE_IN_SECONDS, 'hourly', OWNFRAMEWORK_AGENDA_SYNC_HOOK);
        }
    } elseif ($next) {
        wp_clear_scheduled_hook(OWNFRAMEWORK_AGENDA_SYNC_HOOK);
    }
}

// The developer page saves inside switch_to_blog(), so this lands on the right site.
add_action('ownframework_agenda_features_saved', 'ownframework_agenda_sync_reschedule');
add_action('ownframework_agenda_settings_saved', 'ownframework_agenda_sync_reschedule');
add_action('admin_init', function (): void {
    // Only touches the cron option when something is actually off.
    if ((bool) wp_next_scheduled(OWNFRAMEWORK_AGENDA_SYNC_HOOK) !== ownframework_agenda_sync_should_be_scheduled()) {
        ownframework_agenda_sync_reschedule();
    }
});

/**
 * @param bool $force Past the "less than half" check, for when the school really did empty its calendar.
 * @return array{ok: bool, message: string, counts: array<string, int>, removed: int, kept: int, dry_run: bool, force: bool}
 */
function ownframework_agenda_run_sync(bool $dry_run = false, bool $force = false): array
{
    $result = ['ok' => false, 'message' => '', 'counts' => [], 'removed' => 0, 'kept' => 0, 'dry_run' => $dry_run, 'force' => $force];

    if (get_transient('own_agenda_sync_lock')) {
        $result['message'] = __('Er loopt al een synchronisatie.', 'own-framework');
        return $result;
    }
    set_transient('own_agenda_sync_lock', 1, 10 * MINUTE_IN_SECONDS);

    try {
        $result = ownframework_agenda_sync_inner($result);
    } finally {
        delete_transient('own_agenda_sync_lock');
    }

    if (!$dry_run) {
        ownframework_agenda_sync_log($result);
    }

    return $result;
}

function ownframework_agenda_sync_inner(array $result): array
{
    $url = ownframework_agenda_sync_settings()['feed_url'];
    if ($url === '') {
        $result['message'] = __('Er is geen agendalink ingesteld.', 'own-framework');
        return $result;
    }
    // webcal:// is the same feed over http(s); Outlook and Google both hand these out.
    $url = preg_replace('#^webcal://#i', 'https://', $url);

    $response = wp_safe_remote_get($url, [
        'timeout' => 20,
        'redirection' => 3,
        'limit_response_size' => OWNFRAMEWORK_AGENDA_SYNC_MAX_BYTES,
        'user-agent' => 'OWN Framework agenda-koppeling',
    ]);

    if (is_wp_error($response)) {
        $result['message'] = sprintf(
            /* translators: %s: error message */
            __('De agenda kon niet worden opgehaald: %s', 'own-framework'),
            $response->get_error_message()
        );
        return $result;
    }

    $code = (int) wp_remote_retrieve_response_code($response);
    $body = (string) wp_remote_retrieve_body($response);

    if ($code !== 200) {
        $result['message'] = sprintf(
            /* translators: %d: HTTP status code */
            __('De agenda gaf een foutcode terug (%d). Er is niets gewijzigd.', 'own-framework'),
            $code
        );
        return $result;
    }
    if (strpos($body, 'BEGIN:VCALENDAR') === false) {
        $result['message'] = __('De link geeft geen agenda terug. Er is niets gewijzigd.', 'own-framework');
        return $result;
    }

    $prepared = ownframework_agenda_prepare($body);
    $total = count($prepared['items']);
    $previous = (int) get_option(OWNFRAMEWORK_AGENDA_SYNC_LAST_COUNT, 0);

    if ($total === 0) {
        $result['message'] = __('De agenda is leeg. Uit voorzorg is er niets gewijzigd.', 'own-framework');
        return $result;
    }
    if ($previous >= 10 && $total < $previous / 2 && !$result['force']) {
        $result['message'] = sprintf(
            /* translators: 1: events now, 2: events last time */
            __('De agenda heeft nu %1$d momenten, de vorige keer %2$d. Uit voorzorg is er niets gewijzigd. Klopt dit, voer dan wp own-agenda sync --force uit of vraag het je websitebeheerder.', 'own-framework'),
            $total,
            $previous
        );
        return $result;
    }

    $removals = ownframework_agenda_sync_removals($prepared['items']);

    if ($result['dry_run']) {
        $result['counts'] = array_count_values(array_column($prepared['items'], 'action'));
        $result['removed'] = count($removals['remove']);
        $result['kept'] = count($removals['keep']);
        $result['ok'] = true;
        $result['message'] = __('Dry run: niets opgeslagen.', 'own-framework');
        return $result;
    }

    $result['counts'] = ownframework_agenda_apply_all($prepared['items'], 'ics-feed');
    foreach ($removals['remove'] as $post_id) {
        if (wp_trash_post($post_id)) {
            $result['removed']++;
        }
    }
    $result['kept'] = count($removals['keep']);

    update_option(OWNFRAMEWORK_AGENDA_SYNC_LAST_COUNT, $total, false);
    $result['ok'] = true;
    $result['message'] = $prepared['skipped']
        ? sprintf(
            /* translators: %d: number of skipped events */
            _n('%d item overgeslagen (bijvoorbeeld een herhalende afspraak).', '%d items overgeslagen (bijvoorbeeld herhalende afspraken).', count($prepared['skipped']), 'own-framework'),
            count($prepared['skipped'])
        )
        : '';

    return $result;
}

/**
 * Feed moments that are no longer in the feed.
 *
 * @return array{remove: list<int>, keep: list<int>} keep = gone from the feed but protected.
 */
function ownframework_agenda_sync_removals(array $items): array
{
    $in_feed = array_flip(array_column($items, 'uid'));
    $today = current_time('Ymd');
    $remove = [];
    $keep = [];

    foreach (ownframework_agenda_uid_map() as $uid => $existing) {
        if ($existing['source'] !== 'ics-feed' || $existing['status'] !== 'publish' || isset($in_feed[$uid])) {
            continue;
        }

        $past = (string) get_post_meta($existing['id'], 'agenda_sort_end', true) < $today;
        if ($existing['locked'] || $existing['signup'] || $existing['reminder'] || $past) {
            // A past moment drops out of most feeds once the period rolls
            // over; it stays on the site under "Afgelopen".
            if (!$past) {
                $keep[] = $existing['id'];
            }
            continue;
        }

        $remove[] = $existing['id'];
    }

    return ['remove' => $remove, 'keep' => $keep];
}

function ownframework_agenda_sync_log(array $result): void
{
    $log = (array) get_option(OWNFRAMEWORK_AGENDA_SYNC_LOG, []);
    array_unshift($log, [
        'time' => time(),
        'ok' => $result['ok'],
        'message' => $result['message'],
        'counts' => $result['counts'],
        'removed' => $result['removed'],
        'kept' => $result['kept'],
    ]);
    update_option(OWNFRAMEWORK_AGENDA_SYNC_LOG, array_slice($log, 0, 20), false);
}

/**
 * @return array{time: int, ok: bool}|null The last run that worked.
 */
function ownframework_agenda_sync_last_success(): ?array
{
    foreach ((array) get_option(OWNFRAMEWORK_AGENDA_SYNC_LOG, []) as $entry) {
        if (!empty($entry['ok'])) {
            return $entry;
        }
    }

    return null;
}

/* ------------------------------------------------------------------ admin */

add_action('admin_post_own_agenda_sync_now', function (): void {
    if (!ownframework_agenda_feature_enabled('sync') || !current_user_can('manage_options')) {
        wp_die(esc_html__('Je hebt geen toegang tot deze pagina.', 'own-framework'), 403);
    }
    check_admin_referer('own_agenda_sync_now');

    ownframework_agenda_run_sync();

    wp_safe_redirect(ownframework_agenda_admin_url(['synced' => 1]));
    exit();
});

add_action('ownframework_agenda_settings_fields', function (array $settings): void {
    if (!ownframework_agenda_feature_enabled('sync')) {
        return;
    }
    ?>
    <h3><?php esc_html_e('Agendalink', 'own-framework'); ?></h3>
    <p class="own-agenda-import__muted"><?php esc_html_e('De ICS-link van de publieke agenda (Outlook: Agenda publiceren; Google: geheim adres in iCal-indeling). Behandel deze link als een wachtwoord.', 'own-framework'); ?></p>
    <input type="url" name="feed_url" class="large-text code" value="<?= esc_attr($settings['feed_url']); ?>" placeholder="https://outlook.office365.com/owa/calendar/…/calendar.ics" />
    <?php
});

add_action('ownframework_agenda_admin_page_top', function (): void {
    if (!ownframework_agenda_feature_enabled('sync')) {
        return;
    }

    $settings = ownframework_agenda_sync_settings();
    $log = (array) get_option(OWNFRAMEWORK_AGENDA_SYNC_LOG, []);
    $next = wp_next_scheduled(OWNFRAMEWORK_AGENDA_SYNC_HOOK);
    $last_ok = ownframework_agenda_sync_last_success();
    ?>
    <div class="card">
        <h2><?php esc_html_e('Koppeling', 'own-framework'); ?></h2>
        <?php if ($settings['feed_url'] === '') : ?>
            <p><?php esc_html_e('Nog geen agendalink ingesteld. Een beheerder vult die in onder Instellingen hieronder.', 'own-framework'); ?></p>
        <?php else : ?>
            <p>
                <?= esc_html($last_ok
                    ? sprintf(
                        /* translators: %s: date and time */
                        __('Laatst gelukt: %s.', 'own-framework'),
                        wp_date('j F Y, H:i', $last_ok['time'])
                    )
                    : __('Nog niet gesynchroniseerd.', 'own-framework')); ?>
                <?php if ($next) : ?>
                    <?= esc_html(sprintf(
                        /* translators: %s: date and time */
                        __('Volgende keer: %s.', 'own-framework'),
                        wp_date('j F Y, H:i', $next)
                    )); ?>
                <?php endif; ?>
            </p>
            <?php if (current_user_can('manage_options')) : ?>
                <form method="post" action="<?= esc_url(admin_url('admin-post.php')); ?>">
                    <input type="hidden" name="action" value="own_agenda_sync_now" />
                    <?php wp_nonce_field('own_agenda_sync_now'); ?>
                    <?php submit_button(__('Nu synchroniseren', 'own-framework'), 'secondary', 'submit', false); ?>
                </form>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($log) : ?>
            <h3><?php esc_html_e('Laatste runs', 'own-framework'); ?></h3>
            <table class="widefat striped">
                <thead><tr>
                    <th><?php esc_html_e('Tijd', 'own-framework'); ?></th>
                    <th><?php esc_html_e('Resultaat', 'own-framework'); ?></th>
                </tr></thead>
                <tbody>
                    <?php foreach (array_slice($log, 0, 10) as $entry) : ?>
                        <tr>
                            <td><?= esc_html(wp_date('j M, H:i', (int) $entry['time'])); ?></td>
                            <td><?= esc_html(ownframework_agenda_sync_summary($entry)); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    <?php
});

function ownframework_agenda_sync_summary(array $entry): string
{
    if (empty($entry['ok'])) {
        return (string) $entry['message'];
    }

    $counts = (array) $entry['counts'];
    $parts = [sprintf(
        /* translators: 1: new, 2: updated, 3: unchanged */
        __('%1$d nieuw, %2$d bijgewerkt, %3$d ongewijzigd', 'own-framework'),
        (int) ($counts['create'] ?? 0),
        (int) ($counts['update'] ?? 0),
        (int) ($counts['unchanged'] ?? 0)
    )];
    if (!empty($entry['removed'])) {
        /* translators: %d: number of moments */
        $parts[] = sprintf(__('%d naar de prullenbak', 'own-framework'), (int) $entry['removed']);
    }
    if (!empty($entry['kept'])) {
        /* translators: %d: number of moments */
        $parts[] = sprintf(__('%d niet meer in de agenda maar bewaard (vergrendeld of met aanmelding)', 'own-framework'), (int) $entry['kept']);
    }

    return implode(', ', $parts) . '.' . ($entry['message'] !== '' ? ' ' . $entry['message'] : '');
}

add_action('admin_notices', function (): void {
    $screen = get_current_screen();
    if (!$screen || $screen->id !== 'agenda_page_' . OWNFRAMEWORK_AGENDA_IMPORT_PAGE || empty($_GET['synced'])) {
        return;
    }

    $entry = ((array) get_option(OWNFRAMEWORK_AGENDA_SYNC_LOG, []))[0] ?? null;
    if ($entry) {
        printf(
            '<div class="notice notice-%s"><p>%s</p></div>',
            !empty($entry['ok']) ? 'success' : 'error',
            esc_html(ownframework_agenda_sync_summary($entry))
        );
    }
});

/* ----------------------------------------------------------- site health */

add_filter('site_status_tests', function (array $tests): array {
    if (!ownframework_agenda_sync_should_be_scheduled()) {
        return $tests;
    }

    $tests['direct']['own_agenda_sync'] = [
        'label' => __('Agenda-koppeling', 'own-framework'),
        'test' => function (): array {
            $last_ok = ownframework_agenda_sync_last_success();
            $stale = !$last_ok || $last_ok['time'] < time() - DAY_IN_SECONDS;
            $last = ((array) get_option(OWNFRAMEWORK_AGENDA_SYNC_LOG, []))[0] ?? null;

            return [
                'label' => $stale
                    ? __('De agenda-koppeling is al meer dan een dag niet gelukt', 'own-framework')
                    : __('De agenda-koppeling werkt', 'own-framework'),
                'status' => $stale ? 'recommended' : 'good',
                'badge' => ['label' => __('Agenda', 'own-framework'), 'color' => $stale ? 'orange' : 'blue'],
                'description' => '<p>' . esc_html($last ? ownframework_agenda_sync_summary($last) : __('Nog niet gesynchroniseerd.', 'own-framework')) . '</p>',
                'actions' => sprintf('<a href="%s">%s</a>', esc_url(ownframework_agenda_admin_url()), esc_html__('Naar de koppeling', 'own-framework')),
                'test' => 'own_agenda_sync',
            ];
        },
    ];

    return $tests;
});
