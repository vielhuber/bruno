<?php

declare(strict_types=1);

namespace Bruno;

$route = fn (string $page, int $deck = 0, array $query = []): string => escape(
    '/?' . http_build_query(['view' => $page] + ($deck ? ['deck' => $deck] : []) + $query),
);
$mediaUrl = fn (int $deck, string $file, int $card = 0): string => $route(
    'media',
    $deck,
    ['file' => $file] + ($card ? ['card' => $card] : []),
);
$cardMedia = static function (array $media, int $deck, int $card) use ($mediaUrl): void {
    foreach ($media as $item) {
        $src = $mediaUrl($deck, $item['file'], $card);
        echo match ($item['kind']) {
            'image' => '<img src="' . $src . '" alt="Kartenbild" loading="lazy">',
            'audio' => '<audio src="' . $src . '" controls preload="none" aria-label="Karten-Audio"></audio>',
            'video' => '<video src="' . $src . '" controls preload="none" playsinline aria-label="Karten-Video"></video>',
        };
    }
};
$cardText = static fn (string $text): string => escape(str_replace(search: [', ', '; '], replace: "\n", subject: $text));
$hidden = static function (string $verb, array $fields = []) use ($csrf): void {
    foreach (['verb' => $verb, 'csrf' => $csrf] + $fields as $name => $value) {
        echo '<input type="hidden" name="' . escape($name) . '" value="' . escape((string) $value) . '">';
    }
};
$actionLabel = static function (string $text, string $emoji): string {
    $decoration = '<span class="action-emoji" aria-hidden="true">' . escape($emoji) . '</span>';
    return $decoration . '<span class="action-label">' . escape($text) . '</span>' . $decoration;
};
$speakButton = static function (string $face, string $label, string $language): void {
    echo '<button type="button" class="button secondary icon-button" aria-label="' . escape($label)
        . '" title="' . escape($label) . '" aria-controls="' . escape($face) . '" data-speak="' . escape($language) . '" hidden>'
        . '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg></button>';
};
$label = match ($view) {
    'login' => 'Anmelden',
    'decks' => 'Verwalten',
    'deck' => $data['name'],
    'create' => 'Stapel erstellen',
    'preview' => 'Kartenvorschau',
    'review', 'study' => 'Fach wählen',
    'memory' => 'Gedächtnistraining',
    'maintenance' => 'Wartung',
    'users' => 'Benutzer',
    'profile' => 'Mein Profil',
    default => 'START',
};
$studyView = $view === 'home' || $view === 'study';
$editorValues = $_POST + ($deckEditor ?? []);
$selectedType = input($editorValues, key: 'type') ?: ($deckId === 0 ? 'vocabulary' : 'topic');
if ($view === 'create' && !isset($editorValues['type'])) {
    foreach ($data['decks'] as $deck) {
        if ($deck['id'] === $deckId && $deck['vocabulary']) {
            $selectedType = 'vocabulary';
            break;
        }
    }
}
?>
<!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=5, minimum-scale=1">
    <meta name="format-detection" content="telephone=no">
    <meta name="color-scheme" content="dark">
    <meta name="theme-color" content="#101117">
    <meta name="apple-mobile-web-app-title" content="bruno">
    <title>bruno · <?= escape($label) ?></title>
    <link rel="icon" type="image/svg+xml" href="/assets/icon.svg?v=4">
    <link rel="apple-touch-icon" href="/assets/icon-192.png?v=4">
    <link rel="manifest" href="/manifest.webmanifest?v=4">
    <link rel="stylesheet" href="/assets/app.css?v=71">
    <script defer src="/assets/canvas-confetti-1.9.4.js"></script>
    <script defer src="/assets/app.js?v=64" data-app-script></script>
</head>
<body class="<?= $account === null ? 'guest' : 'signed-in' ?>">
<?php if ($studyView && isset($data['card'])): ?>
    <div class="deck-transition" role="status"><?= escape($data['name']) ?></div>
<?php endif; ?>
<div id="app">
<?php if ($account === null): ?>
    <main class="guest-main" id="main">
        <article class="panel login-panel">
            <a class="brand" href="/"><img class="brand-icon" src="/assets/icon.svg?v=4" width="41" height="41" alt=""> bruno</a>
            <h1>Anmelden</h1>
            <?php if ($errorMessage !== ''): ?>
                <p class="notice error" role="alert"><?= escape($errorMessage) ?></p>
            <?php endif; ?>
            <form method="post" class="form-grid">
                <?php $hidden(verb: 'login'); ?>
                <label>E-Mail-Adresse <input type="email" name="email" autocomplete="username" maxlength="254" required autofocus></label>
                <label>Passwort <input type="password" name="password" autocomplete="current-password" required></label>
                <button class="button primary" type="submit"><?= $actionLabel(text: 'Anmelden', emoji: '🔑') ?></button>
            </form>
        </article>
    </main>
