<?php
defined('ABSPATH') || exit();

/**
 * The "Agenda-koppeling" box (acf-json/group_own_agenda_bron.json) only shows
 * on moments that came from a calendar. Registered unconditionally: the field
 * group is local JSON and loads on every site, so without this filter it would
 * appear on every manually created moment too. Hidden through the location
 * match rather than prepare_field alone, which would leave an empty box.
 */
add_filter('acf/location/match_rule', function ($result, $rule, $screen, $field_group) {
    if (!$result || ($field_group['key'] ?? '') !== 'group_own_agenda_bron') {
        return $result;
    }

    $post_id = (int) ($screen['post_id'] ?? 0);

    return $post_id > 0 && get_post_meta($post_id, '_agenda_source', true) !== '';
}, 10, 4);

add_filter('acf/prepare_field/key=field_own_agenda_sync_locked', function ($field) {
    $post_id = (int) get_the_ID();
    $source = $post_id ? (string) get_post_meta($post_id, '_agenda_source', true) : '';

    if ($source === '') {
        return false;
    }

    $seen = (int) get_post_meta($post_id, '_agenda_source_seen', true);
    $from = $source === 'ics-feed'
        ? __('Dit moment komt uit de gekoppelde agenda.', 'own-framework')
        : __('Dit moment is geïmporteerd uit een agenda.', 'own-framework');

    $field['instructions'] = $from
        . ($seen ? ' ' . sprintf(
            /* translators: %s: date and time */
            __('Laatst bijgewerkt: %s.', 'own-framework'),
            wp_date('j F Y, H:i', $seen)
        ) : '')
        . ' ' . __('Titel en datum komen uit de agenda. Zet dit aan als je ze hier zelf wilt beheren; dan blijft het moment ook staan als het uit de agenda verdwijnt.', 'own-framework');

    return $field;
});
