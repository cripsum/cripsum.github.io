<?php
declare(strict_types=1);

/**
 * I mattoni delle schede delle impostazioni: righe, interruttori, campi e
 * finestre. Ogni testo che arriva qui e' testo semplice: lo si rende sicuro
 * qui dentro. Lo stile e' in assets/settings/settings.css (st-…), il
 * comportamento in settings.js:
 *
 *   data-st-open="nome"   apre la finestra <template data-st-dialog="nome">
 *   data-st-save          interruttore che si salva da solo
 *   data-st-do            pulsante che fa subito una cosa
 *   data-st-ask           chiede conferma prima di accendersi o di agire
 *   data-st-url           manda a un endpoint diverso da api/settings.php
 */

/** Attributi HTML da un elenco; true stampa solo il nome, null e false niente. */
function st_attrs(array $attrs): string
{
    $out = '';
    foreach ($attrs as $name => $value) {
        if ($value === null || $value === false) {
            continue;
        }
        $out .= ' ' . $name . ($value === true ? '' : '="' . auth_h((string)$value) . '"');
    }

    return $out;
}

/**
 * Una riga. $o:
 *   title, note   testo e spiegazione
 *   icon | face   icona Font Awesome o immagine a sinistra
 *   value, tone   a destra: il valore, con tone 'ok' in verde
 *   open | href | do   cosa apre, o l'azione che fa; senza, la riga non si tocca
 *   end           HTML gia' pronto a destra (pulsanti)
 *   id, danger, quiet (testo spento, per un elenco vuoto), attrs
 */
function st_row(array $o): string
{
    $tag = isset($o['open']) || isset($o['do']) ? 'button' : (isset($o['href']) ? 'a' : 'div');
    $attrs = ['class' => 'st-row' . (!empty($o['danger']) ? ' st-row--danger' : '') . (!empty($o['quiet']) ? ' st-row--quiet' : ''), 'id' => $o['id'] ?? null];
    if (isset($o['do'])) {
        $attrs += ['type' => 'button'] + st_do($o['do'], $o['ask'] ?? []);
    } elseif ($tag === 'button') {
        $attrs += ['type' => 'button', 'data-st-open' => $o['open'], 'aria-haspopup' => 'dialog'];
    } elseif ($tag === 'a') {
        $attrs += ['href' => $o['href']];
    }

    return '<' . $tag . st_attrs($attrs + ($o['attrs'] ?? [])) . '>'
        . st_lead($o)
        . '<span class="st-row__text"><b>' . auth_h((string)$o['title']) . '</b>'
        . (($o['note'] ?? '') !== '' ? '<small>' . auth_h((string)$o['note']) . '</small>' : '') . '</span>'
        . (($o['value'] ?? '') !== '' ? '<span class="st-row__value' . (($o['tone'] ?? '') === 'ok' ? ' is-ok' : '') . '">' . auth_h((string)$o['value']) . '</span>' : '')
        . ($o['end'] ?? '')
        . ($tag !== 'div' ? '<i class="fa-solid fa-chevron-right st-row__chev" aria-hidden="true"></i>' : '')
        . '</' . $tag . '>';
}

/** Gli attributi di un pulsante che agisce subito. $ask: title, text, ok, danger per chiedere prima conferma. */
function st_do(array $fields, array $ask = []): array
{
    return [
        'data-st-do' => json_encode(array_map('strval', $fields), JSON_UNESCAPED_SLASHES),
        'data-st-ask' => $ask['title'] ?? null,
        'data-st-ask-text' => $ask['text'] ?? null,
        'data-st-ask-ok' => $ask['ok'] ?? null,
        'data-st-ask-danger' => !empty($ask['danger']),
    ];
}

function st_lead(array $o): string
{
    if (isset($o['face'])) {
        return '<img class="st-row__face" src="' . auth_h((string)$o['face']) . '" alt="" width="44" height="44">';
    }

    return isset($o['icon']) ? '<span class="st-row__icon"><i class="' . auth_h((string)$o['icon']) . '" aria-hidden="true"></i></span>' : '';
}

/** Un interruttore che si salva da solo: $save e' cio' che manda (action e il resto), $name il campo quando e' acceso. */
function st_switch(bool $on, array $save, string $name = 'on', array $attrs = []): string
{
    return '<input' . st_attrs($attrs + [
        'type' => 'checkbox',
        'role' => 'switch',
        'class' => 'st-switch',
        'name' => $name,
        'value' => '1',
        'autocomplete' => 'off',
        'checked' => $on,
        'data-st-save' => json_encode($save, JSON_UNESCAPED_SLASHES),
    ]) . '>';
}

