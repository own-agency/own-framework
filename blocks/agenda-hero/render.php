<?php
defined('ABSPATH') || exit();

/**
 * Agenda header — titel en tekst op een effen kleur- of verloopachtergrond
 * (WordPress' eigen native "Kleuren"-paneel, block.json's "supports.color").
 * Losgetrokken van acf/agenda zelf (voorheen een kaal heading/paragraph-
 * groepje rechtstreeks in templates/archive-agenda.html) zodat de intro-
 * tekst en de resultatengrid onafhankelijk van elkaar te beheren/verplaatsen/
 * stylen zijn — zelfde reden als waarom acf/vacature-hero een apart block is
 * naast acf/vacatures. Geen zoekbalk (in tegenstelling tot acf/vacature-hero)
 * — een schoolagenda heeft geen zoekbehoefte die dat rechtvaardigt; filteren
 * (categorie + periode) gebeurt via de filterbalk hieronder, zie die eigen
 * docblock verderop.
 *
 * Met maar één te kleuren zone (de hele sectie) is er niets dat het native
 * "Kleuren"-paneel niet zelf al afdekt — geen eigen kleurattributen/-panelen
 * nodig zoals acf/agenda zelf die wel heeft (sub-elementen: badges,
 * checkboxes, kaarten). backgroundColor/textColor's eigen DEFAULTS
 * ("primary"/"base") geven een vers ingevoegd block meteen kleurcontrast,
 * i.p.v. de kale wit-op-wit van een default-loos block — pas achteraf zelf
 * aan te passen via Ontwerp, maar nooit een lege start.
 *
 * ".prose-invert" wordt toegepast op basis van de GEKOZEN tekstkleur (zelfde
 * ownframework_get_theme_json_colors()/ownframework_color_is_light()-paar
 * als acf/vacature-hero) — @tailwindcss/typography's eigen kop/tekst-kleuren
 * lopen via losse CSS-variabelen, niet via gewone `color`-inheritance, dus
 * zonder dit zou witte tekst op een donkere achtergrond alsnog donkere
 * koppen tonen.
 *
 * ".own-agenda-hero-intro" (agenda.css) zet de laatste regel binnen deze
 * ".prose"-wrapper op "margin-bottom: 0" — Tailwind Typography geeft die
 * standaard ook een margin-bottom, wat hier, met niets anders meer onder de
 * intro in deze sectie, als een onbedoelde lege ruimte tussen tekst en
 * sectierand oogde i.p.v. een bewuste marge. Een gewone, benoemde class i.p.v.
 * een Tailwind arbitrary-variant ("[&>*:last-child]:mb-0"): die laatste bleek
 * op de live site samen te vallen met een breed layout-probleem elders op de
 * pagina (de archiefpagina's filterbalk/resultaten kwamen edge-to-edge te
 * staan) — geen aangetoond causaal verband gevonden, maar deze eenvoudiger,
 * conventionelere vorm sluit een eventuele wisselwerking met build-/CSS-
 * optimalisatietools uit zonder de fix zelf op te geven.
 *
 * Alleen insertable binnen de agenda-archiefpagina (templates/
 * archive-agenda.html) — blocks/agenda-hero/hooks/
 * restrict-to-archive-agenda-template.php restrict ook acf/agenda zelf.
 *
 * Draagt sinds kort ook de filterbalk (parts/filter-bar.php — Periode +
 * taxonomie-dropdowns), verplaatst uit acf/agenda's eigen sidebar: de
 * resultatengrid gebruikt nu de volle breedte, met alleen de weergave-
 * toggle en sortering nog naast de resultaten. Alle bindingen lezen/
 * schrijven nog steeds de globale $store.agendaFilters (src/js/scripts/
 * agenda-filter.js) — DOM-positie maakt daar niets voor uit.
 * ownframework_agenda_get_filter_data()/_get_periode_options()/
 * _parse_params() komen uit blocks/agenda/hooks/query.php, altijd geladen
 * via de theme-brede hooks-autoload glob (elk block's eigen "hooks"-map),
 * dus cross-block aanroepen hier is geen extra afhankelijkheid.
 *
 * De filterbalk staat BINNEN de gekleurde hero, onder titel en intro, als
 * witte pills (parts/filter-bar.php, src/css/components/hero-filters.css):
 * kop en filters lezen zo als één geheel, i.p.v. een losse balk tussen hero
 * en resultaten. "data-own-agenda-filters" (de JSON-config die
 * $store.agendaFilters bij het laden inleest) staat op die filterrij;
 * de JS zoekt hem op attribuut, de plek maakt niet uit.
 */

