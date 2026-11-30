<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use RuntimeException;
use Throwable;

final class SongImporter
{
    private const TABLES = [
        'song_resources', 'song_verses', 'songs', 'hymn_books',
        'song_melodies', 'song_meters', 'song_themes', 'persons',
    ];

    public function __construct(private BaseConnection $db)
    {
    }

    /** @return array{editions: int, songs: int, verses: int, backup: string} */
    public function replace(array $manifest, string $backupDirectory): array
    {
        $this->validate($manifest);
        $language = $this->db->table('languages')->where('abbreviation', 'FR')->get()->getRowArray();
        if ($language === null) {
            throw new RuntimeException('French language metadata is missing.');
        }
        $this->requireTransactionalTables();
        if (! $this->db->transException(true)->transBegin()) {
            throw new RuntimeException('Unable to start song import transaction.');
        }
        try {
            $backup = $this->backup($backupDirectory);
            foreach (self::TABLES as $table) {
                $this->db->table($table)->emptyTable();
            }
            $songId = 0;
            $verseId = 0;
            $personId = 0;
            $melodyId = 0;
            $meterId = 0;
            foreach ($manifest['editions'] as $editionIndex => $edition) {
                $bookId = $editionIndex + 1;
                $this->db->table('hymn_books')->insert([
                    'hymn_book_id' => $bookId, 'name' => $edition['name'],
                    'identifier' => $edition['identifier'], 'language_id' => $language['language_id'],
                    'collection_identifier' => $edition['collection_identifier'],
                    'edition_label' => $edition['edition_label'], 'source_url' => $edition['source_url'],
                    'catalogue_note' => $edition['catalogue_note'] ?? '',
                ]);
                foreach ($edition['songs'] as $song) {
                    $songId++;
                    $authors = [];
                    foreach ($song['authors'] ?? [] as $author) {
                        $authors[] = $this->person($author, ++$personId);
                    }
                    $melody = $song['melody'] ?? null;
                    $currentMelody = 0;
                    if ($melody !== null) {
                        $currentMelody = ++$melodyId;
                        $this->db->table('song_melodies')->insert([
                            'song_melody_id' => $currentMelody, 'name1' => $melody['name'],
                            'name2' => $melody['alternative_name'] ?? null,
                            'author_person_id' => isset($melody['author'])
                                ? $this->person($melody['author'], ++$personId) : null,
                            'remarks' => $melody['remarks'] ?? null,
                        ]);
                    }
                    $currentMeter = 0;
                    if (isset($song['meter'])) {
                        $currentMeter = ++$meterId;
                        $this->db->table('song_meters')->insert([
                            'song_meter_id' => $currentMeter, 'meter' => $song['meter'],
                            'digits' => count(explode('.', $song['meter'])),
                        ]);
                    }
                    $metadata = [$song['title']];
                    foreach ($song['authors'] ?? [] as $author) {
                        $metadata[] = trim(($author['first_name'] ?? '') . ' ' . $author['last_name']);
                    }
                    if ($melody !== null) {
                        $metadata[] = $melody['name'];
                        $metadata[] = $melody['alternative_name'] ?? '';
                        if (isset($melody['author'])) {
                            $metadata[] = trim(($melody['author']['first_name'] ?? '') . ' ' . $melody['author']['last_name']);
                        }
                    }
                    $metadata[] = $song['meter'] ?? '';
                    $score = $song['score'] ?? null;
                    $this->db->table('songs')->insert([
                        'song_id' => $songId, 'song_number' => $song['number'], 'hymn_book_id' => $bookId,
                        'title' => $song['title'], 'source_url' => $song['source_url'],
                        'lyrics_status' => $song['lyrics_status'],
                        'lyrics_licence' => $song['lyrics_licence'] ?? null,
                        'lyrics_credit' => $song['lyrics_credit'] ?? null,
                        'rights_evidence_url' => $song['rights_evidence_url'] ?? null,
                        'metadata_text' => implode("\n", array_filter($metadata)),
                        'song_melody_id' => $currentMelody, 'song_meter_id' => $currentMeter, 'song_theme_id' => 0,
                        'author_person_id' => $authors[0] ?? null, 'author_person2_id' => $authors[1] ?? null,
                        'remarks' => $song['remarks'] ?? null, 'pdf_file' => $score['filename'] ?? null,
                        'score_licence' => $score['licence'] ?? null,
                        'score_credit' => $score['credit'] ?? null,
                        'score_evidence_url' => $score['evidence_url'] ?? null,
                    ]);
                    foreach ($song['verses'] as $verse) {
                        $this->db->table('song_verses')->insert([
                            'song_verse_id' => ++$verseId, 'song_id' => $songId,
                            'verse' => $verse['number'], 'text' => $verse['text'], 'language_id' => $language['language_id'],
                        ]);
                    }
                    foreach ($song['resources'] ?? [] as $resource) {
                        $this->db->table('song_resources')->insert(['song_id' => $songId] + $resource);
                    }
                }
            }
            if (! $this->db->transStatus() || ! $this->db->transCommit()) {
                throw new RuntimeException('Song import transaction failed.');
            }
        } catch (Throwable $exception) {
            $this->db->transRollback();
            throw $exception;
        }
        return ['editions' => count($manifest['editions']), 'songs' => $songId, 'verses' => $verseId, 'backup' => $backup];
    }

