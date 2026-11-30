<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\BibleEditions;
use Config\Database;
use RuntimeException;

final class ExportSemanticBible extends BaseCommand
{
    protected $group = 'e-Concordance';
    protected $name = 'bible:semantic-export';
    protected $description = 'Exports an imported Bible edition for local semantic indexing.';
    protected $usage = 'bible:semantic-export <edition>';

    public function run(array $params): int
    {
        $edition = $params[0] ?? '';
        $sources = config(BibleEditions::class)->sources;
        if (count($params) !== 1 || ! isset($sources[$edition])) {
            CLI::error('Usage: php spark bible:semantic-export <configured-edition>');
            return EXIT_ERROR;
        }
        $db = Database::connect();
        $metadata = $db->table('bible_editions')->where('edition_id', $edition)->get()->getRowArray();
        if ($metadata === null) {
            throw new RuntimeException('Bible edition is not imported.');
        }
        $rows = $db->table('bible_edition_verses')
            ->select('bible_book_id, chapter, verse, text')
            ->where('edition_id', $edition)->where('verse >', 0)
            ->orderBy('bible_book_id')->orderBy('chapter')->orderBy('verse')->get()->getResultArray();
        $current = $db->table('bible_editions')->where('edition_id', $edition)->get()->getRowArray();
        if (count($rows) !== $sources[$edition]['verses']
            || $current === null || $current['source_sha256'] !== $metadata['source_sha256']) {
            throw new RuntimeException('Bible edition is incomplete or changed during export.');
        }
        $directory = WRITEPATH . 'semantic';
        if (! is_dir($directory) && ! mkdir($directory, 0750, true) && ! is_dir($directory)) {
            throw new RuntimeException('Unable to create semantic index directory.');
        }
        $json = json_encode([
            'edition' => $edition, 'source_sha256' => $metadata['source_sha256'], 'verses' => $rows,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $temporary = tempnam($directory, '.export-');
        if ($temporary === false) {
            throw new RuntimeException('Unable to create semantic export.');
        }
        try {
            if (file_put_contents($temporary, $json, LOCK_EX) !== strlen($json)
                || ! chmod($temporary, 0640)
                || ! rename($temporary, $directory . '/' . $edition . '.json')) {
                throw new RuntimeException('Unable to publish semantic export.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
        CLI::write('Exported ' . count($rows) . ' verses to ' . $directory . '/' . $edition . '.json');
        return EXIT_SUCCESS;
    }
}
