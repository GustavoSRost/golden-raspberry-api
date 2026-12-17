<?php

declare(strict_types=1);

namespace App;

use PDO;
use RuntimeException;
use Throwable;

final class MovieDatabase
{
    public static function open(string $csvPath): MovieRepository
    {
        $hash = is_file($csvPath) && is_readable($csvPath) ? sha1_file($csvPath) : false;
        if ($hash === false) {
            throw new RuntimeException("CSV não encontrado ou sem permissão de leitura: {$csvPath}");
        }

        $database = sys_get_temp_dir() . "/golden-raspberry-{$hash}.sqlite";
        if (!is_file($database)) {
            self::build($csvPath, $database);
        }

        return new MovieRepository(new PDO("sqlite:{$database}"));
    }

    private static function build(string $csvPath, string $database): void
    {
        $temporary = $database . '.' . bin2hex(random_bytes(8));
        try {
            $warnings = (new CsvMovieImporter(new MovieRepository(new PDO("sqlite:{$temporary}"))))->import($csvPath);
            rename($temporary, $database);
        } catch (Throwable $exception) {
            @unlink($temporary);
            throw $exception;
        }

        if ($warnings !== []) {
            error_log(implode(PHP_EOL, $warnings));
        }
    }
}