/** Una riga con l'interruttore: si tocca tutta. $o come st_row(), piu' on, save, name e attrs dell'interruttore. */
function st_switch_row(array $o): string
{
    return '<label' . st_attrs(['class' => 'st-row st-row--switch', 'id' => $o['id'] ?? null]) . '>'
        . st_lead($o)
        . '<span class="st-row__text"><b>' . auth_h((string)$o['title']) . '</b>'
        . (($o['note'] ?? '') !== '' ? '<small>' . auth_h((string)$o['note']) . '</small>' : '') . '</span>'
        . st_switch((bool)$o['on'], $o['save'], $o['name'] ?? 'on', $o['attrs'] ?? [])
        . '</label>';
}

/** Un gruppo di righe, con titolo e nota facoltativi. */
function st_block(string $title, array $rows, string $foot = '', ?string $id = null): string
{
    return '<div' . st_attrs(['class' => 'st-block', 'id' => $id]) . '>'
        . ($title !== '' ? '<h3>' . auth_h($title) . '</h3>' : '')
        . '<div class="st-card">' . implode('', $rows) . '</div>'
        . ($foot !== '' ? '<p class="st-foot">' . auth_h($foot) . '</p>' : '')
        . '</div>';
}

/** Un campo di un modulo. $o: type, hint, reveal (l'occhio), strength (la barra), attrs. */
function st_field(string $name, string $label, array $o = []): string
{
    $input = '<input' . st_attrs([
        'type' => $o['type'] ?? 'text',
        'name' => $name,
        'required' => $o['required'] ?? true,
        'data-st-strength' => $o['strength'] ?? false,
    ] + ($o['attrs'] ?? [])) . '>';
    if (($o['type'] ?? '') === 'password') {
        $input = '<span class="st-reveal">' . $input
            . '<button type="button" data-st-reveal aria-label="' . settings_e('password_show') . '"><i class="fa-solid fa-eye" aria-hidden="true"></i></button></span>';
    }

    return '<label class="st-field"><span class="st-field__label">' . auth_h($label) . '</span>' . $input
        . (isset($o['hint']) ? '<small>' . auth_h((string)$o['hint']) . '</small>' : '') . '</label>';
}

function st_textarea(string $name, string $label, string $value = '', array $o = []): string
{
    return '<label class="st-field"><span class="st-field__label">' . auth_h($label) . '</span>'
        . '<textarea' . st_attrs(['name' => $name, 'required' => $o['required'] ?? true, 'rows' => $o['rows'] ?? 5] + ($o['attrs'] ?? [])) . '>' . auth_h($value) . '</textarea>'
        . (isset($o['hint']) ? '<small>' . auth_h((string)$o['hint']) . '</small>' : '') . '</label>';
}

/**
 * Un menu a tendina come quelli dello shop e degli achievement, niente
 * <select> del browser. settings.js lo apre e ci si muove con la tastiera; il
 * valore scelto sta nel campo nascosto.
 *
 * @param array<string, string> $options valore => testo
 */
function st_select(string $name, string $label, array $options, string $selected): string
{
    $id = 'st-select-' . $name;
    $items = '';
    foreach ($options as $value => $text) {
        $items .= '<li' . st_attrs(['role' => 'option', 'id' => $id . '-' . $value, 'data-value' => (string)$value, 'aria-selected' => (string)$value === $selected ? 'true' : 'false'])
            . '><span>' . auth_h($text) . '</span><i class="fa-solid fa-check" aria-hidden="true"></i></li>';
    }

    return '<div class="st-field" data-st-select><span class="st-field__label" id="' . $id . '-label">' . auth_h($label) . '</span>'
        . '<input type="hidden" name="' . auth_h($name) . '" value="' . auth_h($selected) . '">'
        . '<button class="st-select" type="button" popovertarget="' . $id . '" aria-haspopup="listbox" aria-labelledby="' . $id . '-label ' . $id . '-value"><span id="' . $id . '-value">' . auth_h($options[$selected] ?? '') . '</span><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></button>'
        . '<ul class="st-select__menu" id="' . $id . '" popover role="listbox" tabindex="-1" aria-labelledby="' . $id . '-label">' . $items . '</ul></div>';
}