    public function restore(array $snapshot, string $backupDirectory): string
    {
        if (($snapshot['database'] ?? null) !== $this->db->database
            || ! is_array($snapshot['tables'] ?? null)
            || array_keys($snapshot['tables']) !== self::TABLES) {
            throw new RuntimeException('Expected a complete song backup from this database and schema.');
        }
        foreach (self::TABLES as $table) {
            $rows = $snapshot['tables'][$table];
            if (! is_array($rows) || ! array_is_list($rows)) {
                throw new RuntimeException('Invalid backup rows: ' . $table);
            }
            $fields = $this->db->getFieldNames($table);
            sort($fields);
            foreach ($rows as $row) {
                if (! is_array($row)) {
                    throw new RuntimeException('Invalid backup row: ' . $table);
                }
                $keys = array_keys($row);
                sort($keys);
                if ($keys !== $fields) {
                    throw new RuntimeException('Song backup schema mismatch: ' . $table);
                }
            }
        }
        $this->requireTransactionalTables();
        if (! $this->db->transException(true)->transBegin()) {
            throw new RuntimeException('Unable to start song restore transaction.');
        }
        try {
            $backup = $this->backup($backupDirectory);
            foreach (self::TABLES as $table) {
                $this->db->table($table)->emptyTable();
            }
            foreach (array_reverse(self::TABLES) as $table) {
                foreach (array_chunk($snapshot['tables'][$table], 100) as $rows) {
                    $this->db->table($table)->insertBatch($rows);
                }
            }
            if (! $this->db->transStatus() || ! $this->db->transCommit()) {
                throw new RuntimeException('Song restoration transaction failed.');
            }
        } catch (Throwable $exception) {
            $this->db->transRollback();
            throw $exception;
        }
        return $backup;
    }

