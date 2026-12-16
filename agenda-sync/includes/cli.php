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
