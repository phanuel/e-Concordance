<?php

namespace App\Commands;

use App\Libraries\SearchEngine;
use App\Libraries\BibleWordIndex;
use App\Libraries\SearchQuery;
use App\Models\BibleRepository;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Events\Events;
use Config\BibleEditions;
use InvalidArgumentException;
use RuntimeException;

final class BenchmarkBibleSearch extends BaseCommand
{
    protected $group = 'e-Concordance';
    protected $name = 'bible:search-benchmark';
    protected $description = 'Compares lexical Bible search with the optional word index and count cache (read-only SQL).';
    protected $usage = 'bible:search-benchmark <edition> <query> [and|literal|verb]';

    public function run(array $params): int
    {
        $edition = $params[0] ?? '';
        if (count($params) < 2 || count($params) > 3 || ! isset(config(BibleEditions::class)->sources[$edition])) {
            CLI::error('Usage: php spark ' . $this->usage);
            return EXIT_ERROR;
        }
        try {
            $query = new SearchQuery($params[1], $params[2] ?? 'and', false, false, 1);
            if ($query->mode === 'semantic') {
                throw new InvalidArgumentException('This benchmark measures lexical search only.');
            }
            $metadata = array_values(array_filter((new BibleRepository())->editions(),
                static fn (array $row): bool => $row['edition_id'] === $edition))[0] ?? null;
            if ($metadata === null) {
                throw new InvalidArgumentException('Bible edition is not imported.');
            }
            $uncached = new SearchEngine();
            $indexed = new SearchEngine(null, null, new BibleWordIndex());
            $cached = new SearchEngine(null, cache(), new BibleWordIndex());
            $queries = 0;
            $listener = static function () use (&$queries): void { $queries++; };
            Events::on('DBQuery', $listener);
            try {
                $expected = null;
                $measure = static function (SearchEngine $engine, string $label) use ($query, $edition, $metadata, &$queries, &$expected): array {
                    $queries = 0;
                    $start = hrtime(true);
                    for ($sample = 0; $sample < 3; $sample++) {
                        $result = $engine->search($query, null, $edition, $metadata['source_sha256']);
                        $expected ??= $result;
                        if ($result !== $expected) {
                            throw new RuntimeException('Search paths returned different results, counts or book histograms.');
                        }
                    }
                    return [$label, number_format((hrtime(true) - $start) / 3000000, 2, '.', ''), $queries / 3];
                };
                $rows = [$measure($uncached, 'Sans cache de comptage')];
                $rows[] = $measure($indexed, 'Index inverse sans cache');
                $cached->search($query, null, $edition, $metadata['source_sha256']);
                $rows[] = $measure($cached, 'Comptage en cache');
                CLI::table($rows, ['Parcours', 'Temps moyen (ms)', 'SQL/recherche']);
                CLI::write('3 mesures par parcours, moteur PHP/SQL uniquement ; cache initialise avant le troisieme parcours.');
                CLI::write('Premiere page, total et histogramme identiques dans les trois parcours. Index facultatif en mode mots uniquement.');
            } finally {
                Events::removeListener('DBQuery', $listener);
            }
        } catch (InvalidArgumentException $exception) {
            CLI::error($exception->getMessage());
            return EXIT_ERROR;
        }
        return EXIT_SUCCESS;
    }
}