    public function validate(array $manifest): void
    {
        if (($manifest['format'] ?? null) !== 1 || ! isset($manifest['editions'])
            || ! is_array($manifest['editions']) || ! array_is_list($manifest['editions'])
            || count($manifest['editions']) < 1 || count($manifest['editions']) > 255) {
            throw new RuntimeException('Expected song manifest format 1 with 1 to 255 editions.');
        }
        $identifiers = [];
        $names = [];
        $total = 0;
        $pdfs = [];
        foreach ($manifest['editions'] as $edition) {
            if (! is_array($edition)) {
                throw new RuntimeException('Invalid song edition.');
            }
            foreach (['identifier', 'collection_identifier'] as $field) {
                $this->text($edition[$field] ?? null, 100);
                if (! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $edition[$field])) {
                    throw new RuntimeException('Invalid song edition identifier.');
                }
            }
            $this->text($edition['name'] ?? null, 100);
            $this->text($edition['edition_label'] ?? null, 255);
            if (isset($edition['catalogue_note']) && $edition['catalogue_note'] !== '') {
                $this->text($edition['catalogue_note'], 20000);
            }
            $this->url($edition['source_url'] ?? null);
            if (isset($identifiers[$edition['identifier']]) || isset($names[$edition['name']])) {
                throw new RuntimeException('Duplicate song edition identifier or name.');
            }
            $identifiers[$edition['identifier']] = true;
            $names[$edition['name']] = true;
            if (! isset($edition['songs']) || ! is_array($edition['songs']) || ! array_is_list($edition['songs'])
                || $edition['songs'] === [] || ($edition['expected_count'] ?? null) !== count($edition['songs'])) {
                throw new RuntimeException('Song catalogue count mismatch.');
            }
            $numbers = [];
            foreach ($edition['songs'] as $song) {
                if (! is_array($song) || ! is_int($song['number'] ?? null)
                    || $song['number'] < 1 || $song['number'] > 65535 || isset($numbers[$song['number']])) {
                    throw new RuntimeException('Invalid or duplicate song number.');
                }
                $numbers[$song['number']] = true;
                $this->text($song['title'] ?? null, 1000);
                if (isset($song['remarks']) && $song['remarks'] !== '') {
                    $this->text($song['remarks'], 20000);
                }
                $this->url($song['source_url'] ?? null);
                if (! in_array($song['lyrics_status'] ?? null, ['reference', 'public-domain', 'licensed'], true)
                    || ! isset($song['verses']) || ! is_array($song['verses']) || ! array_is_list($song['verses'])) {
                    throw new RuntimeException('Invalid song rights or verses.');
                }
                if ($song['lyrics_status'] === 'reference') {
                    if ($song['verses'] !== []) {
                        throw new RuntimeException('Reference-only songs must not contain lyrics.');
                    }
                } else {
                    foreach (['lyrics_licence', 'lyrics_credit'] as $field) {
                        $this->text($song[$field] ?? null, 1000);
                    }
                    $this->url($song['rights_evidence_url'] ?? null);
                    if ($song['verses'] === []) {
                        throw new RuntimeException('A readable song must have verses.');
                    }
                }
                $verseNumbers = [];
                foreach ($song['verses'] as $verse) {
                    if (! is_array($verse) || ! is_int($verse['number'] ?? null) || $verse['number'] < 0
                        || $verse['number'] > 255 || isset($verseNumbers[$verse['number']])) {
                        throw new RuntimeException('Invalid or duplicate stanza number.');
                    }
                    $this->text($verse['text'] ?? null, 20000);
                    $verseNumbers[$verse['number']] = true;
                }
                if ($verseNumbers !== [] && ! isset($verseNumbers[1])) {
                    throw new RuntimeException('Readable songs require a first stanza.');
                }
                $authors = $song['authors'] ?? [];
                if (! is_array($authors) || ! array_is_list($authors) || count($authors) > 2) {
                    throw new RuntimeException('Expected at most two lyric authors, as supported by the existing indexes.');
                }
                foreach ($authors as $author) {
                    $this->validatePerson($author);
                }
                if (isset($song['melody'])) {
                    if (! is_array($song['melody'])) {
                        throw new RuntimeException('Invalid song melody metadata.');
                    }
                    $this->text($song['melody']['name'] ?? null, 100);
                    if (isset($song['melody']['alternative_name'])) {
                        $this->text($song['melody']['alternative_name'], 100);
                    }
                    if (isset($song['melody']['author'])) {
                        $this->validatePerson($song['melody']['author']);
                    }
                    if (isset($song['melody']['remarks']) && $song['melody']['remarks'] !== '') {
                        $this->text($song['melody']['remarks'], 20000);
                    }
                }
                if (isset($song['meter']) && (! is_string($song['meter'])
                    || ! preg_match('/^\d{1,2}(?:\.\d{1,2}){0,31}$/D', $song['meter']))) {
                    throw new RuntimeException('Invalid song meter.');
                }
                if (isset($song['score'])) {
                    $score = $song['score'];
                    if (! is_array($score) || ! is_string($score['filename'] ?? null)
                        || strlen($score['filename']) > 100 || ! (new Partitions())->available($score['filename'])
                        || isset($pdfs[$score['filename']])) {
                        throw new RuntimeException('Missing, duplicate or invalid authorized local PDF.');
                    }
                    foreach (['licence', 'credit'] as $field) {
                        $this->text($score[$field] ?? null, 1000);
                    }
                    $this->url($score['evidence_url'] ?? null);
                    $pdfs[$score['filename']] = true;
                }
                $resources = $song['resources'] ?? [];
                if (! is_array($resources) || ! array_is_list($resources)) {
                    throw new RuntimeException('Invalid song resource list.');
                }
                foreach ($resources as $resource) {
                    if (! is_array($resource) || array_diff(array_keys($resource), ['label', 'url', 'kind']) !== []
                        || ! in_array($resource['kind'] ?? null, ['score', 'audio', 'source'], true)) {
                        throw new RuntimeException('Invalid external song resource.');
                    }
                    $this->text($resource['label'] ?? null, 255);
                    $this->url($resource['url'] ?? null);
                }
                $total++;
            }
        }
        if ($total > 20000) {
            throw new RuntimeException('Song import exceeds the current catalogue capacity.');
        }
    }

    private function person(array $person, int $id): int
    {
        $this->db->table('persons')->insert([
            'person_id' => $id, 'first_name' => $person['first_name'] ?? null,
            'last_name' => $person['last_name'], 'birth_year' => $person['birth_year'] ?? null,
            'death_year' => $person['death_year'] ?? null,
        ]);
        return $id;
    }

    private function validatePerson(mixed $person): void
    {
        if (! is_array($person)) {
            throw new RuntimeException('Invalid song author metadata.');
        }
        $this->text($person['last_name'] ?? null, 100);
        if (isset($person['first_name'])) {
            $this->text($person['first_name'], 100);
        }
        foreach (['birth_year', 'death_year'] as $field) {
            if (isset($person[$field]) && (! is_int($person[$field]) || $person[$field] < 1 || $person[$field] > 9999)) {
                throw new RuntimeException('Invalid author year.');
            }
        }
    }

    private function text(mixed $text, int $limit): void
    {
        if (! is_string($text) || trim($text) === '' || ! mb_check_encoding($text, 'UTF-8')
            || mb_strlen($text) > $limit || preg_match('/[\x{10000}-\x{10FFFF}]/u', $text)) {
            throw new RuntimeException('Missing or invalid UTF-8 catalogue metadata.');
        }
    }

    private function url(mixed $url): void
    {
        if (! is_string($url) || filter_var($url, FILTER_VALIDATE_URL) === false
            || parse_url($url, PHP_URL_SCHEME) !== 'https'
            || parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_PASS) !== null) {
            throw new RuntimeException('Catalogue sources and resources require HTTPS URLs without credentials.');
        }
    }

    private function backup(string $directory): string
    {
        if (! is_dir($directory) && ! mkdir($directory, 0700, true)) {
            throw new RuntimeException('Unable to create song backup directory.');
        }
        $resolved = realpath($directory);
        $public = realpath(FCPATH);
        if ($resolved === false || $public === false
            || $resolved === $public || str_starts_with($resolved . '/', $public . '/')) {
            throw new RuntimeException('Song backups must be outside the public directory.');
        }
        $data = ['database' => $this->db->database, 'created_at' => gmdate(DATE_ATOM), 'tables' => []];
        foreach (self::TABLES as $table) {
            $data['tables'][$table] = $this->db->table($table)->get()->getResultArray();
        }
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $file = rtrim($directory, '/') . '/songs-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(6)) . '.json';
        if (file_put_contents($file, $json, LOCK_EX) !== strlen($json)
            || ! chmod($file, 0600)
            || hash_file('sha256', $file) !== hash('sha256', $json)) {
            throw new RuntimeException('Song backup could not be written and verified; no replacement performed.');
        }
        return $file;
    }

    private function requireTransactionalTables(): void
    {
        foreach (self::TABLES as $table) {
            $engine = $this->db->query(
                'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                [$table],
            )->getRowArray()['ENGINE'] ?? null;
            if ($engine !== 'InnoDB') {
                throw new RuntimeException('Run the song edition migration before import: ' . $table);
            }
        }
    }
}