<?php endif; ?>
<?php if ($account !== null): ?>
    <a class="skip" href="#main">Zum Inhalt</a>
    <div class="app-shell">
        <aside class="sidebar">
            <div class="sidebar-brand">
                <a class="brand" href="/"><img class="brand-icon" src="/assets/icon.svg?v=4" width="41" height="41" alt=""> bruno</a>
                <p class="sidebar-account"><?= escape($account->email) ?></p>
            </div>
            <button type="button" class="button mobile-menu" aria-label="Menü" aria-controls="sidebar-menu" aria-expanded="false" data-mobile-menu>
                <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>
            <div class="sidebar-menu" id="sidebar-menu">
                <?php if ($settings['ai']): ?>
                    <label class="answer-mode" hidden>
                        Antwortmodus
                        <select data-answer-mode="<?= escape($account->id) ?>">
                            <option value="reveal">Aufdecken</option>
                            <option value="text">Eingeben</option>
                            <option value="speak">Sprechen</option>
                        </select>
                    </label>
                <?php endif; ?>
                <nav aria-label="Hauptnavigation">
                    <a href="/" <?= $view === 'home' ? 'aria-current="page"' : '' ?>>
                        <?= $actionLabel(text: 'START', emoji: '🏠') ?>
                    </a>
                    <a href="<?= $route('review') ?>" <?= in_array($view, ['review', 'study'], strict: true) ? 'aria-current="page"' : '' ?>>
                        <?= $actionLabel(text: 'Fach wählen', emoji: '🔁') ?>
                    </a>
                    <form class="sidebar-sync" method="post" action="<?= $route('maintenance') ?>#sync" data-sync-shortcut>
                        <?php $hidden(verb: 'sync-now'); ?>
                        <button type="submit" aria-label="Anki jetzt synchronisieren" title="Anki jetzt synchronisieren" <?= !$settings['sync'] || ($data['sync']['running'] ?? false) ? 'disabled' : '' ?>>
                            <?= $actionLabel(text: 'Synchronisieren', emoji: '🔄') ?>
                        </button>
                        <span role="status"></span>
                    </form>
                    <a href="<?= $route('create') ?>" <?= in_array($view, ['create', 'preview'], strict: true) ? 'aria-current="page"' : '' ?>>
                        <?= $actionLabel(text: 'Erstellen', emoji: '✨') ?>
                    </a>
                    <a class="memory-link" href="<?= $route('memory') ?>" <?= $view === 'memory' ? 'aria-current="page"' : '' ?>>
                        <?= $actionLabel(text: 'GEDÄCHTNISTRAINING', emoji: '💪') ?>
                        <?php if (isset($memoryProgress)): ?>
                            <small data-memory-remaining="<?= $memoryProgress['remaining'] ?>" data-daily-goal="<?= MemoryTraining::DAILY_GOAL ?>" data-refresh-in="<?= $memoryProgress['refreshIn'] ?>"></small>
                        <?php endif; ?>
                    </a>
                    <a href="<?= $route('decks') ?>" <?= in_array($view, ['decks', 'deck'], strict: true) ? 'aria-current="page"' : '' ?>><?= $actionLabel(text: 'Verwalten', emoji: '🗂️') ?></a>
                    <a href="<?= $route('users') ?>" <?= in_array($view, ['users', 'profile'], strict: true) ? 'aria-current="page"' : '' ?>><?= $actionLabel(text: 'Benutzer', emoji: '👥') ?></a>
                    <a href="<?= $route('maintenance') ?>" <?= $view === 'maintenance' ? 'aria-current="page"' : '' ?>><?= $actionLabel(text: 'Wartung', emoji: '⏱️') ?></a>
                    <button type="button" data-music-toggle hidden><?= $actionLabel(text: 'Musik stoppen', emoji: '♪') ?></button>
                    <button type="button" aria-expanded="false" aria-controls="install-help" data-install><?= $actionLabel(text: 'App installieren', emoji: '📲') ?></button>
                    <form method="post" action="/">
                        <?php $hidden(verb: 'logout'); ?>
                        <button type="submit"><?= $actionLabel(text: 'Abmelden', emoji: '🚪') ?></button>
                    </form>
                </nav>
                <p id="install-help" class="small muted" hidden>Browsermenü: „App installieren“. iOS: „Zum Home-Bildschirm“.</p>
            </div>
        </aside>
        <div class="mobile-menu-backdrop" data-mobile-menu-backdrop aria-hidden="true"></div>
        <main class="workspace<?= $studyView && isset($data['card']) ? ' study-workspace' : '' ?>"
            id="main" tabindex="-1" <?= isset($data['reviewRating']) ? 'data-review-rating="' . $data['reviewRating'] . '"' : '' ?>>
            <?php if ($flash !== ''): ?><p class="notice" role="status"><?= escape($flash) ?></p><?php endif; ?>
            <?php if ($errorMessage !== ''): ?><p class="notice error" role="alert"><?= escape($errorMessage) ?></p><?php endif; ?>

            <?php switch ($view):
                case 'memory':
                    require __DIR__ . '/memory.php';
                    break;
                case 'decks':
                case 'review': ?>
                <?php
                    $review = $view === 'review';
                    $decks = $data['decks'];
                    ?>
                <header class="screen-header"><h1><?= escape($label) ?></h1></header>
                <?php if (!$decks): ?>
                    <p class="panel muted">Noch keine Stapel.</p>
                <?php endif; ?>
                <?php if ($decks): ?>
                    <div class="deck-grid<?= $review ? ' subject-grid' : '' ?>">
                        <?php foreach ($decks as $deck): ?>
                            <?php if ($review): ?>
                                <a class="panel subject-card"<?= $deck['due'] > 0 ? ' href="' . $route('study', $deck['id']) . '"' : '' ?>>
                                    <h2><?= escape($deck['name']) ?></h2>
                                    <span class="badge"><?= $deck['due'] ?> fällig</span>
                                </a>
                                <?php continue; ?>
                            <?php endif; ?>
                            <article class="panel deck">
                                <div class="deck-top">
                                    <span class="deck-icon<?= $deck['vocabulary'] ? ' vocabulary' : '' ?>" aria-hidden="true"><?= $deck['vocabulary'] ? 'Aa' : '▤' ?></span>
                                </div>
                                <h2><a href="<?= $route('deck', $deck['id']) ?>"><?= escape($deck['name']) ?></a></h2>
                                <p class="muted small"><?= $deck['total'] ?> <?= $deck['total'] === 1 ? 'Karte' : 'Karten' ?></p>
                                <div class="inline-actions">
                                    <?php $editing = $errorMessage !== '' && $verb === 'rename-deck' && $deckId === $deck['id']; ?>
                                    <details <?= $editing ? 'open' : '' ?>>
                                        <summary class="button secondary"><?= $actionLabel(text: 'Bearbeiten', emoji: '✏️') ?></summary>
                                        <form class="form-grid page-actions" method="post" action="<?= $route('decks') ?>">
                                            <?php $hidden(verb: 'rename-deck', fields: ['deck' => $deck['id']]); ?>
                                            <label>Stapelname <input name="title" value="<?= escape($editing ? input($_POST, key: 'title') : $deck['name']) ?>" maxlength="100" required></label>
                                            <?php $allowReversed = $editing ? input($_POST, key: 'allow_reversed_reviews') === '1' : $deck['allowReversedReviews']; ?>
                                            <label>Karten umgedreht abfragen erlauben
                                                <select name="allow_reversed_reviews">
                                                    <option value="0" <?= !$allowReversed ? 'selected' : '' ?>>Nein</option>
                                                    <option value="1" <?= $allowReversed ? 'selected' : '' ?>>Ja</option>
                                                </select>
                                            </label>
                                            <button class="button secondary" type="submit"><?= $actionLabel(text: 'Stapel speichern', emoji: '💾') ?></button>
                                            <p><a class="button secondary" href="<?= $route('create', $deck['id']) ?>"><?= $actionLabel(text: 'Karten hinzufügen', emoji: '➕') ?></a></p>
                                        </form>
                                    </details>
                                    <?php if ($deck['deletable']): ?>
                                        <details <?= $errorMessage !== '' && $verb === 'delete-deck' && $deckId === $deck['id'] ? 'open' : '' ?>>
                                            <summary class="button secondary"><?= $actionLabel(text: 'Löschen', emoji: '🗑️') ?></summary>
                                            <form class="form-grid page-actions" method="post" action="<?= $route('decks') ?>">
                                                <?php $hidden(verb: 'delete-deck', fields: ['deck' => $deck['id']]); ?>
                                                <p class="small muted">Der Stapel und seine Karten werden aus Anki gelöscht.</p>
                                                <button class="button secondary" type="submit"><?= $actionLabel(text: 'Stapel endgültig löschen', emoji: '🗑️') ?></button>
                                            </form>
                                        </details>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            <?php break;
                case 'deck': ?>
                <?php
                    $cardCount = count($data['cards']);
                    $progress = $data['mnemonicProgress'];
                    ?>
                <a class="back-link" href="<?= $route('decks') ?>"><?= $actionLabel(text: 'Verwalten', emoji: '⬅️') ?></a>
                <header class="screen-header">
                    <div><h1><?= escape($label) ?></h1><p class="small muted"><?= $cardCount ?> <?= $cardCount === 1 ? 'Karte' : 'Karten' ?></p></div>
                </header>
                <?php if ($progress['total'] > 0): ?>
                    <p class="muted small mnemonic-progress"><?= $progress['texts'] ?> von <?= $progress['total'] ?> Merksätze · <?= $progress['ready'] ?> von <?= $progress['total'] ?> Merkbilder</p>
                <?php endif; ?>
                <?php if ($cardCount === 0): ?>
                    <p class="panel muted">Noch keine Karten.</p>
                <?php endif; ?>
                <?php if ($cardCount > 0): ?>
                    <div class="deck-grid">
                        <?php foreach ($data['cards'] as $index => $card): ?>
                            <article class="panel form-grid">
                                <h2>Karte <?= $index + 1 ?></h2>
                                <?php foreach (['question' => 'Vorderseite', 'answer' => 'Rückseite'] as $face => $faceLabel): ?>
                                    <section>
                                        <h3 class="eyebrow"><?= $faceLabel ?></h3>
                                        <p class="preline"><?= $cardText($card[$face]) ?></p>
                                        <?php if ($card[$face . 'Media']): ?>
                                            <div class="card-media"><?php $cardMedia($card[$face . 'Media'], $deckId, $card['id']); ?></div>
                                        <?php endif; ?>
                                    </section>
                                <?php endforeach; ?>
                                <?php if ($card['hint'] !== '' || $card['image'] !== ''): ?>
                                    <div class="mnemonic">
                                        <div><p><?= escape($card['hint']) ?></p></div>
                                        <?php if ($card['image'] !== ''): ?>
                                            <img src="<?= $mediaUrl($deckId, $card['image'], $card['id']) ?>" alt="Illustration zur Eselsbrücke" loading="lazy">
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            <?php break;
                case 'maintenance':
                    require __DIR__ . '/maintenance.php';
                    break;
                case 'profile': ?>
                <header class="screen-header"><h1>Mein Profil</h1></header>
                <form class="panel form-grid" method="post" action="<?= $route('profile') ?>">
                    <?php $hidden(verb: 'save-profile'); ?>
                    <label>E-Mail-Adresse <input type="email" name="email" value="<?= escape($account->email) ?>" autocomplete="username" maxlength="254" required></label>
                    <label>Aktuelles Passwort <input type="password" name="current_password" autocomplete="current-password" required></label>
                    <label>Neues Passwort (optional) <input type="password" name="password" autocomplete="new-password" minlength="12" maxlength="72"></label>
                    <button class="button primary" type="submit"><?= $actionLabel(text: 'Profil speichern', emoji: '💾') ?></button>
                </form>
            <?php break;
                case 'users': ?>
                <?php $canDeleteUser = count($data['users']) > 1; ?>
                <header class="screen-header"><h1>Benutzer</h1></header>
                <div class="form-grid">
                    <form class="panel form-grid" method="post" action="<?= $route('users') ?>">
                        <h2>Benutzer anlegen</h2>
                        <?php $hidden(verb: 'create-user'); ?>
                        <label>E-Mail-Adresse <input type="email" name="email" autocomplete="off" maxlength="254" required></label>
                        <label>Passwort <input type="password" name="password" autocomplete="new-password" minlength="12" maxlength="72" required></label>
                        <button class="button primary" type="submit"><?= $actionLabel(text: 'Benutzer anlegen', emoji: '➕') ?></button>
                    </form>
                    <section class="panel form-grid" aria-labelledby="users-list">
                        <h2 id="users-list">Bestehende Benutzer</h2>
                        <?php foreach ($data['users'] as $userId => $email): ?>
                            <details class="user-entry" <?= $errorMessage !== '' && input($_POST, key: 'user') === $userId ? 'open' : '' ?>>
                                <summary><?= escape($email) ?></summary>
                                <?php if ($userId === $account->id): ?>
                                    <p class="page-actions"><a class="button secondary" href="<?= $route('profile') ?>"><?= $actionLabel(text: 'Eigenes Profil bearbeiten', emoji: '✏️') ?></a></p>
                                <?php endif; ?>
                                <?php if ($userId !== $account->id): ?>
                                    <form class="form-grid page-actions" method="post" action="<?= $route('users') ?>">
                                        <?php $hidden(verb: 'update-user', fields: ['user' => $userId]); ?>
                                        <label>E-Mail-Adresse <input type="email" name="email" value="<?= escape($email) ?>" autocomplete="off" maxlength="254" required></label>
                                        <label>Neues Passwort (optional) <input type="password" name="password" autocomplete="new-password" minlength="12" maxlength="72"></label>
                                        <button class="button secondary" type="submit"><?= $actionLabel(text: 'Benutzer speichern', emoji: '💾') ?></button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($canDeleteUser): ?>
                                    <details class="page-actions">
                                        <summary class="button secondary"><?= $actionLabel(text: 'Benutzer löschen', emoji: '🗑️') ?></summary>
                                        <form class="inline-actions page-actions" method="post" action="<?= $route('users') ?>">
                                            <?php $hidden(verb: 'delete-user', fields: ['user' => $userId]); ?>
                                            <span class="small muted">Anki-Stapel bleiben erhalten.</span>
                                            <button class="button secondary" type="submit"><?= $actionLabel(text: 'Endgültig löschen', emoji: '🗑️') ?></button>
                                        </form>
                                    </details>
                                <?php endif; ?>
                            </details>
                        <?php endforeach; ?>
                    </section>
                </div>
            <?php break;
                case 'create': ?>
                <header class="screen-header">
                    <div><p class="eyebrow">Schritt 1 von 2</p><h1>Stapel erstellen</h1></div>
                    <?php if (isset($_SESSION['deckDraft'])): ?>
                        <a class="button secondary" href="<?= $route('preview') ?>"><?= $actionLabel(text: 'Offener Entwurf', emoji: '📝') ?></a>
                    <?php endif; ?>
                </header>
                <?php if (!$settings['ai']): ?><p class="notice">Kein KI-Zugang eingerichtet.</p><?php endif; ?>
                <form method="post" action="<?= $deckEditor === null ? $route('create') : $route('create', $deckId, ['edit' => $deckEditor['id']]) ?>" enctype="multipart/form-data" class="panel form-grid" data-editor>
                    <?php $hidden(verb: 'generate'); ?>
                    <label>Stapel
                        <select name="deck">
                            <option value="0">Neuer Stapel</option>
                            <?php foreach ($data['decks'] as $deck): ?>
                                <option value="<?= $deck['id'] ?>" data-vocabulary="<?= $deck['vocabulary'] ? 'yes' : 'no' ?>" <?= $deckId === $deck['id'] ? 'selected' : '' ?>><?= escape($deck['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Stapelname
                        <input name="title" maxlength="100" placeholder="Englisch · Ferien" value="<?= escape(input($editorValues, key: 'title')) ?>">
                    </label>
                    <label>
                        <span id="card-type-label">Kartentyp</span>
                        <select name="type" aria-labelledby="card-type-label" aria-describedby="card-type-help">
                            <option value="vocabulary" <?= $selectedType === 'vocabulary' ? 'selected' : '' ?>>Vokabeln</option>
                            <option value="topic" <?= $selectedType === 'topic' ? 'selected' : '' ?>>Wissensfragen</option>
                            <option value="test" <?= $selectedType === 'test' ? 'selected' : '' ?>>Schülertest</option>
                        </select>
                        <span class="muted small" id="card-type-help">Für Sachfragen „Wissensfragen“ wählen. Für Vokabeln ohne Vorlage die Fremdsprache im Schwerpunkt angeben.</span>
                    </label>
                    <label>Anzahl der Karten
                        <input name="card_count" type="number" min="1" max="<?= Gateway::MAX_CARD_COUNT ?>" step="1" required value="<?= escape(input($editorValues + ['card_count' => (string) Gateway::DEFAULT_CARD_COUNT], key: 'card_count')) ?>">
                    </label>
                    <label>Thema oder Schwerpunkt
                        <textarea name="focus" rows="3" maxlength="2000" placeholder="Englisch · Reisen · A1"><?= escape(input($editorValues, key: 'focus')) ?></textarea>
                    </label>
                    <label>Schulbuchauszug oder anonymisierter Test <span class="muted small">PDF, PNG, JPG, TXT · bis zu 10 Dateien, zusammen max. 8 MB</span>
                        <input type="file" name="document[]" accept="application/pdf,image/jpeg,image/png,text/plain" multiple>
                    </label>
                    <?php if (($deckEditor['documents'] ?? []) !== []): ?>
                        <label>Bisherige Vorlagen (<?= count($deckEditor['documents']) ?>)
                            <span class="muted small">Neue Dateien ersetzen die bisherigen.</span>
                            <select name="keep_documents">
                                <option value="1">Weiterverwenden</option>
                                <option value="0" <?= input($_POST, key: 'keep_documents') === '0' ? 'selected' : '' ?>>Nicht verwenden</option>
                            </select>
                        </label>
                    <?php endif; ?>
                    <button type="submit" class="button primary" <?= $settings['ai'] ? '' : 'disabled' ?>><?= $actionLabel(text: 'Kartenvorschau erstellen', emoji: '✨') ?></button>
                </form>
                <?php if ($settings['ai']): ?>
                    <section class="page-actions" aria-labelledby="deck-suggestions" data-deck-suggestions hidden>
                        <header class="section-header"><h2 id="deck-suggestions">Vorschläge</h2></header>
                        <form class="form-grid suggestion-form" method="post" action="<?= $route('create') ?>">
                            <?php $hidden(verb: 'suggest-decks'); ?>
                            <label>Themenwunsch (optional)
                                <textarea name="prompt" rows="2" maxlength="<?= Gateway::MAX_SUGGESTION_PROMPT_LENGTH ?>" placeholder="Beispielsweise Vulkane in Europa für die 5. Klasse"></textarea>
                            </label>
                            <button type="submit" class="button secondary"><?= $actionLabel(text: 'Neue Vorschläge', emoji: '✨') ?></button>
                        </form>
                        <p class="muted small" role="status"></p>
                        <div class="suggestion-grid" data-suggestion-results></div>
                    </section>
                <?php endif; ?>
            <?php break;
                case 'preview': ?>
                <?php
                $draft = $data['draft'];
                    $proposal = $draft['payload'];
                    $generating = $draft['generating'];
                    $autoGenerate = $generating && $errorMessage === '';
                    $cardCount = count($proposal['cards']);
                    $saveLabel = $proposal['deck'] ? 'Freigeben und Karten hinzufügen' : 'Freigeben und Stapel anlegen';
                    $heading = match (true) {
                        !$generating => 'Karten prüfen',
                        $autoGenerate => 'Kartenvorschau wird erstellt',
                        default => 'Kartenvorschau unterbrochen',
                    };
                    ?>
                <header class="screen-header">
                    <div>
                        <p class="eyebrow">Schritt 2 von 2</p>
                        <h1><?= $heading ?></h1>
                        <p class="muted"><?= escape($proposal['title']) ?> · <?= $cardCount ?> von <?= $draft['cardCount'] ?> Karten</p>
                    </div>
                </header>
                <?php if ($autoGenerate): ?>
                    <progress class="preview-progress" aria-label="Fortschritt der Kartenvorschau" max="<?= $draft['cardCount'] ?>" <?= $cardCount > 0 ? 'value="' . $cardCount . '"' : '' ?>></progress>
                    <form id="preview-batch" method="post" action="<?= $route('preview') ?>" data-generate-batch hidden>
                        <?php $hidden(verb: 'generate-batch', fields: ['draft' => $draft['id'], 'offset' => $cardCount]); ?>
                    </form>
                <?php endif; ?>
                <?php if (!$generating): ?>
                    <div class="deck-grid">
                        <?php foreach ($proposal['cards'] as $index => $card): ?>
                            <article class="panel form-grid">
                                <h2>Karte <?= $index + 1 ?></h2>
                                <div><h3>Vorderseite</h3><p class="preline"><?= $cardText($card['front']) ?></p></div>
                                <div><h3>Rückseite</h3><p class="preline"><?= $cardText($card['back']) ?></p></div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if ($autoGenerate): ?><noscript><?php endif; ?>
                <div class="inline-actions page-actions">
                    <?php if ($autoGenerate): ?>
                        <button type="submit" form="preview-batch" class="button primary"><?= $actionLabel(text: 'Vorschau fortsetzen', emoji: '⏩') ?></button>
                    <?php endif; ?>
                    <?php if ($generating && !$autoGenerate): ?>
                        <a href="<?= $route('preview') ?>" class="button primary"><?= $actionLabel(text: 'Vorschau fortsetzen', emoji: '⏩') ?></a>
                    <?php endif; ?>
                    <?php if (!$generating): ?>
                        <form method="post" action="<?= $route('preview') ?>">
                            <?php $hidden(verb: 'save-preview', fields: ['draft' => $draft['id']]); ?>
                            <button type="submit" class="button primary"><?= $actionLabel(text: $saveLabel, emoji: '✅') ?></button>
                        </form>
                    <?php endif; ?>
                    <form method="post" action="<?= $route('preview') ?>">
                        <?php $hidden(verb: 'discard-draft', fields: ['draft' => $draft['id']]); ?>
                        <button type="submit" class="button secondary"><?= $actionLabel(text: 'Entwurf verwerfen', emoji: '🗑️') ?></button>
                    </form>
                </div>
                <?php if ($autoGenerate): ?></noscript><?php endif; ?>
            <?php break;
                case 'home':
                case 'study': ?>
                <?php
                    $card = $data['card'];
                    $studyUrl = $view === 'home' ? '/' : $route('study', $deckId);
                    ?>
                <?php if (!$card): ?>
                    <article class="daily-complete" <?= $data['studyCompleted'] ? 'data-celebrate-completion' : '' ?>>
                        <img src="/assets/bruno-pause.svg?v=2" width="400" height="264" alt="Bruno schläft in seiner Hängematte">
                        <div>
                            <h1>Alles geschafft.</h1>
                            <p class="muted">0 Karten offen. Bruno macht Pause.</p>
                            <?php if ($data['syncAfterCompletion']): ?>
                                <p class="small muted" role="status" data-completion-sync></p>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endif; ?>
                <?php if ($card): ?>
                    <header class="screen-header daily-header" data-study-deck="<?= escape($view . ':' . $deckId) ?>">
                        <div>
                            <h1><?= escape($data['name']) ?></h1>
                            <?php if ($data['vocabulary'] || $data['reversed']): ?>
                                <p class="small muted"><?= $data['reversed'] ? '(Rückseite)' : 'Vorderseite zuerst' ?></p>
                            <?php endif; ?>
                        </div>
                        <p class="daily-counter" role="status" data-remaining="<?= $data['remaining'] ?>"><strong data-study-remaining><?= $data['remaining'] ?></strong> offen</p>
                    </header>
                    <?php
                    $cardFields = ['deck' => $deckId, 'card' => $card['id'], 'reps' => $card['reps'], 'modified' => $card['modified']];
                    $shown = time();
                    $signature = hash_hmac('sha256', implode(':', [...$cardFields, $shown]), $_SESSION['reviewSecret']);
                    $reviewFields = $cardFields + ['shown' => $shown, 'signature' => $signature, 'reversed' => (int) $data['reversed']];
                    $canGrade = $settings['ai'] && $card['question'] !== '' && $card['answer'] !== '';
                    $canGenerateImage = $settings['ai'] && $card['canGenerateImage'] && $card['image'] === '' && $data['hintText'] !== '';
                    $mnemonicState = $card['mnemonicState'];
                    $mnemonicPending = in_array($mnemonicState, PENDING_MNEMONIC_STATES, strict: true);
                    $hasMnemonic = $card['hint'] !== '' || $mnemonicState !== '' || $card['image'] !== '' || $canGenerateImage;
                    ?>
                    <div class="study" data-study>
                        <article class="panel flashcard">
                            <div class="card-tools">
                                <?php if ($data['vocabulary'] && $card['question'] !== ''): ?>
                                    <?php $speakButton(face: 'card-question', label: 'Frage anhören', language: $data['questionLanguage']); ?>
                                <?php endif; ?>
                                <?php if ($data['hintText'] !== ''): ?>
                                    <button type="button" class="button secondary icon-button" aria-label="Tipp anzeigen" title="Tipp anzeigen" aria-controls="study-hint<?= $hasMnemonic ? ' study-mnemonic' : '' ?>" data-study-hint <?= $data['hintUsed'] ? 'data-hint-used' : '' ?> <?= $data['hintUsed'] && !$canGenerateImage ? 'disabled' : '' ?>>
                                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 18h6m-5 3h4M9 15v-1c0-.8-.5-1.3-1-1.8a6 6 0 1 1 8 0c-.5.5-1 1-1 1.8v1"/></svg>
                                    </button>
                                <?php endif; ?>
                                <div class="revealed-card-tools" data-revealed-card-tools hidden>
                                    <?php if ($data['vocabulary'] && $card['answer'] !== ''): ?>
                                        <?php $speakButton(face: 'solution', label: 'Lösung anhören', language: $data['answerLanguage']); ?>
                                    <?php endif; ?>
                                    <button type="button" class="button secondary icon-button" aria-label="Karte löschen" title="Karte löschen" aria-haspopup="dialog" aria-controls="delete-card-dialog" data-open-delete-card>
                                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3m3 0-1 13H7L6 7m4 4v5m4-5v5"/></svg>
                                    </button>
                                </div>
                            </div>
                            <div id="card-question" class="flashcard-prompt">
                                <div class="card-face">
                                    <p class="question preline" data-speech-text="<?= escape($card['question']) ?>"><?= $cardText($card['question']) ?></p>
                                </div>
                                <p class="small muted study-status" role="status" data-speech-status></p>
                                <?php if ($card['questionMedia']): ?>
                                    <div class="card-media"><?php $cardMedia($card['questionMedia'], $deckId, $card['id']); ?></div>
                                <?php endif; ?>
                                <?php if ($data['hintText'] !== ''): ?>
                                    <p id="study-hint" class="small muted study-status preline" role="status"><?= $data['hintUsed'] ? escape($data['hintText']) : '' ?></p>
                                <?php endif; ?>
                            </div>
                            <div class="notice" data-feedback role="status" hidden></div>
                            <section id="solution" class="solution" aria-label="Lösung" tabindex="-1" hidden>
                                <div class="card-face">
                                    <p class="answer preline" data-speech-text="<?= escape($card['answer']) ?>"><?= $cardText($card['answer']) ?></p>
                                </div>
                                <p class="small muted study-status" role="status" data-speech-status></p>
                                <?php if ($card['answerMedia']): ?>
                                    <div class="card-media"><?php $cardMedia($card['answerMedia'], $deckId, $card['id']); ?></div>
                                <?php endif; ?>
                            </section>
                            <?php if ($hasMnemonic): ?>
                                <div id="study-mnemonic" class="mnemonic" <?= $data['hintUsed'] ? '' : 'hidden' ?> data-study-mnemonic <?= $mnemonicPending ? 'data-media-status="' . $route('media-status', $deckId, ['card' => $card['id']]) . '"' : '' ?>>
                                    <div data-mnemonic-details hidden>
                                        <p data-mnemonic-text><?= escape($card['hint']) ?></p>
                                        <?php if (isset(MNEMONIC_STAGE_LABELS[$mnemonicState])): ?>
                                            <p class="small muted" role="status" data-media-stage><?= MNEMONIC_STAGE_LABELS[$mnemonicState] ?></p>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($card['image'] !== '' || $canGenerateImage): ?>
                                        <img <?= $card['image'] !== '' ? 'src="' . $mediaUrl($deckId, $card['image'], $card['id']) . '" loading="lazy"' : 'hidden' ?> alt="Illustration zur Eselsbrücke" data-mnemonic-image>
                                    <?php endif; ?>
                                    <?php if ($canGenerateImage): ?>
                                        <p class="small muted mnemonic-image-status" role="status" data-mnemonic-image-status hidden></p>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </article>
                        <dialog id="delete-card-dialog" class="panel card-delete-dialog" aria-labelledby="delete-card-title" aria-describedby="delete-card-description">
                            <h2 id="delete-card-title">Karte löschen?</h2>
                            <p id="delete-card-description" class="muted">Die Karte wird endgültig aus Anki gelöscht.</p>
                            <form method="dialog">
                                <button type="submit" class="button secondary">Abbrechen</button>
                                <button type="submit" class="button danger" value="delete">Löschen</button>
                            </form>
                        </dialog>
                        <form method="post" action="<?= $studyUrl ?>" data-delete-card hidden>
                            <?php $hidden(verb: 'delete-card', fields: $reviewFields); ?>
                        </form>
                        <div class="study-controls">
                            <div data-answer-actions hidden>
                                <?php if ($canGrade): ?>
                                    <p class="small muted" data-record-status role="status"></p>
                                <?php endif; ?>
                                <button type="button" class="button primary" aria-controls="solution" aria-expanded="false" data-reveal><?= $actionLabel(text: 'Weiter', emoji: '⏩') ?></button>
                                <?php if ($canGrade): ?>
                                    <button type="button" class="button primary" data-record hidden><?= $actionLabel(text: 'Weiter', emoji: '🎙️') ?></button>
                                    <form method="post" class="form-grid" data-grade hidden>
                                        <?php $hidden(verb: 'grade-answer', fields: $reviewFields); ?>
                                        <textarea name="answer" aria-label="Antwort" rows="2" maxlength="1500" required></textarea>
                                        <button class="button primary" type="submit"><?= $actionLabel(text: 'Weiter', emoji: '✍️') ?></button>
                                    </form>
                                <?php endif; ?>
                            </div>
                            <div data-next-card hidden>
                                <a class="button primary" href="<?= $studyUrl ?>"><?= $actionLabel(text: 'Weiter', emoji: '⏩') ?></a>
                            </div>
                            <form class="ratings" method="post" aria-label="Antwort bewerten" data-ratings hidden>
                                <?php $hidden(verb: 'answer', fields: $reviewFields); ?>
                                <?php $ratingEmojis = [1 => '👻', 2 => '💪', 3 => '👍', 4 => '🎉']; ?>
                                <?php foreach (REVIEW_RATINGS as $rating => $text): ?>
                                    <button type="submit" name="rating" value="<?= $rating ?>" <?= $rating === 4 && $data['hintUsed'] ? 'disabled' : '' ?>>
                                        <span class="rating-action"><?= $actionLabel(text: $text, emoji: $ratingEmojis[$rating]) ?></span>
                                        <span class="rating-interval"><?= escape($card['intervals'][$rating - 1] ?? '') ?></span>
                                    </button>
                                <?php endforeach; ?>
                            </form>
                        </div>
                        <noscript><p class="notice">Zum Aufdecken und Bewerten benötigst du JavaScript.</p></noscript>
                    </div>
                <?php endif; ?>
            <?php break;
                default: ?>
                <h1>Fehler</h1>
            <?php endswitch; ?>
        </main>
    </div>
<?php endif; ?>
</div>
<audio data-background-music src="/assets/chiptune.mp3" loop preload="none" hidden></audio>
</body>
</html>
