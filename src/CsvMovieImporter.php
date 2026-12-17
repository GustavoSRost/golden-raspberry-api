<?php

declare(strict_types=1);

namespace App;

use RuntimeException;

final class CsvMovieImporter
{
    private const COLUMNS = ['year', 'title', 'studios', 'producers', 'winner'];

    private const SEPARATOR = '/\s*,\s*(?:and\s+)?|\s+and\s+/u';

    public function __construct(private readonly MovieRepository $movies)
    {
    }

    public function import(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException("CSV não encontrado ou sem permissão de leitura: {$path}");
        }

        $file = fopen($path, 'r');
        try {
            return $this->movies->transaction(fn (): array => $this->importRows($file));
        } finally {
            fclose($file);
        }
    }

    private function importRows($file): array
    {
        $read = static fn (): array|false => fgetcsv($file, null, ';', '"', '');

        $header = str_getcsv(strtolower(str_replace(["\u{FEFF}", ' '], '', (string) fgets($file))), ';', '"', '');
        if (array_diff(self::COLUMNS, $header) !== []) {
            throw new RuntimeException('O CSV deve ter as colunas: ' . implode(';', self::COLUMNS));
        }

        $warnings = [];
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
            $problem = $this->save($row);
            if ($problem !== null) {
                $warnings[] = "Linha {$line} ignorada: {$problem}";
            }
        }

        return $warnings;
    }

    private function save(array $row): ?string
    {
        $year = trim((string) $row['year']);
        $title = trim((string) $row['title']);

        if (preg_match('/^\d{4}$/', $year) !== 1) {
            return 'ano inválido';
        }

        if ($title === '') {
            return 'título vazio';
        }

        $added = $this->movies->add(
            (int) $year,
            $title,
            trim((string) $row['studios']),
            strtolower(trim((string) $row['winner'])) === 'yes',
            preg_split(self::SEPARATOR, trim((string) $row['producers']), flags: PREG_SPLIT_NO_EMPTY)
        );

        return $added ? null : 'repete ano e título';
    }
}
