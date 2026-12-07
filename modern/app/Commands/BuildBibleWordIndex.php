<?php

namespace App\Commands;

use App\Libraries\BibleWordIndex;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\BibleEditions;
use Config\Database;
use RuntimeException;

final class BuildBibleWordIndex extends BaseCommand
{
    protected $group = 'e-Concordance';
    protected $name = 'bible:word-index';
    protected $description = 'Builds the sharded, local Bible word index.';

    public function run(array $params): int
    {
        $edition = $params[0] ?? '';
        $sources = config(BibleEditions::class)->sources;
        if (count($params) !== 1 || ! isset($sources[$edition])) {
            CLI::error('Usage: php spark bible:word-index <configured-edition>');
            return EXIT_ERROR;
        }
        $db = Database::connect();
        $metadata = $db->table('bible_editions')->where('edition_id', $edition)->get()->getRowArray();
        if ($metadata === null) throw new RuntimeException('Bible edition is not imported.');
        $result = $db->table('bible_edition_verses')->select('bible_book_id, chapter, verse, text')
            ->where('edition_id', $edition)->orderBy('bible_book_id')->orderBy('chapter')->orderBy('verse')->get();
        $rows = static function () use ($result, $db, $edition, $metadata): iterable {
            while ($row = $result->getUnbufferedRow('array')) yield $row;
            $result->freeResult();
            $current = $db->table('bible_editions')->where('edition_id', $edition)->get()->getRowArray();
            if ($current === null || $current['source_sha256'] !== $metadata['source_sha256']) {
                throw new RuntimeException('Bible edition changed during indexing.');
            }
        };
        $stats = (new BibleWordIndex())->build($edition, $metadata['source_sha256'], $rows(), $sources[$edition]['verses']);
        CLI::write(json_encode($stats, JSON_THROW_ON_ERROR) . ' — ' . $edition);
        return EXIT_SUCCESS;
    }
}
