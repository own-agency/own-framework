<?php
defined('ABSPATH') || exit();

/**
 * Agenda → Importeren: upload an .ics, tick what goes on the site, import.
 * A second import of the same calendar updates by UID instead of duplicating;
 * an import never removes anything.
 *
 * The page only exists while "Agenda-import" or "Agenda-koppeling" is on for
 * the site (developer page). The settings below the import form (category
 * rules, words to leave unticked, times in titles) need manage_options; the
 * import itself needs publish_agendas, so a school editor can run it.
 */

const OWNFRAMEWORK_AGENDA_IMPORT_PAGE = 'own-agenda-import';
const OWNFRAMEWORK_AGENDA_IMPORT_CAP = 'publish_agendas';
const OWNFRAMEWORK_AGENDA_IMPORT_MAX_BYTES = 5 * MB_IN_BYTES;

function ownframework_agenda_admin_enabled(): bool
{
    return ownframework_agenda_feature_enabled('import') || ownframework_agenda_feature_enabled('sync');
}

add_action('admin_menu', function (): void {
    if (!ownframework_agenda_admin_enabled()) {
        return;
    }

    add_submenu_page(
        'edit.php?post_type=' . OWNFRAMEWORK_AGENDA_POST_TYPE,
        __('Agenda importeren', 'own-framework'),
        ownframework_agenda_feature_enabled('sync') ? __('Koppeling', 'own-framework') : __('Importeren', 'own-framework'),
        OWNFRAMEWORK_AGENDA_IMPORT_CAP,
        OWNFRAMEWORK_AGENDA_IMPORT_PAGE,
        'ownframework_agenda_render_admin_page'
    );
});

function ownframework_agenda_admin_url(array $args = []): string
{
    return add_query_arg(
        array_merge(['post_type' => OWNFRAMEWORK_AGENDA_POST_TYPE, 'page' => OWNFRAMEWORK_AGENDA_IMPORT_PAGE], $args),
        admin_url('edit.php')
    );
}

function ownframework_agenda_import_transient(): string
{
    return 'own_agenda_import_' . get_current_user_id();
}

/**
 * Step 1: the uploaded file → a preview kept for this user for an hour.
 */
add_action('admin_post_own_agenda_preview', function (): void {
    if (!ownframework_agenda_feature_enabled('import') || !current_user_can(OWNFRAMEWORK_AGENDA_IMPORT_CAP)) {
        wp_die(esc_html__('Je hebt geen toegang tot deze pagina.', 'own-framework'), 403);
    }
    check_admin_referer('own_agenda_preview');

    $file = $_FILES['ics'] ?? null;
    $error = '';

    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        $error = 'upload';
    } elseif ((int) $file['size'] > OWNFRAMEWORK_AGENDA_IMPORT_MAX_BYTES) {
        $error = 'size';
    } else {
        $contents = (string) file_get_contents($file['tmp_name']);
        if (strpos($contents, 'BEGIN:VCALENDAR') === false) {
            $error = 'format';
        }
    }

    if ($error !== '') {
        wp_safe_redirect(ownframework_agenda_admin_url(['error' => $error]));
        exit();
    }

    $prepared = ownframework_agenda_prepare($contents);
    if (!empty($prepared['too_many'])) {
        wp_safe_redirect(ownframework_agenda_admin_url(['error' => 'too_many']));
        exit();
    }
    $prepared['file'] = sanitize_file_name((string) $file['name']);
    set_transient(ownframework_agenda_import_transient(), $prepared, HOUR_IN_SECONDS);

    wp_safe_redirect(ownframework_agenda_admin_url(['step' => 'preview']));
    exit();
});

/**
 * Step 2: import the ticked items from the stored preview.
 */
