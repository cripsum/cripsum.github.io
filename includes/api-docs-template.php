<?php
/**
 * Documentazione delle API pubbliche (it/api-docs, en/api-docs).
 *
 * Le rotte, i parametri e gli errori vengono da includes/api/routes.php e
 * core.php; gli esempi da includes/api/examples.*.json. Qui ci sono solo i testi
 * delle guide. Senza JavaScript si legge tutto di seguito; con JavaScript si
 * vede una voce alla volta (assets/api-docs/api-docs.js).
 */
require_once __DIR__ . '/../config/session_init.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/theme.php';
require_once __DIR__ . '/api/openapi.php';
require_once __DIR__ . '/api/docs_guide.php';

if (isset($mysqli) && $mysqli instanceof mysqli && function_exists('checkBan')) {
    checkBan($mysqli);
}

$dxLang = isset($apiDocsLang) && in_array($apiDocsLang, ['it', 'en'], true) ? $apiDocsLang : 'en';
api_lang($dxLang);
$dxLi = $dxLang === 'en' ? 1 : 0;
$dxT = static fn(string $it, string $en): string => $dxLang === 'en' ? $en : $it;
$dxH = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$dxGuide = api_docs_guide_code($dxLang);

const API_DOCS_LANGUAGES = ['curl' => 'cURL', 'js' => 'JavaScript', 'python' => 'Python', 'node' => 'Node'];

/**
 * Il menu a tendina del sito. $groups: titolo => [valore => testo], titolo '' per nessuno.
 * Il valore sta nell'input nascosto: lo scrive selectMenu() in api-docs.js.
 */
$dxSelect = static function (string $id, string $label, array $groups, string $selected, string $name = '', string $attr = '') use ($dxH): void {
    $current = '';
    foreach ($groups as $options) {
        $current = $options[$selected] ?? $current;
    }
    ?>
    <div class="dx-select" data-dx-select<?= $attr ?>>
        <input type="hidden"<?= $name !== '' ? ' name="' . $dxH($name) . '"' : '' ?> value="<?= $dxH($selected) ?>">
        <button type="button" class="dx-select__btn" popovertarget="<?= $dxH($id) ?>" aria-haspopup="listbox" aria-expanded="false" aria-label="<?= $dxH($label . ': ' . $current) ?>" data-label="<?= $dxH($label) ?>"><span><?= $dxH($current) ?></span><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></button>
        <ul class="dx-select__menu" id="<?= $dxH($id) ?>" popover role="listbox" tabindex="-1" aria-label="<?= $dxH($label) ?>">
            <?php $n = 0; foreach ($groups as $title => $options): ?>
                <?php if ($title !== ''): ?><li class="dx-select__group" role="presentation"><?= $dxH($title) ?></li><?php endif; ?>
                <?php foreach ($options as $value => $text): ?><li role="option" id="<?= $dxH($id . '-' . $n++) ?>" data-value="<?= $dxH($value) ?>" aria-selected="<?= (string)$value === $selected ? 'true' : 'false' ?>"><span><?= $dxH($text) ?></span><i class="fa-solid fa-check" aria-hidden="true"></i></li><?php endforeach; ?>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php
};

/** Un riquadro di codice. $code: linguaggio => testo, o null se lo scrive il JavaScript. */
$dxCodeBox = static function (?array $code, string $fallback = '') use ($dxH, $dxT): void {
    $langs = $code === null ? API_DOCS_LANGUAGES : array_intersect_key(API_DOCS_LANGUAGES + ['html' => 'HTML', 'http' => 'HTTP'], $code);
    ?>
    <div class="dx-code"<?= $code === null ? ' data-dx-snippet' : '' ?>>
        <div class="dx-code__bar">
            <div class="dx-tabs" role="tablist">
                <?php $first = true; foreach ($langs as $key => $label): ?>
                    <button type="button" role="tab" data-dx-lang="<?= $key ?>" aria-selected="<?= $first ? 'true' : 'false' ?>"><?= $label ?></button>
                <?php $first = false; endforeach; ?>
            </div>
            <button class="dx-copy" type="button" data-dx-copy aria-label="<?= $dxH($dxT('Copia', 'Copy')) ?>"><i class="fa-regular fa-copy" aria-hidden="true"></i></button>
        </div>
        <?php if ($code === null): ?>
            <pre tabindex="0" data-dx-code="curl"><code><?= $dxH($fallback) ?></code></pre>
        <?php else: ?>
            <?php $first = true; foreach ($langs as $key => $label): ?>
                <pre tabindex="0" data-dx-code="<?= $key ?>"<?= $first ? '' : ' hidden' ?>><code><?= $dxH($code[$key]) ?></code></pre>
            <?php $first = false; endforeach; ?>
        <?php endif; ?>
    </div>
    <?php
};

/** Un riquadro con una risposta. */
$dxJsonBox = static function (string $title, string $json, string $attr = '') use ($dxH, $dxT): void {
    ?>
    <div class="dx-code"<?= $attr ?>>
        <div class="dx-code__bar">
            <span class="dx-code__title" data-dx-title><?= $dxH($title) ?></span>
            <button class="dx-copy" type="button" data-dx-copy aria-label="<?= $dxH($dxT('Copia', 'Copy')) ?>"><i class="fa-regular fa-copy" aria-hidden="true"></i></button>
        </div>
        <pre tabindex="0" data-dx-json><code><?= $dxH($json) ?></code></pre>
    </div>
    <?php
};
$dxPretty = static fn($v): string => (string)json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

