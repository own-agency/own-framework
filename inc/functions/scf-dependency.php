<?php
defined('ABSPATH') || exit();

/**
 * Secure Custom Fields is verplicht. WordPress leest "Requires Plugins" alleen
 * uit plugin-headers, niet uit de style.css van een thema, dus dit bestand
 * vraagt er zelf om.
 *
 * Declareer hier (of elders in het thema) NOOIT een eigen get_field() of
 * andere SCF-functie als terugval: SCF declareert die zonder
 * function_exists(), dus het activeren van de plugin eindigt dan in
 * "Cannot redeclare get_field()". Gebruik buiten block-renders altijd
 * ownframework_get_field(); render.php draait alleen als SCF actief is.
 */
function ownframework_get_field(...$args)
{
    return function_exists('get_field') ? get_field(...$args) : null;
}

function ownframework_scf_notice(): void
{
    if (class_exists('ACF') || !current_user_can('activate_plugins')) {
        return;
    }

    $slug = 'secure-custom-fields';
    $file = "$slug/$slug.php";
    $url = '';
    $label = '';

    if (file_exists(WP_PLUGIN_DIR . '/' . $file)) {
        $url = wp_nonce_url(self_admin_url('plugins.php?action=activate&plugin=' . rawurlencode($file)), 'activate-plugin_' . $file);
        $label = __('Plugin activeren', 'own-framework');
    } elseif (current_user_can('install_plugins')) {
        $url = wp_nonce_url(self_admin_url('update.php?action=install-plugin&plugin=' . $slug), 'install-plugin_' . $slug);
        $label = __('Plugin installeren', 'own-framework');
    }

    echo '<div class="notice notice-error"><p>';
    echo esc_html__('OWN Framework werkt niet zonder de plugin Secure Custom Fields. Zonder die plugin ontbreken de blocks en thema-opties.', 'own-framework');
    echo '</p>';
    if ($url !== '') {
        printf('<p><a class="button button-primary" href="%s">%s</a></p>', esc_url($url), esc_html($label));
    }
    echo '</div>';
}
add_action('admin_notices', 'ownframework_scf_notice');
add_action('network_admin_notices', 'ownframework_scf_notice');
