<?php
defined('ABSPATH') || exit();

/**
 * Hero — altijd het eerste block op een pagina (block.json's "multiple":
 * false houdt 'm uit de inserter zodra er al één op de pagina staat).
 *
 * "mediaType" (none/image/slider/video) en "imageLayout" (background/side/logos,
 * alleen relevant bij "image"/"none") zijn losse attributes i.p.v. één
 * samengevoegde "backgroundType" (oudere versie): side-by-side betekent
 * alleen iets bij een losse afbeelding of "geen media", niet bij een
 * slideshow of video. "none" is de default: een schone kleur/verloop-hero
 * uit het native "Kleuren"-paneel, zonder media.
 *
 * Plain block-attributes (zie block.json) + editor.js, geen SCF-velden — de
 * achtergrond-configuratie is simpel genoeg voor dit theme's gewone patroon
 * (zie acf/footer-cta/header/afbeeldingen-slider voor dezelfde aanpak).
 *
 * De inhoud zelf (kop, tekst, knoppen) is InnerBlocks, geen veld — core/
 * buttons geeft per knop al native stijl/kleur-opties. Werkt via SCF's eigen
 * <InnerBlocks />-placeholdertekst (letterlijke string hieronder, geen React-
 * component): SCF vervangt 'm automatisch door de daadwerkelijke inhoud,
 * front-end én editor-preview.
 *
 * Achtergrondkleur (native "Kleuren"-paneel) doet dubbele dienst: zonder
 * volle-breedte media is het de sectie-achtergrond, mét media is het de
 * overlay-kleur erover (zelfde patroon als core/cover) — geen los
 * "overlayColor"-veld nodig. Een verloop volgt alleen de eerste helft: dat
 * wordt nooit een overlay-tint, alleen ooit de sectie-achtergrond zelf.
 *
 * "align" heeft drie niveaus — "" (Smal), "wide" (Normaal, de default) of
 * "full" (Breed, een derde, nog steeds ingesloten breedte-niveau — GEEN
 * edge-to-edge meer, zie CLAUDE.md's "Alignment, width and full-bleed
 * backgrounds") — en de <section> zelf volgt gewoon die breedte, alle drie op
 * precies dezelfde manier: geen los "container"-geval meer voor "full", dat
 * bestond alleen zolang "full" nog edge-to-edge betekende. De achtergrond
 * (achtergrondkleur/-verloop, of de media bij "background"/"slider"/"video")
 * moet daarentegen wél ALTIJD tot de randen van het scherm lopen, onafhankelijk
 * van welk breedte-niveau er gekozen is — dat is een eigen, van WordPress'
 * align-systeem los $bleed_class-laagje: ownframework_full_bleed_class()
 * (inc/functions/full-bleed.php), zie daar voor de volle uitleg van de truc.
 * Hier wordt de klasse rechtstreeks gebruikt i.p.v. via
 * ownframework_full_bleed_background(): in dit laagje zit naast de kleur ook
 * de afbeelding/slider/video plus de overlay.
 *
 * Val nooit met een class="...-<cijfer>" op het einde van een class-attribute
 * i.p.v. op een letter: wptexturize() zet een cijfer direct gevolgd door een
 * aanhalingsteken om in een dubbele-prime-entity, wat het sluitende
 * aanhalingsteken kapotmaakt. En nooit een losse "[&>...]" Tailwind-variant
 * in een class-attribute — gebruik "[&_...]" (descendant) i.p.v. "[&>...]"
 * (direct-child) om het ">"-teken te vermijden dat wp_html_split() als
 * tag-einde leest. (Zie blocks/afbeeldingen-slider/render.php voor de volle
 * uitleg.)
 */

$media_type = $block['mediaType'] ?? 'none';
$image_layout = $block['imageLayout'] ?? 'background';
$height = $block['height'] ?? 'auto';
$overlay_opacity = max(0, min(100, (int) ($block['overlayOpacity'] ?? 40)));
$image_position = ($block['imagePosition'] ?? 'right') === 'left' ? 'left' : 'right';
$show_pagination = !empty($block['showPagination']);
$show_breadcrumbs = !empty($block['showBreadcrumbs']);
$pagination_color = ($block['paginationColor'] ?? '') ?: 'var(--wp--preset--color--primary)';
$slider_effect = ($block['sliderEffect'] ?? 'slide') === 'fade' ? 'fade' : 'slide';