// ── L'indice ────────────────────────────────────────────────────────────────
$dxSections = [
    [$dxT('Panoramica', 'Overview'), [['intro', $dxT('Introduzione', 'Introduction')], ['format', $dxT('Formato delle risposte', 'Response format')]]],
    [$dxT('Autenticazione', 'Authentication'), [['keys', $dxT('Chiavi personali', 'Personal keys')], ['connect', $dxT('Collega con Cripsum', 'Connect with Cripsum')], ['scopes', 'Scope']]],
];
foreach (API_GROUPS as $key => $g) {
    $items = [];
    foreach (api_routes_in($key) as $r) {
        $items[] = [$r['id'], $r['title'][$dxLi], $r['path'], $r['scope'] !== null];
    }
    $dxSections[] = [$g[$dxLi], $items];
}
$dxSections[] = [$dxT('Errori e limiti', 'Errors and limits'), [['errors', $dxT('Codici d\'errore', 'Error codes')], ['limits', $dxT('Limiti', 'Limits')], ['legacy', $dxT('Vecchi indirizzi', 'Legacy addresses')]]];

$dxTypeHint = static function (array $p) use ($dxT): string {
    $hint = match ($p['type']) {
        'int' => $dxT('numero', 'number') . (isset($p['min'], $p['max']) && $p['max'] <= 1000 ? ', ' . $p['min'] . '–' . $p['max'] : ''),
        'enum' => count($p['values']) <= 5 ? implode(' · ', $p['values']) : $dxT('una di queste', 'one of these'),
        'bool' => 'true · false',
        'date' => $dxT('data', 'date'),
        default => '',
    };

    return !empty($p['required']) ? $dxT('obbligatorio', 'required') : $hint;
};

