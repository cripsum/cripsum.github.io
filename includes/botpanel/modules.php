<?php
declare(strict_types=1);

/**
 * I moduli del bot: quali impostazioni ha ciascuno, e come si controllano.
 *
 * La stessa descrizione serve a due cose. La pagina la usa per disegnare i
 * campi (un canale diventa un menu dei canali, un elenco di ruoli diventa le
 * etichette dei ruoli); il salvataggio la usa per controllare quello che
 * arriva. Un campo che qui non c'e' non viene salvato, qualunque cosa mandi
 * il browser.
 *
 * Tipi di campo:
 *   bool                       interruttore
 *   int      min, max          numero intero
 *   text     max, multiline    testo
 *   choice   options           una scelta fra valori fissi (valore => etichetta)
 *   color                      colore esadecimale, o vuoto
 *   channel  kinds, need       un canale del server; `need` e' cio' che il bot
 *                              deve poterci fare (send, embed, private_threads…)
 *   roles    max, assign       ruoli del server; con `assign` sono ruoli che il
 *            mention           bot dara' a qualcuno, e valgono regole piu' strette;
 *                              con `mention` ruoli che il bot dovra' avvisare
 *   users    max               ID di utenti Discord
 *   list     max, item         elenco di oggetti, ognuno con i suoi campi
 *
 * `group` e' la famiglia sotto cui il modulo compare nel pannello: safety,
 * community o tools.
 *
 * Su qualsiasi campo: `required` (obbligatorio quando il modulo e' acceso),
 * `home` (esiste solo nel server di Cripsum) e, dentro un elenco, `when`
 * ([altro campo, valori]: c'e' solo se quello ha uno di quei valori).
 */

/**
 * @return array{it: string, en: string}
 */
function botpanel_t(string $it, string $en): array
{
    return ['it' => $it, 'en' => $en];
}

/**
 * @return array<string, array<string, mixed>>
 */