// ownframework_resolve_block_image() (inc/functions/image-helpers.php), plus
// een terugval op het bestand zelf: wp_get_attachment_image_url() geeft false
// voor alles wat WP niet als "image" herkent (bijv. een SVG), en dan toonde
// de editor de placeholder terwijl er wél een afbeelding gekozen was.
$get_image = function (array $image): array {
    $resolved = ownframework_resolve_block_image($image);
    $id = (int) ($image['id'] ?? 0);
    if ($resolved['url'] === '' && $id) {
        $resolved['url'] = wp_get_attachment_url($id) ?: '';
    }
    return $resolved;
};

$background_image = $get_image($block['backgroundImage'] ?? []);
$poster_image = $get_image($block['posterImage'] ?? []);

// ownframework_get_image_object_position() — inc/functions/image-helpers.php,
// gedeeld met acf/cta, acf/content-blok, acf/afbeeldingen-slider en acf/verhalen.
$background_image_position = ownframework_get_image_object_position($block['backgroundImagePosition'] ?? []);
$slider_images = $block['sliderImages'] ?? [];

$video_id = (int) ($block['videoId'] ?? 0);
$video_url = $video_id ? (wp_get_attachment_url($video_id) ?: '') : trim($block['videoUrl'] ?? '');

// "side" is ook geldig bij mediaType "none" (kleur/verloop + optionele
// afbeelding naast de inhoud), niet alleen bij "image".
$is_side_layout = in_array($media_type, ['image', 'none'], true) && $image_layout === 'side';

// "image" zonder gekozen afbeelding gedraagt zich als "geen media" (geen
// overlay, geen witte tekst) i.p.v. een kapotte foto-hero. "none" telt hier
// nooit mee — die heeft per definitie nooit media.
$has_media_background = !$is_side_layout && (
    ($media_type === 'image' && $background_image['url'] !== '')
    || ($media_type === 'slider' && !empty($slider_images))
    || ($media_type === 'video' && $video_url !== '')
);

if (!empty($block['style']['color']['background'])) {
    $bg_value = $block['style']['color']['background'];
} elseif (!empty($block['backgroundColor'])) {
    $bg_value = 'var(--wp--preset--color--' . $block['backgroundColor'] . ')';
} else {
    $bg_value = '';
}

// Zelfde patroon als $bg_value, voor het "Verloop"-tabblad — maar dit wordt
// nooit een overlay-tint (zie $style_parts hieronder), alleen ooit de
// sectie-achtergrond zelf.
if (!empty($block['style']['color']['gradient'])) {
    $gradient_value = $block['style']['color']['gradient'];
} elseif (!empty($block['gradient'])) {
    $gradient_value = 'var(--wp--preset--gradient--' . $block['gradient'] . ')';
} else {
    $gradient_value = '';
}

if (!empty($block['style']['color']['text'])) {
    $text_value = $block['style']['color']['text'];
} elseif (!empty($block['textColor'])) {
    $text_value = 'var(--wp--preset--color--' . $block['textColor'] . ')';
} else {
    $text_value = '';
}

// Witte tekst leest beter over foto/video zonder expliciete kleurkeuze.
if ($text_value === '' && $has_media_background) {
    $text_value = '#fff';
}