$dxEndpoint = static function (array $route) use ($dxSelect, $dxH, $dxT, $dxLi, $dxLang, $dxCodeBox, $dxJsonBox, $dxPretty, $dxTypeHint): void {
    $sample = preg_replace_callback('/\{(\w+)\}/', static fn(array $m): string => (string)($route['params'][$m[1]]['example'] ?? $m[0]), $route['path']);
    $curl = 'curl ' . API_BASE . $sample . ($route['scope'] ? " \\\n  -H \"Authorization: Bearer \$CRIPSUM_TOKEN\"" : '');
    $example = api_example($route['id']);
    $params = $route['params'] + ['lang' => ['type' => 'enum', 'values' => ['it', 'en'], 'default' => 'it', 'text' => ['Lingua dei testi.', 'Language of the texts.']]];
    ?>
    <section class="dx-section" id="<?= $dxH($route['id']) ?>" data-dx-section data-dx-route="<?= $dxH($route['id']) ?>" aria-labelledby="t-<?= $dxH($route['id']) ?>">
        <div class="dx-main">
            <h2 id="t-<?= $dxH($route['id']) ?>"><?= $dxH($route['title'][$dxLi]) ?></h2>
            <p class="dx-lead"><?= $dxH($route['text'][$dxLi]) ?></p>
            <p class="dx-path"><span class="dx-get">GET</span><code><span>/v1</span><?= $dxH($route['path']) ?></code></p>
            <p class="dx-facts">
                <span><?= $dxH($dxT('Accesso', 'Access')) ?> <b><?= $route['scope'] ? $dxH($route['scope']) : $dxH($dxT('pubblico', 'public')) ?></b></span>
                <span><?= $route['ttl'] > 0 ? $dxH($dxT('Aggiornato ogni', 'Updated every')) . ' <b>' . ($route['ttl'] >= 60 ? ($route['ttl'] >= 300 ? intdiv($route['ttl'], 60) . ' min' : $route['ttl'] . ' s') : $route['ttl'] . ' s') . '</b>' : '<b>' . $dxH($dxT('Mai in cache', 'Never cached')) . '</b>' ?></span>
                <span><?= $dxH($dxT('Limite', 'Limit')) ?> <b><?= $dxH(($route['scope'] ? API_LIMIT_TOKEN : ($route['search'] ? API_LIMIT_IP : API_LIMIT_IP)) . ' ' . $dxT('al minuto', 'per minute')) ?></b></span>
            </p>

            <h3><?= $dxH($dxT('Parametri', 'Parameters')) ?></h3>
            <dl class="dx-params">
                <?php foreach ($params as $name => $p): ?>
                    <div>
                        <dt><code><?= $dxH($name) ?></code><small><?= $dxH($dxTypeHint($p)) ?></small></dt>
                        <dd>
                            <?= $dxH($p['text'][$dxLi]) ?><?php if (isset($p['default']) && $p['default'] !== false && $name !== 'lang'): ?> <?= $dxH($dxT('Di base', 'Default')) ?> <code><?= $dxH(is_bool($p['default']) ? 'true' : $p['default']) ?></code>.<?php endif; ?>
                            <?php if ($p['type'] === 'enum' && (count($p['values']) > 5 || !empty($p['required']))): ?>
                                <span class="dx-values"><?php foreach ($p['values'] as $v): ?><code><?= $dxH($v) ?></code><?php endforeach; ?></span>
                            <?php endif; ?>
                        </dd>
                    </div>
                <?php endforeach; ?>
            </dl>

            <h3><?= $dxH($dxT('Prova live', 'Try it live')) ?></h3>
            <form class="dx-try" data-dx-try novalidate>
                <div class="dx-try__fields">
                    <?php foreach ($route['params'] as $name => $p): ?>
                        <?php if ($p['type'] === 'enum' || $p['type'] === 'bool'):
                            $default = $p['default'] ?? null;
                            $options = [];
                            if (empty($p['required'])) {
                                $options[''] = $default !== null && $default !== false ? (is_bool($default) ? 'true' : (string)$default) : '—';
                            }
                            foreach ($p['type'] === 'bool' ? ['true', 'false'] : $p['values'] as $v) {
                                if ($default !== $v) {
                                    $options[(string)$v] = (string)$v;
                                }
                            }
                            $selected = (string)($p['example'] ?? '');
                            $selected = isset($options[$selected]) ? $selected : (string)array_key_first($options);
                            ?>
                            <div class="dx-field"><span><?= $dxH($name) ?></span><?php $dxSelect('dxs-' . $route['id'] . '-' . $name, $name, ['' => $options], $selected, $name); ?></div>
                        <?php else: ?>
                            <label class="dx-field"><span><?= $dxH($name) ?></span>
                                <input type="text" name="<?= $dxH($name) ?>" value="<?= $dxH($p['example'] ?? '') ?>" placeholder="<?= $dxH($p['default'] ?? '') ?>"<?= $p['type'] === 'int' ? ' inputmode="numeric"' : '' ?> autocomplete="off" autocapitalize="none" spellcheck="false"<?= !empty($p['required']) ? ' required' : '' ?>>
                            </label>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
                <label class="dx-field dx-try__token"><span><?= $dxH($route['scope'] ? $dxT('Token (resta in questa scheda)', 'Token (stays in this tab)') : $dxT('Token (facoltativo, resta in questa scheda)', 'Token (optional, stays in this tab)')) ?></span>
                    <span class="dx-token"><input type="password" data-dx-token data-no-strength placeholder="csk_…" autocomplete="off" autocapitalize="none" spellcheck="false"><button type="button" data-dx-eye aria-label="<?= $dxH($dxT('Mostra il token', 'Show token')) ?>" aria-pressed="false"><i class="fa-solid fa-eye" aria-hidden="true"></i></button></span>
                </label>
                <div class="dx-try__run">
                    <button class="dx-run" type="submit"><i class="fa-solid fa-play" aria-hidden="true"></i><span><?= $dxH($dxT('Esegui', 'Run')) ?></span></button>
                    <p class="dx-result" data-dx-result role="status" aria-live="polite"></p>
                </div>
            </form>

            <h3><?= $dxH($dxT('Errori', 'Errors')) ?></h3>
            <ul class="dx-errors"><?php foreach (api_route_errors($route) as $e): ?><li><code><?= API_ERRORS[$e][0] ?></code> <a href="#errors"><code><?= $e ?></code></a></li><?php endforeach; ?></ul>
        </div>
        <div class="dx-side">
            <?php $dxCodeBox(null, $curl); ?>
            <?php $dxJsonBox($dxT('Risposta', 'Response'), $example ? $dxPretty($example) : '', ' data-dx-response'); ?>
        </div>
    </section>
    <?php
};
?>
<!DOCTYPE html>
<html lang="<?= $dxLang ?>"<?= cripsum_theme_html_attr() ?>>

<head>
    <?php include __DIR__ . '/head-import.php'; ?>
    <title>Cripsum™ API</title>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <link rel="stylesheet" href="<?= cripsum_theme_asset('/assets/api-docs/api-docs.css') ?>">
    <?php cripsum_theme_head(); ?>
    <script src="<?= cripsum_theme_asset('/assets/api-docs/api-docs.js') ?>" defer></script>
</head>