/** Una spunta o una scelta (type radio) con spiegazione. $o: type, value, note, required, checked, disabled. */
function st_check(string $name, string $label, array $o = []): string
{
    return '<label class="st-check"><input' . st_attrs([
        'type' => $o['type'] ?? 'checkbox',
        'name' => $name,
        'value' => $o['value'] ?? '1',
        'required' => $o['required'] ?? false,
        'checked' => $o['checked'] ?? false,
        'disabled' => $o['disabled'] ?? false,
    ]) . '><span>' . auth_h($label) . (($o['note'] ?? '') !== '' ? '<small>' . auth_h((string)$o['note']) . '</small>' : '') . '</span></label>';
}

function st_checks(string $legend, array $checks): string
{
    return '<fieldset class="st-checks"><legend class="st-field__label">' . auth_h($legend) . '</legend>' . implode('', $checks) . '</fieldset>';
}

/** Un valore da copiare: gia' scritto, oppure messo da settings.js ($fill: key, client_id, secret). */
function st_copybox(string $fill, string $label = '', string $value = ''): string
{
    return '<div class="st-copybox">' . ($label !== '' ? '<span class="st-field__label">' . auth_h($label) . '</span>' : '')
        . '<code' . st_attrs(['data-st-fill' => $fill !== '' ? $fill : null]) . '>' . auth_h($value) . '</code><button class="nx-btn nx-btn--outline nx-btn--sm" type="button" data-st-copy>' . settings_e('copy') . '</button></div>';
}

/** I campi che dimostrano chi sei: gli stessi che chiede account_reauthenticate(). */
function st_reauth_fields(array $user): string
{
    $method = account_reauth_method($user);
    $html = '';
    if (in_array($method, ['password', 'password_2fa'], true)) {
        $html .= '<input type="text" name="username" autocomplete="username" value="' . auth_h((string)$user['username']) . '" hidden>'
            . st_field('confirm_password', settings_t('re_password'), ['type' => 'password', 'attrs' => ['autocomplete' => 'current-password']]);
    }
    if (in_array($method, ['2fa', 'password_2fa'], true)) {
        $html .= st_field('confirm_code', settings_t('twofa_code_any'), ['attrs' => ['autocomplete' => 'one-time-code', 'maxlength' => 32, 'spellcheck' => 'false']]);
    }
    if ($method === 'username') {
        $html .= st_field('confirm_username', settings_t('re_username', (string)$user['username']), ['attrs' => ['autocomplete' => 'off', 'maxlength' => 20, 'spellcheck' => 'false', 'autocapitalize' => 'none']]);
    }

    return $html;
}

/** La password attuale, con lo username nascosto che serve ai gestori di password. */
function st_password_now(string $username): string
{
    return '<input type="text" name="username" autocomplete="username" value="' . auth_h($username) . '" hidden>'
        . st_field('current_password', settings_t('password_now'), ['type' => 'password', 'attrs' => ['autocomplete' => 'current-password']]);
}

/**
 * Una finestra con un modulo, aperta da data-st-open="$name".
 * $o: title, text, action, fields (HTML), ok, danger, url. Senza action: body (HTML) e
 * il solo pulsante che chiude, con il testo di close.
 */
function st_dialog(string $name, array $o): string
{
    $html = '<template data-st-dialog="' . auth_h($name) . '"><h2>' . auth_h($o['title']) . '</h2>'
        . (($o['text'] ?? '') !== '' ? '<p>' . auth_h($o['text']) . '</p>' : '');
    if (isset($o['action'])) {
        $html .= '<form novalidate' . st_attrs(['data-st-action' => $o['action'], 'data-st-url' => $o['url'] ?? null]) . '>' . ($o['fields'] ?? '')
            . '<p class="st-form-error" role="alert" hidden></p>'
            . '<div class="st-dialog__acts"><button class="nx-btn nx-btn--outline" type="button" data-st-close>' . settings_e('cancel') . '</button>'
            . '<button class="nx-btn ' . (!empty($o['danger']) ? 'nx-btn--danger' : 'nx-btn--primary') . '" type="submit">' . auth_h($o['ok']) . '</button></div></form>';
    } else {
        $html .= ($o['body'] ?? '') . '<div class="st-dialog__acts">'
            . '<button class="nx-btn nx-btn--primary" type="button" data-st-close>' . auth_h($o['close'] ?? settings_t('close')) . '</button></div>';
    }

    return $html . '</template>';
}