$height = $block['height'] ?? 'auto';
$show_breadcrumbs = !empty($block['showBreadcrumbs']);
$content_align = ($block['contentAlign'] ?? 'left') === 'center' ? 'center' : 'left';
$accent = $block['accentColor'] ?? '';

$filter_data = ownframework_agenda_get_filter_data();
$periode_options = ownframework_agenda_get_periode_options();
$month_options = ownframework_agenda_get_month_options();
$parsed_params = ownframework_agenda_parse_params($_GET);

// acf/agenda's "Kalender" style navigates by month itself, so Periode and
// Maand don't apply there (blocks/agenda/hooks/calendar.php).
if (ownframework_agenda_get_configured_display_style() === 'calendar') {
    $periode_options = [];
    $month_options = [];
    $parsed_params['month'] = [];
}

$filters_config = [
    'taxonomies' => $filter_data,
    'activeTerms' => $parsed_params['tax_terms'],
    'periodeOptions' => $periode_options,
    'periode' => $parsed_params['periode'],
    'monthOptions' => $month_options,
    'month' => $parsed_params['month'],
    'search' => $parsed_params['search'],
    // acf/agenda's own "Momenten per pagina" attribute — this block has no
    // direct reference to that sibling block instance, so it's resolved the
    // same way hooks/query.php's own main-query fix does (Traps #29):
    // re-parsing the resolved archive template for acf/agenda's own
    // "perPage" value, rather than assuming a fixed default here too.
    'perPage' => ownframework_agenda_get_configured_per_page(),
];

if (!empty($block['style']['color']['background'])) {
    $bg_value = $block['style']['color']['background'];
} elseif (!empty($block['backgroundColor'])) {
    $bg_value = 'var(--wp--preset--color--' . $block['backgroundColor'] . ')';
} else {
    $bg_value = '';
}

if (!empty($block['style']['color']['gradient'])) {
    $gradient_value = $block['style']['color']['gradient'];
} elseif (!empty($block['gradient'])) {
    $gradient_value = 'var(--wp--preset--gradient--' . $block['gradient'] . ')';
} else {
    $gradient_value = '';
}

$text_color_hex = '';
if (!empty($block['style']['color']['text'])) {
    $text_color_hex = $block['style']['color']['text'];
    $text_value = $text_color_hex;
} elseif (!empty($block['textColor'])) {
    $palette = ownframework_get_theme_json_colors();
    $text_color_hex = $palette[$block['textColor']]['color'] ?? '';
    $text_value = 'var(--wp--preset--color--' . $block['textColor'] . ')';
} else {
    $text_value = '';
}

$use_prose_invert = $text_color_hex !== '' && ownframework_color_is_light($text_color_hex);

$style_parts = [];
if ($text_value !== '') {
    $style_parts[] = 'color:' . esc_attr($text_value);
}
if ($accent !== '') {
    $style_parts[] = '--own-agenda-accent:' . esc_attr($accent);
}
$style_parts[] = 'box-sizing:border-box';

$align = $block['align'] ?? 'wide';
$align_class = $align !== '' ? 'align' . $align : '';
$section_class = trim($align_class . ' relative own-agenda-hero');

$wrapper_attributes = get_block_wrapper_attributes([
    'class' => $section_class,
    'style' => implode(';', $style_parts),
]);

