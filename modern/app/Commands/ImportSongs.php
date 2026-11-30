<?php

namespace App\Commands;

use App\Libraries\SongImporter;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;
use RuntimeException;

final class ImportSongs extends BaseCommand
{
    protected $group = 'e-Concordance';
    protected $name = 'songs:import';
    protected $description = 'Validates a song manifest; --replace-all backs up and replaces song data only.';
    protected $usage = 'songs:import <manifest.json> [--replace-all]';
    protected $options = ['--replace-all' => 'Back up and replace all song collections and metadata.'];

    public function run(array $params): int
    {
        $file = $params[0] ?? '';
        if ($file !== '' && ! str_starts_with($file, '/')) {
            $file = ROOTPATH . $file;
        }
        if (count($params) !== 1 || ! is_file($file) || ! is_readable($file) || filesize($file) > 32 * 1024 * 1024) {
            CLI::error('Provide one readable song manifest JSON file (maximum 32 MiB).');
            return EXIT_ERROR;
        }
        $json = file_get_contents($file);
        if ($json === false) {
            throw new RuntimeException('Unable to read song manifest.');
        }
        $manifest = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        if (! is_array($manifest)) {
            throw new RuntimeException('Expected a song manifest object.');
        }
        $importer = new SongImporter(Database::connect());
        $importer->validate($manifest);
        if (CLI::getOption('replace-all') === null) {
            CLI::write('Manifest valid. Nothing changed. Use --replace-all to back up and replace all song data.');
            return EXIT_SUCCESS;
        }
        $counts = $importer->replace($manifest, WRITEPATH . 'song-backups');
        CLI::write('Verified backup: ' . $counts['backup']);
        CLI::write($counts['editions'] . ' editions, ' . $counts['songs'] . ' songs, '
            . $counts['verses'] . ' authorized stanzas imported. Bible data untouched.');
        return EXIT_SUCCESS;
    }
}