<body class="dx-body">
    <?php include __DIR__ . '/navbar.php'; ?>

    <main class="dx-page" data-dx data-base="<?= API_BASE ?>" data-lang="<?= $dxLang ?>"
        data-t-copied="<?= $dxH($dxT('Copiato', 'Copied')) ?>" data-t-copy="<?= $dxH($dxT('Copia', 'Copy')) ?>" data-t-example="<?= $dxH($dxT('Esempio', 'Example')) ?>" data-t-response="<?= $dxH($dxT('Risposta', 'Response')) ?>"
        data-t-left="<?= $dxH($dxT('richieste rimaste', 'requests left')) ?>" data-t-missing="<?= $dxH($dxT('Manca %s.', '%s is missing.')) ?>" data-t-network="<?= $dxH($dxT('Nessuna risposta. Controlla la connessione.', 'No response. Check your connection.')) ?>" data-t-token="<?= $dxH($dxT('Serve un token.', 'A token is required.')) ?>" data-t-none="<?= $dxH($dxT('Niente con questo nome.', 'Nothing with this name.')) ?>" data-t-running="<?= $dxH($dxT('In corso…', 'Running…')) ?>">

        <div class="dx-mobile">
            <?php
            $dxJump = [];
            foreach ($dxSections as [$label, $items]) {
                $dxJump[$label] = array_column($items, 1, 0);
            }
            $dxSelect('dxJump', $dxT('Vai a', 'Go to'), $dxJump, 'intro', '', ' data-dx-jump');
            ?>
            <button type="button" class="dx-find" data-dx-find aria-label="<?= $dxH($dxT('Cerca', 'Search')) ?>" aria-expanded="false" aria-controls="dxNav" data-open="<?= $dxH($dxT('Cerca', 'Search')) ?>" data-close="<?= $dxH($dxT('Chiudi la ricerca', 'Close search')) ?>"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></button>
        </div>

        <aside class="dx-nav" id="dxNav" data-dx-nav>
            <div class="dx-search">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input type="search" data-dx-search placeholder="<?= $dxH($dxT('Cerca endpoint', 'Search endpoints')) ?>" aria-label="<?= $dxH($dxT('Cerca endpoint', 'Search endpoints')) ?>" autocomplete="off" spellcheck="false">
                <kbd aria-hidden="true">/</kbd>
                <button type="button" class="dx-search__clear" data-dx-clear aria-label="<?= $dxH($dxT('Cancella', 'Clear')) ?>" hidden><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
            </div>
            <nav aria-label="<?= $dxH($dxT('Indice', 'Index')) ?>">
                <?php foreach ($dxSections as [$label, $items]): ?>
                    <div class="dx-group" data-dx-group>
                        <p><?= $dxH($label) ?></p>
                        <ul>
                            <?php foreach ($items as $item): ?>
                                <li data-dx-find-in="<?= $dxH(mb_strtolower($label . ' ' . $item[1] . ' ' . ($item[2] ?? ''), 'UTF-8')) ?>"><a href="#<?= $dxH($item[0]) ?>"><span><?= $dxH($item[1]) ?></span><?php if (!empty($item[3])): ?><i class="fa-solid fa-lock" aria-label="<?= $dxH($dxT('serve un token', 'token required')) ?>"></i><?php endif; ?></a></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endforeach; ?>
                <p class="dx-none" data-dx-none hidden><?= $dxH($dxT('Niente con questo nome.', 'Nothing with this name.')) ?></p>
            </nav>
        </aside>

        <div class="dx-content">
            <h1 class="dx-hide">Cripsum™ API</h1>

            <section class="dx-section" id="intro" data-dx-section aria-labelledby="t-intro">
                <div class="dx-main">
                    <h2 id="t-intro"><?= $dxH($dxT('Le API di Cripsum™', 'The Cripsum™ API')) ?></h2>
                    <p class="dx-lead"><?= $dxH($dxT('Profili, statistiche, personaggi, duelli, classifiche e community, in JSON. Solo lettura, gratis, senza registrazione.', 'Profiles, stats, characters, duels, leaderboards and community, as JSON. Read only, free, no sign up.')) ?></p>
                    <p class="dx-path"><code><?= API_BASE ?></code></p>
                    <div class="dx-text">
                        <p><?= $dxT('Le rotte pubbliche si chiamano così come sono, da un server o da una pagina web. Per leggere dati privati serve un token: una <a href="#keys">chiave personale</a> per il tuo account, oppure <a href="#connect">«Collega con Cripsum»</a> per far entrare gli altri sul tuo sito.', 'Public routes can be called as they are, from a server or from a web page. To read private data you need a token: a <a href="#keys">personal key</a> for your own account, or <a href="#connect">"Connect with Cripsum"</a> to let other people in on your site.') ?></p>
                        <p><?= $dxT('Si vede solo chi ha il profilo visibile a tutti e non ha spento le statistiche in <a href="/it/impostazioni#developers">Impostazioni, Sviluppatori</a>. Email, messaggi e dati di accesso non escono mai.', 'You only see users with a public profile who did not turn their stats off in <a href="/en/impostazioni#developers">Settings, Developers</a>. Emails, messages and login data never leave.') ?></p>
                        <p><?= $dxT('La specifica è in <a href="/api/v1/openapi.json">OpenAPI 3.1</a>: puoi importarla in Postman, Insomnia o in un generatore di client.', 'The specification is in <a href="/api/v1/openapi.json?lang=en">OpenAPI 3.1</a>: you can import it in Postman, Insomnia or a client generator.') ?></p>
                    </div>
                    <h3><?= $dxH($dxT('Come si scrive un utente', 'How to write a user')) ?></h3>
                    <dl class="dx-params">
                        <div><dt><code>cripsum</code></dt><dd><?= $dxH($dxT('Username, poi alias. Anche con la chiocciola: @cripsum.', 'Username, then alias. Also with the at sign: @cripsum.')) ?></dd></div>
                        <div><dt><code>id:42</code></dt><dd><?= $dxH($dxT('L\'id di Cripsum.', 'The Cripsum id.')) ?></dd></div>
                        <div><dt><code>discord:1234…</code></dt><dd><?= $dxH($dxT('L\'account Discord collegato.', 'The linked Discord account.')) ?></dd></div>
                    </dl>
                </div>
                <div class="dx-side"><?php $dxCodeBox($dxGuide['intro']); ?></div>
            </section>

            <section class="dx-section" id="format" data-dx-section aria-labelledby="t-format">
                <div class="dx-main">
                    <h2 id="t-format"><?= $dxH($dxT('Formato delle risposte', 'Response format')) ?></h2>
                    <p class="dx-lead"><?= $dxH($dxT('Ogni risposta ha la stessa forma, anche gli errori.', 'Every response has the same shape, errors included.')) ?></p>
                    <dl class="dx-params">
                        <div><dt><code>success</code></dt><dd><?= $dxH($dxT('true se è andata bene.', 'true if it worked.')) ?></dd></div>
                        <div><dt><code>data</code></dt><dd><?= $dxH($dxT('I dati, o null se c\'è un errore.', 'The data, or null on error.')) ?></dd></div>
                        <div><dt><code>meta.timestamp</code></dt><dd><?= $dxH($dxT('Quando sono stati letti i dati.', 'When the data was read.')) ?></dd></div>
                        <div><dt><code>meta.cached</code></dt><dd><?= $dxH($dxT('true se arrivano dalla cache.', 'true if they come from the cache.')) ?></dd></div>
                        <div><dt><code>meta.pagination</code></dt><dd><?= $dxH($dxT('Solo negli elenchi: page, limit, total, pages.', 'Lists only: page, limit, total, pages.')) ?></dd></div>
                        <div><dt><code>error</code></dt><dd><?= $dxH($dxT('null, oppure code, message e a volte details.', 'null, or code, message and sometimes details.')) ?></dd></div>
                    </dl>
                    <div class="dx-text">
                        <p><?= $dxT('Le date sono ISO 8601. Con <code>lang=en</code> i testi arrivano in inglese. Le risposte pubbliche hanno un <code>ETag</code>: rimandalo in <code>If-None-Match</code> e se non è cambiato niente ricevi un 304 vuoto.', 'Dates are ISO 8601. With <code>lang=en</code> texts come in English. Public responses have an <code>ETag</code>: send it back in <code>If-None-Match</code> and if nothing changed you get an empty 304.') ?></p>
                        <p><?= $dxH($dxT('Nella v1 i campi non si tolgono e non cambiano tipo. Se ne possono aggiungere: ignora quelli che non conosci.', 'In v1 fields are never removed and never change type. New ones can be added: ignore those you do not know.')) ?></p>
                    </div>
                </div>
                <div class="dx-side">
                    <?php $dxJsonBox($dxT('Va bene', 'Success'), $dxPretty(['success' => true, 'data' => [['id' => 1, 'name' => 'Rin']], 'meta' => ['timestamp' => '2026-12-03T18:30:00+01:00', 'cached' => true, 'version' => API_VERSION, 'pagination' => ['page' => 1, 'limit' => 50, 'total' => 312, 'pages' => 7]], 'error' => null])); ?>
                    <?php $dxJsonBox($dxT('Errore', 'Error'), $dxPretty(['success' => false, 'data' => null, 'meta' => ['timestamp' => '2026-12-03T18:30:00+01:00', 'cached' => false, 'version' => API_VERSION], 'error' => ['code' => 'INVALID_PARAMETER', 'message' => API_ERRORS['INVALID_PARAMETER'][$dxLi + 1], 'details' => ['parameter' => 'limit', 'reason' => 'out_of_range']]])); ?>
                </div>
            </section>

            <section class="dx-section" id="keys" data-dx-section aria-labelledby="t-keys">
                <div class="dx-main">
                    <h2 id="t-keys"><?= $dxH($dxT('Chiavi personali', 'Personal keys')) ?></h2>
                    <p class="dx-lead"><?= $dxH($dxT('Per leggere il tuo account dal tuo sito, da un portfolio o da un overlay. La chiave è tua: la crei e la revochi quando vuoi.', 'To read your account from your site, a portfolio or an overlay. The key is yours: create and revoke it any time.')) ?></p>
                    <ol class="dx-steps">
                        <li><div><strong><?= $dxH($dxT('Crea la chiave', 'Create the key')) ?></strong><p><?= $dxT('In <a href="/it/impostazioni#developers">Impostazioni, Sviluppatori</a>. Scegli cosa può leggere e quando scade.', 'In <a href="/en/impostazioni#developers">Settings, Developers</a>. Choose what it can read and when it expires.') ?></p></div></li>
                        <li><div><strong><?= $dxH($dxT('Copiala', 'Copy it')) ?></strong><p><?= $dxH($dxT('Si vede una volta sola. Sul database c\'è solo la sua impronta.', 'It shows only once. The database only keeps its fingerprint.')) ?></p></div></li>
                        <li><div><strong><?= $dxH($dxT('Mandala nell\'intestazione', 'Send it in the header')) ?></strong><p><?= $dxT('<code>Authorization: Bearer csk_…</code>. Mai nell\'indirizzo: finirebbe nei log.', '<code>Authorization: Bearer csk_…</code>. Never in the address: it would end up in logs.') ?></p></div></li>
                    </ol>
                    <div class="dx-text">
                        <p><?= $dxH($dxT('Tienila su un server. Nel codice di una pagina la legge chiunque: se vuoi far entrare gli altri usa «Collega con Cripsum».', 'Keep it on a server. In page code anyone can read it: to let other people in use "Connect with Cripsum".')) ?></p>
                        <p><?= $dxH($dxT('Le chiavi smettono di valere con un ban, una richiesta di cancellazione dell\'account o il recupero della password.', 'Keys stop working with a ban, an account deletion request or a password reset.')) ?></p>
                    </div>
                </div>
                <div class="dx-side"><?php $dxCodeBox($dxGuide['keys']); ?></div>
            </section>

            <section class="dx-section" id="connect" data-dx-section aria-labelledby="t-connect">
                <div class="dx-main">
                    <h2 id="t-connect"><?= $dxH($dxT('Collega con Cripsum', 'Connect with Cripsum')) ?></h2>
                    <p class="dx-lead"><?= $dxH($dxT('Fai entrare sul tuo sito chi ha un account Cripsum e leggi le sue statistiche, solo quelle che sceglie di darti.', 'Let people with a Cripsum account in on your site and read their stats, only the ones they choose to share.')) ?></p>
                    <ol class="dx-steps">
                        <li><div><strong><?= $dxH($dxT('Registra la tua app', 'Register your app')) ?></strong><p><?= $dxT('In <a href="/it/impostazioni#developers">Impostazioni, Sviluppatori</a>: nome, sito e indirizzo di ritorno. Ricevi il client id. Un\'app «riservata», con un server, riceve anche un segreto.', 'In <a href="/en/impostazioni#developers">Settings, Developers</a>: name, website and return address. You get the client id. A "confidential" app, with a server, also gets a secret.') ?></p></div></li>
                        <li><div><strong><?= $dxH($dxT('Manda l\'utente su Cripsum', 'Send the user to Cripsum')) ?></strong><p><?= $dxT('A <code>/oauth/authorize</code>, con PKCE (<code>S256</code>) e uno <code>state</code> casuale di almeno 8 caratteri. Sono obbligatori tutti e due. Vede cosa chiedi e accetta.', 'To <code>/oauth/authorize</code>, with PKCE (<code>S256</code>) and a random <code>state</code> of at least 8 characters. Both are mandatory. They see what you ask for and accept.') ?></p></div></li>
                        <li><div><strong><?= $dxH($dxT('Scambia il codice con un token', 'Exchange the code for a token')) ?></strong><p><?= $dxT('Torna da te con <code>code</code> e <code>state</code>. Controlla lo state, poi chiama <code>/oauth/token</code>. Il codice vale 60 secondi e una volta sola.', 'They come back with <code>code</code> and <code>state</code>. Check the state, then call <code>/oauth/token</code>. The code lasts 60 seconds and works once.') ?></p></div></li>
                        <li><div><strong><?= $dxH($dxT('Leggi i suoi dati', 'Read their data')) ?></strong><p><?= $dxT('Con <code>Authorization: Bearer cat_…</code> sulle rotte di <a href="#me.profile">Il tuo account</a>. Il token dura un\'ora.', 'With <code>Authorization: Bearer cat_…</code> on the <a href="#me.profile">Your account</a> routes. The token lasts one hour.') ?></p></div></li>
                        <li><div><strong><?= $dxH($dxT('Rinnova quando scade', 'Refresh when it expires')) ?></strong><p><?= $dxT('Con il refresh token, che vale 30 giorni e cambia a ogni uso: salva sempre quello nuovo. Se uno già usato torna una seconda volta, il collegamento si chiude.', 'With the refresh token, which lasts 30 days and changes on every use: always store the new one. If a used one comes back, the connection is closed.') ?></p></div></li>
                        <li><div><strong><?= $dxH($dxT('Scollega', 'Disconnect')) ?></strong><p><?= $dxT('<code>POST /oauth/revoke</code> con <code>token</code> e <code>client_id</code>. L\'utente può farlo quando vuole dalle Impostazioni: da quel momento ricevi 401.', '<code>POST /oauth/revoke</code> with <code>token</code> and <code>client_id</code>. Users can do it any time from Settings: from then on you get 401.') ?></p></div></li>
                    </ol>

                    <h3><?= $dxH($dxT('Cosa puoi chiedere', 'What you can ask for')) ?></h3>
                    <dl class="dx-params">
                        <?php foreach (API_SCOPES as $key => $s): ?>
                            <div><dt><code><?= $dxH($key) ?></code><?php if ($key === 'profile:read'): ?><small><?= $dxH($dxT('di base', 'always')) ?></small><?php endif; ?></dt><dd><?= $dxH($s[2 + $dxLi]) ?></dd></div>
                        <?php endforeach; ?>
                    </dl>

                    <h3><?= $dxH($dxT('Regole', 'Rules')) ?></h3>
                    <ul class="dx-list">
                        <li><?= $dxH($dxT('L\'indirizzo di ritorno deve essere identico a uno registrato, https oppure http su localhost. Se non coincide l\'utente vede un errore e non torna da te.', 'The return address must be identical to a registered one, https or http on localhost. If it does not match, the user sees an error and does not come back to you.')) ?></li>
                        <li><?= $dxH($dxT('Il segreto di un\'app riservata sta solo sul tuo server. Si manda nel corpo (client_secret) o con Basic.', 'The secret of a confidential app belongs on your server only. Send it in the body (client_secret) or with Basic.')) ?></li>
                        <li><?= $dxH($dxT('Puoi creare fino a 5 app, con l\'email verificata e un account di almeno 7 giorni. Le app non verificate lo dicono nella pagina di consenso.', 'You can create up to 5 apps, with a verified email and an account at least 7 days old. Unverified apps say so on the consent page.')) ?></li>
                        <li><?= $dxT('I metadati sono in <a href="/.well-known/oauth-authorization-server">/.well-known/oauth-authorization-server</a>, per le librerie che li leggono da sole.', 'Metadata is in <a href="/.well-known/oauth-authorization-server">/.well-known/oauth-authorization-server</a>, for libraries that read it on their own.') ?></li>
                    </ul>
                </div>
                <div class="dx-side">
                    <p class="dx-side__label"><?= $dxH($dxT('1. Manda l\'utente su Cripsum', '1. Send the user to Cripsum')) ?></p>
                    <?php $dxCodeBox($dxGuide['connect1']); ?>
                    <p class="dx-side__label"><?= $dxH($dxT('2. Scambia il codice', '2. Exchange the code')) ?></p>
                    <?php $dxCodeBox($dxGuide['connect2']); ?>
                    <?php $dxJsonBox($dxT('Risposta', 'Response'), $dxPretty(['access_token' => 'cat_…', 'token_type' => 'Bearer', 'expires_in' => 3600, 'refresh_token' => 'crt_…', 'scope' => 'profile:read games:read'])); ?>
                    <p class="dx-side__label"><?= $dxH($dxT('3. Rinnova', '3. Refresh')) ?></p>
                    <?php $dxCodeBox($dxGuide['connect3']); ?>
                    <p class="dx-side__label"><?= $dxH($dxT('Il tuo pulsante', 'Your button')) ?></p>
                    <div class="dx-preview"><span class="dx-connect"><?= $dxH($dxT('Collega con Cripsum™', 'Connect with Cripsum™')) ?></span></div>
                    <?php $dxCodeBox($dxGuide['button']); ?>
                </div>
            </section>

            <section class="dx-section" id="scopes" data-dx-section aria-labelledby="t-scopes">
                <div class="dx-main">
                    <h2 id="t-scopes">Scope</h2>
                    <p class="dx-lead"><?= $dxH($dxT('Cosa può leggere un token. Nessuno permette di scrivere, e nessuno dà l\'email.', 'What a token can read. None can write, and none gives the email.')) ?></p>
                    <dl class="dx-params dx-params--wide">
                        <?php foreach (API_SCOPES as $key => $s): ?>
                            <div><dt><code><?= $dxH($key) ?></code></dt><dd><?= $dxH($s[2 + $dxLi]) ?>
                                <span class="dx-values"><?php foreach (api_routes() as $r): if ($r['scope'] === $key): ?><a href="#<?= $dxH($r['id']) ?>"><code><?= $dxH($r['path']) ?></code></a><?php endif; endforeach; ?></span>
                            </dd></div>
                        <?php endforeach; ?>
                    </dl>
                </div>
            </section>

            <?php foreach (array_keys(API_GROUPS) as $key): foreach (api_routes_in($key) as $route): $dxEndpoint($route); endforeach; endforeach; ?>

            <section class="dx-section" id="errors" data-dx-section aria-labelledby="t-errors">
                <div class="dx-main">
                    <h2 id="t-errors"><?= $dxH($dxT('Codici d\'errore', 'Error codes')) ?></h2>
                    <p class="dx-lead"><?= $dxT('Guarda <code>error.code</code>: il messaggio può cambiare, il codice no.', 'Check <code>error.code</code>: the message can change, the code does not.') ?></p>
                    <dl class="dx-params dx-params--wide">
                        <?php foreach (API_ERRORS as $key => $e): ?>
                            <div><dt><code><?= $key ?></code><small><?= $e[0] ?></small></dt><dd><?= $dxH($e[$dxLi + 1]) ?></dd></div>
                        <?php endforeach; ?>
                    </dl>
                    <div class="dx-text"><p><?= $dxT('<code>PROFILE_PRIVATE</code> e <code>STATS_HIDDEN</code> sono scelte dell\'utente: non riprovare di continuo. Chi è bannato o si sta cancellando risulta <code>USER_NOT_FOUND</code>.', '<code>PROFILE_PRIVATE</code> and <code>STATS_HIDDEN</code> are the user\'s choice: do not keep retrying. Banned users and accounts being deleted show up as <code>USER_NOT_FOUND</code>.') ?></p></div>
                </div>
            </section>

            <section class="dx-section" id="limits" data-dx-section aria-labelledby="t-limits">
                <div class="dx-main">
                    <h2 id="t-limits"><?= $dxH($dxT('Limiti', 'Limits')) ?></h2>
                    <p class="dx-lead"><?= $dxH($dxT('Al minuto. Le risposte dicono quante richieste ti restano.', 'Per minute. Responses tell you how many requests are left.')) ?></p>
                    <dl class="dx-params dx-params--wide">
                        <div><dt><code><?= API_LIMIT_IP ?></code></dt><dd><?= $dxH($dxT('Senza token, per indirizzo IP.', 'Without a token, per IP address.')) ?></dd></div>
                        <div><dt><code><?= API_LIMIT_TOKEN ?></code></dt><dd><?= $dxH($dxT('Per ogni token.', 'Per token.')) ?></dd></div>
                        <div><dt><code><?= API_LIMIT_USER ?></code></dt><dd><?= $dxH($dxT('Per utente, su tutti i suoi token.', 'Per user, across all their tokens.')) ?></dd></div>
                        <div><dt><code><?= API_LIMIT_SEARCH ?></code></dt><dd><?= $dxH($dxT('Rotte con la ricerca (q), per indirizzo IP.', 'Routes with search (q), per IP address.')) ?></dd></div>
                    </dl>
                    <dl class="dx-params dx-params--wide">
                        <div><dt><code>X-RateLimit-Limit</code></dt><dd><?= $dxH($dxT('Il limite.', 'The limit.')) ?></dd></div>
                        <div><dt><code>X-RateLimit-Remaining</code></dt><dd><?= $dxH($dxT('Quante ne restano.', 'How many are left.')) ?></dd></div>
                        <div><dt><code>X-RateLimit-Reset</code></dt><dd><?= $dxH($dxT('Quando si riparte, in secondi dal 1970.', 'When it resets, in seconds since 1970.')) ?></dd></div>
                        <div><dt><code>Retry-After</code></dt><dd><?= $dxH($dxT('Con un 429: tra quanti secondi riprovare.', 'With a 429: seconds to wait before retrying.')) ?></dd></div>
                    </dl>
                    <div class="dx-text"><p><?= $dxH($dxT('Le risposte pubbliche restano in cache da 30 secondi a 5 minuti: chiedere più spesso non dà dati più nuovi. Se hai bisogno di più, scrivici.', 'Public responses are cached from 30 seconds to 5 minutes: asking more often does not give fresher data. If you need more, write to us.')) ?></p></div>
                </div>
            </section>

            <section class="dx-section" id="legacy" data-dx-section aria-labelledby="t-legacy">
                <div class="dx-main">
                    <h2 id="t-legacy"><?= $dxH($dxT('Vecchi indirizzi', 'Legacy addresses')) ?></h2>
                    <p class="dx-lead"><?= $dxH($dxT('Funzionano come prima, su api.cripsum.com. Per le cose nuove usa le rotte di questa pagina.', 'They work as before, on api.cripsum.com. For new things use the routes on this page.')) ?></p>
                    <dl class="dx-params dx-params--wide">
                        <div><dt><code>/v1/users/:discordId</code></dt><dd><?= $dxT('Presenza Discord in formato Lanyard. Anche <a href="#users.presence">/users/{user}/presence</a>.', 'Discord presence in Lanyard format. Also <a href="#users.presence">/users/{user}/presence</a>.') ?></dd></div>
                        <div><dt><code>/v1/cripsum</code></dt><dd><?= $dxT('Indice. Ora <a href="/api/v1/">/api/v1/</a>.', 'Index. Now <a href="/api/v1/">/api/v1/</a>.') ?></dd></div>
                        <div><dt><code>/v1/cripsum/leaderboards/:type</code></dt><dd><?= $dxT('I primi dieci. Ora <a href="#leaderboards.get">/leaderboards/{type}</a>.', 'The top ten. Now <a href="#leaderboards.get">/leaderboards/{type}</a>.') ?></dd></div>
                        <div><dt><code>/v1/cripsum/banners</code></dt><dd><?= $dxT('I banner attivi. Ora <a href="#gacha.banners">/gacha/banners</a>.', 'Active banners. Now <a href="#gacha.banners">/gacha/banners</a>.') ?></dd></div>
                        <div><dt><code>/v1/cripsum/profiles/:username</code></dt><dd><?= $dxT('Profilo pubblico. Ora <a href="#users.profile">/users/{user}</a>.', 'Public profile. Now <a href="#users.profile">/users/{user}</a>.') ?></dd></div>
                    </dl>
                </div>
            </section>
        </div>
    </main>

    <script type="application/json" data-dx-data><?= json_encode(array_values(array_map(static fn(array $r): array => [
        'id' => $r['id'], 'path' => $r['path'], 'scope' => $r['scope'],
        'params' => array_map(static fn(array $p): array => ['in' => $p['in'] ?? 'query', 'required' => !empty($p['required'])], $r['params']),
    ], array_filter(api_routes(), static fn(array $r): bool => !$r['hidden']))), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>

    <?php include __DIR__ . '/' . ($dxLang === 'en' ? 'footer-en.php' : 'footer.php'); ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
</body>

</html>
