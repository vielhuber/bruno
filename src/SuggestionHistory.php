<?php

declare(strict_types=1);

namespace Bruno;

use PDO;

final class SuggestionHistory
{
    private readonly PDO $database;

    /**
     * Persist suggestion history independently of browser sessions.
     */
    public function __construct(string $directory)
    {
        $this->database = new PDO('sqlite:' . $directory . '/suggestions.sqlite3');
        $this->database->exec('PRAGMA busy_timeout = 3000');
        $this->database->exec(
            'CREATE TABLE IF NOT EXISTS seen_suggestions (
                owner TEXT NOT NULL, title TEXT NOT NULL, focus TEXT NOT NULL,
                title_key TEXT NOT NULL, focus_key TEXT NOT NULL,
                UNIQUE (owner, title_key), UNIQUE (owner, focus_key)
            )',
        );
    }

    /**
     * Limit the AI context without expiring the duplicate checks.
     *
     * @return list<array{title: string, focus: string}>
     */
    public function recent(string $owner): array
    {
        $statement = $this->database->prepare('SELECT title, focus FROM seen_suggestions WHERE owner = ? ORDER BY rowid DESC LIMIT 100');
        $statement->execute([$owner]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Keep each topic out of later batches, even when requests arrive together.
     *
     * @param list<array{title: string, focus: string, category: string, type: string}> $suggestions
     * @param list<string> $occupiedTitles
     * @param list<string> $existingTopics
     * @return list<array{title: string, focus: string, category: string, type: string}>
     */
    public function keepNew(
        string $owner,
        array $suggestions,
        array $occupiedTitles,
        array $existingTopics,
        int $limit,
    ): array {
        $occupied = array_fill_keys(array_map($this->key(...), $occupiedTitles), value: true);
        $topics = array_fill_keys(array_map($this->key(...), $existingTopics), value: true);
        $insert = $this->database->prepare('INSERT OR IGNORE INTO seen_suggestions (owner, title, focus, title_key, focus_key) VALUES (?, ?, ?, ?, ?)');
        $new = [];
        foreach ($suggestions as $suggestion) {
            $title = $this->key($suggestion['title']);
            $focus = $this->key($suggestion['focus']);
            if ($title === '' || $focus === '' || isset($occupied[$title]) || isset($topics[$focus])) {
                continue;
            }
            $insert->execute([$owner, $suggestion['title'], $suggestion['focus'], $title, $focus]);
            if ($insert->rowCount() !== 1) {
                continue;
            }
            $new[] = $suggestion;
            if (count($new) === $limit) {
                break;
            }
        }

        return $new;
    }

    /**
     * Ignore differences in case, spaces and punctuation.
     */
    private function key(string $value): string
    {
        return preg_replace('/[^\p{L}\p{M}\p{N}]+/u', replacement: '', subject: mb_convert_case($value, MB_CASE_FOLD)) ?? '';
    }
}
