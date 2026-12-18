<?php

declare(strict_types=1);

/*
 * Web runtime shell for the World Dataset.
 *
 * Web projects the World environment into a browser: Field remains the
 * world-anchored layer, Workspace is the transient current-intent layer, and
 * Carry remains the member-following layer for selected objects and controls.
 */
/** @var array{base_url:string} $world */
/** @var array{base_url:string} $api */
/** @var array{environment:string, debug:bool, url:string} $app */
/** @var array{base_url:string} $design */
/** @var string $title */
/** @var bool $authMode */
/** @var array<string, mixed>|null $fallbackDataset */
$authMode = $authMode ?? false;
$assetVersion = (string) filemtime(BASE_PATH . '/public/assets/css/runtime.css');
$scripts = [
    'common.js',
    'world-client.js',
    'auth-client.js',
    'dataset-parser.js',
    'state-indexer.js',
    'scene-model.js',
    'web-renderer.js',
    'theme-applier.js',
    'web-runtime.js',
];
$pageDescription = 'A web runtime projection of canonical World Datasets.';
$pageUrl = rtrim($app['url'], '/') . '/';
$designBaseUrl = rtrim($design['base_url'], '/');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></title>
    <meta name="description" content="<?= htmlspecialchars($pageDescription, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:site_name" content="Elonn">
    <meta property="og:type" content="website">
    <meta property="og:title" content="<?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:description" content="<?= htmlspecialchars($pageDescription, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:url" content="<?= htmlspecialchars($pageUrl, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:image" content="<?= htmlspecialchars($designBaseUrl, ENT_QUOTES, 'UTF-8') ?>/assets/logos/elonn-logo.png">
    <meta property="og:image:width" content="2560">
    <meta property="og:image:height" content="2560">
    <meta property="og:image:alt" content="Elonn logo">
    <link rel="icon" href="<?= htmlspecialchars($designBaseUrl, ENT_QUOTES, 'UTF-8') ?>/assets/logos/favicon.ico" sizes="any">
    <link rel="apple-touch-icon" href="<?= htmlspecialchars($designBaseUrl, ENT_QUOTES, 'UTF-8') ?>/assets/logos/apple-touch-icon.png">
    <link rel="stylesheet" href="<?= htmlspecialchars($designBaseUrl, ENT_QUOTES, 'UTF-8') ?>/css/tokens.css">
    <link rel="stylesheet" href="<?= htmlspecialchars($designBaseUrl, ENT_QUOTES, 'UTF-8') ?>/css/foundation.css">
    <link rel="stylesheet" href="<?= htmlspecialchars($designBaseUrl, ENT_QUOTES, 'UTF-8') ?>/css/components.css">
    <link rel="stylesheet" href="/assets/css/runtime.css?v=<?= htmlspecialchars($assetVersion, ENT_QUOTES, 'UTF-8') ?>">
    <?php foreach ($scripts as $script): ?>
        <?php $scriptVersion = (string) filemtime(BASE_PATH . '/public/assets/js/runtime-kit/' . $script); ?>
        <script src="/assets/js/runtime-kit/<?= htmlspecialchars($script, ENT_QUOTES, 'UTF-8') ?>?v=<?= htmlspecialchars($scriptVersion, ENT_QUOTES, 'UTF-8') ?>" defer></script>
    <?php endforeach; ?>
