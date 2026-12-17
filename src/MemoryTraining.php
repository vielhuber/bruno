<?php

declare(strict_types=1);

namespace Bruno;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class MemoryTraining
{
    public const DAILY_GOAL = 3;

    public const GAMES = [
        'numbers' => ['Zahlen merken', '123', 'Merke dir die Zahl und tippe sie danach ein.'],
        'tiles' => ['Kästchen merken', '▦', 'Finde alle Felder wieder, die kurz aufleuchten.'],
        'tones' => ['Tonfolgen', '♫', 'Spiele die Melodie auf den bunten Tasten nach.'],
        'pairs' => ['Memory', '♠', 'Finde alle Paare mit möglichst wenigen Zügen.'],
        'shopping' => ['Einkaufszettel', '🛒', 'Wähle alle Produkte aus, die auf dem Zettel standen.'],
        'missing' => ['Was fehlt?', '?', 'Merke dir die Bilder. Welches verschwindet?'],
        'backwards' => ['Rückwärts denken', '321', 'Gib die Ziffern in umgekehrter Reihenfolge ein.'],
        'path' => ['Weg merken', '↝', 'Tippe die Felder von 1 an in der richtigen Reihenfolge an.'],
        'faces' => ['Namen und Gesichter', '☺', 'Merke dir die Namen und ordne sie den Gesichtern zu.'],
        'nback' => ['N-Back', '−2', 'Ist das Symbol dasselbe wie vor zwei Schritten?'],
    ];

    private readonly PDO $database;
    private readonly DateTimeImmutable $today;

    /**
     * Keep scores separate from Anki and remove them with the account.
     */
    public function __construct(string $directory, private readonly string $owner)
    {
        $this->today = new DateTimeImmutable('today', new DateTimeZone('Europe/Berlin'));
        $this->database = new PDO('sqlite:' . $directory . '/users.sqlite');
        $this->database->exec('PRAGMA busy_timeout = 3000');
        $this->database->exec('PRAGMA foreign_keys = ON');
        $this->database->exec(
            'CREATE TABLE IF NOT EXISTS memory_rounds (
                owner TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                round TEXT NOT NULL, day TEXT NOT NULL, game TEXT NOT NULL,
                correct INTEGER NOT NULL, attempts INTEGER NOT NULL, next_level INTEGER NOT NULL,
                PRIMARY KEY (owner, round)
            )',
        );
    }

    /**
     * Count a finished round only once, including retries after a lost response.
     */
    public function finish(string $round, string $game, int $level, int $correct, int $attempts): void
    {
        if (!isset(self::GAMES[$game]) || !preg_match('/\A[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}\z/', $round)
            || $level < 1 || $level > 8 || $attempts < 1 || $correct < 0 || $correct > $attempts) {
            throw new AppException('Ungültiges Rundenergebnis.', 422);
        }
        $pairs = $game === 'pairs';
        $target = $this->target($game, $level);
        if ($correct > $target || $attempts > ($pairs ? 100 : $target)) {
            throw new AppException('Ungültiges Rundenergebnis.', 422);
        }

        $ratio = $correct / $attempts;
        $advance = $pairs ? $correct === $target && $ratio >= 0.5 : $correct >= 3 && $ratio >= 0.8;
        $easier = $ratio < ($pairs ? 0.3 : 0.5);
        $next = max(1, min(8, $level + (int) $advance - (int) $easier));
        // A round from an older tab counts, but must not change a newer difficulty.
        $insert = $this->database->prepare(
            'INSERT INTO memory_rounds (owner, round, day, game, correct, attempts, next_level)
             SELECT ?, ?, ?, ?, ?, ?, CASE WHEN current_level = CAST(? AS INTEGER) THEN ? ELSE current_level END
             FROM (SELECT COALESCE((
                 SELECT next_level FROM memory_rounds WHERE owner = ? AND game = ? ORDER BY rowid DESC LIMIT 1
             ), 1) AS current_level)
             WHERE TRUE ON CONFLICT (owner, round) DO NOTHING',
        );
        $insert->execute([$this->owner, $round, $this->today->format('Y-m-d'), $game, $correct, $attempts, $level, $next, $this->owner, $game]);
    }

    /**
     * The menu only needs today, while the training overview also shows the preceding six days.
     *
     * @return array{week: array<string, int>, remaining: int, refreshIn: int}
     */
    public function dailyProgress(int $days): array
    {
        $week = [];
        for ($offset = $days - 1; $offset >= 0; --$offset) {
            $week[$this->today->modify("-{$offset} days")->format('Y-m-d')] = 0;
        }
        $today = $this->today->format('Y-m-d');
        $counts = $this->database->prepare('SELECT day, COUNT(*) AS rounds FROM memory_rounds WHERE owner = ? AND day BETWEEN ? AND ? GROUP BY day');
        $counts->execute([$this->owner, array_key_first($week), $today]);
        foreach ($counts as $row) {
            $week[$row['day']] = $row['rounds'];
        }

        return [
            'week' => $week,
            'remaining' => max(0, self::DAILY_GOAL - $week[$today]),
            'refreshIn' => max(1, $this->today->modify('+1 day')->getTimestamp() - time()),
        ];
    }

    /**
     * Rotate through all ten games, counting free play toward the same daily goal.
     *
     * @return array{games: array<string, array{level: int, best: int, target: int}>, week: array<string, int>, plan: list<string>, remaining: int, refreshIn: int}
     */
    public function progress(): array
    {
        $order = array_keys(self::GAMES);
        $day = intdiv($this->today->getTimestamp() + $this->today->getOffset(), num2: 86_400);
        $offset = $day * self::DAILY_GOAL % count($order);
        $plan = array_slice([...$order, ...$order], $offset, length: self::DAILY_GOAL);
        $games = array_fill_keys($order, ['level' => 1, 'best' => 0]);
        $today = $this->today->format('Y-m-d');
        $levels = $this->database->prepare(
            'SELECT game, day, next_level, best FROM (
                SELECT game, day, next_level, MAX(next_level) OVER (PARTITION BY game) AS best,
                       ROW_NUMBER() OVER (PARTITION BY game ORDER BY rowid DESC) AS position
                FROM memory_rounds WHERE owner = ?
            ) WHERE position = 1',
        );
        $levels->execute([$this->owner]);
        foreach ($levels as $row) {
            $games[$row['game']] = ['level' => $row['next_level'], 'best' => $row['best']];
            if ($row['day'] === $today) {
                $plan = array_diff($plan, [$row['game']]);
            }
        }
        foreach ($games as $game => $state) {
            $games[$game]['target'] = $this->target($game, $state['level']);
        }
        $daily = $this->dailyProgress(days: 7);

        return $daily + [
            'games' => $games,
            'plan' => array_slice($plan, offset: 0, length: $daily['remaining']),
        ];
    }

    /**
     * Memory ends after all pairs are found; the other games count answers.
     */
    private function target(string $game, int $level): int
    {
        return match ($game) {
            'pairs' => $level + 2,
            'nback' => 10,
            'faces' => 2 + intdiv($level + 1, num2: 2),
            default => 5,
        };
    }
}
