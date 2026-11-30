<?php

namespace App\Commands;

use App\Libraries\SongCatalogueReader;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\SongCatalogues;
use RuntimeException;

final class SongCatalogue extends BaseCommand
{
    protected $group = 'e-Concordance';
    protected $name = 'songs:catalogue';
    protected $description = 'Fetches configured song catalogue metadata and external links, never lyrics or PDFs.';
    protected $usage = 'songs:catalogue';

    public function run(array $params): int
    {
        $manifest = ['format' => 1, 'editions' => []];
        foreach (config(SongCatalogues::class)->sources as $identifier => $source) {
            $response = service('curlrequest', [], null, null, false)->get($source['source_url'], [
                'timeout' => 30, 'connect_timeout' => 10, 'allow_redirects' => false,
            ]);
            if ($response->getStatusCode() !== 200 || strlen($response->getBody()) > 4 * 1024 * 1024) {
                throw new RuntimeException('Song catalogue download failed: ' . $identifier);
            }
            $edition = (new SongCatalogueReader())->read($response->getBody(), $identifier, $source);
            $manifest['editions'][] = $edition;
            CLI::write($identifier . ': ' . count($edition['songs']) . ' references; no lyrics or scores downloaded.');
        }
        $directory = WRITEPATH . 'song-imports';
        if (! is_dir($directory) && ! mkdir($directory, 0750)) {
            throw new RuntimeException('Unable to create song manifest directory.');
        }
        $json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $file = $directory . '/catalogue-' . hash('sha256', $json) . '.json';
        if (file_put_contents($file, $json, LOCK_EX) !== strlen($json)) {
            throw new RuntimeException('Unable to save song catalogue manifest.');
        }
        CLI::write('Manifest: ' . $file);
        return EXIT_SUCCESS;
    }
}
