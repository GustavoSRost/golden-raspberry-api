<?php

declare(strict_types=1);

use App\AwardIntervals;
use App\MovieRepository;

ini_set('display_errors', '0');

require __DIR__ . '/../vendor/autoload.php';

$respond = static function (int $status, array $body): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
};

if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) !== '/producers/award-intervals') {
    $respond(404, ['error' => 'Recurso não encontrado']);
    return;
}

if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    $respond(405, ['error' => 'Método não permitido']);
    return;
}

try {
    $movies = new MovieRepository();
    array_map('error_log', $movies->import(getenv('CSV_PATH') ?: __DIR__ . '/../data/Movielist.csv'));

    $respond(200, AwardIntervals::minAndMax($movies->winners()));
} catch (Throwable $exception) {
    error_log((string) $exception);
    $respond(500, ['error' => 'Erro interno do servidor']);
}
