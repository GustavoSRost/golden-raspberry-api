<?php

declare(strict_types=1);

namespace App;

use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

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
    private PDOStatement $insertProducer;
    private PDOStatement $linkProducer;

    public function __construct(public readonly PDO $pdo = new PDO('sqlite::memory:'))
    {
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec(self::SCHEMA);

        $this->insertMovie = $pdo->prepare(
            'INSERT OR IGNORE INTO movies (year, title, studios, winner) VALUES (?, ?, ?, ?)'
        );
        $this->insertProducer = $pdo->prepare('INSERT OR IGNORE INTO producers (name) VALUES (?)');
        $this->linkProducer = $pdo->prepare(
            'INSERT OR IGNORE INTO movie_producers (movie_id, producer_id)
             SELECT ?, id FROM producers WHERE name = ?'
        );
    }

    public function import(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException("CSV não encontrado ou sem permissão de leitura: {$path}");
        }

        $file = fopen($path, 'r');
        try {
            return $this->importRows($file);
        } finally {
            fclose($file);
        }
    }

    private function importRows($file): array
    {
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
        try {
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
        } catch (Throwable $exception) {
            $this->pdo->rollBack();
            throw $exception;
        }
        $this->pdo->commit();

        return $warnings;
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
        foreach (preg_split(self::SEPARATOR, $row['producers'], flags: PREG_SPLIT_NO_EMPTY) as $name) {
            $this->insertProducer->execute([$name]);
            $this->linkProducer->execute([$movieId, $name]);
        }

        return null;
    }
}
