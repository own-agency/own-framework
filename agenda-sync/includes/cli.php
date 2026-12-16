<?php
defined('ABSPATH') || exit();

if (!defined('WP_CLI') || !WP_CLI) {
    return;
}

/**
 * wp own-agenda import <file> [--dry-run]
 *
 * Imports every event of an .ics file (no selection step, unlike the admin
 * page). Needs "Agenda-import" on for the site.
 */
WP_CLI::add_command('own-agenda import', function (array $args, array $assoc): void {
    if (!ownframework_agenda_feature_enabled('import')) {
        WP_CLI::error('Agenda-import staat uit voor deze site (Ontwikkelaar-pagina).');
    }

    $file = (string) ($args[0] ?? '');
    if ($file === '' || !is_readable($file)) {
        WP_CLI::error("Kan {$file} niet lezen.");
    }

    $prepared = ownframework_agenda_prepare((string) file_get_contents($file));
    if (!empty($prepared['too_many'])) {
        WP_CLI::error(sprintf('Meer dan %d momenten (%d); controleer het bestand.', OWNFRAMEWORK_AGENDA_MAX_EVENTS, $prepared['too_many']));
    }
    $plan = array_count_values(array_column($prepared['items'], 'action'));
    WP_CLI::log(sprintf('%s: %d momenten, %d overgeslagen.', $prepared['name'] ?: basename($file), count($prepared['items']), count($prepared['skipped'])));
    foreach ($plan as $action => $count) {
        WP_CLI::log("  {$action}: {$count}");
    }

    if (!empty($assoc['dry-run'])) {
        WP_CLI::success('Dry run: niets opgeslagen.');
        return;
    }

    $counts = ownframework_agenda_apply_all($prepared['items'], 'ics-import');
    WP_CLI::success(sprintf(
        '%d nieuw, %d bijgewerkt, %d ongewijzigd, %d vergrendeld, %d in de prullenbak, %d fouten.',
        $counts['create'], $counts['update'], $counts['unchanged'], $counts['locked'], $counts['trashed'], $counts['error']
    ));
});

/**
 * wp own-agenda sync [--dry-run] [--force]
 *
 * One run of the feed, as the hourly cron does it. --force skips the "less
 * than half the events of last time" stop.
 */
WP_CLI::add_command('own-agenda sync', function (array $args, array $assoc): void {
    if (!ownframework_agenda_feature_enabled('sync')) {
        WP_CLI::error('Agenda-koppeling staat uit voor deze site (Ontwikkelaar-pagina).');
    }

    $result = ownframework_agenda_run_sync(!empty($assoc['dry-run']), !empty($assoc['force']));

    if (!$result['ok']) {
        WP_CLI::error($result['message']);
    }
    foreach ($result['counts'] as $action => $count) {
        WP_CLI::log("  {$action}: {$count}");
    }
    WP_CLI::log("  naar prullenbak: {$result['removed']}");
    WP_CLI::log("  weg uit agenda maar bewaard: {$result['kept']}");
    WP_CLI::success($result['dry_run'] ? 'Dry run: niets opgeslagen.' : 'Klaar.' . ($result['message'] !== '' ? ' ' . $result['message'] : ''));
});