add_action('admin_post_own_agenda_import', function (): void {
    if (!ownframework_agenda_feature_enabled('import') || !current_user_can(OWNFRAMEWORK_AGENDA_IMPORT_CAP)) {
        wp_die(esc_html__('Je hebt geen toegang tot deze pagina.', 'own-framework'), 403);
    }
    check_admin_referer('own_agenda_import');

    $prepared = get_transient(ownframework_agenda_import_transient());
    if (!is_array($prepared)) {
        wp_safe_redirect(ownframework_agenda_admin_url(['error' => 'expired']));
        exit();
    }

    $selected = array_map('strval', (array) ($_POST['uids'] ?? []));
    $selected = array_flip(array_map('wp_unslash', $selected));
    $items = array_values(array_filter($prepared['items'], fn (array $item): bool => isset($selected[$item['uid']])));

    $counts = ownframework_agenda_apply_all($items, 'ics-import');
    delete_transient(ownframework_agenda_import_transient());
    set_transient(ownframework_agenda_import_transient() . '_done', $counts, 10 * MINUTE_IN_SECONDS);

    wp_safe_redirect(ownframework_agenda_admin_url(['step' => 'done']));
    exit();
});

add_action('admin_post_own_agenda_settings', function (): void {
    if (!ownframework_agenda_admin_enabled() || !current_user_can('manage_options')) {
        wp_die(esc_html__('Je hebt geen toegang tot deze pagina.', 'own-framework'), 403);
    }
    check_admin_referer('own_agenda_settings');

    $settings = [
        'title_times' => !empty($_POST['title_times']),
        'title_ranges' => !empty($_POST['title_ranges']),
        'category_rules' => wp_unslash((string) ($_POST['category_rules'] ?? '')),
        'skip_words' => wp_unslash((string) ($_POST['skip_words'] ?? '')),
    ];
    if (array_key_exists('feed_url', $_POST)) {
        $settings['feed_url'] = wp_unslash((string) $_POST['feed_url']);
    }
    ownframework_agenda_save_sync_settings($settings);

    // Only the categories listed under the rules, and only when ticked: a
    // typo in a rule still never creates a category unnoticed.
    $created = 0;
    if (!empty($_POST['create_missing']) && current_user_can('manage_categories')) {
        foreach (ownframework_agenda_missing_rule_categories(ownframework_agenda_sync_settings()['category_rules']) as $name) {
            if (!is_wp_error(wp_insert_term($name, 'agenda-categorie'))) {
                $created++;
            }
        }
    }
    $assigned = ownframework_agenda_apply_rules_to_existing();

    /**
     * Lets the sync part react to a changed feed URL (schedule, unschedule).
     */
    do_action('ownframework_agenda_settings_saved');

    wp_safe_redirect(ownframework_agenda_admin_url(['saved' => 1, 'created' => $created, 'assigned' => $assigned]));
    exit();
});

