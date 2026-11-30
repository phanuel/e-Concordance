<?php

namespace Tests\Feature;

use App\Libraries\SongImporter;
use App\Libraries\SearchEngine;
use App\Libraries\SearchQuery;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;
use RuntimeException;
use Tests\Support\Fixtures\SongReadingFixture;

final class SongImportTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private string $backups;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = Database::connect('tests');
        SongReadingFixture::load($this->db);
        $this->backups = WRITEPATH . 'song-backups/test-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        if (is_dir($this->backups)) {
            foreach (glob($this->backups . '/*.json') as $file) {
                unlink($file);
            }
            rmdir($this->backups);
        }
        parent::tearDown();
    }

    public function testReplacementBackupRepeatabilityAndRestorationLeaveBibleUntouched(): void
    {
        $bible = $this->db->query('CHECKSUM TABLE bible_edition_verses, bible_edition_chapters')->getResultArray();
        $importer = new SongImporter($this->db);
        $result = $importer->replace($this->manifest(), $this->backups);
        $this->assertSame(2, $result['editions']);
        $this->assertSame(3, $result['songs']);
        $this->assertSame(2, $result['verses']);
        $backup = json_decode(file_get_contents($result['backup']), true, 64, JSON_THROW_ON_ERROR);
        $this->assertCount(3, $backup['tables']['songs']);
        $this->assertCount(6, $backup['tables']['song_verses']);
        $this->assertSame(0600, fileperms($result['backup']) & 0777);
        $repeat = $importer->replace($this->manifest(), $this->backups);
        $this->assertSame($result['songs'], $repeat['songs']);
        $recovery = $importer->restore($backup, $this->backups);
        $this->assertFileExists($recovery);
        $this->assertSame(3, $this->db->table('songs')->countAllResults());
        $this->assertSame(6, $this->db->table('song_verses')->countAllResults());
        $this->assertSame($bible,
            $this->db->query('CHECKSUM TABLE bible_edition_verses, bible_edition_chapters')->getResultArray());
    }

    public function testReferenceReadingSearchAndIndexesNeverExposeStaleLyrics(): void
    {
        (new SongImporter($this->db))->replace($this->manifest(), $this->backups);
        $this->db->table('song_verses')->insert([
            'song_id' => 1, 'verse' => 1, 'text' => 'Secretinterdit', 'language_id' => 1,
        ]);
        foreach (['/songs', '/songs/read/test-premier/1', '/songs/readall/test-premier',
            '/songs/index/test-premier', '/songs/index_csv/test-premier'] as $url) {
            $result = $this->get($url);
            $result->assertStatus(200);
            $this->assertStringNotContainsString('Secretinterdit', $result->response()->getBody());
        }
        $this->get('/songs/read/test-premier/1/1')->assertRedirectTo(site_url('songs/read/test-premier/1'));
        $body = $this->get('/songs/read/test-premier/1')->response()->getBody();
        $this->assertStringContainsString('Paroles non reproduites', $body);
        $this->assertStringContainsString(esc('https://example.test/score.pdf', 'attr'), $body);
        $this->assertStringNotContainsString('id="verse1"', $body);
        $index = $this->get('/songs/index/test-premier/r')->response()->getBody();
        $this->assertStringContainsString('1 / référence', $index);
        $engine = new SearchEngine($this->db);
        $this->assertSame(0, $engine->search(SearchQuery::fromArray(['query' => 'Secretinterdit']), 'Premier fictif')['count']);
        $this->assertSame(1, $engine->search(SearchQuery::fromArray(['query' => 'Référenceunique']), 'Premier fictif')['count']);
        $this->assertSame(0, $engine->search(SearchQuery::fromArray(['query' => 'Référenceunique']), 'Second fictif')['count']);
        $search = $this->get('/songs/search/test-premier?query=Référenceunique')->response()->getBody();
        $this->assertStringContainsString(esc(site_url('songs/read/test-premier/1'), 'attr'), $search);
        $this->assertStringContainsString('référence uniquement', $search);
    }

    public function testAuthorizedLyricsAndAuthorMetadataRemainSearchable(): void
    {
        (new SongImporter($this->db))->replace($this->manifest(), $this->backups);
        $body = $this->get('/songs/read/test-premier/2')->response()->getBody();
        $this->assertMatchesRegularExpression('/id="verse1".*id="verse0"/s', $body);
        $this->assertStringContainsString('Texte créé pour le test', $body);
        $engine = new SearchEngine($this->db);
        foreach (['Stropheunique', 'Auteurunique'] as $word) {
            $this->assertSame(1, $engine->search(SearchQuery::fromArray(['query' => $word]), 'Premier fictif')['count']);
        }
        $this->get('/songs/index_authors_lyrics/test-premier')->assertSee('Auteurunique');
    }

    public function testReferenceLyricsAndUnlicensedReadableSongsAreRejectedBeforeWriting(): void
    {
        foreach (['protected', 'missing-rights', 'too-many-authors'] as $case) {
            $manifest = $this->manifest();
            if ($case === 'protected') {
                $manifest['editions'][0]['songs'][0]['verses'] = [['number' => 1, 'text' => 'Forbidden']];
            } elseif ($case === 'missing-rights') {
                unset($manifest['editions'][0]['songs'][1]['rights_evidence_url']);
            } else {
                $manifest['editions'][0]['songs'][0]['authors'] = array_fill(0, 3, ['last_name' => 'Test']);
            }
            try {
                (new SongImporter($this->db))->replace($manifest, $this->backups);
                $this->fail('Invalid rights or metadata must reject the entire import.');
            } catch (RuntimeException) {
                $this->assertSame(6, $this->db->table('song_verses')->countAllResults());
                $this->assertDirectoryDoesNotExist($this->backups);
            }
        }
    }

    public function testDatabaseFailureRollsBackDeletionAndKeepsVerifiedBackup(): void
    {
        $this->db->query("CREATE TRIGGER test_song_import_failure BEFORE INSERT ON songs
            FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Intentional import test failure'");
        try {
            try {
                (new SongImporter($this->db))->replace($this->manifest(), $this->backups);
                $this->fail('Expected database failure.');
            } catch (DatabaseException) {
                $this->assertSame(3, $this->db->table('songs')->countAllResults());
                $this->assertSame(6, $this->db->table('song_verses')->countAllResults());
                $this->assertCount(1, glob($this->backups . '/*.json'));
            }
        } finally {
            $this->db->query('DROP TRIGGER test_song_import_failure');
            $this->db->resetTransStatus();
        }
    }

    public function testLocalScoreRequiresItsOwnRightsBeforeImport(): void
    {
        $directory = FCPATH . 'pdf';
        $created = ! is_dir($directory);
        if ($created) {
            $this->assertTrue(mkdir($directory));
        }
        $filename = 'test-import-' . bin2hex(random_bytes(6)) . '.pdf';
        $path = $directory . '/' . $filename;
        $this->assertNotFalse(file_put_contents($path, "%PDF-1.4\n"));
        try {
            $manifest = $this->manifest();
            $manifest['editions'][0]['songs'][1]['score'] = ['filename' => $filename];
            try {
                (new SongImporter($this->db))->replace($manifest, $this->backups);
                $this->fail('Lyrics rights must not authorize the local score.');
            } catch (RuntimeException) {
                $this->assertSame(6, $this->db->table('song_verses')->countAllResults());
            }
            $manifest['editions'][0]['songs'][1]['score'] += [
                'licence' => 'Fichier fictif', 'credit' => 'Partition créée pour le test',
                'evidence_url' => 'https://example.test/score-rights',
            ];
            (new SongImporter($this->db))->replace($manifest, $this->backups);
            $result = $this->get('/songs/read/test-premier/2');
            $result->assertSee('Partition (PDF)');
            $result->assertSee('Droits de la partition');
        } finally {
            unlink($path);
            if ($created) {
                rmdir($directory);
            }
        }
    }

    public function testInvalidRestoreDoesNotDeleteCurrentSongs(): void
    {
        $importer = new SongImporter($this->db);
        $result = $importer->replace($this->manifest(), $this->backups);
        $snapshot = json_decode(file_get_contents($result['backup']), true, 64, JSON_THROW_ON_ERROR);
        unset($snapshot['tables']['songs'][0]['song_id']);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('schema mismatch');
        try {
            $importer->restore($snapshot, $this->backups);
        } finally {
            $this->assertSame(2, $this->db->table('song_verses')->countAllResults());
        }
    }

    private function manifest(): array
    {
        $reference = [
            'number' => 1, 'title' => 'Référenceunique', 'source_url' => 'https://example.test/catalogue',
            'lyrics_status' => 'reference', 'verses' => [],
            'resources' => [['label' => 'Partition externe', 'url' => 'https://example.test/score.pdf', 'kind' => 'score']],
        ];
        $licensed = [
            'number' => 2, 'title' => 'Cantique fictif', 'source_url' => 'https://example.test/catalogue',
            'lyrics_status' => 'licensed', 'lyrics_licence' => 'Autorisation fictive de test',
            'lyrics_credit' => 'Texte créé pour le test', 'rights_evidence_url' => 'https://example.test/rights',
            'authors' => [['last_name' => 'Auteurunique']],
            'verses' => [['number' => 0, 'text' => 'Refrain fictif'], ['number' => 1, 'text' => 'Stropheunique']],
        ];
        $edition = [
            'identifier' => 'test-premier', 'name' => 'Premier fictif', 'collection_identifier' => 'test',
            'edition_label' => 'Édition fictive', 'source_url' => 'https://example.test/catalogue',
            'expected_count' => 2, 'songs' => [$reference, $licensed],
        ];
        $second = array_replace($edition, [
            'identifier' => 'test-second', 'name' => 'Second fictif', 'expected_count' => 1,
            'songs' => [array_replace($reference, ['title' => 'Autre titre'])],
        ]);
        return ['format' => 1, 'editions' => [$edition, $second]];
    }
}
