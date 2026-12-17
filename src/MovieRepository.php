<?php

declare(strict_types=1);

namespace App;

use PDO;
use PDOStatement;
use RuntimeException;

final class MovieRepository
{
    private const SCHEMA = <<<'SQL'
        CREATE TABLE movies (
            id      INTEGER PRIMARY KEY,
            year    INTEGER NOT NULL,
            title   TEXT    NOT NULL,
            studios TEXT    NOT NULL,
            winner  INTEGER NOT NULL,
            UNIQUE (year, title)
        );
        CREATE TABLE producers (
            id   INTEGER PRIMARY KEY,
            name TEXT NOT NULL UNIQUE
        );
        CREATE TABLE movie_producers (
            movie_id    INTEGER NOT NULL REFERENCES movies (id),
            producer_id INTEGER NOT NULL REFERENCES producers (id),
            PRIMARY KEY (movie_id, producer_id)
        );
        SQL;

    private const COLUMNS = ['year', 'title', 'studios', 'producers', 'winner'];

    private const SEPARATOR = '/\s*,\s*(?:and\s+)?|\s+and\s+/u';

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

    public function import(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException("CSV não encontrado ou sem permissão de leitura: {$path}");
        }

        $file = fopen($path, 'r');
        $read = static fn (): array|false => fgetcsv($file, null, ';', '"', '');

        $header = array_map(
            static fn (?string $name): string => strtolower(trim(str_replace("\u{FEFF}", '', (string) $name))),
            $read() ?: []
        );
        if (array_diff(self::COLUMNS, $header) !== []) {
            throw new RuntimeException('O CSV deve ter as colunas: ' . implode(';', self::COLUMNS));
        }

        $warnings = [];
        $this->pdo->beginTransaction();
        for ($line = 2; ($fields = $read()) !== false; $line++) {
            if ($fields === [null]) {
                continue;
            }

            if (preg_match('//u', implode('', $fields)) !== 1) {
                throw new RuntimeException("O CSV deve estar em UTF-8 (linha {$line})");
            }

            if (trim(implode('', array_slice($fields, count($header)))) !== '') {
                $warnings[] = "Linha {$line} ignorada: colunas além do cabeçalho";
                continue;
            }

            $row = array_combine($header, array_pad(array_slice($fields, 0, count($header)), count($header), ''));
            $problem = $this->save(array_map(static fn (?string $value): string => trim((string) $value), $row));
            if ($problem !== null) {
                $warnings[] = "Linha {$line} ignorada: {$problem}";
            }
        }
        $this->pdo->commit();
        fclose($file);

        return $warnings;
    }

    /** @return array{min: list<array>, max: list<array>} */
    public function awardIntervals(): array
    {
        $gaps = 'SELECT * FROM (
                    SELECT p.name AS producer,
                           m.year - LAG(m.year) OVER w AS interval,
                           LAG(m.year) OVER w AS previousWin,
                           m.year AS followingWin
                    FROM movies m
                    JOIN movie_producers mp ON mp.movie_id = m.id
                    JOIN producers p ON p.id = mp.producer_id
                    WHERE m.winner = 1
                    WINDOW w AS (PARTITION BY p.id ORDER BY m.year)
                 ) WHERE interval IS NOT NULL';

        // FETCH_GROUP agrupa pela 1ª coluna ('min'/'max'), sem loop em PHP
        $groups = $this->pdo->query(
            "WITH gaps AS ({$gaps})
             SELECT 'min' AS kind, producer, interval, previousWin, followingWin
             FROM gaps WHERE interval = (SELECT MIN(interval) FROM gaps)
             UNION ALL
             SELECT 'max', producer, interval, previousWin, followingWin
             FROM gaps WHERE interval = (SELECT MAX(interval) FROM gaps)
             ORDER BY followingWin, producer"
        )->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_ASSOC);

        return array_merge(['min' => [], 'max' => []], $groups);
    }

    private function save(array $row): ?string
    {
        if (preg_match('/^\d{4}$/', $row['year']) !== 1) {
            return 'ano inválido';
        }

        if ($row['title'] === '') {
            return 'título vazio';
        }

        $this->insertMovie->execute([
            (int) $row['year'],
            $row['title'],
            $row['studios'],
            (int) (strtolower($row['winner']) === 'yes'),
        ]);

        if ($this->insertMovie->rowCount() === 0) {
            return 'repete ano e título';
        }

        $movieId = $this->pdo->lastInsertId();
        $names = json_encode(
            preg_split(self::SEPARATOR, $row['producers'], flags: PREG_SPLIT_NO_EMPTY),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
        );
        $this->insertProducers->execute([$names]);
        $this->linkProducers->execute([$movieId, $names]);

        return null;
    }
}
