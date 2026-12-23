<?php
/**
 * Render smoke test. Creates posts and changes options: throwaway sites only.
 * Run: wp eval-file wp-content/themes/own-framework/tests/render-smoke.php
 */
defined('ABSPATH') || exit(1);
if (!defined('OWN_SMOKE_TEST') || !OWN_SMOKE_TEST) {
    fwrite(STDERR, "Refusing to run: define OWN_SMOKE_TEST (throwaway sites only).\n");
    exit(1);
}

$theme = get_template_directory();
$problems = [];
$context = 'setup';
$count = 0;

error_reporting(E_ALL);
set_error_handler(function (int $no, string $msg, string $file, int $line) use (&$problems, &$context, $theme): bool {
    if (!(error_reporting() & $no)) {
        return false; // silenced with @
    }
    // Deprecations inside core or SCF are not ours to fix.
    if (($no & (E_DEPRECATED | E_USER_DEPRECATED)) && !str_starts_with($file, $theme)) {
        return true;
    }
    $problems[] = "$context: [$no] $msg in $file:$line";
    return true;
});
add_action('doing_it_wrong_run', function ($function, $message) use (&$problems, &$context) {
    $problems[] = "$context: doing_it_wrong $function: $message";
}, 10, 2);

if (!function_exists('get_field') || wp_get_theme()->get_template() !== 'own-framework') {
    fwrite(STDERR, "Secure Custom Fields or the theme is not active.\n");
    exit(1);
}

$expected = [];
foreach (glob("$theme/blocks/*/block.json") as $json) {
    $expected[] = json_decode(file_get_contents($json), true)['name'];
}
$registry = WP_Block_Type_Registry::get_instance();
$missing = array_filter($expected, fn($name) => !$registry->is_registered($name));
if ($missing || count($expected) < 40) {
    fwrite(STDERR, 'Blocks not registered: ' . implode(', ', $missing) . ' (' . count($expected) . " found)\n");
    exit(1);
}

$render = function (string $label, string $markup) use (&$context, &$count, &$problems): void {
    $context = $label;
    $count++;
    ob_start();
    try {
        $html = do_blocks($markup);
        do_shortcode($html);
    } catch (Throwable $e) {
        $problems[] = "$context: " . get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine();
    }
    ob_end_clean();
};

$patterns = array_filter(
    WP_Block_Patterns_Registry::get_instance()->get_all_registered(),
    fn($p) => str_starts_with($p['name'], 'own-framework/')
);
if (count($patterns) < count(glob("$theme/patterns/*.php"))) {
    fwrite(STDERR, "Not every file in patterns/ is registered.\n");
    exit(1);
}

$run = function (string $scene) use ($render, $expected, $patterns, $theme, &$context, &$count, &$problems): void {
    foreach ($expected as $name) {
        foreach (['{}', '{"align":"full"}', '{"align":""}'] as $attrs) {
            $render("$scene $name $attrs", "<!-- wp:$name $attrs /-->");
        }
        // Editor preview (SCF's own path, not WP_Block::render()).
        $context = "$scene preview $name";
        $count++;
        ob_start();
        try {
            acf_rendered_block(['name' => $name], '', true, get_the_ID());
        } catch (Throwable $e) {
            $problems[] = "$context: " . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine();
        }
        ob_end_clean();
    }
    foreach ($patterns as $pattern) {
        $render("$scene pattern {$pattern['name']}", $pattern['content']);
    }
    foreach (glob(__DIR__ . '/fixtures/*.html') as $file) {
        $render("$scene fixture " . basename($file), file_get_contents($file));
    }
    foreach (array_merge(glob("$theme/templates/*.html"), glob("$theme/parts/*.html")) as $file) {
        $render("$scene " . basename(dirname($file)) . '/' . basename($file), file_get_contents($file));
    }
};

// Scene 1: a site where nothing has been filled in yet.
$run('[empty]');

// Scene 2: one post of each type; some fields filled, most left empty.
$context = 'seed';
$ids = [];
foreach (['page', 'post', 'vacancy', 'agenda', 'verhaal', 'faq'] as $type) {
    if (!post_type_exists($type)) {
        fwrite(STDERR, "Post type $type is not registered.\n");
        exit(1);
    }
    $ids[$type] = wp_insert_post([
        'post_type' => $type,
        'post_status' => 'publish',
        'post_title' => "Smoke $type",
        'post_content' => '<!-- wp:paragraph --><p>Tekst</p><!-- /wp:paragraph -->',
    ], true);
    if (is_wp_error($ids[$type])) {
        fwrite(STDERR, "Cannot create $type.\n");
        exit(1);
    }
}
update_field('event_type', 'single', $ids['agenda']);
update_field('event_date', gmdate('Ymd', time() + WEEK_IN_SECONDS), $ids['agenda']);
do_action('acf/save_post', $ids['agenda']);
update_field('quote', 'Citaat', $ids['verhaal']);
update_field('contact', ['phone' => '010-1234567', 'email' => 'a@example.com'], 'option');

foreach ($ids as $type => $id) {
    query_posts(['p' => $id, 'post_type' => $type]);
    while (have_posts()) {
        the_post();
        $run("[single $type]");
    }
    wp_reset_query();
}

echo "$count renders, " . count($problems) . " problems\n";
foreach (array_slice(array_unique($problems), 0, 60) as $problem) {
    echo "$problem\n";
}
exit($problems ? 1 : 0);