// Geen background-color/-image meer hier: die verhuizen naar het eigen
// full-bleed achtergrondlaagje hieronder (zie $bleed_class), zodat een effen
// kleur/verloop ook tot de randen van het scherm loopt i.p.v. te stoppen bij
// de section's eigen (align-afhankelijke) breedte. WordPress' eigen native
// "Kleuren"-support zet dezelfde background-color/-gradient nog steeds
// automatisch óók op de section zelf (via get_block_wrapper_attributes(),
// buiten dit bestand om) — onschadelijk, dat valt toch helemaal onder het
// bredere laagje erboven.
$style_parts = [];
if ($text_value !== '') {
    $style_parts[] = 'color:' . esc_attr($text_value);
}
// Altijd als laatste, nooit conditioneel: garandeert dat de style-attribute
// nooit op een cijfer eindigt (get_block_wrapper_attributes() strip zelf
// altijd de trailing ";", dus dat alleen voorkomt het probleem niet — zie de
// docblock hierboven).
$style_parts[] = 'box-sizing:border-box';

$align = $block['align'] ?? 'wide';
// "own-hero" altijd als laatste class-token, zelfde reden als hierboven.
$align_class = $align !== '' ? 'align' . $align : '';

// $height_class gaat op een wrapper om de inhoud, niet op de section zelf:
// zo kan "medium"/"large"/"screen" de inhoud centreren zonder de media-
// achtergrond (die de volle section-hoogte moet blijven vullen) mee te
// centreren.
// $vertical_align verschilt per layout: bij de side-layout bepaalt de
// afbeelding zelf de rijhoogte (grid's "items-stretch" hieronder), dus blijft
// "items-center" hier de hele grid centreren. Zonder afbeelding heeft
// .container zelf "items-stretch" nodig — anders heeft de inhoudswrapper geen
// echte hoogte om de kop/tekst/knoppen los van het broodkruimelpad in te
// centreren.
$vertical_align = $is_side_layout ? 'items-center' : 'items-stretch';
$height_class = match ($height) {
    'medium' => 'min-h-[60vh] flex ' . $vertical_align . ' py-12 sm:py-16 lg:py-20',
    'large' => 'min-h-[85vh] flex ' . $vertical_align . ' py-12 sm:py-16 lg:py-20',
    'screen' => 'min-h-screen flex ' . $vertical_align,
    default => 'py-12 sm:py-16 lg:py-20',
};
$section_class = trim($align_class . ' relative own-hero');

$wrapper_attributes = get_block_wrapper_attributes([
    'class' => $section_class,
    'style' => implode(';', $style_parts),
]);

// Eigen full-bleed laagje voor de achtergrond (zie docblock hierboven) — de
// "overflow-hidden" die vroeger op de section zelf stond (om de media binnen
// de section's eigen box te houden) staat nu hier: dit laagje mag zelf wél
// buiten de section uitsteken (dat is precies het punt), maar de media
// erbínnen (object-cover-afbeelding/video) niet buiten dít laagje.
$bleed_class = ownframework_full_bleed_class();

$overlay_color = $bg_value !== '' ? $bg_value : '#000';
$overlay_html = '<div class="z-2 inset-0 absolute" style="background-color:' . esc_attr($overlay_color) . ';opacity:' . esc_attr((string) ($overlay_opacity / 100)) . ';"></div>';

// Zelfde $bg_value/$gradient_value als hierboven, nu als losse style-string
// voor het full-bleed laagje bij een effen kleur/verloop-hero (geen media).
// Altijd als laatste "box-sizing:border-box", zelfde reden als bij
// $style_parts hierboven (wptexturize/cijfer-val, zie docblock).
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

// Logo's naast de inhoud: imageLayout "logos", alleen bij mediaType "none"
// (de derde "Weergave"-keuze naast "Alleen inhoud" en "Afbeelding naast de
// inhoud"). Bij elk ander mediaType geldt "logos" als "background" — de
// opgeslagen logo's blijven bewaard maar renderen niet. Een logo zonder URL
// (bv. verwijderd uit de mediatheek) rendert geen kapotte <img>.
$show_logos = $media_type === 'none' && $image_layout === 'logos';
$logos = !$show_logos ? [] : array_values(array_filter(
    array_map($get_image, array_filter($block['logos'] ?? [], 'is_array')),
    fn($logo) => $logo['url'] !== ''
));