function botpanel_modules(): array
{
    $channelText = ['text', 'announcement'];

    // Un tipo di log: spento, nel canale principale o in uno tutto suo. Chiavi e
    // valori di partenza sono gli stessi di presence-bot/src/server-log/types.js.
    // `$files`: il bot ci ricarica degli allegati, quindi li' deve poterlo fare.
    $log = static fn(string $section, bool $on, string $it, string $en, bool $files = false): array => [
        'type' => 'log',
        'section' => $section,
        'default' => $on,
        'kinds' => $channelText,
        'need' => $files ? ['send', 'embed', 'attach'] : ['send', 'embed'],
        'label' => botpanel_t($it, $en),
    ];

    return [
        'general' => [
            'icon' => 'fa-user-shield',
            'toggle' => false,
            'ready' => true,
            'name' => botpanel_t('Staff', 'Staff'),
            'lead' => botpanel_t(
                'Chi può usare i comandi di staff di Poppy in questo server.',
                'Who can use Poppy\'s staff commands in this server.'
            ),
            'fields' => [
                'mod_role_ids' => [
                    'type' => 'roles',
                    'max' => 10,
                    'label' => botpanel_t('Chi può moderare', 'Who can moderate'),
                    'hint' => botpanel_t(
                        'Oltre a chi ha già i permessi di Discord per farlo.',
                        'On top of whoever already has the Discord permissions for it.'
                    ),
                ],
                'admin_role_ids' => [
                    'type' => 'roles',
                    'max' => 10,
                    'label' => botpanel_t('Chi può cambiare cosa scrive Poppy', 'Who can change what Poppy posts'),
                    'hint' => botpanel_t(
                        'Benvenuto, embed e pannelli. Oltre a chi ha «Gestisci server».',
                        'Welcome, embeds and panels. On top of whoever has "Manage Server".'
                    ),
                ],
            ],
        ],

        'moderation' => [
            'icon' => 'fa-shield-halved',
            'group' => 'safety',
            'toggle' => true,
            'default_enabled' => true,
            'ready' => true,
            'name' => botpanel_t('Moderazione', 'Moderation'),
            'lead' => botpanel_t(
                'I comandi /mod funzionano da subito per chi ha già i permessi su Discord. Qui decidi dove resta traccia e cosa succede da solo.',
                'The /mod commands work right away for anyone who already has the Discord permissions. Here you decide where the trail goes and what happens on its own.'
            ),
            'fields' => [
                'log_channel_id' => [
                    'type' => 'channel',
                    'kinds' => $channelText,
                    'need' => ['send', 'embed'],
                    'label' => botpanel_t('Canale dei log', 'Log channel'),
                    'hint' => botpanel_t(
                        'Ogni azione finisce qui, con chi l\'ha fatta e perché.',
                        'Every action lands here, with who did it and why.'
                    ),
                ],
                'dm_notice' => [
                    'type' => 'bool',
                    'default' => true,
                    'label' => botpanel_t('Avvisa in privato', 'Notify in DMs'),
                    'hint' => botpanel_t(
                        'Il membro riceve un messaggio con il motivo prima della sanzione.',
                        'The member gets a message with the reason before the action.'
                    ),
                ],
                'warn_expiry_days' => [
                    'type' => 'choice',
                    'default' => 0,
                    'options' => [
                        0 => botpanel_t('Mai', 'Never'),
                        30 => botpanel_t('Dopo 30 giorni', 'After 30 days'),
                        90 => botpanel_t('Dopo 90 giorni', 'After 90 days'),
                        180 => botpanel_t('Dopo 6 mesi', 'After 6 months'),
                        365 => botpanel_t('Dopo un anno', 'After a year'),
                    ],
                    'label' => botpanel_t('I warn scadono', 'Warnings expire'),
                    'hint' => botpanel_t(
                        'Un warn scaduto resta nello storico ma non conta più per le sanzioni automatiche.',
                        'An expired warning stays in the history but no longer counts toward automatic actions.'
                    ),
                ],
                'thresholds' => [
                    'type' => 'list',
                    'max' => 5,
                    'label' => botpanel_t('Sanzioni automatiche', 'Automatic actions'),
                    'hint' => botpanel_t(
                        'Quando i warn attivi di un membro arrivano a una soglia, Poppy applica la sanzione da solo e lo scrive nei log.',
                        'When a member\'s active warnings reach a threshold, Poppy applies the action on its own and logs it.'
                    ),
                    'add' => botpanel_t('Aggiungi soglia', 'Add threshold'),
                    'item' => [
                        'count' => [
                            'type' => 'int',
                            'min' => 2,
                            'max' => 20,
                            'default' => 3,
                            'label' => botpanel_t('Warn attivi', 'Active warnings'),
                        ],
                        'action' => [
                            'type' => 'choice',
                            'default' => 'timeout',
                            'options' => [
                                'timeout' => botpanel_t('Timeout', 'Timeout'),
                                'kick' => botpanel_t('Espulsione', 'Kick'),
                                'ban' => botpanel_t('Ban', 'Ban'),
                            ],
                            'label' => botpanel_t('Sanzione', 'Action'),
                        ],
                        'duration' => [
                            'type' => 'choice',
                            'default' => 3600,
                            'options' => [
                                600 => botpanel_t('10 minuti', '10 minutes'),
                                3600 => botpanel_t('1 ora', '1 hour'),
                                86400 => botpanel_t('1 giorno', '1 day'),
                                604800 => botpanel_t('1 settimana', '1 week'),
                            ],
                            'label' => botpanel_t('Durata del timeout', 'Timeout length'),
                        ],
                    ],
                ],
            ],
        ],

        'verify' => [
            'icon' => 'fa-user-check',
            'group' => 'safety',
            'toggle' => true,
            'default_enabled' => false,
            'ready' => true,
            'name' => botpanel_t('Verifica', 'Verification'),
            'lead' => botpanel_t('Un messaggio con un pulsante: chi lo preme riceve il ruolo di base, e Poppy gli dà o toglie gli altri che scegli.', 'A message with a button: whoever presses it gets the base role, and Poppy gives or takes the others you pick.'),
            'fields' => [
                'base_role_ids' => [
                    'type' => 'roles',
                    'max' => 1,
                    'assign' => true,
                    'required' => true,
                    'label' => botpanel_t('Ruolo di base', 'Base role'),
                    'hint' => botpanel_t('Chi ce l\'ha è verificato.', 'Whoever has it is verified.'),
                ],
                'add_role_ids' => [
                    'type' => 'roles',
                    'max' => 5,
                    'assign' => true,
                    'label' => botpanel_t('Altri ruoli da dare', 'Other roles to give'),
                ],
                'remove_role_ids' => [
                    'type' => 'roles',
                    'max' => 5,
                    'assign' => true,
                    'label' => botpanel_t('Ruoli da togliere', 'Roles to take away'),
                ],
                'waiting_role_ids' => [
                    'type' => 'roles',
                    'max' => 1,
                    'assign' => true,
                    'label' => botpanel_t('Ruolo di chi aspetta', 'Role while waiting'),
                    'hint' => botpanel_t('Poppy lo dà a chi entra e lo toglie alla verifica.', 'Poppy gives it on join and takes it away on verification.'),
                ],
                'press_again' => [
                    'type' => 'choice',
                    'default' => 'keep',
                    'options' => [
                        'keep' => botpanel_t('Non succede niente', 'Nothing happens'),
                        'undo' => botpanel_t('La verifica si annulla', 'The verification is undone'),
                    ],
                    'label' => botpanel_t('Chi preme di nuovo il pulsante', 'Pressing the button again'),
                ],
                'check' => [
                    'type' => 'choice',
                    'default' => 'button',
                    'options' => [
                        'button' => botpanel_t('Basta premere', 'Just press'),
                        'emoji' => botpanel_t('Bisogna scegliere l\'emoji giusta', 'Pick the right emoji'),
                    ],
                    'label' => botpanel_t('Controllo contro i bot', 'Check against bots'),
                ],
                'min_account_days' => [
                    'type' => 'choice',
                    'default' => 0,
                    'options' => [
                        0 => botpanel_t('Nessuna', 'None'),
                        1 => botpanel_t('1 giorno', '1 day'),
                        3 => botpanel_t('3 giorni', '3 days'),
                        7 => botpanel_t('Una settimana', 'A week'),
                        30 => botpanel_t('Un mese', 'A month'),
                    ],
                    'label' => botpanel_t('Età minima dell\'account Discord', 'Minimum Discord account age'),
                    'hint' => botpanel_t('Chi è più nuovo aspetta, o lo fa entrare lo staff con /verify.', 'Newer accounts wait, or the staff lets them in with /verify.'),
                ],
                'kick_hours' => [
                    'type' => 'choice',
                    'default' => 0,
                    'options' => [
                        0 => botpanel_t('Mai', 'Never'),
                        24 => botpanel_t('Dopo un giorno', 'After a day'),
                        72 => botpanel_t('Dopo 3 giorni', 'After 3 days'),
                        168 => botpanel_t('Dopo una settimana', 'After a week'),
                    ],
                    'label' => botpanel_t('Espelli chi non si verifica', 'Kick whoever doesn\'t verify'),
                    'hint' => botpanel_t('Solo chi ha il ruolo di chi aspetta e nessun altro.', 'Only members with the waiting role and no other.'),
                ],
                'welcome_after' => [
                    'type' => 'bool',
                    'default' => false,
                    'label' => botpanel_t('Benvenuto dopo la verifica', 'Welcome after verification'),
                    'hint' => botpanel_t('Il messaggio di benvenuto esce quando si verificano, non quando entrano.', 'The welcome message goes out when they verify, not when they join.'),
                ],
                'log_channel_id' => [
                    'type' => 'channel',
                    'kinds' => $channelText,
                    'need' => ['send', 'embed'],
                    'label' => botpanel_t('Canale dei log', 'Log channel'),
                ],
                'panel_title' => [
                    'type' => 'text',
                    'max' => 100,
                    'default' => 'Verification',
                    'label' => botpanel_t('Titolo del messaggio', 'Message title'),
                ],
                'panel_description' => [
                    'type' => 'text',
                    'max' => 2000,
                    'multiline' => true,
                    'default' => 'Press the button below to get access to the server.',
                    'label' => botpanel_t('Testo del messaggio', 'Message text'),
                ],
                'panel_color' => [
                    'type' => 'color',
                    'default' => '#3ba55d',
                    'label' => botpanel_t('Colore', 'Colour'),
                ],
                'button_label' => [
                    'type' => 'text',
                    'max' => 80,
                    'default' => 'Verify',
                    'label' => botpanel_t('Scritta del pulsante', 'Button label'),
                ],
                'button_emoji' => [
                    'type' => 'text',
                    'max' => 64,
                    'default' => '✅',
                    'label' => botpanel_t('Emoji del pulsante', 'Button emoji'),
                ],
            ],
        ],

        'automod' => [
            'icon' => 'fa-shield',
            'group' => 'safety',
            'toggle' => true,
            'default_enabled' => false,
            'ready' => true,
            'name' => botpanel_t('Protezione', 'Protection'),
            'lead' => botpanel_t('Toglie da sola truffe, inviti, spam e parole vietate, e ferma gli ingressi in massa. Lo staff non viene mai toccato.', 'Removes scams, invites, spam and blocked words on its own, and stops mass joins. The staff is never touched.'),
            'fields' => [
                'scam' => [
                    'type' => 'choice',
                    'default' => 'timeout',
                    'options' => [
                        'off' => botpanel_t('Lascia stare', 'Leave it'),
                        'delete' => botpanel_t('Cancella', 'Delete'),
                        'warn' => botpanel_t('Cancella e dai un warn', 'Delete and warn'),
                        'timeout' => botpanel_t('Cancella e metti in timeout', 'Delete and time out'),
                    ],
                    'label' => botpanel_t('Link truffa', 'Scam links'),
                    'hint' => botpanel_t('Siti che imitano Discord o Steam, e i falsi regali.', 'Sites posing as Discord or Steam, and fake gifts.'),
                ],
                'invites' => [
                    'type' => 'choice',
                    'default' => 'delete',
                    'options' => [
                        'off' => botpanel_t('Lascia stare', 'Leave it'),
                        'delete' => botpanel_t('Cancella', 'Delete'),
                        'warn' => botpanel_t('Cancella e dai un warn', 'Delete and warn'),
                        'timeout' => botpanel_t('Cancella e metti in timeout', 'Delete and time out'),
                    ],
                    'label' => botpanel_t('Inviti ad altri server', 'Invites to other servers'),
                ],
                'links' => [
                    'type' => 'choice',
                    'default' => 'off',
                    'options' => [
                        'off' => botpanel_t('Lascia stare', 'Leave it'),
                        'delete' => botpanel_t('Cancella', 'Delete'),
                        'warn' => botpanel_t('Cancella e dai un warn', 'Delete and warn'),
                        'timeout' => botpanel_t('Cancella e metti in timeout', 'Delete and time out'),
                    ],
                    'label' => botpanel_t('Altri link', 'Other links'),
                ],
                'allowed_domains' => [
                    'type' => 'text',
                    'max' => 2000,
                    'multiline' => true,
                    'default' => "youtube.com\nyoutu.be\ntenor.com\ngiphy.com\nklipy.com\nspotify.com\ntwitch.tv\ntiktok.com\ninstagram.com\ncripsum.com",
                    'label' => botpanel_t('Siti sempre ammessi', 'Sites always allowed'),
                    'hint' => botpanel_t('Uno per riga.', 'One per line.'),
                ],
                'words' => [
                    'type' => 'choice',
                    'default' => 'off',
                    'options' => [
                        'off' => botpanel_t('Lascia stare', 'Leave it'),
                        'delete' => botpanel_t('Cancella', 'Delete'),
                        'warn' => botpanel_t('Cancella e dai un warn', 'Delete and warn'),
                        'timeout' => botpanel_t('Cancella e metti in timeout', 'Delete and time out'),
                    ],
                    'label' => botpanel_t('Parole vietate', 'Blocked words'),
                ],
                'words_list' => [
                    'type' => 'text',
                    'max' => 3000,
                    'multiline' => true,
                    'label' => botpanel_t('Elenco delle parole', 'Word list'),
                    'hint' => botpanel_t('Una per riga. Con *parola* si trova anche dentro un\'altra.', 'One per line. *word* also finds it inside another one.'),
                ],
                'spam' => [
                    'type' => 'choice',
                    'default' => 'timeout',
                    'options' => [
                        'off' => botpanel_t('Lascia stare', 'Leave it'),
                        'delete' => botpanel_t('Cancella', 'Delete'),
                        'warn' => botpanel_t('Cancella e dai un warn', 'Delete and warn'),
                        'timeout' => botpanel_t('Cancella e metti in timeout', 'Delete and time out'),
                    ],
                    'label' => botpanel_t('Spam', 'Spam'),
                    'hint' => botpanel_t('Troppi messaggi di fila, o lo stesso ripetuto.', 'Too many messages in a row, or the same one repeated.'),
                ],
                'spam_messages' => [
                    'type' => 'int',
                    'min' => 3,
                    'max' => 20,
                    'default' => 6,
                    'label' => botpanel_t('Messaggi in 5 secondi', 'Messages in 5 seconds'),
                ],
                'mentions' => [
                    'type' => 'choice',
                    'default' => 'delete',
                    'options' => [
                        'off' => botpanel_t('Lascia stare', 'Leave it'),
                        'delete' => botpanel_t('Cancella', 'Delete'),
                        'warn' => botpanel_t('Cancella e dai un warn', 'Delete and warn'),
                        'timeout' => botpanel_t('Cancella e metti in timeout', 'Delete and time out'),
                    ],
                    'label' => botpanel_t('Troppe menzioni', 'Too many mentions'),
                ],
                'mentions_max' => [
                    'type' => 'int',
                    'min' => 2,
                    'max' => 30,
                    'default' => 6,
                    'label' => botpanel_t('Menzioni in un messaggio', 'Mentions in one message'),
                ],
                'caps' => [
                    'type' => 'choice',
                    'default' => 'off',
                    'options' => [
                        'off' => botpanel_t('Lascia stare', 'Leave it'),
                        'delete' => botpanel_t('Cancella', 'Delete'),
                        'warn' => botpanel_t('Cancella e dai un warn', 'Delete and warn'),
                        'timeout' => botpanel_t('Cancella e metti in timeout', 'Delete and time out'),
                    ],
                    'label' => botpanel_t('Tutto maiuscolo', 'All caps'),
                ],
                'timeout_minutes' => [
                    'type' => 'choice',
                    'default' => 10,
                    'options' => [
                        5 => botpanel_t('5 minuti', '5 minutes'),
                        10 => botpanel_t('10 minuti', '10 minutes'),
                        60 => botpanel_t('1 ora', '1 hour'),
                        1440 => botpanel_t('1 giorno', '1 day'),
                    ],
                    'label' => botpanel_t('Durata del timeout', 'Timeout length'),
                ],
                'raid' => [
                    'type' => 'choice',
                    'default' => 'alert',
                    'options' => [
                        'off' => botpanel_t('Non guardare', 'Don\'t watch'),
                        'alert' => botpanel_t('Avvisa lo staff', 'Alert the staff'),
                        'timeout' => botpanel_t('Avvisa e metti in timeout chi entra', 'Alert and time out whoever joins'),
                        'kick' => botpanel_t('Avvisa ed espelli chi entra', 'Alert and kick whoever joins'),
                    ],
                    'label' => botpanel_t('Ingressi in massa', 'Mass joins'),
                    'hint' => botpanel_t('Dura 10 minuti. Lo staff la comanda con /raid.', 'Lasts 10 minutes. The staff controls it with /raid.'),
                ],
                'raid_joins' => [
                    'type' => 'int',
                    'min' => 4,
                    'max' => 60,
                    'default' => 8,
                    'label' => botpanel_t('Ingressi in un minuto', 'Joins in a minute'),
                ],
                'alert_role_ids' => [
                    'type' => 'roles',
                    'max' => 3,
                    'label' => botpanel_t('Ruoli da avvisare', 'Roles to alert'),
                ],
                'exempt_role_ids' => [
                    'type' => 'roles',
                    'max' => 10,
                    'label' => botpanel_t('Ruoli che non controlla', 'Roles it skips'),
                ],
                'log_channel_id' => [
                    'type' => 'channel',
                    'kinds' => $channelText,
                    'need' => ['send', 'embed'],
                    'label' => botpanel_t('Canale dei log', 'Log channel'),
                    'hint' => botpanel_t('Vuoto: usa quello della moderazione.', 'Empty: uses the moderation one.'),
                ],
                'exempt_channels' => [
                    'type' => 'list',
                    'max' => 15,
                    'label' => botpanel_t('Canali che non controlla', 'Channels it skips'),
                    'add' => botpanel_t('Aggiungi canale', 'Add channel'),
                    'item' => [
                        'channel_id' => [
                            'type' => 'channel',
                            'kinds' => $channelText,
                            'required' => true,
                            'label' => botpanel_t('Canale', 'Channel'),
                        ],
                    ],
                ],
            ],
        ],

        'messages' => [
            'icon' => 'fa-message',
            'group' => 'community',
            'toggle' => true,
            'default_enabled' => false,
            'ready' => true,
            'name' => botpanel_t('Messaggi', 'Messages'),
            'lead' => botpanel_t(
                'Quello che Poppy scrive da solo quando succede qualcosa, e i messaggi fissi che pubblichi tu, come le regole.',
                'What Poppy writes on its own when something happens, and the fixed messages you post yourself, like the rules.'
            ),
            'fields' => [
                'autorole_ids' => [
                    'type' => 'roles',
                    'max' => 5,
                    'assign' => true,
                    'label' => botpanel_t('Ruoli dati all\'ingresso', 'Roles given on join'),
                    'hint' => botpanel_t(
                        'Poppy li assegna a chi entra. Solo ruoli sotto il suo e senza permessi di moderazione.',
                        'Poppy gives them to whoever joins. Only roles below its own and without moderation permissions.'
                    ),
                ],
            ],
        ],

        'levels' => [
            'icon' => 'fa-ranking-star',
            'group' => 'community',
            'toggle' => true,
            'default_enabled' => false,
            'ready' => true,
            'name' => botpanel_t('Livelli', 'Levels'),
            'lead' => botpanel_t('Chi scrive sale di livello e a certi livelli prende un ruolo.', 'Writing earns levels, and certain levels earn a role.'),
            'fields' => [
                'xp_speed' => [
                    'type' => 'choice',
                    'default' => 'normal',
                    'options' => [
                        'slow' => botpanel_t('Lenta', 'Slow'),
                        'normal' => botpanel_t('Normale', 'Normal'),
                        'fast' => botpanel_t('Veloce', 'Fast'),
                    ],
                    'label' => botpanel_t('Velocità', 'Speed'),
                ],
                'announce' => [
                    'type' => 'choice',
                    'default' => 'here',
                    'options' => [
                        'here' => botpanel_t('Dove si stava scrivendo', 'Where they were writing'),
                        'channel' => botpanel_t('In un canale', 'In a channel'),
                        'off' => botpanel_t('Da nessuna parte', 'Nowhere'),
                    ],
                    'label' => botpanel_t('Annuncia un nuovo livello', 'Announce a new level'),
                ],
                'announce_channel_id' => [
                    'type' => 'channel',
                    'kinds' => $channelText,
                    'need' => ['send'],
                    'label' => botpanel_t('Canale degli annunci', 'Announcement channel'),
                ],
                'announce_text' => [
                    'type' => 'text',
                    'max' => 500,
                    'multiline' => true,
                    'default' => 'GG {user}, you reached level **{level}**!',
                    'label' => botpanel_t('Testo dell\'annuncio', 'Announcement text'),
                    'hint' => botpanel_t('{user} è chi sale, {level} il livello.', '{user} is who levelled up, {level} the level.'),
                ],
                'keep_rewards' => [
                    'type' => 'choice',
                    'default' => 'all',
                    'options' => [
                        'all' => botpanel_t('Si tengono tutti', 'They keep them all'),
                        'last' => botpanel_t('Resta solo il più alto', 'Only the highest stays'),
                    ],
                    'label' => botpanel_t('Ruoli dei livelli prima', 'Roles from earlier levels'),
                ],
                'ignored_role_ids' => [
                    'type' => 'roles',
                    'max' => 10,
                    'label' => botpanel_t('Ruoli che non guadagnano', 'Roles that don\'t earn'),
                ],
                'rewards' => [
                    'type' => 'list',
                    'max' => 20,
                    'label' => botpanel_t('Ruoli in premio', 'Role rewards'),
                    'add' => botpanel_t('Aggiungi premio', 'Add reward'),
                    'item' => [
                        'level' => [
                            'type' => 'int',
                            'min' => 1,
                            'max' => 500,
                            'default' => 5,
                            'label' => botpanel_t('Livello', 'Level'),
                        ],
                        'role_ids' => [
                            'type' => 'roles',
                            'max' => 1,
                            'assign' => true,
                            'label' => botpanel_t('Ruolo', 'Role'),
                        ],
                    ],
                ],
                'ignored_channels' => [
                    'type' => 'list',
                    'max' => 15,
                    'label' => botpanel_t('Canali che non contano', 'Channels that don\'t count'),
                    'add' => botpanel_t('Aggiungi canale', 'Add channel'),
                    'item' => [
                        'channel_id' => [
                            'type' => 'channel',
                            'kinds' => $channelText,
                            'required' => true,
                            'label' => botpanel_t('Canale', 'Channel'),
                        ],
                    ],
                ],
            ],
        ],

        'suggestions' => [
            'icon' => 'fa-lightbulb',
            'group' => 'community',
            'toggle' => true,
            'default_enabled' => false,
            'ready' => true,
            'name' => botpanel_t('Suggerimenti', 'Suggestions'),
            'lead' => botpanel_t('Con /suggest chiunque propone un\'idea, gli altri la votano e lo staff risponde.', 'With /suggest anyone proposes an idea, others vote on it and the staff answers.'),
            'fields' => [
                'channel_id' => [
                    'type' => 'channel',
                    'kinds' => $channelText,
                    'need' => ['send', 'embed', 'react'],
                    'required' => true,
                    'label' => botpanel_t('Canale', 'Channel'),
                ],
                'thread' => [
                    'type' => 'bool',
                    'default' => false,
                    'label' => botpanel_t('Apri una discussione sotto ogni idea', 'Open a thread under each idea'),
                ],
                'cooldown_minutes' => [
                    'type' => 'choice',
                    'default' => 5,
                    'options' => [
                        0 => botpanel_t('Subito', 'Right away'),
                        5 => botpanel_t('Dopo 5 minuti', 'After 5 minutes'),
                        60 => botpanel_t('Dopo un\'ora', 'After an hour'),
                        1440 => botpanel_t('Dopo un giorno', 'After a day'),
                    ],
                    'label' => botpanel_t('Se ne manda un\'altra', 'Sending another one'),
                ],
            ],
        ],

        'starboard' => [
            'icon' => 'fa-star',
            'group' => 'community',
            'toggle' => true,
            'default_enabled' => false,
            'ready' => true,
            'name' => botpanel_t('Bacheca', 'Starboard'),
            'lead' => botpanel_t('I messaggi che prendono abbastanza stelle finiscono in un canale a parte.', 'Messages that get enough stars end up in a channel of their own.'),
            'fields' => [
                'channel_id' => [
                    'type' => 'channel',
                    'kinds' => $channelText,
                    'need' => ['send', 'embed'],
                    'required' => true,
                    'label' => botpanel_t('Canale della bacheca', 'Starboard channel'),
                    'hint' => botpanel_t('Un canale che non tutti vedono non ci finisce mai.', 'Messages from channels not everyone can see never end up here.'),
                ],
                'emoji' => [
                    'type' => 'text',
                    'max' => 64,
                    'default' => '⭐',
                    'label' => botpanel_t('Emoji', 'Emoji'),
                ],
                'threshold' => [
                    'type' => 'int',
                    'min' => 1,
                    'max' => 50,
                    'default' => 3,
                    'label' => botpanel_t('Quante ne servono', 'How many it takes'),
                ],
                'self_star' => [
                    'type' => 'bool',
                    'default' => false,
                    'label' => botpanel_t('Conta anche quella dell\'autore', 'Count the author\'s own'),
                ],
                'ignored_channels' => [
                    'type' => 'list',
                    'max' => 15,
                    'label' => botpanel_t('Canali esclusi', 'Excluded channels'),
                    'add' => botpanel_t('Aggiungi canale', 'Add channel'),
                    'item' => [
                        'channel_id' => [
                            'type' => 'channel',
                            'kinds' => $channelText,
                            'required' => true,
                            'label' => botpanel_t('Canale', 'Channel'),
                        ],
                    ],
                ],
            ],
        ],

        'birthdays' => [
            'icon' => 'fa-cake-candles',
            'group' => 'community',
            'toggle' => true,
            'default_enabled' => false,
            'ready' => true,
            'name' => botpanel_t('Compleanni', 'Birthdays'),
            'lead' => botpanel_t('Ognuno scrive il suo giorno con /birthday e Poppy gli fa gli auguri. L\'anno non viene chiesto.', 'Everyone adds their day with /birthday and Poppy wishes them well. The year is never asked.'),
            'fields' => [
                'channel_id' => [
                    'type' => 'channel',
                    'kinds' => $channelText,
                    'need' => ['send'],
                    'required' => true,
                    'label' => botpanel_t('Canale degli auguri', 'Birthday channel'),
                ],
                'text' => [
                    'type' => 'text',
                    'max' => 500,
                    'multiline' => true,
                    'default' => '🎂 Happy birthday {user}!',
                    'label' => botpanel_t('Testo', 'Text'),
                    'hint' => botpanel_t('{user} è chi compie gli anni.', '{user} is whose birthday it is.'),
                ],
                'role_ids' => [
                    'type' => 'roles',
                    'max' => 1,
                    'assign' => true,
                    'label' => botpanel_t('Ruolo per quel giorno', 'Role for the day'),
                ],
                'hour' => [
                    'type' => 'int',
                    'min' => 0,
                    'max' => 23,
                    'default' => 9,
                    'label' => botpanel_t('A che ora', 'At what time'),
                ],
                'tz' => [
                    'type' => 'choice',
                    'default' => 'Europe/Rome',
                    'options' => [
                        'Europe/Rome' => botpanel_t('Roma', 'Rome'),
                        'Europe/London' => botpanel_t('Londra', 'London'),
                        'UTC' => botpanel_t('UTC', 'UTC'),
                        'America/New_York' => botpanel_t('New York', 'New York'),
                        'America/Los_Angeles' => botpanel_t('Los Angeles', 'Los Angeles'),
                        'America/Sao_Paulo' => botpanel_t('San Paolo', 'São Paulo'),
                        'Asia/Tokyo' => botpanel_t('Tokyo', 'Tokyo'),
                        'Australia/Sydney' => botpanel_t('Sydney', 'Sydney'),
                    ],
                    'label' => botpanel_t('Fuso orario', 'Time zone'),
                ],
            ],
        ],

        'autoreply' => [
            'icon' => 'fa-reply',
            'group' => 'community',
            'toggle' => true,
            'default_enabled' => false,
            'ready' => true,
            'name' => botpanel_t('Auto-risposte', 'Auto replies'),
            'lead' => botpanel_t('Quando qualcuno scrive una certa cosa, Poppy risponde.', 'When someone writes a certain thing, Poppy answers.'),
            'fields' => [
                'cooldown_seconds' => [
                    'type' => 'int',
                    'min' => 3,
                    'max' => 600,
                    'default' => 10,
                    'label' => botpanel_t('Secondi prima di ripetersi', 'Seconds before repeating'),
                ],
                'replies' => [
                    'type' => 'list',
                    'max' => 30,
                    'label' => botpanel_t('Risposte', 'Replies'),
                    'add' => botpanel_t('Aggiungi risposta', 'Add reply'),
                    'item' => [
                        'trigger' => [
                            'type' => 'text',
                            'max' => 100,
                            'required' => true,
                            'label' => botpanel_t('Se qualcuno scrive', 'When someone writes'),
                        ],
                        'match' => [
                            'type' => 'choice',
                            'default' => 'contains',
                            'options' => [
                                'contains' => botpanel_t('In mezzo al messaggio', 'Anywhere in the message'),
                                'starts' => botpanel_t('All\'inizio', 'At the start'),
                                'exact' => botpanel_t('Solo quello', 'Only that'),
                            ],
                            'label' => botpanel_t('Dove', 'Where'),
                        ],
                        'text' => [
                            'type' => 'text',
                            'max' => 1500,
                            'multiline' => true,
                            'required' => true,
                            'label' => botpanel_t('Poppy risponde', 'Poppy answers'),
                            'hint' => botpanel_t('{user.display} è chi ha scritto, {server} il server, {membercount} i membri.', '{user.display} is who wrote, {server} the server, {membercount} the members.'),
                        ],
                    ],
                ],
            ],
        ],

        'tickets' => [
            'icon' => 'fa-ticket',
            'group' => 'tools',
            'toggle' => true,
            'default_enabled' => false,
            'ready' => true,
            'name' => botpanel_t('Ticket', 'Tickets'),
            'lead' => botpanel_t(
                'Chi apre un ticket ottiene una conversazione privata con lo staff. Le categorie decidono chi risponde e cosa viene chiesto all\'apertura.',
                'Whoever opens a ticket gets a private conversation with the staff. Categories decide who answers and what is asked up front.'
            ),
            'fields' => [
                'panel_channel_id' => [
                    'type' => 'channel',
                    'kinds' => ['text'],
                    'need' => ['send', 'embed', 'private_threads', 'send_in_threads', 'manage_threads'],
                    'required' => true,
                    'label' => botpanel_t('Canale dei ticket', 'Ticket channel'),
                    'hint' => botpanel_t(
                        'Qui sta il pannello, e ogni ticket nasce come thread privato di questo canale.',
                        'The panel lives here, and each ticket is born as a private thread of this channel.'
                    ),
                ],
                'log_channel_id' => [
                    'type' => 'channel',
                    'kinds' => $channelText,
                    'need' => ['send', 'embed', 'attach'],
                    'label' => botpanel_t('Canale dei log', 'Log channel'),
                    'hint' => botpanel_t(
                        'Aperture, chiusure e la trascrizione di ogni ticket chiuso.',
                        'Openings, closings and the transcript of every closed ticket.'
                    ),
                ],
                'staff_role_ids' => [
                    'type' => 'roles',
                    'max' => 10,
                    'label' => botpanel_t('Chi risponde ai ticket', 'Who answers tickets'),
                    'hint' => botpanel_t(
                        'Vale per le categorie che non hanno ruoli propri. Senza nessun ruolo rispondono i moderatori.',
                        'Applies to categories without roles of their own. With no role at all, moderators answer.'
                    ),
                ],
                'panel_title' => [
                    'type' => 'text',
                    'max' => 100,
                    'default' => 'Support',
                    'label' => botpanel_t('Titolo del pannello', 'Panel title'),
                ],
                'panel_description' => [
                    'type' => 'text',
                    'max' => 1000,
                    'multiline' => true,
                    'default' => 'Need help? Pick a topic below and a private thread opens, visible only to you and the staff.',
                    'label' => botpanel_t('Testo del pannello', 'Panel text'),
                ],
                'panel_color' => [
                    'type' => 'color',
                    'default' => '#8b5cf6',
                    'label' => botpanel_t('Colore', 'Colour'),
                ],
                'max_open' => [
                    'type' => 'int',
                    'min' => 1,
                    'max' => 10,
                    'default' => 3,
                    'label' => botpanel_t('Ticket aperti per persona', 'Open tickets per person'),
                ],
                'auto_close_hours' => [
                    'type' => 'choice',
                    'default' => 0,
                    'options' => [
                        0 => botpanel_t('Mai', 'Never'),
                        24 => botpanel_t('Dopo 1 giorno di silenzio', 'After 1 day of silence'),
                        72 => botpanel_t('Dopo 3 giorni di silenzio', 'After 3 days of silence'),
                        168 => botpanel_t('Dopo una settimana di silenzio', 'After a week of silence'),
                    ],
                    'label' => botpanel_t('Chiusura automatica', 'Automatic closing'),
                ],
                'rating' => [
                    'type' => 'bool',
                    'default' => false,
                    'label' => botpanel_t('Chiedi un voto alla chiusura', 'Ask for a rating on close'),
                    'hint' => botpanel_t(
                        'Chi ha aperto il ticket può dare da 1 a 5 stelle.',
                        'Whoever opened the ticket can give 1 to 5 stars.'
                    ),
                ],
                'categories' => [
                    'type' => 'list',
                    'max' => 25,
                    'keyed' => true,
                    'label' => botpanel_t('Categorie', 'Categories'),
                    'add' => botpanel_t('Nuova categoria', 'New category'),
                    'item' => [
                        'emoji' => [
                            'type' => 'text',
                            'max' => 32,
                            'default' => '💬',
                            'label' => botpanel_t('Emoji', 'Emoji'),
                        ],
                        'label' => [
                            'type' => 'text',
                            'max' => 80,
                            'required' => true,
                            'label' => botpanel_t('Nome', 'Name'),
                        ],
                        'description' => [
                            'type' => 'text',
                            'max' => 100,
                            'label' => botpanel_t('Descrizione nel menu', 'Description in the menu'),
                        ],
                        'staff_role_ids' => [
                            'type' => 'roles',
                            'max' => 5,
                            'label' => botpanel_t('Chi risponde', 'Who answers'),
                        ],
                        'site_topic' => [
                            'type' => 'choice',
                            'home' => true,
                            'default' => '',
                            'options' => [
                                '' => botpanel_t('No, resta solo su Discord', 'No, it stays on Discord only'),
                                'Segnalazione Bug' => botpanel_t('Sì, come «Segnalazione Bug»', 'Yes, as "Bug report"'),
                                'Problema Account' => botpanel_t('Sì, come «Problema Account»', 'Yes, as "Account issue"'),
                                'Segnalazione Utente' => botpanel_t('Sì, come «Segnalazione Utente»', 'Yes, as "Report a user"'),
                                'Altro' => botpanel_t('Sì, come «Altro»', 'Yes, as "Something else"'),
                            ],
                            'label' => botpanel_t('Collega al supporto del sito', 'Link to the website support'),
                            'hint' => botpanel_t(
                                'Il ticket compare anche nell\'area supporto del sito, con il suo codice TK, e le risposte viaggiano nei due sensi.',
                                'The ticket also shows up in the website support area, with its TK code, and replies travel both ways.'
                            ),
                        ],
                        'questions' => [
                            'type' => 'list',
                            'max' => 5,
                            'label' => botpanel_t('Domande all\'apertura', 'Questions on opening'),
                            'hint' => botpanel_t(
                                'Chi apre il ticket le compila prima di entrare. Fino a 5.',
                                'Whoever opens the ticket fills them in before entering. Up to 5.'
                            ),
                            'add' => botpanel_t('Aggiungi domanda', 'Add question'),
                            'item' => [
                                'label' => [
                                    'type' => 'text',
                                    'max' => 45,
                                    'required' => true,
                                    'label' => botpanel_t('Domanda', 'Question'),
                                ],
                                'style' => [
                                    'type' => 'choice',
                                    'default' => 'short',
                                    'options' => [
                                        'short' => botpanel_t('Riga singola', 'Single line'),
                                        'paragraph' => botpanel_t('Testo lungo', 'Long text'),
                                    ],
                                    'label' => botpanel_t('Tipo', 'Type'),
                                ],
                            ],
                        ],
                    ],
                ],
                'replies' => [
                    'type' => 'list',
                    'max' => 15,
                    'label' => botpanel_t('Risposte pronte', 'Ready-made replies'),
                    'hint' => botpanel_t(
                        'Lo staff le richiama in un ticket con /ticket reply, invece di riscrivere ogni volta la stessa cosa.',
                        'The staff calls them up in a ticket with /ticket reply, instead of typing the same thing every time.'
                    ),
                    'add' => botpanel_t('Aggiungi risposta', 'Add reply'),
                    'item' => [
                        'name' => [
                            'type' => 'text',
                            'max' => 40,
                            'required' => true,
                            'label' => botpanel_t('Nome', 'Name'),
                        ],
                        'text' => [
                            'type' => 'text',
                            'max' => 1500,
                            'multiline' => true,
                            'required' => true,
                            'label' => botpanel_t('Testo', 'Text'),
                        ],
                    ],
                ],
            ],
        ],

        'giveaway' => [
            'icon' => 'fa-gift',
            'group' => 'community',
            'toggle' => true,
            'default_enabled' => false,
            'ready' => true,
            'name' => botpanel_t('Giveaway', 'Giveaways'),
            'lead' => botpanel_t(
                'Poppy pubblica l\'annuncio, raccoglie le partecipazioni ed estrae alla scadenza.',
                'Poppy posts the announcement, collects the entries and draws when time is up.'
            ),
            'fields' => [
                'manager_role_ids' => [
                    'type' => 'roles',
                    'max' => 5,
                    'label' => botpanel_t('Chi può lanciare un giveaway', 'Who can start a giveaway'),
                    'hint' => botpanel_t(
                        'Oltre allo staff e a chi ha «Gestisci server».',
                        'On top of the staff and whoever has "Manage Server".'
                    ),
                ],
                'ping_role_ids' => [
                    'type' => 'roles',
                    'max' => 1,
                    'label' => botpanel_t('Ruolo da avvisare', 'Role to notify'),
                    'hint' => botpanel_t(
                        'Poppy lo menziona quando parte un giveaway. Vuoto: nessuna menzione.',
                        'Poppy mentions it when a giveaway starts. Empty: no mention.'
                    ),
                ],
                'color' => [
                    'type' => 'color',
                    'default' => '#ec4899',
                    'label' => botpanel_t('Colore dell\'annuncio', 'Announcement colour'),
                ],
            ],
        ],

        'restricted' => [
            'icon' => 'fa-lock',
            'group' => 'safety',
            'toggle' => true,
            'default_enabled' => false,
            'ready' => true,
            'name' => botpanel_t('Canali riservati', 'Restricted channels'),
            'lead' => botpanel_t(
                'Canali in cui scrivono solo le persone scelte. Il messaggio di chiunque altro viene cancellato subito e conservato nei log.',
                'Channels where only the chosen people can write. Anyone else\'s message is deleted at once and kept in the log.'
            ),
            'fields' => [
                'log_channel_id' => [
                    'type' => 'channel',
                    'kinds' => $channelText,
                    'need' => ['send', 'embed', 'attach'],
                    'label' => botpanel_t('Canale dei log', 'Log channel'),
                    'hint' => botpanel_t(
                        'Dove finiscono i messaggi cancellati, con autore, testo e allegati.',
                        'Where deleted messages end up, with author, text and attachments.'
                    ),
                ],
                'channels' => [
                    'type' => 'list',
                    'max' => 10,
                    'label' => botpanel_t('Canali', 'Channels'),
                    'add' => botpanel_t('Aggiungi canale', 'Add channel'),
                    'item' => [
                        'channel_id' => [
                            'type' => 'channel',
                            'kinds' => $channelText,
                            'need' => ['manage_messages'],
                            'required' => true,
                            'label' => botpanel_t('Canale', 'Channel'),
                        ],
                        'role_ids' => [
                            'type' => 'roles',
                            'max' => 10,
                            'label' => botpanel_t('Ruoli che possono scrivere', 'Roles that can write'),
                        ],
                        'user_ids' => [
                            'type' => 'users',
                            'max' => 25,
                            'label' => botpanel_t('Persone che possono scrivere', 'People who can write'),
                            'hint' => botpanel_t('ID Discord, uno per riga.', 'Discord IDs, one per line.'),
                        ],
                    ],
                ],
            ],
        ],

        'logs' => [
            'icon' => 'fa-clock-rotate-left',
            'group' => 'safety',
            'toggle' => true,
            'default_enabled' => false,
            'ready' => true,
            'name' => botpanel_t('Log del server', 'Server log'),
            'lead' => botpanel_t(
                'Tiene traccia di quello che succede nel server, nei canali che scegli tu.',
                'Keeps track of what happens in the server, in the channels you choose.'
            ),
            'sections' => [
                'messages' => botpanel_t('Messaggi', 'Messages'),
                'members' => botpanel_t('Membri', 'Members'),
                'moderation' => botpanel_t('Moderazione', 'Moderation'),
                'voice' => botpanel_t('Canali vocali', 'Voice channels'),
                'channels' => botpanel_t('Canali e discussioni', 'Channels and threads'),
                'server' => botpanel_t('Ruoli e server', 'Roles and server'),
            ],
            'fields' => [
                'channel_id' => [
                    'type' => 'channel',
                    'kinds' => $channelText,
                    'need' => ['send', 'embed', 'attach'],
                    'label' => botpanel_t('Canale principale', 'Main channel'),
                ],

                // Messaggi
                'message_delete' => $log('messages', true, 'Messaggi cancellati', 'Deleted messages', true),
                'message_bulk' => $log('messages', true, 'Messaggi cancellati in blocco', 'Messages deleted in bulk', true),
                'message_edit' => $log('messages', true, 'Messaggi modificati', 'Edited messages', true),
                'message_pin' => $log('messages', false, 'Messaggi fissati', 'Pinned messages'),

                // Membri
                'member_join' => $log('members', true, 'Ingressi', 'Joins'),
                'member_leave' => $log('members', true, 'Uscite', 'Leaves'),
                'role_change' => $log('members', false, 'Ruoli dati e tolti', 'Roles given and taken'),
                'nick_change' => $log('members', false, 'Soprannomi', 'Nicknames'),
                'profile_change' => $log('members', false, 'Nome e avatar', 'Name and avatar'),
                'boost' => $log('members', true, 'Boost', 'Boosts'),

                // Moderazione
                'member_ban' => $log('moderation', true, 'Ban', 'Bans'),
                'member_unban' => $log('moderation', true, 'Ban tolti', 'Bans removed'),
                'member_kick' => $log('moderation', true, 'Espulsioni', 'Kicks'),
                'member_timeout' => $log('moderation', true, 'Timeout', 'Timeouts'),

                // Canali vocali
                'voice_join' => $log('voice', true, 'Chi entra', 'Joining'),
                'voice_leave' => $log('voice', true, 'Chi esce', 'Leaving'),
                'voice_move' => $log('voice', true, 'Chi si sposta o viene spostato', 'Moving or being moved'),
                'voice_mute' => $log('voice', true, 'Silenziati o assordati per tutti', 'Server mutes and deafens'),
                'voice_share' => $log('voice', false, 'Schermo e videocamera', 'Screen share and camera'),

                // Canali e discussioni
                'channel_create' => $log('channels', true, 'Canali creati', 'Channels created'),
                'channel_delete' => $log('channels', true, 'Canali cancellati', 'Channels deleted'),
                'channel_update' => $log('channels', true, 'Canali modificati', 'Channels changed'),
                'channel_permissions' => $log('channels', true, 'Permessi dei canali', 'Channel permissions'),
                'thread_create' => $log('channels', false, 'Discussioni aperte', 'Threads opened'),
                'thread_delete' => $log('channels', false, 'Discussioni cancellate', 'Threads deleted'),
                'thread_update' => $log('channels', false, 'Discussioni modificate', 'Threads changed'),

                // Ruoli e server
                'role_create' => $log('server', true, 'Ruoli creati', 'Roles created'),
                'role_delete' => $log('server', true, 'Ruoli cancellati', 'Roles deleted'),
                'role_update' => $log('server', true, 'Ruoli modificati', 'Roles changed'),
                'server_update' => $log('server', true, 'Impostazioni del server', 'Server settings'),
                'emoji_change' => $log('server', false, 'Emoji, sticker e suoni', 'Emojis, stickers and sounds'),
                'invite_create' => $log('server', false, 'Inviti creati', 'Invites created'),
                'invite_delete' => $log('server', false, 'Inviti cancellati', 'Invites deleted'),
                'event_change' => $log('server', false, 'Eventi in programma', 'Scheduled events'),
                'integration_change' => $log('server', true, 'Bot, webhook e integrazioni', 'Bots, webhooks and integrations'),

                'ignored' => [
                    'type' => 'list',
                    'max' => 30,
                    'label' => botpanel_t('Canali esclusi', 'Excluded channels'),
                    'add' => botpanel_t('Aggiungi canale', 'Add channel'),
                    'item' => [
                        'channel_id' => [
                            'type' => 'channel',
                            'kinds' => ['text', 'announcement', 'forum', 'voice', 'category'],
                            'required' => true,
                            'label' => botpanel_t('Canale o categoria', 'Channel or category'),
                        ],
                    ],
                ],
            ],
        ],

        'voice' => [
            'icon' => 'fa-volume-high',
            'group' => 'tools',
            'toggle' => true,
            'default_enabled' => false,
            'ready' => true,
            'name' => botpanel_t('Stanze vocali', 'Voice rooms'),
            'lead' => botpanel_t(
                'Chi entra in un canale d\'ingresso si ritrova in una stanza vocale tutta sua, con una dashboard per gestirla. Sparisce quando resta vuota.',
                'Whoever joins an entry channel lands in a voice room of their own, with a dashboard to run it. It disappears once it is empty.'
            ),
            'sections' => [
                'rooms' => botpanel_t('Le stanze', 'The rooms'),
                'owners' => botpanel_t('Cosa può cambiare chi ha la stanza', 'What room owners can change'),
            ],
            'fields' => [
                'panel_in_room' => [
                    'type' => 'bool',
                    'section' => 'rooms',
                    'default' => true,
                    'label' => botpanel_t('Dashboard nella chat di ogni stanza', 'Dashboard in every room\'s chat'),
                ],
                'remember' => [
                    'type' => 'bool',
                    'section' => 'rooms',
                    'default' => true,
                    'label' => botpanel_t('Ricorda le scelte di ognuno', 'Remember everyone\'s choices'),
                    'hint' => botpanel_t('La prossima stanza nasce con lo stesso nome, posti e permessi.', 'The next room starts with the same name, seats and permissions.'),
                ],
                'owner_left' => [
                    'type' => 'choice',
                    'section' => 'rooms',
                    'default' => 'claim',
                    'options' => [
                        'claim' => botpanel_t('La prende chi preme «Claim»', 'Whoever presses "Claim" takes it'),
                        'auto' => botpanel_t('Passa da sola a chi c\'è da più tempo', 'It goes to whoever has been there longest'),
                    ],
                    'label' => botpanel_t('Se chi ha la stanza esce', 'When the owner leaves'),
                ],
                'empty_minutes' => [
                    'type' => 'int',
                    'section' => 'rooms',
                    'min' => 0,
                    'max' => 60,
                    'default' => 0,
                    'label' => botpanel_t('Minuti prima di cancellare una stanza vuota', 'Minutes before an empty room is deleted'),
                ],
                'can_name' => ['type' => 'bool', 'section' => 'owners', 'default' => true, 'label' => botpanel_t('Il nome', 'The name')],
                'can_status' => ['type' => 'bool', 'section' => 'owners', 'default' => true, 'label' => botpanel_t('Lo stato', 'The status')],
                'can_limit' => ['type' => 'bool', 'section' => 'owners', 'default' => true, 'label' => botpanel_t('I posti', 'The seats')],
                'can_privacy' => ['type' => 'bool', 'section' => 'owners', 'default' => true, 'label' => botpanel_t('Chiuderla e nasconderla', 'Locking and hiding it')],
                'can_people' => ['type' => 'bool', 'section' => 'owners', 'default' => true, 'label' => botpanel_t('Chi può entrare, chi bloccare, chi cacciare', 'Who to let in, block or kick')],
                'can_permissions' => ['type' => 'bool', 'section' => 'owners', 'default' => true, 'label' => botpanel_t('Voce, video, suoni, attività e chat degli altri', 'Everyone else\'s voice, video, sounds, activities and chat')],
                'can_quality' => ['type' => 'bool', 'section' => 'owners', 'default' => true, 'label' => botpanel_t('Qualità e regione', 'Quality and region')],
                'can_transfer' => ['type' => 'bool', 'section' => 'owners', 'default' => true, 'label' => botpanel_t('Passarla a un\'altra persona', 'Handing it over')],
                'hubs' => [
                    'type' => 'list',
                    'max' => 10,
                    'keyed' => true,
                    'label' => botpanel_t('Canali d\'ingresso', 'Entry channels'),
                    'add' => botpanel_t('Aggiungi canale', 'Add channel'),
                    'item' => [
                        'channel_id' => [
                            'type' => 'channel',
                            'kinds' => ['voice'],
                            'need' => ['manage_channel', 'move_members'],
                            'required' => true,
                            'label' => botpanel_t('Canale vocale', 'Voice channel'),
                            'hint' => botpanel_t('Le stanze prendono i suoi permessi.', 'Rooms take its permissions.'),
                        ],
                        'name' => [
                            'type' => 'text',
                            'max' => 60,
                            'default' => '{user}\'s room',
                            'label' => botpanel_t('Nome delle stanze', 'Room name'),
                            'hint' => botpanel_t('{user} è chi la apre, {number} il numero della stanza.', '{user} is whoever opens it, {number} the room number.'),
                        ],
                        'start' => [
                            'type' => 'choice',
                            'default' => 'open',
                            'options' => [
                                'open' => botpanel_t('Aperte', 'Open'),
                                'locked' => botpanel_t('Chiuse', 'Locked'),
                                'hidden' => botpanel_t('Nascoste', 'Hidden'),
                            ],
                            'label' => botpanel_t('Nascono', 'They start'),
                        ],
                        'user_limit' => [
                            'type' => 'int',
                            'min' => 0,
                            'max' => 99,
                            'default' => 0,
                            'label' => botpanel_t('Posti', 'Seats'),
                            'hint' => botpanel_t('0 = senza limite.', '0 = no limit.'),
                        ],
                        'category_id' => [
                            'type' => 'channel',
                            'kinds' => ['category'],
                            'need' => ['manage_channel'],
                            'label' => botpanel_t('Categoria', 'Category'),
                            'hint' => botpanel_t('Vuota = quella del canale.', 'Empty = the channel\'s own.'),
                        ],
                    ],
                ],
            ],
        ],

        'social' => [
            'icon' => 'fa-bullhorn',
            'group' => 'tools',
            'toggle' => true,
            'default_enabled' => false,
            'ready' => true,
            'name' => botpanel_t('Avvisi social', 'Social alerts'),
            'lead' => botpanel_t(
                'Quando un account che segui pubblica qualcosa o va in diretta, Poppy lo scrive nel canale che scegli.',
                'When an account you follow posts something or goes live, Poppy writes it in the channel you pick.'
            ),
            'fields' => [
                'feeds' => [
                    'type' => 'list',
                    'max' => 25,
                    'keyed' => true,
                    'pairs' => true,
                    'label' => botpanel_t('Account', 'Accounts'),
                    'add' => botpanel_t('Aggiungi account', 'Add account'),
                    'item' => [
                        // Gli stessi nomi di presence-bot/src/social/sources/index.js.
                        'platform' => [
                            'type' => 'choice',
                            'default' => 'youtube',
                            'options' => [
                                'youtube' => botpanel_t('YouTube', 'YouTube'),
                                'tiktok' => botpanel_t('TikTok', 'TikTok'),
                                'x' => botpanel_t('X', 'X'),
                                'instagram' => botpanel_t('Instagram', 'Instagram'),
                                'twitch' => botpanel_t('Twitch', 'Twitch'),
                                'kick' => botpanel_t('Kick', 'Kick'),
                                'bluesky' => botpanel_t('Bluesky', 'Bluesky'),
                                'mastodon' => botpanel_t('Mastodon', 'Mastodon'),
                                'rss' => botpanel_t('Un sito (RSS)', 'A website (RSS)'),
                            ],
                            'label' => botpanel_t('Social', 'Platform'),
                        ],
                        'account' => [
                            'type' => 'text',
                            'max' => 200,
                            'required' => true,
                            'label' => botpanel_t('Account', 'Account'),
                            'hint' => botpanel_t('Il @nome o il link.', 'The @name or the link.'),
                        ],
                        'what' => [
                            'type' => 'choice',
                            'default' => 'all',
                            'options' => [
                                'all' => botpanel_t('Video e Short', 'Videos and Shorts'),
                                'videos' => botpanel_t('Solo i video', 'Videos only'),
                                'shorts' => botpanel_t('Solo gli Short', 'Shorts only'),
                            ],
                            'when' => ['platform', ['youtube']],
                            'label' => botpanel_t('Cosa avvisare', 'What to post'),
                        ],
                        'channel_id' => [
                            'type' => 'channel',
                            'kinds' => $channelText,
                            'need' => ['send', 'embed'],
                            'required' => true,
                            'label' => botpanel_t('Scrivi in', 'Post in'),
                        ],
                        'role_ids' => [
                            'type' => 'roles',
                            'max' => 1,
                            'mention' => true,
                            'label' => botpanel_t('Ruolo da avvisare', 'Role to ping'),
                        ],
                        'look' => [
                            'type' => 'choice',
                            'default' => 'link',
                            'options' => [
                                'link' => botpanel_t('Il link, con l\'anteprima di Discord', 'The link, with Discord\'s own preview'),
                                'card' => botpanel_t('Una scheda di Poppy', 'A card by Poppy'),
                            ],
                            'label' => botpanel_t('Aspetto', 'Look'),
                        ],
                        'text' => [
                            'type' => 'text',
                            'max' => 500,
                            'multiline' => true,
                            'default' => "**{name}** {action}\n{url}",
                            'label' => botpanel_t('Messaggio', 'Message'),
                            'hint' => botpanel_t(
                                '{name} è l\'account, {title} il titolo, {url} il link, {platform} il social. {action} dice cosa ha fatto, in inglese.',
                                '{name} is the account, {title} the title, {url} the link, {platform} the platform. {action} says what it did.'
                            ),
                        ],
                    ],
                ],
            ],
        ],

        'roles' => [
            'icon' => 'fa-hand-pointer',
            'group' => 'community',
            'toggle' => true,
            'default_enabled' => false,
            'ready' => true,
            'name' => botpanel_t('Ruoli a scelta', 'Self roles'),
            'lead' => botpanel_t(
                'Messaggi con dei bottoni: chi ne preme uno prende quel ruolo, chi lo ripreme lo lascia. Per notifiche, colori, giochi, lingue.',
                'Messages with buttons: pressing one gives that role, pressing it again drops it. For notifications, colours, games, languages.'
            ),
            'fields' => [
                'menus' => [
                    'type' => 'list',
                    'max' => 10,
                    'keyed' => true,
                    'label' => botpanel_t('Menu', 'Menus'),
                    'add' => botpanel_t('Nuovo menu', 'New menu'),
                    'item' => [
                        'title' => [
                            'type' => 'text',
                            'max' => 100,
                            'required' => true,
                            'default' => 'Pick your roles',
                            'label' => botpanel_t('Titolo', 'Title'),
                        ],
                        'description' => [
                            'type' => 'text',
                            'max' => 1000,
                            'multiline' => true,
                            'label' => botpanel_t('Testo', 'Text'),
                        ],
                        'color' => [
                            'type' => 'color',
                            'default' => '#5865f2',
                            'label' => botpanel_t('Colore', 'Colour'),
                        ],
                        'mode' => [
                            'type' => 'choice',
                            'default' => 'toggle',
                            'options' => [
                                'toggle' => botpanel_t('Quanti ruoli vuoi', 'As many roles as you like'),
                                'single' => botpanel_t('Un ruolo alla volta', 'One role at a time'),
                            ],
                            'label' => botpanel_t('Come si sceglie', 'How people pick'),
                        ],
                        'entries' => [
                            'type' => 'list',
                            'max' => 20,
                            'label' => botpanel_t('Bottoni', 'Buttons'),
                            'hint' => botpanel_t(
                                'Un ruolo per bottone. Solo ruoli sotto quello di Poppy e senza permessi di moderazione.',
                                'One role per button. Only roles below Poppy\'s and without moderation permissions.'
                            ),
                            'add' => botpanel_t('Aggiungi bottone', 'Add button'),
                            'item' => [
                                'role_ids' => [
                                    'type' => 'roles',
                                    'max' => 1,
                                    'assign' => true,
                                    'label' => botpanel_t('Ruolo', 'Role'),
                                ],
                                'label' => [
                                    'type' => 'text',
                                    'max' => 80,
                                    'label' => botpanel_t('Scritta (vuota = nome del ruolo)', 'Label (empty = role name)'),
                                ],
                                'emoji' => [
                                    'type' => 'text',
                                    'max' => 32,
                                    'label' => botpanel_t('Emoji', 'Emoji'),
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ],

        'applications' => [
            'icon' => 'fa-file-signature',
            'group' => 'tools',
            'toggle' => true,
            'default_enabled' => false,
            'ready' => true,
            'name' => botpanel_t('Candidature', 'Applications'),
            'lead' => botpanel_t(
                'Moduli che i membri compilano da Discord: entrare nello staff, una partnership, un evento. Le risposte arrivano allo staff, che accetta o rifiuta da Discord o da qui.',
                'Forms members fill in from Discord: joining the staff, a partnership, an event. The answers reach the staff, who accept or reject from Discord or from here.'
            ),
            'fields' => [
                'review_channel_id' => [
                    'type' => 'channel',
                    'kinds' => $channelText,
                    'need' => ['send', 'embed'],
                    'required' => true,
                    'label' => botpanel_t('Dove arrivano', 'Where they arrive'),
                    'hint' => botpanel_t('Sceglilo visibile solo allo staff.', 'Pick one only the staff can see.'),
                ],
                'panel_title' => [
                    'type' => 'text',
                    'max' => 100,
                    'default' => 'Applications',
                    'label' => botpanel_t('Titolo del pannello', 'Panel title'),
                ],
                'panel_description' => [
                    'type' => 'text',
                    'max' => 1000,
                    'multiline' => true,
                    'default' => 'Pick what you want to apply for and answer a few questions. The staff will get back to you.',
                    'label' => botpanel_t('Testo del pannello', 'Panel text'),
                ],
                'panel_color' => [
                    'type' => 'color',
                    'default' => '#5865f2',
                    'label' => botpanel_t('Colore', 'Colour'),
                ],
                'forms' => [
                    'type' => 'list',
                    'max' => 5,
                    'keyed' => true,
                    'label' => botpanel_t('Moduli', 'Forms'),
                    'add' => botpanel_t('Nuovo modulo', 'New form'),
                    'item' => [
                        'title' => [
                            'type' => 'text',
                            'max' => 45,
                            'required' => true,
                            'label' => botpanel_t('Nome', 'Name'),
                        ],
                        'description' => [
                            'type' => 'text',
                            'max' => 200,
                            'label' => botpanel_t('Descrizione nel pannello', 'Description in the panel'),
                        ],
                        'emoji' => [
                            'type' => 'text',
                            'max' => 32,
                            'label' => botpanel_t('Emoji', 'Emoji'),
                        ],
                        'role_ids' => [
                            'type' => 'roles',
                            'max' => 3,
                            'assign' => true,
                            'label' => botpanel_t('Ruoli a chi viene accettato', 'Roles for whoever is accepted'),
                        ],
                        'cooldown_days' => [
                            'type' => 'choice',
                            'default' => 7,
                            'options' => [
                                0 => botpanel_t('Subito', 'Right away'),
                                1 => botpanel_t('Dopo 1 giorno', 'After 1 day'),
                                7 => botpanel_t('Dopo una settimana', 'After a week'),
                                30 => botpanel_t('Dopo un mese', 'After a month'),
                            ],
                            'label' => botpanel_t('Dopo un rifiuto si riprova', 'After a rejection, try again'),
                        ],
                        'questions' => [
                            'type' => 'list',
                            'max' => 5,
                            'label' => botpanel_t('Domande', 'Questions'),
                            'hint' => botpanel_t('Da una a cinque.', 'One to five.'),
                            'add' => botpanel_t('Aggiungi domanda', 'Add question'),
                            'item' => [
                                'label' => [
                                    'type' => 'text',
                                    'max' => 45,
                                    'required' => true,
                                    'label' => botpanel_t('Domanda', 'Question'),
                                ],
                                'style' => [
                                    'type' => 'choice',
                                    'default' => 'paragraph',
                                    'options' => [
                                        'short' => botpanel_t('Riga singola', 'Single line'),
                                        'paragraph' => botpanel_t('Testo lungo', 'Long text'),
                                    ],
                                    'label' => botpanel_t('Tipo', 'Type'),
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ],

        'counters' => [
            'icon' => 'fa-hashtag',
            'group' => 'tools',
            'toggle' => true,
            'default_enabled' => false,
            'ready' => true,
            'name' => botpanel_t('Contatori', 'Counters'),
            'lead' => botpanel_t('Canali vocali che nel nome dicono quanti siete. Si aggiornano ogni 10 minuti.', 'Voice channels whose name says how many you are. They update every 10 minutes.'),
            'fields' => [
                'counters' => [
                    'type' => 'list',
                    'max' => 5,
                    'label' => botpanel_t('Contatori', 'Counters'),
                    'add' => botpanel_t('Aggiungi contatore', 'Add counter'),
                    'item' => [
                        'channel_id' => [
                            'type' => 'channel',
                            'kinds' => ['voice'],
                            'need' => ['manage_channel', 'connect'],
                            'required' => true,
                            'label' => botpanel_t('Canale vocale', 'Voice channel'),
                            'hint' => botpanel_t('Il suo nome viene sostituito.', 'Its name gets replaced.'),
                        ],
                        'what' => [
                            'type' => 'choice',
                            'default' => 'members',
                            'options' => [
                                'members' => botpanel_t('Membri', 'Members'),
                                'people' => botpanel_t('Persone, senza i bot', 'People, without bots'),
                                'bots' => botpanel_t('Bot', 'Bots'),
                                'boosts' => botpanel_t('Boost', 'Boosts'),
                                'role' => botpanel_t('Chi ha un ruolo', 'Who has a role'),
                            ],
                            'label' => botpanel_t('Cosa conta', 'What it counts'),
                        ],
                        'role_ids' => [
                            'type' => 'roles',
                            'max' => 1,
                            'label' => botpanel_t('Ruolo, se conta un ruolo', 'Role, when it counts one'),
                        ],
                        'text' => [
                            'type' => 'text',
                            'max' => 80,
                            'default' => 'Members: {count}',
                            'label' => botpanel_t('Nome del canale', 'Channel name'),
                            'hint' => botpanel_t('{count} è il numero.', '{count} is the number.'),
                        ],
                    ],
                ],
            ],
        ],

        'reports' => [
            'icon' => 'fa-flag',
            'group' => 'safety',
            'toggle' => true,
            'default_enabled' => false,
            'ready' => true,
            'name' => botpanel_t('Segnalazioni', 'Reports'),
            'lead' => botpanel_t(
                'Chiunque può segnalare un messaggio con il tasto destro: arriva allo staff con i pulsanti per gestirlo.',
                'Anyone can report a message with a right click: it reaches the staff with buttons to handle it.'
            ),
            'fields' => [
                'channel_id' => [
                    'type' => 'channel',
                    'kinds' => $channelText,
                    'need' => ['send', 'embed'],
                    'required' => true,
                    'label' => botpanel_t('Canale dello staff', 'Staff channel'),
                    'hint' => botpanel_t(
                        'Dove arrivano le segnalazioni. Sceglilo visibile solo allo staff.',
                        'Where reports arrive. Pick one only the staff can see.'
                    ),
                ],
            ],
        ],
    ];
}

/**
 * I campi come li vede un server: quelli che esistono solo nel server di
 * Cripsum (`home`) negli altri non compaiono, a nessun livello.
 *
 * @param array<string, array<string, mixed>> $fields
 * @return array<string, array<string, mixed>>
 */
function botpanel_fields_for(array $fields, bool $isHome): array
{
    $out = [];

    foreach ($fields as $key => $spec) {
        if (!empty($spec['home']) && !$isHome) {
            continue;
        }

        if (($spec['type'] ?? '') === 'list' && is_array($spec['item'] ?? null)) {
            $spec['item'] = botpanel_fields_for($spec['item'], $isHome);
        }

        $out[$key] = $spec;
    }

    return $out;
}

/**
 * Valore di partenza di un campo.
 *
 * @param array<string, mixed> $spec
 * @return mixed
 */
function botpanel_field_default(array $spec)
{
    if (array_key_exists('default', $spec)) {
        return $spec['default'];
    }

    switch ($spec['type']) {
        case 'bool':
            return false;
        case 'int':
            return (int)($spec['min'] ?? 0);
        case 'roles':
        case 'users':
        case 'list':
            return [];
        case 'choice':
            return array_key_first($spec['options']);
        default:
            return '';
    }
}

/**
 * Impostazioni di un modulo con i valori di partenza al posto di quelli
 * mancanti: e' quello che la pagina mostra.
 *
 * @param array<string, array<string, mixed>> $fields
 * @param array<string, mixed> $config
 * @return array<string, mixed>
 */
function botpanel_with_defaults(array $fields, array $config): array
{
    $out = [];

    foreach ($fields as $key => $spec) {
        $value = array_key_exists($key, $config) ? $config[$key] : botpanel_field_default($spec);

        if ($spec['type'] === 'list' && is_array($value)) {
            $value = array_values(array_map(
                static fn($item): array => (is_array($item) && isset($item['id']) ? ['id' => (string)$item['id']] : [])
                    + botpanel_with_defaults($spec['item'], is_array($item) ? $item : []),
                $value
            ));
        }

        $out[$key] = $value;
    }

    return $out;
}

/**
 * Cosa non va in un canale scelto: 'channel' se non e' di questo server o non
 * e' del tipo giusto, 'bot_cannot:...' se al bot manca un permesso li', '' se
 * va bene.
 *
 * @param array<string, mixed> $spec
 * @param array<string, mixed> $ctx
 */
function botpanel_channel_problem(string $id, array $spec, array $ctx): string
{
    $channel = $ctx['channels'][$id] ?? null;
    $kinds = $spec['kinds'] ?? ['text', 'announcement'];

    // Un canale che il bot non ha elencato non e' di questo server.
    if (!botpanel_is_snowflake($id) || !$channel || !in_array($channel['kind'] ?? '', $kinds, true)) {
        return 'channel';
    }

    foreach ((array)($spec['need'] ?? []) as $ability) {
        if (empty($channel['bot'][$ability]) || empty($channel['bot']['view'])) {
            return 'bot_cannot:' . $ability;
        }
    }

    return '';
}

/**
 * Controlla un gruppo di campi. Restituisce i valori puliti; gli errori si
 * accumulano in `$errors` come [percorso => codice].
 *
 * `$ctx`: channels e roles (id => dati, dal bot), access (di chi salva),
 * is_home, enabled (il modulo e' acceso?), lenient (un canale o un ruolo che
 * non esiste viene tolto invece di essere un errore: serve a copiare le
 * impostazioni da un altro server).
 *
 * @param array<string, array<string, mixed>> $fields
 * @param mixed $input
 * @param array<string, mixed> $ctx
 * @param array<string, string> $errors
 * @return array<string, mixed>
 */
function botpanel_validate_fields(array $fields, $input, array $ctx, array &$errors, string $path = ''): array
{
    $input = is_array($input) ? $input : [];
    $out = [];

    foreach ($fields as $key => $spec) {
        $at = $path === '' ? $key : $path . '.' . $key;
        $raw = $input[$key] ?? null;

        // Un campo che esiste solo a casa, fuori casa torna al valore di partenza.
        if (!empty($spec['home']) && empty($ctx['is_home'])) {
            $out[$key] = botpanel_field_default($spec);
            continue;
        }

        // Un campo che qui non si vede non si controlla e non si salva.
        if (isset($spec['when']) && !in_array($out[$spec['when'][0]] ?? null, $spec['when'][1], true)) {
            $out[$key] = botpanel_field_default($spec);
            continue;
        }

        $required = !empty($spec['required']) && !empty($ctx['enabled']);

        switch ($spec['type']) {
            case 'bool':
                $out[$key] = $raw === null ? (bool)botpanel_field_default($spec) : (bool)$raw;
                break;

            case 'int':
                if ($raw === null || $raw === '') {
                    $out[$key] = (int)botpanel_field_default($spec);
                    break;
                }
                if (!is_numeric($raw)) {
                    $errors[$at] = 'number';
                    break;
                }
                $value = (int)$raw;
                if ($value < (int)$spec['min'] || $value > (int)$spec['max']) {
                    $errors[$at] = 'range';
                    break;
                }
                $out[$key] = $value;
                break;

            case 'text':
                $value = is_scalar($raw) ? (string)$raw : '';
                // Niente caratteri di controllo; gli a capo solo dove hanno senso.
                $value = (string)preg_replace(
                    !empty($spec['multiline']) ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u' : '/[\x00-\x1F\x7F]/u',
                    '',
                    $value
                );
                $value = trim($value);
                if (mb_strlen($value) > (int)$spec['max']) {
                    $errors[$at] = 'too_long';
                    break;
                }
                if ($value === '' && $raw === null && isset($spec['default'])) {
                    $value = (string)$spec['default'];
                }
                if ($value === '' && $required) {
                    $errors[$at] = 'required';
                    break;
                }
                $out[$key] = $value;
                break;

            case 'choice':
                $default = botpanel_field_default($spec);
                if ($raw === null || $raw === '') {
                    $out[$key] = $default;
                    break;
                }
                $match = null;
                foreach (array_keys($spec['options']) as $option) {
                    if ((string)$option === (string)$raw) {
                        $match = $option;
                        break;
                    }
                }
                if ($match === null) {
                    $errors[$at] = 'choice';
                    break;
                }
                $out[$key] = $match;
                break;

            case 'color':
                $value = is_string($raw) ? strtolower(trim($raw)) : '';
                if ($value === '' && $raw === null) {
                    $value = (string)botpanel_field_default($spec);
                }
                if ($value !== '' && !preg_match('/^#[0-9a-f]{6}$/', $value)) {
                    $errors[$at] = 'color';
                    break;
                }
                $out[$key] = $value;
                break;

            case 'channel':
                $value = is_string($raw) ? trim($raw) : '';
                if ($value === '') {
                    if ($required) {
                        $errors[$at] = 'required';
                    }
                    $out[$key] = '';
                    break;
                }
                $problem = botpanel_channel_problem($value, $spec, $ctx);
                if ($problem === 'channel' && !empty($ctx['lenient'])) {
                    $out[$key] = '';
                    break;
                }
                if ($problem !== '') {
                    $errors[$at] = $problem;
                    break;
                }
                $out[$key] = $value;
                break;

            // Un tipo di log: false spento, true nel canale principale, oppure
            // l'ID di un canale tutto suo.
            case 'log':
                if ($raw === null || is_bool($raw)) {
                    $out[$key] = $raw ?? (bool)botpanel_field_default($spec);
                    break;
                }
                $value = is_string($raw) ? trim($raw) : '';
                $problem = botpanel_channel_problem($value, $spec, $ctx);
                if ($problem === 'channel' && !empty($ctx['lenient'])) {
                    $out[$key] = true;
                    break;
                }
                if ($problem !== '') {
                    $errors[$at] = $problem;
                    break;
                }
                $out[$key] = $value;
                break;

            case 'roles':
                $ids = [];
                foreach (is_array($raw) ? $raw : [] as $index => $id) {
                    $id = is_string($id) ? trim($id) : '';
                    $role = $ctx['roles'][$id] ?? null;

                    if (!botpanel_is_snowflake($id) || !$role) {
                        if (!empty($ctx['lenient'])) {
                            continue;
                        }
                        $errors[$at] = 'role';
                        break 2;
                    }

                    // Un ruolo che il bot assegna da solo: non puo' essere
                    // piu' alto del suo, ne' dare poteri di moderazione, ne'
                    // stare sopra chi lo sta configurando — altrimenti chi ha
                    // solo «Gestisci server» si farebbe dare dal bot un ruolo
                    // che Discord non gli lascerebbe prendere.
                    if (!empty($spec['assign'])) {
                        $access = (array)($ctx['access'] ?? []);
                        $aboveActor = empty($access['owner'])
                            && (int)($role['position'] ?? 0) >= (int)($access['top_role_position'] ?? 0);

                        if (empty($role['assignable']) || !empty($role['dangerous']) || $aboveActor) {
                            if (!empty($ctx['lenient'])) {
                                continue;
                            }
                            $errors[$at] = empty($role['assignable'])
                                ? 'role_too_high'
                                : (!empty($role['dangerous']) ? 'role_dangerous' : 'role_above_you');
                            break 2;
                        }
                    }

                    // Una menzione che non avvisa nessuno e' peggio di nessuna menzione.
                    if (!empty($spec['mention']) && empty($role['mentionable']) && empty($ctx['can_mention']) && empty($ctx['lenient'])) {
                        $errors[$at] = 'role_silent';
                        break 2;
                    }

                    $ids[$id] = true;
                }
                if (count($ids) > (int)$spec['max']) {
                    $errors[$at] = 'too_many';
                    break;
                }
                if ($ids === [] && $required && empty($ctx['lenient'])) {
                    $errors[$at] = 'required';
                }
                $out[$key] = array_map('strval', array_keys($ids));
                break;

            case 'users':
                $ids = [];
                foreach (is_array($raw) ? $raw : [] as $id) {
                    $id = is_string($id) ? trim($id) : '';
                    if ($id === '') {
                        continue;
                    }
                    if (!botpanel_is_snowflake($id)) {
                        $errors[$at] = 'user';
                        break 2;
                    }
                    $ids[$id] = true;
                }
                if (count($ids) > (int)$spec['max']) {
                    $errors[$at] = 'too_many';
                    break;
                }
                $out[$key] = array_map('strval', array_keys($ids));
                break;

            case 'list':
                $items = is_array($raw) ? array_values($raw) : [];
                if (count($items) > (int)$spec['max']) {
                    $errors[$at] = 'too_many';
                    break;
                }
                $clean = [];
                $seen = [];
                foreach ($items as $index => $item) {
                    $entry = botpanel_validate_fields($spec['item'], $item, $ctx, $errors, $at . '.' . $index);

                    // Le voci con un nome (le categorie dei ticket) tengono
                    // un identificativo che non cambia quando si rinominano:
                    // e' quello scritto nei bottoni gia' pubblicati.
                    if (!empty($spec['keyed'])) {
                        $id = is_array($item) && is_string($item['id'] ?? null) && preg_match('/^[a-z0-9]{6,12}$/', $item['id'])
                            ? $item['id']
                            : '';
                        if ($id === '' || isset($seen[$id])) {
                            $id = substr(bin2hex(random_bytes(6)), 0, 8);
                        }
                        $seen[$id] = true;
                        $entry = ['id' => $id] + $entry;
                    }

                    $clean[] = $entry;
                }
                $out[$key] = $clean;
                break;

            default:
                // Un tipo sconosciuto non salva niente.
                break;
        }
    }

    return $out;
}

/**
 * Controlla le impostazioni di un modulo.
 *
 * @param mixed $input
 * @param array<string, mixed> $ctx
 * @return array{ok: bool, config: array<string, mixed>, errors: array<string, string>}
 */
function botpanel_validate_module(string $module, $input, array $ctx): array
{
    $definition = botpanel_modules()[$module] ?? null;

    if ($definition === null || empty($definition['ready'])) {
        return ['ok' => false, 'config' => [], 'errors' => ['' => 'unknown_module']];
    }

    $errors = [];
    // Anche qui: il registro puo' riportare indietro impostazioni di anni fa.
    $input = botpanel_upgrade_config($module, is_array($input) ? $input : []);
    $config = botpanel_validate_fields($definition['fields'], $input, $ctx, $errors);

    // Controlli che riguardano piu' campi insieme.
    if ($module === 'moderation' && $errors === []) {
        $counts = array_column($config['thresholds'] ?? [], 'count');
        if (count($counts) !== count(array_unique($counts))) {
            $errors['thresholds'] = 'duplicate';
        }
    }

    if ($module === 'restricted' && $errors === []) {
        $channels = array_column($config['channels'] ?? [], 'channel_id');
        if (count($channels) !== count(array_unique($channels))) {
            $errors['channels'] = 'duplicate';
        }
    }

    if ($module === 'tickets' && $errors === [] && !empty($ctx['enabled']) && empty($config['categories'])) {
        $errors['categories'] = 'required';
    }

    // Un bottone senza ruolo non fa niente.
    if ($module === 'roles' && $errors === []) {
        foreach ($config['menus'] ?? [] as $menuIndex => $menu) {
            foreach ($menu['entries'] ?? [] as $entryIndex => $entry) {
                if (count($entry['role_ids'] ?? []) !== 1) {
                    $errors['menus.' . $menuIndex . '.entries.' . $entryIndex . '.role_ids'] = 'required';
                }
            }
        }
    }

    // Un modulo senza domande non si puo' compilare.
    if ($module === 'applications' && $errors === []) {
        if (!empty($ctx['enabled']) && empty($config['forms'])) {
            $errors['forms'] = 'required';
        }
        foreach ($config['forms'] ?? [] as $index => $form) {
            if (empty($form['questions'])) {
                $errors['forms.' . $index . '.questions'] = 'required';
            }
        }
    }

    if ($module === 'tickets' && $errors === []) {
        $names = array_map('mb_strtolower', array_column($config['replies'] ?? [], 'name'));
        if (count($names) !== count(array_unique($names))) {
            $errors['replies'] = 'duplicate';
        }
    }

    if ($errors === []) {
        $errors = botpanel_cross_checks($module, $config, $ctx);
    }

    return ['ok' => $errors === [], 'config' => $config, 'errors' => $errors];
}

/**
 * Le scelte che prese da sole vanno bene e insieme no, per i moduli dalla
 * verifica in poi.
 *
 * @param array<string, mixed> $config gia' pulito campo per campo
 * @param array<string, mixed> $ctx
 * @return array<string, string>
 */
function botpanel_cross_checks(string $module, array $config, array $ctx): array
{
    $enabled = !empty($ctx['enabled']) && empty($ctx['lenient']);
    $errors = [];

    if ($module === 'verify') {
        $given = array_merge($config['base_role_ids'], $config['add_role_ids']);
        // Un ruolo dato e tolto insieme: non si capisce cosa si voleva.
        if (array_intersect($config['remove_role_ids'], $given) !== []) {
            $errors['remove_role_ids'] = 'role_both';
        }
        if (array_intersect($config['waiting_role_ids'], $given) !== []) {
            $errors['waiting_role_ids'] = 'role_both';
        }
        // Si espelle solo chi ha il ruolo d'attesa: senza, non si espelle nessuno.
        if ($enabled && $config['kick_hours'] > 0 && $config['waiting_role_ids'] === []) {
            $errors['waiting_role_ids'] = 'required';
        }
    }

    if ($module === 'automod' && $enabled && $config['words'] !== 'off' && $config['words_list'] === '') {
        $errors['words_list'] = 'required';
    }

    if ($module === 'logs') {
        $types = array_intersect_key($config, array_filter(
            botpanel_modules()['logs']['fields'],
            static fn(array $spec): bool => $spec['type'] === 'log'
        ));
        // Il canale principale serve a chi lo usa: se ogni tipo ha il suo, no.
        $uses = in_array(true, $types, true) || array_filter($types, 'is_string') === [];
        if ($enabled && $config['channel_id'] === '' && $uses) {
            $errors['channel_id'] = 'required';
        }
        $ignored = array_filter(array_column($config['ignored'], 'channel_id'));
        if (count($ignored) !== count(array_unique($ignored))) {
            $errors['ignored'] = 'duplicate';
        }
    }

    if ($module === 'levels') {
        if ($enabled && $config['announce'] === 'channel' && $config['announce_channel_id'] === '') {
            $errors['announce_channel_id'] = 'required';
        }
        foreach ($config['rewards'] as $index => $reward) {
            if ($enabled && count($reward['role_ids']) !== 1) {
                $errors['rewards.' . $index . '.role_ids'] = 'required';
            }
        }
        $levels = array_column($config['rewards'], 'level');
        if (count($levels) !== count(array_unique($levels))) {
            $errors['rewards'] = 'duplicate';
        }
    }

    if ($module === 'suggestions' && empty($ctx['lenient']) && $config['thread'] && $config['channel_id'] !== ''
        && empty($ctx['channels'][$config['channel_id']]['bot']['public_threads'])
    ) {
        $errors['channel_id'] = 'bot_cannot:public_threads';
    }

    if ($module === 'autoreply') {
        $triggers = array_map('mb_strtolower', array_column($config['replies'], 'trigger'));
        if (count($triggers) !== count(array_unique($triggers))) {
            $errors['replies'] = 'duplicate';
        }
    }

    if ($module === 'counters') {
        foreach ($config['counters'] as $index => $counter) {
            if ($enabled && $counter['what'] === 'role' && count($counter['role_ids']) !== 1) {
                $errors['counters.' . $index . '.role_ids'] = 'required';
            }
        }
        $channels = array_filter(array_column($config['counters'], 'channel_id'));
        if (count($channels) !== count(array_unique($channels))) {
            $errors['counters'] = 'duplicate';
        }
    }

    if ($module === 'voice') {
        if ($enabled && $config['hubs'] === []) {
            $errors['hubs'] = 'required';
        }
        $hubs = array_filter(array_column($config['hubs'], 'channel_id'));
        if (count($hubs) !== count(array_unique($hubs))) {
            $errors['hubs'] = 'duplicate';
        }
    }

    if ($module === 'social' && empty($ctx['lenient'])) {
        $seen = [];
        foreach ($config['feeds'] as $index => $feed) {
            // X, Instagram e Twitch vogliono una chiave, e le prime due valgono
            // solo nel server di chi la paga: lo dice il bot, che le ha.
            if (is_array($ctx['social_platforms']) && !in_array($feed['platform'], $ctx['social_platforms'], true)) {
                $errors['feeds.' . $index . '.platform'] = botpanel_platform_off($feed['platform'], !empty($ctx['is_home']));
            }
            // Lo stesso account in due canali va bene, due volte nello stesso no.
            $same = $feed['platform'] . '|' . mb_strtolower(ltrim($feed['account'], '@')) . '|' . $feed['channel_id'] . '|' . $feed['what'];
            if ($feed['account'] !== '' && isset($seen[$same])) {
                $errors['feeds.' . $index . '.account'] = 'duplicate';
            }
            $seen[$same] = true;
        }
    }

    return $errors;
}

/** Perche' un social che il bot non sa leggere qui non si puo' scegliere. */
function botpanel_platform_off(string $platform, bool $isHome): string
{
    return !$isHome && in_array($platform, ['x', 'instagram'], true) ? 'platform_home' : 'platform_key';
}

/**
 * Impostazioni salvate prima che un modulo cambiasse forma, nella forma di
 * adesso. Il bot sa leggere anche le vecchie: qui serve al pannello, che se no
 * mostrerebbe un elenco vuoto.
 *
 * @param array<string, mixed> $config
 * @return array<string, mixed>
 */
function botpanel_upgrade_config(string $module, array $config): array
{
    // Fino al 2027 le stanze vocali avevano un canale d'ingresso solo.
    if ($module === 'voice' && !isset($config['hubs']) && !empty($config['hub_channel_id'])) {
        $config['hubs'] = [[
            'id' => 'main00',
            'channel_id' => (string)$config['hub_channel_id'],
            'name' => (string)($config['name'] ?? '{user}\'s room'),
            'user_limit' => (int)($config['user_limit'] ?? 0),
        ]];
        unset($config['hub_channel_id'], $config['name'], $config['user_limit']);
    }

    return $config;
}

/**
 * Canali e ruoli del bot, indicizzati per ID: e' il contesto dei controlli.
 *
 * @param array<string, mixed> $meta
 * @param array<string, mixed> $access
 * @return array<string, mixed>
 */
function botpanel_validation_context(array $meta, array $access, bool $enabled, bool $lenient = false): array
{
    $channels = [];
    foreach ((array)($meta['channels'] ?? []) as $channel) {
        if (is_array($channel) && isset($channel['id'])) {
            $channels[(string)$channel['id']] = $channel;
        }
    }

    $roles = [];
    foreach ((array)($meta['roles'] ?? []) as $role) {
        if (is_array($role) && isset($role['id'])) {
            $roles[(string)$role['id']] = $role;
        }
    }

    return [
        'channels' => $channels,
        'roles' => $roles,
        'access' => $access,
        'is_home' => !empty($access['is_home']),
        'enabled' => $enabled,
        'lenient' => $lenient,
        // Con questo permesso il bot avvisa anche i ruoli non menzionabili.
        'can_mention' => !empty($meta['bot']['permissions']['mention_roles']),
        // null: un bot di prima, che non lo dice ancora.
        'social_platforms' => is_array($meta['social_platforms'] ?? null) ? $meta['social_platforms'] : null,
    ];
}
