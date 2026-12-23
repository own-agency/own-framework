<?php
defined('ABSPATH') || exit();

/**
 * The feed: fetch the school's calendar link every hour and keep the agenda
 * in step with it.
 *
 * Safety, in order:
 *   - one run at a time (atomic lock), the URL only through wp_safe_remote_get()
 *   - a failed fetch, a non-calendar answer, a cut-off or oversized file, an
 *     empty calendar, more than OWNFRAMEWORK_AGENDA_MAX_EVENTS events or
 *     less than half the events of the last good run → stop, change nothing
 *   - titles with a "niet overnemen" word are left out, and taken away if
 *     they came in before (past ones too)
 *   - removal only for moments that came from the feed, never when locked,
 *     with signup or a reminder, never when an editor added to it (page on,
 *     own text), never for a moment already in the past, and only to the
 *     trash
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
const OWNFRAMEWORK_AGENDA_SYNC_LOCK = 'ownframework_agenda_sync_lock';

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

    global $wpdb;
    $lock = OWNFRAMEWORK_AGENDA_SYNC_LOCK;
    $now = time();
    // INSERT IGNORE is one statement that does nothing when the row exists, so
    // two runs starting together (cron + "Nu synchroniseren") can't both get
    // in. add_option() can't do this: it checks first and then upserts. Direct
    // SQL also keeps the object cache out of it. A lock older than 30 minutes
    // is from a run that died (fatal, timeout); the conditional UPDATE lets
    // only one waiting run take it over.
    $got = (int) $wpdb->query($wpdb->prepare(
        "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
        $lock,
        (string) $now
    ));
    if ($got !== 1) {
        $held = (string) $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $lock));
        $stale = $now - (int) $held >= 30 * MINUTE_IN_SECONDS;
        $got = $stale ? (int) $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
            (string) $now,
            $lock,
            $held
        )) : 0;
        if ($got !== 1) {
            $result['message'] = __('Er loopt al een synchronisatie.', 'own-framework');
            return $result;
        }
    }

    try {
        $result = ownframework_agenda_sync_inner($result);
    } finally {
        $wpdb->delete($wpdb->options, ['option_name' => $lock]);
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
    // limit_response_size cuts the body off silently and still answers 200.
    // A cut-off calendar would look like every event after the cut was
    // removed, so the sync would trash them: only a complete file counts.
    if (strlen($body) >= OWNFRAMEWORK_AGENDA_SYNC_MAX_BYTES || !preg_match('/END:VCALENDAR\s*$/', $body)) {
        $result['message'] = __('De agenda kwam onvolledig binnen (afgebroken of te groot). Uit voorzorg is er niets gewijzigd.', 'own-framework');
        return $result;
    }

    $prepared = ownframework_agenda_prepare($body);
    if (!empty($prepared['too_many'])) {
        $result['message'] = sprintf(
            /* translators: 1: events in the feed, 2: maximum */
            __('De agenda bevat %1$d momenten, meer dan de %2$d die een koppeling mag hebben. Uit voorzorg is er niets gewijzigd.', 'own-framework'),
            $prepared['too_many'],
            OWNFRAMEWORK_AGENDA_MAX_EVENTS
        );
        return $result;
    }

    // Internal appointments ("niet overnemen" words) never come in through
    // the feed; leaving them out of the items also makes the removal step
    // take away any that came in before.
    $skip_words = ownframework_agenda_skip_words(ownframework_agenda_sync_settings()['skip_words']);
    $excluded = [];
    if ($skip_words) {
        $prepared['items'] = array_values(array_filter($prepared['items'], function (array $item) use ($skip_words, &$excluded): bool {
            if (ownframework_agenda_title_has_skip_word($item['title'], $skip_words)) {
                $excluded[$item['uid']] = true;
                return false;
            }
            return true;
        }));
    }
    $total = count($prepared['items']) + count($excluded);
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

    // Still in the calendar, but not readable any more (now recurring or
    // incomplete): not the same as removed, so the moment stays as it is. Not
    // for "niet overnemen" titles, and not for cancelled ones.
    $unreadable = [];
    foreach ($prepared['skipped'] as $skip) {
        if (
            $skip['uid'] !== ''
            && in_array($skip['reason'], ['recurring', 'incomplete'], true)
            && !($skip_words && ownframework_agenda_title_has_skip_word($skip['summary'], $skip_words))
        ) {
            $unreadable[$skip['uid']] = true;
        }
    }

    $removals = ownframework_agenda_sync_removals($prepared['items'], $excluded, $unreadable);
    $held_message = '';
    if ($removals['held']) {
        $held_message = sprintf(
            /* translators: 1: number of moments, 2: their titles */
            _n(
                '%1$d moment is in de agenda nu herhalend of onvolledig en blijft op de site zoals het was: %2$s.',
                '%1$d momenten zijn in de agenda nu herhalend of onvolledig en blijven op de site zoals ze waren: %2$s.',
                count($removals['held']),
                'own-framework'
            ),
            count($removals['held']),
            implode(', ', array_map('get_the_title', array_slice($removals['held'], 0, 5)))
                . (count($removals['held']) > 5 ? ', …' : '')
        );
    }

    if ($result['dry_run']) {
        $result['counts'] = array_count_values(array_column($prepared['items'], 'action'));
        $result['removed'] = count($removals['remove']);
        $result['kept'] = count($removals['keep']);
        $result['ok'] = true;
        $result['message'] = trim(__('Dry run: niets opgeslagen.', 'own-framework') . ' ' . $held_message);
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
    $messages = [];
    if ($prepared['skipped']) {
        $messages[] = sprintf(
            /* translators: %d: number of skipped events */
            _n('%d item overgeslagen (bijvoorbeeld een herhalende afspraak).', '%d items overgeslagen (bijvoorbeeld herhalende afspraken).', count($prepared['skipped']), 'own-framework'),
            count($prepared['skipped'])
        );
    }
    if ($excluded) {
        $messages[] = sprintf(
            /* translators: %d: number of internal events */
            _n('%d intern moment niet overgenomen.', '%d interne momenten niet overgenomen.', count($excluded), 'own-framework'),
            count($excluded)
        );
    }
    if ($held_message !== '') {
        $messages[] = $held_message;
    }
    $result['message'] = implode(' ', $messages);

    return $result;
}