// Alle klassen hieronder staan letterlijk uitgeschreven (geen 'gap-' . $x):
// Tailwind ziet anders niet dat ze bestaan (CLAUDE.md, Traps #2).
$logo_height = max(16, min(320, (int) ($block['logoHeight'] ?? 96)));
$logo_is_left = ($block['logoPosition'] ?? 'right') === 'left';
$logo_is_column = ($block['logoArrangement'] ?? 'row') === 'column';
$logo_align = $block['logoAlign'] ?? 'end';

// Kolomverhouding inhoud : logo's, gespiegeld wanneer de logo's links staan.
$logo_grid_class = match ([$block['logoColumns'] ?? 'equal', $logo_is_left]) {
    ['content', false] => 'lg:grid-cols-[3fr_2fr]',
    ['content', true] => 'lg:grid-cols-[2fr_3fr]',
    ['logos-narrow', false] => 'lg:grid-cols-[2fr_1fr]',
    ['logos-narrow', true] => 'lg:grid-cols-[1fr_2fr]',
    default => 'lg:grid-cols-2',
};

// Horizontale uitlijning geldt vanaf lg; op mobiel staan de logo's onder de
// inhoud en lijnen ze links uit, net als de tekst. In een kolom
// (flex-col) is horizontaal de cross-as, dus items-* i.p.v. justify-*.
$logo_align_class = $logo_is_column
    ? match ($logo_align) {
        'start' => 'lg:items-start',
        'center' => 'lg:items-center',
        default => 'lg:items-end',
    }
    : match ($logo_align) {
        'start' => 'lg:justify-start',
        'center' => 'lg:justify-center',
        default => 'lg:justify-end',
    };
$logo_vertical_class = match ($block['logoVerticalAlign'] ?? 'center') {
    'start' => 'lg:self-start',
    'end' => 'lg:self-end',
    default => 'lg:self-center',
};
$logo_gap_class = match ($block['logoGap'] ?? 'medium') {
    'small' => 'gap-4 lg:gap-6',
    'large' => 'gap-8 lg:gap-16',
    default => 'gap-6 lg:gap-10',
};
$logo_color_class = match ($block['logoColor'] ?? 'original') {
    'grayscale' => 'grayscale',
    'white' => 'brightness-0 invert',
    'black' => 'brightness-0',
    default => '',
};

$logo_wrapper_class = implode(' ', array_filter([
    !empty($block['logoHideOnMobile']) ? 'hidden lg:flex' : 'flex',
    $logo_is_column ? 'flex-col items-start' : 'flex-wrap items-center',
    $logo_gap_class,
    $logo_align_class,
    $logo_vertical_class,
    $logo_is_left ? 'lg:order-first' : '',
    'own-hero-logos',
]));

// Boven de inhoudskolom (en bij de side-layout boven de hele grid), niet erin:
// een lang pad gebruikt zo de volle blockbreedte voordat het wrapt. Buiten de
// "flex-1 items-center"-div hieronder, zodat alleen de kop/tekst/knoppen
// verticaal centreren. "not-prose" voorkomt dat de <ol> de pagina-brede
// ".prose"-lijstopmaak overneemt (zie CLAUDE.md, zelfde reden als
// own-header/-footer).
$breadcrumbs = $show_breadcrumbs ? ownframework_get_breadcrumbs('not-prose block mb-6 text-sm', !empty($is_preview)) : '';

/**
 * Letterlijke placeholdertekst, geen React-component — zie de docblock
 * hierboven. Single-quoted HTML-attributen om de dubbele aanhalingstekens in
 * de JSON-waarden (template/allowedBlocks) niet te moeten escapen.
 */
