<?php

namespace App\Commands;

use App\Libraries\BibleImporter;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\BibleEditions;
use Config\Database;
use RuntimeException;

final class ImportBible extends BaseCommand
{
    protected $group = 'e-Concordance';
    protected $name = 'bible:import';
    protected $description = 'Imports a configured OSIS Bible edition from a local XML file.';
    protected $usage = 'bible:import <edition> <file.xml>';
    protected $arguments = [
        'edition' => 'Edition identifier from Config/BibleEditions.php.',
        'file.xml' => 'Local OSIS XML downloaded from the configured publisher.',
    ];

    public function run(array $params): int
    {
        $edition = $params[0] ?? '';
        $file = $params[1] ?? '';
        $sources = config(BibleEditions::class)->sources;
        if (! isset($sources[$edition]) || ! is_file($file) || ! is_readable($file)
            || filesize($file) > 32 * 1024 * 1024 || count($params) !== 2) {
            CLI::error('Usage: php spark bible:import <configured-edition> <readable-file.xml> (maximum 32 MiB).');
            return EXIT_ERROR;
        }
        $xml = file_get_contents($file);
        if ($xml === false) {
            throw new RuntimeException('Unable to read OSIS source file.');
        }
        $counts = (new BibleImporter(Database::connect()))->import($edition, $xml, $sources[$edition]);
        $directory = WRITEPATH . 'bibles';
        if (! is_dir($directory) && ! mkdir($directory, 0750)) {
            throw new RuntimeException('Bible imported, but unable to create the source archive directory.');
        }
        $archive = $directory . '/' . $edition . '-' . hash('sha256', $xml) . '.xml';
        if (file_put_contents($archive, $xml, LOCK_EX) !== strlen($xml)) {
            throw new RuntimeException('Bible imported, but unable to archive the original OSIS source.');
        }
        CLI::write($edition . ': ' . $counts['books'] . ' books, ' . $counts['chapters']
            . ' chapters, ' . $counts['verses'] . ' verses imported. Original source archived in writable/bibles.');
        return EXIT_SUCCESS;
    }
}