$bleed_class = ownframework_full_bleed_class();

$flat_bg_style_parts = [];
if ($bg_value !== '') {
    $flat_bg_style_parts[] = 'background-color:' . esc_attr($bg_value);
}
if ($gradient_value !== '') {
    $flat_bg_style_parts[] = 'background-image:' . esc_attr($gradient_value);
}
if (!empty($flat_bg_style_parts)) {
    $flat_bg_style_parts[] = 'box-sizing:border-box';
}

// Buiten de max-w-2xl-kolom van de kop/tekst: een lang pad gebruikt zo de
// volle blockbreedte voordat het wrapt.
$breadcrumbs = $show_breadcrumbs
    ? ownframework_get_breadcrumbs('not-prose block mb-6 text-sm' . ($content_align === 'center' ? ' [&>ol]:justify-center' : ''), !empty($is_preview))
    : '';

$hero_inner_blocks = '<InnerBlocks template=\'[["core/heading",{"level":1,"placeholder":"Agenda"}],["core/paragraph",{"placeholder":"Een overzicht van belangrijke momenten door het jaar heen."}]]\' allowedBlocks=\'["core/heading","core/paragraph"]\' templateLock=\'false\' />';

// Kleuren van de filterrij (editor.js's "Kleuren"-paneel) als CSS-
// variabelen voor src/css/components/hero-filters.css; leeg = de
// standaard daar (witte pill).
$filter_style_parts = [];
$filter_vars = [
    '--own-agenda-accent' => $accent,
    '--own-hero-filter-bg' => $block['filterButtonColor'] ?? '',
    '--own-hero-filter-text' => $block['filterButtonTextColor'] ?? '',
];
foreach ($filter_vars as $var => $value) {
    if ($value !== '') {
        $filter_style_parts[] = $var . ':' . $value;
    }
}

$height_class = match ($height) {
    'medium' => 'min-h-[60vh] flex items-center py-12 sm:py-16 lg:py-20',
    'large' => 'min-h-[85vh] flex items-center py-12 sm:py-16 lg:py-20',
    'screen' => 'min-h-screen flex items-center',
    default => 'py-12 sm:py-16 lg:py-20',
};
?>
<section <?= $wrapper_attributes; ?>>
    <?php if (!empty($flat_bg_style_parts)) : ?>
        <div class="<?= $bleed_class; ?>" style="<?= esc_attr(implode(';', $flat_bg_style_parts)); ?>"></div>
    <?php endif; ?>

    <div class="<?= esc_attr(trim($height_class . ' own-agenda-hero-height')); ?>">
        <div class="relative z-10 w-full">
            <?= $breadcrumbs; ?>
            <div class="max-w-2xl <?= $content_align === 'center' ? 'mx-auto' : ''; ?>">
                <div class="prose <?= $use_prose_invert ? 'prose-invert' : ''; ?> max-w-none own-agenda-hero-intro <?= $content_align === 'center' ? 'mx-auto' : ''; ?>">
                    <?= $hero_inner_blocks; ?>
                </div>
            </div>
            <?php // Filters in de hero zelf, onder titel en intro: één geheel
            // met de kop in plaats van een losse balk eronder
            // (src/css/components/hero-filters.css). Het lege "x-data" maakt
            // dit een Alpine-root: anders wordt "Wis filters", dat niet in de
            // x-data van een dropdown zit, nooit geïnitialiseerd en blijft het
            // door x-cloak verborgen.
            ?>
            <div class="mt-6 sm:mt-8" x-data style="<?= esc_attr(implode(';', $filter_style_parts)); ?>" data-own-agenda-filters="<?= esc_attr(wp_json_encode($filters_config)); ?>">
            <?php get_template_part('blocks/agenda-hero/parts/filter-bar', null, [
                'filter_data' => $filter_data,
                'periode_options' => $periode_options,
                'month_options' => $month_options,
            ]); ?>
            </div>
        </div>
    </div>
</section>