</head>
<body>
    <main
        class="runtime-shell"
        data-world-runtime
        data-world-base-url="<?= htmlspecialchars($world['base_url'], ENT_QUOTES, 'UTF-8') ?>"
        data-api-base-url="<?= htmlspecialchars($api['base_url'], ENT_QUOTES, 'UTF-8') ?>"
        data-design-base-url="<?= htmlspecialchars($designBaseUrl, ENT_QUOTES, 'UTF-8') ?>"
        <?php if ($authMode): ?>data-auth-mode="login"<?php endif; ?>
        data-runtime-name="web"
    >
        <h1 class="visually-hidden">Elonn Web Runtime</h1>

        <section class="runtime-workspace" aria-label="Elonn runtime workspace">
            <div class="space-projection" data-space-projection tabindex="0" aria-label="Space projection">
                <div class="space-projection__sky" aria-hidden="true"></div>
                <div class="space-projection__grid" aria-hidden="true"></div>
                <div class="space-projection__horizon" aria-hidden="true"></div>
                <div class="space-projection__north" aria-hidden="true"><span>N</span></div>
                <div class="space-projection__objects" data-layer-zone="space:space"></div>
            </div>

            <div class="carry-panel-stage" data-runtime-carry-panels></div>

            <?php if (!$authMode): ?><div data-workspace-panel-mount></div><?php endif; ?>

            <div class="runtime-notifications" aria-live="polite">
                <p class="space-projection__status" data-runtime-status>Preparing runtime request.</p>
                <div class="runtime-session" data-runtime-session></div>
            </div>
        </section>

        <noscript>
            <section class="noscript-runtime" aria-labelledby="noscript-heading">
                <h2 id="noscript-heading">World Dataset</h2>
                <?php if (is_array($fallbackDataset)): ?>
                    <p>
                        Server-rendered fallback for
                        <?= htmlspecialchars((string) ($fallbackDataset['id'] ?? 'runtime session'), ENT_QUOTES, 'UTF-8') ?>.
                        World actions require an interactive runtime.
                    </p>
                    <?php foreach (web_runtime_fallback_collections($fallbackDataset) as $collection): ?>
                        <article class="fallback-collection">
                            <h3><?= htmlspecialchars($collection['title'], ENT_QUOTES, 'UTF-8') ?></h3>
                            <p><?= htmlspecialchars($collection['summary'], ENT_QUOTES, 'UTF-8') ?></p>
                            <ul>
                                <?php foreach ($collection['objects'] as $object): ?>
                                    <li>
                                        <strong><?= htmlspecialchars($object['title'], ENT_QUOTES, 'UTF-8') ?></strong>
                                        <span><?= htmlspecialchars($object['type'], ENT_QUOTES, 'UTF-8') ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </article>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p>World Dataset fallback is unavailable. Runtime status is available at <a href="/ready">/ready</a>.</p>
                <?php endif; ?>
            </section>
        </noscript>
    </main>
</body>
</html>
<?php

/**
 * @param array<string, mixed> $dataset
 * @return array<int, array{title:string, summary:string, objects:array<int, array{title:string, type:string}>}>
 */
function web_runtime_fallback_collections(array $dataset): array
{
    // Reads the real top-level canonical text fields directly (dev.elonn canonical/object.md,
    // Canonical text fields), the same as the JS path (dataset-parser.js) already does -- never
    // aliasing `name` over a blank `title`, and never reading a Collection's content-nested
    // `name`/`description` as a guess for its own top-level `title`/`summary`. A generic
    // placeholder is shown only when the real field is itself genuinely blank, never as a
    // substitute for reading the wrong field.
    $objects = [];
    foreach (($dataset['objects'] ?? []) as $object) {
        if (is_array($object) && is_string($object['id'] ?? null)) {
            $title = (string) ($object['title'] ?? '');
            $objects[$object['id']] = [
                'title' => $title !== '' ? $title : 'Object',
                'type' => (string) ($object['type'] ?? 'object'),
            ];
        }
    }

    $collections = [];
    foreach (($dataset['collections'] ?? []) as $collection) {
        if (!is_array($collection)) {
            continue;
        }
        $content = is_array($collection['content'] ?? null) ? $collection['content'] : [];
        $items = [];
        foreach (($content['items'] ?? []) as $item) {
            $objectId = is_string($item) ? $item : (is_array($item) ? (string) ($item['object_id'] ?? $item['object'] ?? $item['id'] ?? '') : '');
            if (isset($objects[$objectId])) {
                $items[] = $objects[$objectId];
            }
        }
        $title = (string) ($collection['title'] ?? '');
        $collections[] = [
            'title' => $title !== '' ? $title : 'Collection',
            'summary' => (string) ($collection['summary'] ?? ''),
            'objects' => $items,
        ];
    }

    return $collections;
}
