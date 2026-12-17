<?php

declare(strict_types=1);

namespace Bruno;

?>
<div class="memory" data-memory="<?= escape(json_encode($data, JSON_THROW_ON_ERROR)) ?>">
    <p class="muted" role="status" data-memory-status>Gedächtnistraining wird geladen …</p>
    <noscript><p class="notice">Zum Spielen benötigst du JavaScript.</p></noscript>
    <section data-lobby hidden>
        <header class="screen-header"><h1><?= escape($label) ?></h1></header>
        <div class="panel memory-daily">
            <div>
                <span class="badge">Tagesziel: <?= MemoryTraining::DAILY_GOAL ?> Runden · max. 3 Minuten</span>
                <h2 data-goal tabindex="-1"></h2>
                <p class="muted" data-plan></p>
            </div>
            <div class="memory-week" data-daily-goal="<?= MemoryTraining::DAILY_GOAL ?>" aria-label="Die letzten sieben Tage"></div>
            <button type="button" class="button primary" data-next></button>
        </div>
        <header class="section-header">
            <h2>Alle Spiele</h2>
            <p class="small muted" data-free-play>Jede abgeschlossene Runde zählt, auch bei freier Spielwahl.</p>
        </header>
        <div class="memory-games">
            <?php foreach (MemoryTraining::GAMES as $game => [$title, $icon, $description]): ?>
                <button type="button" class="panel memory-game" data-game="<?= $game ?>">
                    <span class="memory-icon" aria-hidden="true"><?= $icon ?></span>
                    <strong><?= escape($title) ?></strong>
                    <span class="muted small"><?= escape($description) ?></span>
                    <span class="memory-level small"></span>
                </button>
            <?php endforeach; ?>
        </div>
    </section>
    <section class="panel memory-stage" data-stage hidden>
        <div class="memory-bar">
            <span class="badge" data-level></span>
            <span data-score></span>
            <button type="button" class="button secondary" data-exit>Abbrechen</button>
        </div>
        <h1 tabindex="-1" data-title></h1>
        <div class="memory-bar" data-clock>
            <progress max="60" value="60" aria-label="Verbleibende Sekunden"></progress>
            <strong></strong>
        </div>
        <p class="memory-prompt" role="status"></p>
        <div class="memory-board"></div>
        <p class="muted" data-finished hidden>Für heute ist nichts mehr offen. Weiterspielen ist freiwillig.</p>
        <div class="memory-actions" hidden>
            <button type="button" class="button primary" data-next></button>
            <button type="button" class="button secondary" data-repeat>Nochmal</button>
            <button type="button" class="button secondary" data-exit>Alle Spiele</button>
        </div>
        <form method="post" action="<?= $route('memory') ?>" hidden>
            <?php $hidden(verb: 'memory-result'); ?>
        </form>
    </section>
</div>