$hero_inner_blocks = '<InnerBlocks template=\'[["core/heading",{"level":1,"placeholder":"Titel…"}],["core/paragraph",{"placeholder":"Beschrijving…"}],["core/buttons",{}]]\' allowedBlocks=\'["core/heading","core/paragraph","core/buttons","core/list"]\' templateLock=\'false\' />';
?>
<section <?= $wrapper_attributes; ?>>
    <?php if ($media_type === 'image' && !$is_side_layout && $background_image['url'] !== '') : ?>
        <div class="<?= $bleed_class; ?>">
            <img src="<?= esc_url($background_image['url']); ?>" alt="<?= esc_attr($background_image['alt']); ?>" class="absolute inset-0 w-full h-full object-cover m-0!" style="object-position: <?= esc_attr($background_image_position); ?>;">
            <?= $overlay_html; ?>
        </div>
    <?php elseif ($media_type === 'slider' && !empty($slider_images)) : ?>
        <div class="<?= $bleed_class; ?>">
            <?php // .own-hero-pagination moet een kind van .swiper blijven — Swiper's
            // eigen CSS voor de paginatie-positie gebruikt een direct-child-selector
            // die anders niet matcht. De overlay staat om dezelfde reden óók binnen
            // .swiper (niet als sibling erbuiten): dan is de stapelvolgorde gewoon
            // wrapper (z-index:1) → overlay (z-2) → paginatie (Swiper's eigen
            // z-index:10), geen aparte override nodig.
            // De klasse "swiper-pagination" moet er wél handmatig bij: Swiper voegt
            // die alleen automatisch toe aan een element dat het zélf aanmaakt, niet
            // aan een eigen pagination.el zoals hier — zonder die klasse (die
            // position:absolute;z-index:10 draagt) blijft dit statisch gepositioneerd
            // ná .swiper-wrapper en wordt het afgesneden door .swiper's eigen
            // overflow:hidden.
            ?>
            <div class="w-full h-full swiper" data-own-hero-slider="<?= esc_attr($slider_effect); ?>">
                <div class="swiper-wrapper">
                    <?php foreach ($slider_images as $image) :
                        $resolved = $get_image($image);
                        $slide_position = ownframework_get_image_object_position($image['position'] ?? []); ?>
                        <div class="swiper-slide">
                            <img src="<?= esc_url($resolved['url']); ?>" alt="<?= esc_attr($resolved['alt']); ?>" class="w-full h-full object-cover m-0!" style="object-position: <?= esc_attr($slide_position); ?>;">
                        </div>
                    <?php endforeach; ?>
                </div>
                <?= $overlay_html; ?>
                <?php if ($show_pagination) : ?>
                    <div class="own-hero-pagination swiper-pagination w-full text-center" style="--own-pagination-color:<?= esc_attr($pagination_color); ?>;"></div>
                <?php endif; ?>
            </div>
        </div>
    <?php elseif ($media_type === 'video' && $video_url !== '') : ?>
        <div class="<?= $bleed_class; ?>">
            <video autoplay muted loop playsinline data-own-hero-video <?= $poster_image['url'] !== '' ? 'poster="' . esc_url($poster_image['url']) . '"' : ''; ?> class="absolute inset-0 w-full h-full object-cover m-0!">
                <source src="<?= esc_url($video_url); ?>" type="video/mp4">
            </video>
            <?= $overlay_html; ?>
        </div>
    <?php elseif ($media_type === 'image' && !$is_side_layout && $background_image['url'] === '' && !empty($is_preview)) : ?>
        <?php // Alleen in de editor: laat zien wáár de afbeelding komt. Op de live
        // site is er bewust geen "lege" front-end variant.
        ?>
        <div class="<?= $bleed_class; ?>">
            <div class="bg-gray-100 text-gray-400 inset-0 absolute flex items-center justify-center">
                <div class="flex flex-col gap-2 items-center">
                    <?= ownframework_get_icon('image', 'w-10 h-10 inline-block'); ?>
                    <span class="text-sm"><?php esc_html_e('Kies een afbeelding in de zijbalk', 'own-framework'); ?></span>
                </div>
            </div>
        </div>
    <?php elseif (!empty($flat_bg_style_parts)) : ?>
        <?php // Geen media: een effen kleur/verloop-hero (of de side-layout, die zijn
        // afbeelding niet als achtergrond maar apart naast de inhoud toont — zie
        // $is_side_layout hieronder) loopt zo tóch tot de randen van het scherm
        // i.p.v. te stoppen bij de section's eigen align-breedte.
        ?>
        <div class="<?= $bleed_class; ?>" style="<?= esc_attr(implode(';', $flat_bg_style_parts)); ?>"></div>
    <?php endif; ?>

    <?php // "own-hero-height" ACHTERAAN, nooit ervoor: bij "height":"auto" eindigt
    // $height_class op "lg:py-20" — een class-attribute mag nooit op een cijfer
    // eindigen (zie de docblock hierboven), dus de stabiele, altijd-op-een-
    // letter-eindigende class hoort na de utility-klassen, niet erop vooraf. ?>
    <div class="<?= esc_attr(trim($height_class . ' own-hero-height')); ?>">
        <div class="relative z-10 w-full flex flex-col">
            <?= $breadcrumbs; ?>
            <?php if ($is_side_layout) : ?>
                <div class="flex-1 grid lg:grid-cols-2 gap-6 lg:gap-10 items-stretch">
                    <?php // Order zonder "lg:"-prefix (i.p.v. alleen op desktop): anders
                    // stapelt dit op mobiel altijd in DOM-volgorde (kop/tekst boven de
                    // afbeelding), ongeacht de gekozen "Positie afbeelding" — die keuze
                    // moet ook op mobiel iets betekenen, niet alleen op desktop. ?>
                    <div class="<?= $image_position === 'left' ? 'order-2' : 'order-1'; ?> w-full h-full flex items-center">
                        <div class="prose <?= $has_media_background ? 'prose-invert' : ''; ?> max-w-none">
                            <?= $hero_inner_blocks; ?>
                        </div>
                    </div>
                    <div class="<?= $image_position === 'left' ? 'order-1' : 'order-2'; ?> w-full">
                        <?php if ($background_image['url'] !== '') : ?>
                            <img src="<?= esc_url($background_image['url']); ?>" alt="<?= esc_attr($background_image['alt']); ?>" class="rounded-xl aspect-square lg:aspect-3/2 lg:h-full w-full object-cover m-0!" style="object-position: <?= esc_attr($background_image_position); ?>;">
                        <?php elseif (!empty($is_preview)) : ?>
                            <div class="bg-gray-100 text-gray-400 rounded-xl aspect-square lg:aspect-auto lg:h-full w-full flex items-center justify-center">
                                <div class="flex flex-col gap-2 items-center">
                                    <?= ownframework_get_icon('image', 'w-10 h-10 inline-block'); ?>
                                    <span class="text-sm"><?php esc_html_e('Kies een afbeelding in de zijbalk', 'own-framework'); ?></span>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php elseif (!empty($logos)) : ?>
                <?php // Op mobiel altijd inhoud boven, logo's eronder; "Positie"
                // (lg:order-first) geldt pas vanaf lg. Hoogte via
                // --own-hero-logo-h, op mobiel 70% daarvan zodat grote logo's de
                // tekst daar niet wegdrukken. object-contain + w-auto: een logo
                // wordt nooit bijgesneden (zelfde aanpak als acf/logo-slider).
                // "m-0!" achteraan, zie de docblock bovenaan. ?>
                <div class="flex-1 grid <?= esc_attr($logo_grid_class); ?> gap-8 lg:gap-10 items-center">
                    <div class="prose <?= $has_media_background ? 'prose-invert' : ''; ?> max-w-2xl">
                        <?= $hero_inner_blocks; ?>
                    </div>
                    <div class="<?= esc_attr($logo_wrapper_class); ?>" style="--own-hero-logo-h:<?= (int) $logo_height; ?>px">
                        <?php foreach ($logos as $logo) : ?>
                            <img src="<?= esc_url($logo['url']); ?>" alt="<?= esc_attr($logo['alt']); ?>" class="h-[calc(var(--own-hero-logo-h)*0.7)] sm:h-(--own-hero-logo-h) w-auto max-w-full object-contain <?= esc_attr($logo_color_class); ?> m-0!">
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php else : ?>
                <div class="max-w-2xl flex-1 flex items-center">
                    <div class="prose <?= $has_media_background ? 'prose-invert' : ''; ?> max-w-none">
                        <?= $hero_inner_blocks; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>