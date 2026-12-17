<?php

declare(strict_types=1);

namespace Tests;

use App\CsvMovieImporter;
use App\MovieRepository;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ImportTest extends TestCase
{
    private const CSV = __DIR__ . '/../data/Movielist.csv';

    private MovieRepository $movies;
    private CsvMovieImporter $importer;

    protected function setUp(): void
    {
        $this->movies = new MovieRepository();
        $this->importer = new CsvMovieImporter($this->movies);
    }

    public function testCreatesTheSchema(): void
    {
        self::assertSame(
            ['movie_producers', 'movies', 'producers'],
            $this->column("SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name")
        );
    }

    public function testImportsEveryRecordOnlyOnce(): void
    {
        self::assertSame([], $this->importer->import(self::CSV));
        $links = $this->column('SELECT COUNT(*) FROM movie_producers');

        $this->importer->import(self::CSV);

        self::assertSame([206], $this->column('SELECT COUNT(*) FROM movies'));
        self::assertSame([42], $this->column('SELECT COUNT(*) FROM movies WHERE winner = 1'));
        self::assertSame($links, $this->column('SELECT COUNT(*) FROM movie_producers'));
    }

    public function testLinksEachProducerOfAMovieIndividually(): void
    {
        $this->importer->import(self::CSV);

        self::assertSame(
            ['Bob Cavallo', 'Joe Ruffalo', 'Steve Fargnoli'],
            $this->producersOf('Under the Cherry Moon')
        );
        self::assertSame(
            ['Debra Hayward', 'Eric Fellner', 'Tim Bevan', 'Tom Hooper'],
            $this->producersOf('Cats')
        );
    }

    public function testHandlesEmptyDuplicatedAndInconsistentValues(): void
    {
        $warnings = $this->importer->import($this->csv(
            "\u{FEFF}" . <<<'CSV'
            year;title;studios;producers;winner
            2000;Valid;Studio;Eva;yes
            2000;Valid;Studio;Eva;yes
            abc;Bad year;Studio;Eva;yes
            2001;;Studio;Eva;yes
            2002;No producers;Studio;;yes
            2003;Short row;Studio;Eva

            2004;Upper case;Studio;Eva and Eva; YES
            2005;Extra column;Studio;Eva;yes;extra
            CSV
        ));

        self::assertCount(4, $warnings);
        self::assertSame(
            ['No producers', 'Short row', 'Upper case', 'Valid'],
            $this->column('SELECT title FROM movies ORDER BY title')
        );
        self::assertSame(['Eva'], $this->column('SELECT name FROM producers'));
    }

    public function testAcceptsRowsEndingWithAnExtraDelimiter(): void
    {
        $warnings = $this->importer->import($this->csv(
            "year;title;studios;producers;winner\n2000;First;Studio;Ana;yes;\n2003;Second;Studio;Ana;yes;;"
        ));

        self::assertSame([], $warnings);
        self::assertSame([2], $this->column('SELECT COUNT(*) FROM movies WHERE winner = 1'));
    }

    public function testRejectsAFileThatIsNotUtf8(): void
    {
        $this->expectException(RuntimeException::class);

        $this->importer->import($this->csv("year;title;studios;producers;winner\n2000;First;Studio;Jos\xE9;yes"));
    }

    public function testEnforcesTheRelationBetweenMoviesAndProducers(): void
    {
        $this->expectException(PDOException::class);

        $this->movies->pdo->exec('INSERT INTO movie_producers (movie_id, producer_id) VALUES (1, 1)');
    }

    public function testRejectsAFileWithoutTheExpectedColumns(): void
    {
        $this->expectException(RuntimeException::class);

        $this->importer->import($this->csv("ano;filme\n2000;Qualquer"));
    }

    public function testRejectsAMissingFile(): void
    {
        $this->expectException(RuntimeException::class);

        $this->importer->import(__DIR__ . '/missing.csv');
    }

    private function csv(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, $content);

        return $path;
    }

    private function column(string $sql): array
    {
        return $this->movies->pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN);
    }

    private function producersOf(string $title): array
    {
        $statement = $this->movies->pdo->prepare(
            'SELECT p.name FROM producers p
             JOIN movie_producers mp ON mp.producer_id = p.id
             JOIN movies m ON m.id = mp.movie_id
             WHERE m.title = ?
             ORDER BY p.name'
        );
        $statement->execute([$title]);

        return $statement->fetchAll(PDO::FETCH_COLUMN);
    }
}
