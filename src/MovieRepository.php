<?php

declare(strict_types=1);

namespace App;

use PDO;
use PDOStatement;
use Throwable;

final class MovieRepository
{
    private const SCHEMA = <<<'SQL'
        CREATE TABLE IF NOT EXISTS movies (
            id      INTEGER PRIMARY KEY,
            year    INTEGER NOT NULL,
            title   TEXT    NOT NULL,
            studios TEXT    NOT NULL,
            winner  INTEGER NOT NULL,
            UNIQUE (year, title)
        );
        CREATE TABLE IF NOT EXISTS producers (
            id   INTEGER PRIMARY KEY,
            name TEXT NOT NULL UNIQUE
        );
        CREATE TABLE IF NOT EXISTS movie_producers (
            movie_id    INTEGER NOT NULL REFERENCES movies (id),
            producer_id INTEGER NOT NULL REFERENCES producers (id),
            PRIMARY KEY (movie_id, producer_id)
        );
        SQL;

    private PDOStatement $insertMovie;
    private PDOStatement $insertProducers;
    private PDOStatement $linkProducers;

    public function __construct(public readonly PDO $pdo = new PDO('sqlite::memory:'))
    {
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec(self::SCHEMA);

        $this->insertMovie = $pdo->prepare(
            'INSERT OR IGNORE INTO movies (year, title, studios, winner) VALUES (?, ?, ?, ?)'
        );
        $this->insertProducers = $pdo->prepare(
            'INSERT OR IGNORE INTO producers (name) SELECT value FROM json_each(?)'
        );
        $this->linkProducers = $pdo->prepare(
            'INSERT OR IGNORE INTO movie_producers (movie_id, producer_id)
             SELECT ?, id FROM producers WHERE name IN (SELECT value FROM json_each(?))'
        );
    }

    public function transaction(callable $work): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $work();
        } catch (Throwable $exception) {
            $this->pdo->rollBack();
            throw $exception;
        }
        $this->pdo->commit();

        return $result;
    }

    public function add(int $year, string $title, string $studios, bool $winner, array $producers): bool
    {
        $this->insertMovie->execute([$year, $title, $studios, (int) $winner]);
        if ($this->insertMovie->rowCount() === 0) {
            return false;
        }

        $movieId = $this->pdo->lastInsertId();
        $names = json_encode($producers, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $this->insertProducers->execute([$names]);
        $this->linkProducers->execute([$movieId, $names]);

        return true;
    }

    public function winners(): array
    {
        $statement = $this->pdo->prepare(
            'SELECT p.name AS producer, m.year
             FROM movies m
             JOIN movie_producers mp ON mp.movie_id = m.id
             JOIN producers p ON p.id = mp.producer_id
             WHERE m.winner = ?
             ORDER BY m.year, p.name'
        );
        $statement->execute([1]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