/**
 * Feed moments that are no longer in the feed.
 *
 * @param array<string, true> $excluded   UIDs left out as internal ("niet overnemen"): removed even when past.
 * @param array<string, true> $unreadable UIDs the feed still has but the parser skipped: never removed.
 * @return array{remove: list<int>, keep: list<int>, held: list<int>} keep = gone from the feed but protected; held = still in the feed but unreadable.
 */
function ownframework_agenda_sync_removals(array $items, array $excluded = [], array $unreadable = []): array
{
    $in_feed = array_flip(array_column($items, 'uid'));
    $today = current_time('Ymd');
    $remove = [];
    $keep = [];
    $held = [];

    foreach (ownframework_agenda_uid_map() as $uid => $existing) {
        if ($existing['source'] !== 'ics-feed' || $existing['status'] !== 'publish' || isset($in_feed[$uid])) {
            continue;
        }
        if (isset($unreadable[$uid])) {
            // Past ones stay without a mention, as before.
            if ((string) get_post_meta($existing['id'], 'agenda_sort_end', true) >= $today) {
                $held[] = $existing['id'];
            }
            continue;
        }

        // An internal moment shouldn't stay visible under "Afgelopen" either.
        $past = !isset($excluded[$uid]) && (string) get_post_meta($existing['id'], 'agenda_sort_end', true) < $today;
        // An editor added to it (switched its page on or wrote text): when a
        // school re-creates an event, its UID changes and the old one leaves
        // the feed — that work shouldn't vanish into the trash with it.
        $enriched = get_post_meta($existing['id'], 'agenda_has_page', true) === '1'
            || trim((string) get_post_field('post_content', $existing['id'])) !== '';
        if ($existing['locked'] || $existing['signup'] || $existing['reminder'] || $enriched || $past) {
            // A past moment drops out of most feeds once the period rolls
            // over; it stays on the site under "Afgelopen".
            if (!$past) {
                $keep[] = $existing['id'];
            }
            continue;
        }

        $remove[] = $existing['id'];
    }

    return ['remove' => $remove, 'keep' => $keep, 'held' => $held];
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