function ownframework_agenda_render_admin_page(): void
{
    $step = sanitize_key((string) ($_GET['step'] ?? ''));
    ?>
    <div class="wrap own-agenda-import">
        <h1><?= esc_html(ownframework_agenda_feature_enabled('sync') ? __('Agenda-koppeling', 'own-framework') : __('Agenda importeren', 'own-framework')); ?></h1>
        <?php
        ownframework_agenda_render_notices();

        if ($step === 'preview') {
            ownframework_agenda_render_preview();
        } else {
            /**
             * The sync part renders its status and log here.
             */
            do_action('ownframework_agenda_admin_page_top');

            if (ownframework_agenda_feature_enabled('import')) {
                ownframework_agenda_render_upload();
            }
            if (current_user_can('manage_options')) {
                ownframework_agenda_render_settings();
            }
        }
        ?>
    </div>
    <style>
        .own-agenda-import .card { max-width: 52rem; }
        .own-agenda-import__table { max-width: 64rem; margin-top: 1rem; }
        .own-agenda-import__table td, .own-agenda-import__table th { vertical-align: top; }
        .own-agenda-import__table .check-column { width: 2.2em; }
        .own-agenda-import__status { white-space: nowrap; }
        .own-agenda-import__muted { color: #646970; }
        .own-agenda-import textarea { width: 100%; font-family: monospace; }
    </style>
    <?php
}

function ownframework_agenda_render_notices(): void
{
    $errors = [
        'upload' => __('Er is geen bestand ontvangen. Kies een .ics-bestand en probeer het opnieuw.', 'own-framework'),
        'size' => __('Het bestand is groter dan 5 MB.', 'own-framework'),
        'format' => __('Dit lijkt geen agenda-bestand (.ics) te zijn.', 'own-framework'),
        'expired' => __('Het voorbeeld is verlopen. Upload het bestand opnieuw.', 'own-framework'),
        /* translators: %d: maximum number of events */
        'too_many' => sprintf(__('Dit bestand bevat meer dan %d momenten. Dat is meer dan een schooljaar; controleer of het het juiste bestand is.', 'own-framework'), OWNFRAMEWORK_AGENDA_MAX_EVENTS),
    ];
    $error = sanitize_key((string) ($_GET['error'] ?? ''));
    if (isset($errors[$error])) {
        printf('<div class="notice notice-error"><p>%s</p></div>', esc_html($errors[$error]));
    }

    if (!empty($_GET['saved'])) {
        $message = __('Instellingen opgeslagen.', 'own-framework');
        $created = absint($_GET['created'] ?? 0);
        $assigned = absint($_GET['assigned'] ?? 0);
        if ($created) {
            /* translators: %d: number of categories */
            $message .= ' ' . sprintf(_n('%d categorie aangemaakt.', '%d categorieën aangemaakt.', $created, 'own-framework'), $created);
        }
        if ($assigned) {
            /* translators: %d: number of moments */
            $message .= ' ' . sprintf(_n('%d moment kreeg een categorie.', '%d momenten kregen een categorie.', $assigned, 'own-framework'), $assigned);
        }
        printf('<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html($message));
    }

    if (($_GET['step'] ?? '') === 'done') {
        $counts = get_transient(ownframework_agenda_import_transient() . '_done');
        if (is_array($counts)) {
            delete_transient(ownframework_agenda_import_transient() . '_done');
            printf(
                '<div class="notice notice-success"><p>%s</p></div>',
                esc_html(sprintf(
                    /* translators: 1: created, 2: updated, 3: unchanged */
                    __('Import klaar: %1$d nieuw, %2$d bijgewerkt, %3$d ongewijzigd.', 'own-framework'),
                    $counts['create'],
                    $counts['update'],
                    $counts['unchanged']
                ) . ($counts['locked'] + $counts['trashed'] ? ' ' . sprintf(
                    /* translators: 1: locked, 2: trashed */
                    __('Niet aangeraakt: %1$d vergrendeld, %2$d in de prullenbak.', 'own-framework'),
                    $counts['locked'],
                    $counts['trashed']
                ) : '') . (!empty($counts['denied']) ? ' ' . sprintf(
                    /* translators: %d: number of moments */
                    __('%d momenten niet bijgewerkt: je mag ze niet bewerken.', 'own-framework'),
                    $counts['denied']
                ) : '') . ($counts['error'] ? ' ' . sprintf(
                    /* translators: %d: number of failed items */
                    __('%d items konden niet worden opgeslagen.', 'own-framework'),
                    $counts['error']
                ) : ''))
            );
        }
    }
}

function ownframework_agenda_render_upload(): void
{
    ?>
    <div class="card">
        <h2><?php esc_html_e('Bestand importeren', 'own-framework'); ?></h2>
        <p><?php esc_html_e('Upload een agenda-export (.ics) uit Outlook of Google Agenda. Je ziet eerst een overzicht en kiest zelf wat er op de website komt.', 'own-framework'); ?></p>
        <p class="own-agenda-import__muted"><?php esc_html_e('Al geïmporteerde momenten worden bijgewerkt, niet dubbel aangemaakt. Een import verwijdert nooit iets.', 'own-framework'); ?></p>
        <form method="post" enctype="multipart/form-data" action="<?= esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="own_agenda_preview" />
            <?php wp_nonce_field('own_agenda_preview'); ?>
            <p><input type="file" name="ics" accept=".ics,text/calendar" required /></p>
            <?php submit_button(__('Overzicht bekijken', 'own-framework'), 'primary', 'submit', false); ?>
        </form>
    </div>
    <?php
}

function ownframework_agenda_render_preview(): void
{
    $prepared = get_transient(ownframework_agenda_import_transient());
    if (!is_array($prepared)) {
        printf('<div class="notice notice-error"><p>%s</p></div>', esc_html__('Het voorbeeld is verlopen. Upload het bestand opnieuw.', 'own-framework'));
        ownframework_agenda_render_upload();
        return;
    }

    $skip_words = ownframework_agenda_skip_words(ownframework_agenda_sync_settings()['skip_words']);
    $labels = [
        'create' => __('Nieuw', 'own-framework'),
        'update' => __('Wordt bijgewerkt', 'own-framework'),
        'unchanged' => __('Al op de site', 'own-framework'),
        'locked' => __('Vergrendeld', 'own-framework'),
        'trashed' => __('In de prullenbak', 'own-framework'),
    ];
    $skipped_labels = [
        'recurring' => __('herhalende afspraak', 'own-framework'),
        'cancelled' => __('geannuleerd', 'own-framework'),
        'incomplete' => __('geen datum of ID', 'own-framework'),
        'duplicate' => __('dubbel in de agenda', 'own-framework'),
    ];
    $terms = [];
    ?>
    <p>
        <?= esc_html(sprintf(
            /* translators: 1: file name, 2: number of items */
            __('%1$s: %2$d momenten. Vink aan wat op de website komt en klik op Importeren.', 'own-framework'),
            $prepared['name'] !== '' ? $prepared['name'] : $prepared['file'],
            count($prepared['items'])
        )); ?>
        <a href="<?= esc_url(ownframework_agenda_admin_url()); ?>"><?php esc_html_e('Ander bestand kiezen', 'own-framework'); ?></a>
    </p>
    <?php if ($skip_words) : ?>
        <p class="own-agenda-import__muted"><?= esc_html(sprintf(
            /* translators: %s: comma-separated words */
            __('Momenten met deze woorden staan standaard uit: %s.', 'own-framework'),
            implode(', ', $skip_words)
        )); ?></p>
    <?php endif; ?>
    <?php if ($prepared['skipped']) : ?>
        <div class="notice notice-warning inline"><p>
            <?= esc_html(sprintf(
                /* translators: %d: number of items */
                _n('%d item wordt overgeslagen:', '%d items worden overgeslagen:', count($prepared['skipped']), 'own-framework'),
                count($prepared['skipped'])
            )); ?>
            <?= esc_html(implode('; ', array_map(
                fn (array $skip): string => ($skip['summary'] !== '' ? $skip['summary'] : $skip['uid']) . ' (' . ($skipped_labels[$skip['reason']] ?? $skip['reason']) . ')',
                array_slice($prepared['skipped'], 0, 20)
            ))); ?>
        </p></div>
    <?php endif; ?>

    <form method="post" action="<?= esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="own_agenda_import" />
        <?php wp_nonce_field('own_agenda_import'); ?>
        <table class="wp-list-table widefat striped own-agenda-import__table">
            <thead>
                <tr>
                    <td class="check-column"><input type="checkbox" data-own-agenda-all aria-label="<?php esc_attr_e('Alles selecteren', 'own-framework'); ?>" /></td>
                    <th scope="col"><?php esc_html_e('Datum', 'own-framework'); ?></th>
                    <th scope="col"><?php esc_html_e('Titel', 'own-framework'); ?></th>
                    <th scope="col"><?php esc_html_e('Categorie', 'own-framework'); ?></th>
                    <th scope="col"><?php esc_html_e('Status', 'own-framework'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($prepared['items'] as $index => $item) :
                    $actionable = in_array($item['action'], ['create', 'update'], true);
                    $title_lower = mb_strtolower($item['title']);
                    $skip = false;
                    foreach ($skip_words as $word) {
                        if (mb_strpos($title_lower, $word) !== false) {
                            $skip = true;
                            break;
                        }
                    }
                    $term_names = [];
                    foreach ($item['term_ids'] as $term_id) {
                        $terms[$term_id] ??= get_term($term_id);
                        if ($terms[$term_id] instanceof WP_Term) {
                            $term_names[] = $terms[$term_id]->name;
                        }
                    }
                    $id = 'own-agenda-item-' . $index;
                    ?>
                    <tr>
                        <th scope="row" class="check-column">
                            <?php if ($actionable) : ?>
                                <input type="checkbox" id="<?= esc_attr($id); ?>" name="uids[]" value="<?= esc_attr($item['uid']); ?>" <?php checked(!$skip); ?> />
                            <?php endif; ?>
                        </th>
                        <td><?= esc_html(ownframework_agenda_mapped_date_label($item)); ?></td>
                        <td><label for="<?= esc_attr($id); ?>"><?= esc_html($item['title']); ?></label></td>
                        <td><?= esc_html(implode(', ', $term_names)); ?></td>
                        <td class="own-agenda-import__status<?= $actionable ? '' : ' own-agenda-import__muted'; ?>"><?= esc_html($labels[$item['action']] ?? $item['action']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <p class="own-agenda-import__muted"><?php esc_html_e('Nieuwe momenten krijgen geen eigen pagina; zet die per moment aan als er meer over te vertellen is.', 'own-framework'); ?></p>
        <?php submit_button(__('Importeren', 'own-framework')); ?>
    </form>
    <script>
        document.querySelector('[data-own-agenda-all]')?.addEventListener('change', function (event) {
            document.querySelectorAll('.own-agenda-import__table tbody input[type="checkbox"]').forEach(function (box) {
                box.checked = event.target.checked;
            });
        });
    </script>
    <?php
}

function ownframework_agenda_render_settings(): void
{
    $settings = ownframework_agenda_sync_settings();
    ?>
    <div class="card">
        <h2><?php esc_html_e('Instellingen', 'own-framework'); ?></h2>
        <form method="post" action="<?= esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="own_agenda_settings" />
            <?php wp_nonce_field('own_agenda_settings'); ?>
            <?php
            /**
             * The sync part adds the feed URL field here.
             */
            do_action('ownframework_agenda_settings_fields', $settings);
            ?>
            <h3><?php esc_html_e('Categorieën', 'own-framework'); ?></h3>
            <p class="own-agenda-import__muted"><?php esc_html_e('Eén regel per trefwoord: trefwoord = categorie. Een moment met het trefwoord in de titel krijgt die categorie, als het nog geen categorie heeft. Alleen bestaande categorieën worden gebruikt.', 'own-framework'); ?></p>
            <textarea name="category_rules" rows="5" placeholder="vakantie = Vakanties en vrije dagen&#10;toetsweek = Toetsen en examens"><?= esc_textarea($settings['category_rules']); ?></textarea>
            <?php $missing = ownframework_agenda_missing_rule_categories($settings['category_rules']); ?>
            <?php if ($missing) : ?>
                <div class="notice notice-warning inline">
                    <p>
                        <strong><?php esc_html_e('Deze categorieën bestaan nog niet, dus de regels ervoor doen nu niets:', 'own-framework'); ?></strong>
                        <?= esc_html(implode(', ', $missing)); ?>
                    </p>
                    <?php if (current_user_can('manage_categories')) : ?>
                        <p>
                            <label>
                                <input type="checkbox" name="create_missing" value="1" checked />
                                <?php esc_html_e('Maak ze aan bij het opslaan (controleer eerst op typfouten)', 'own-framework'); ?>
                            </label>
                        </p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <p class="own-agenda-import__muted"><?php esc_html_e('Bij opslaan krijgen bestaande momenten uit de agenda die nog geen categorie hebben er meteen een volgens deze regels.', 'own-framework'); ?></p>

            <h3><?php esc_html_e('Standaard niet aanvinken', 'own-framework'); ?></h3>
            <p class="own-agenda-import__muted"><?php esc_html_e('Woorden, gescheiden door komma\'s, voor interne afspraken. Bij importeren staat een moment met zo\'n woord in de titel standaard uit. De automatische koppeling neemt het helemaal niet over en haalt het weg als het al op de site stond (behalve vergrendelde momenten of momenten met aanmelding).', 'own-framework'); ?></p>
            <textarea name="skip_words" rows="2" placeholder="vergadering, MR, RvT"><?= esc_textarea($settings['skip_words']); ?></textarea>

            <h3><?php esc_html_e('Tijden en datums in titels', 'own-framework'); ?></h3>
            <p>
                <label>
                    <input type="checkbox" name="title_ranges" value="1" <?php checked($settings['title_ranges']); ?> />
                    <?php esc_html_e('Een einddatum in de titel ("Kerstvakantie t/m 3 januari", "t/m 28-2") van een eendaags moment omzetten naar een periode', 'own-framework'); ?>
                </label>
            </p>
            <p>
                <label>
                    <input type="checkbox" name="title_times" value="1" <?php checked($settings['title_times']); ?> />
                    <?php esc_html_e('Een tijd vooraan in de titel ("13.00-15.30u. Toetsinzage") als tijd overnemen en uit de titel halen', 'own-framework'); ?>
                </label>
            </p>
            <?php submit_button(__('Instellingen opslaan', 'own-framework')); ?>
        </form>
    </div>
    <?php
}
