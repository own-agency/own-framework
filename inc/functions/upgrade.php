<?php
defined('ABSPATH') || exit();

/**
 * Runs once per site after the theme's version changed: the data migrations
 * for the versions in between, then a rebuild of the URL rules.
 *
 * A migration must be idempotent (two requests can run it at once, and a
 * rollback followed by an update runs it again), safe on a new site, and may
 * only ADD or copy data: never delete or overwrite what a site stored, so the
 * previous theme version keeps working after a rollback.
 *
 * Capabilities have their own counter in capabilities.php.
 *
 * The option name is stored data: never rename it.
 */

const OWNFRAMEWORK_VERSION_OPTION = 'ownframework_version';

/**
 * @return array<string, callable> Release version => migration.
 */
function ownframework_upgrade_migrations(): array
{
    return [];
}

function ownframework_run_upgrades(): void
{
    $current = (string) wp_get_theme(get_template())->get('Version');
    $stored = (string) get_option(OWNFRAMEWORK_VERSION_OPTION, '0');

    // Without SCF the post types aren't registered: wait until it is back.
    // Not function_exists('get_field'): acf-fallbacks.php always defines that.
    if (wp_installing() || $current === '' || $stored === $current || !class_exists('ACF')) {
        return;
    }

    $migrations = ownframework_upgrade_migrations();
    uksort($migrations, 'version_compare');

    foreach ($migrations as $version => $migrate) {
        if (!version_compare($version, $stored, '>') || !version_compare($version, $current, '<=')) {
            continue;
        }
        try {
            $migrate();
        } catch (Throwable $e) {
            // Keep the site up; the next request tries this one again.
            error_log("OWN Framework upgrade {$version} failed: " . $e->getMessage());
            return;
        }
        update_option(OWNFRAMEWORK_VERSION_OPTION, $version);
    }

    // Rebuilt by WordPress on the next request, with all post types known.
    delete_option('rewrite_rules');
    update_option(OWNFRAMEWORK_VERSION_OPTION, $current);
}

// Late: after SCF has registered the post types and taxonomies.
add_action('init', 'ownframework_run_upgrades', 99);
