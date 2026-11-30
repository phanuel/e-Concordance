<?php

namespace App\Commands;

use App\Libraries\BibleVocabulary;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\BibleEditions;
use Config\Database;
use RuntimeException;

final class BuildBibleVocabulary extends BaseCommand
{
    protected $group = 'e-Concordance';
    protected $name = 'bible:vocabulary';
    protected $description = 'Builds the static autocomplete vocabulary for an imported Bible edition.';
    protected $usage = 'bible:vocabulary <edition>';

    public function run(array $params): int
    {
        $edition = $params[0] ?? '';
        $sources = config(BibleEditions::class)->sources;
        if (count($params) !== 1 || ! isset($sources[$edition])) {
            CLI::error('Usage: php spark bible:vocabulary <configured-edition>');
            return EXIT_ERROR;
        }
        $db = Database::connect();
        $metadata = $db->table('bible_editions')->where('edition_id', $edition)->get()->getRowArray();
        if ($metadata === null) {
            throw new RuntimeException('Bible edition is not imported.');
        }
        $result = $db->table('bible_edition_verses')->select('text')
            ->where('edition_id', $edition)->where('verse >', 0)
            ->orderBy('bible_book_id')->orderBy('chapter')->orderBy('verse')->get();
        $count = 0;
        $texts = static function () use ($result, &$count): iterable {
            while ($row = $result->getUnbufferedRow('array')) {
                $count++;
                yield $row['text'];
            }
        };
        $words = BibleVocabulary::words($texts());
        $result->freeResult();
        $current = $db->table('bible_editions')->where('edition_id', $edition)->get()->getRowArray();
        if ($count !== $sources[$edition]['verses'] || $current === null
            || $current['source_sha256'] !== $metadata['source_sha256']) {
            throw new RuntimeException('Bible edition is incomplete or changed during vocabulary generation.');
        }
        $directory = FCPATH . 'bible-vocabulary';
        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new RuntimeException('Unable to create Bible vocabulary directory.');
        }
        $json = json_encode([
            'source' => $metadata['source_sha256'], 'words' => $words,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $temporary = tempnam($directory, '.vocabulary-');
        if ($temporary === false) {
            throw new RuntimeException('Unable to create Bible vocabulary.');
        }
        try {
            if (file_put_contents($temporary, $json, LOCK_EX) !== strlen($json)
                || ! chmod($temporary, 0644)
                || ! rename($temporary, $directory . '/' . $edition . '.json')) {
                throw new RuntimeException('Unable to publish Bible vocabulary.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
        CLI::write('Published ' . count($words) . ' words to ' . $directory . '/' . $edition . '.json');
        return EXIT_SUCCESS;
    }
}
