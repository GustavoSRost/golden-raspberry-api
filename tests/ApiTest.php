<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ApiTest extends TestCase
{
    private const ROOT = __DIR__ . '/..';
    private const ROUTE = '/producers/award-intervals';

    private $server = null;
    private string $baseUrl = '';
    private ?string $csvPath = null;

    protected function tearDown(): void
    {
        if ($this->server !== null) {
            proc_terminate($this->server);
            proc_close($this->server);
            $this->server = null;
        }

        if ($this->csvPath !== null) {
            unlink($this->csvPath);
            $this->csvPath = null;
        }
    }

    public function testReturnsTheIntervalsOfTheOriginalCsv(): void
    {
        $this->startServer();

        $response = $this->request('GET', self::ROUTE);

        self::assertSame(200, $response['status']);
        self::assertContains('Content-Type: application/json; charset=utf-8', $response['headers']);
        self::assertSame([
            'min' => [$this->interval('Joel Silver', 1, 1990, 1991)],
            'max' => [$this->interval('Matthew Vaughn', 13, 2002, 2015)],
        ], $response['body']);
    }

    public function testReturnsEveryTiedProducerUsingConsecutiveWinsOnly(): void
    {
        $this->startServer(<<<'CSV'
            year;title;studios;producers;winner
            2010;Third;Studio;Alice;yes
            2000;First;Studio;Alice and Bruno;yes
            2001;Second;Studio;Alice, Bruno, and Carla;yes
            2005;Nominee;Studio;Carla;
            2020;Fifth;Studio;Daniel;yes
            2011;Fourth;Studio;Daniel;yes
            CSV);

        self::assertSame([
            'min' => [
                $this->interval('Alice', 1, 2000, 2001),
                $this->interval('Bruno', 1, 2000, 2001),
            ],
            'max' => [
                $this->interval('Alice', 9, 2001, 2010),
                $this->interval('Daniel', 9, 2011, 2020),
            ],
        ], $this->request('GET', self::ROUTE)['body']);
    }

    public function testReturnsEmptyListsWhenNoProducerWonTwice(): void
    {
        $this->startServer("year;title;studios;producers;winner\n2000;First;Studio;Gina;yes");

        self::assertSame(['min' => [], 'max' => []], $this->request('GET', self::ROUTE)['body']);
    }

    public function testUnknownRouteReturns404(): void
    {
        $this->startServer();

        $response = $this->request('GET', '/unknown');

        self::assertSame(404, $response['status']);
        self::assertSame(['error' => 'Recurso não encontrado'], $response['body']);
    }

    public function testUnsupportedMethodReturns405WithAllowHeader(): void
    {
        $this->startServer();

        $response = $this->request('POST', self::ROUTE);

        self::assertSame(405, $response['status']);
        self::assertContains('Allow: GET, HEAD', $response['headers']);
        self::assertSame(['error' => 'Método não permitido'], $response['body']);
    }

    public function testInvalidDataSourceReturns500WithoutInternalDetails(): void
    {
        $this->startServer("ano;filme\n2000;Qualquer");

        $response = $this->request('GET', self::ROUTE);

        self::assertSame(500, $response['status']);
        self::assertSame(['error' => 'Erro interno do servidor'], $response['body']);
    }

    private function interval(string $producer, int $interval, int $previousWin, int $followingWin): array
    {
        return compact('producer', 'interval', 'previousWin', 'followingWin');
    }

    private function startServer(?string $csv = null): void
    {
        $environment = getenv();
        if ($csv !== null) {
            $this->csvPath = tempnam(sys_get_temp_dir(), 'csv');
            file_put_contents($this->csvPath, $csv);
            $environment['CSV_PATH'] = $this->csvPath;
        }

        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);

        $this->server = proc_open(
            [PHP_BINARY, '-S', $address, 'public/index.php'],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            self::ROOT,
            $environment
        ) ?: null;
        $this->baseUrl = "http://{$address}";

        for ($attempt = 0; $attempt < 100; $attempt++) {
            $connection = @stream_socket_client("tcp://{$address}");
            if ($connection !== false) {
                fclose($connection);

                return;
            }
            usleep(50_000);
        }

        throw new RuntimeException('O servidor de testes não respondeu a tempo');
    }

    private function request(string $method, string $path): array
    {
        $context = stream_context_create(['http' => ['method' => $method, 'ignore_errors' => true, 'timeout' => 5]]);
        $stream = fopen($this->baseUrl . $path, 'r', false, $context);
        self::assertNotFalse($stream);

        $headers = stream_get_meta_data($stream)['wrapper_data'];
        $body = stream_get_contents($stream);
        fclose($stream);

        return [
            'status' => (int) explode(' ', $headers[0])[1],
            'headers' => $headers,
            'body' => json_decode($body, true),
        ];
    }
}
