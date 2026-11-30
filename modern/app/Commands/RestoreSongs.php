<?php

namespace App\Commands;

use App\Libraries\SongImporter;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;
use RuntimeException;

final class RestoreSongs extends BaseCommand
{
    protected $group = 'e-Concordance';
    protected $name = 'songs:restore';
    protected $description = 'Restores a complete song backup after backing up the current song data.';
    protected $usage = 'songs:restore <backup.json> --replace-all';
    protected $options = ['--replace-all' => 'Confirm replacement of the current song data.'];

    public function run(array $params): int
    {
        $file = $params[0] ?? '';
        if ($file !== '' && ! str_starts_with($file, '/')) {
            $file = ROOTPATH . $file;
        }
        if (count($params) !== 1 || ! is_file($file) || ! is_readable($file)
            || filesize($file) > 128 * 1024 * 1024 || CLI::getOption('replace-all') === null) {
            CLI::error('Provide one song backup JSON (maximum 128 MiB) and --replace-all.');
            return EXIT_ERROR;
        }
        $json = file_get_contents($file);
        if ($json === false) {
            throw new RuntimeException('Unable to read song backup.');
        }
        $snapshot = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        if (! is_array($snapshot)) {
            throw new RuntimeException('Expected a song backup object.');
        }
        $backup = (new SongImporter(Database::connect()))->restore($snapshot, WRITEPATH . 'song-backups');
        CLI::write('Previous song data backed up: ' . $backup);
        CLI::write('Song backup restored. Bible data untouched.');
        return EXIT_SUCCESS;
    }
}
