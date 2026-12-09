<?php

namespace Tests\Feature;

use App\Models\BibleRepository;
use App\Models\StudyNoteRepository;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Fixtures\BibleReadingFixture;
use App\Libraries\BibleImporter;
use App\Libraries\SearchEngine;
use App\Libraries\SearchQuery;
use RuntimeException;

final class BibleReadingTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    protected function setUp(): void
    {
        parent::setUp();

        BibleReadingFixture::load(Database::connect('tests'));
    }

    public function testIndexAndAliasGroupAndOrderBooks(): void
    {
        foreach (['/bible', '/bible/index'] as $uri) {
            $result = $this->get($uri);
            $result->assertStatus(200);
            $result->assertSee('Ancien Testament', 'h2');
            $result->assertSee('Nouveau Testament', 'h2');
            $result->assertHeader('X-Robots-Tag', 'noindex, nofollow');

            $body = $result->response()->getBody();
            $this->assertStringNotContainsString('id="study-panel"', $body);
            $this->assertStringContainsString(esc(site_url('bible/read/genese'), 'attr'), $body);
            $this->assertMatchesRegularExpression('/Genèse.*Psaumes.*Nouveau Testament.*Matthieu.*Jude/s', $body);
        }
    }

    public function testDefaultChapterAndAliasesHaveSameVersesAndCanonical(): void
    {
        foreach (['/bible/read', '/bible/read/genese', '/bible/read/genese/1'] as $uri) {
            $result = $this->get($uri);
            $result->assertStatus(200);
            $result->assertSee('Genèse 1', 'h1');
            $result->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $result->assertHeader('X-Offline-Cacheable', 'public');
            $body = $result->response()->getBody();
            $this->assertStringContainsString('rel="canonical" href="' . esc(site_url('bible/read'), 'attr') . '"', $body);
            $this->assertStringContainsString('rel="next" href="' . esc(site_url('bible/read/genese/2'), 'attr') . '"', $body);
            $this->assertStringNotContainsString('rel="prev"', $body);
            $this->assertMatchesRegularExpression('/En-tête fictif.*id="verse1".*id="verse2"/s', $body);
            $this->assertStringNotContainsString('id="verse0"', $body);
        }
    }

    public function testRepositoryMatchesOrderedViewRows(): void
    {
        $db = Database::connect('tests');
        $expected = $db->query(
            'SELECT * FROM bible_edition_verses WHERE edition_id = ? AND bible_book_id = ? AND chapter = ? ORDER BY verse, bible_verse_id',
            ['darby', 1, 1],
        )->getResultArray();

        $this->assertSame($expected, (new BibleRepository($db))->chapter(1, 1));
        $this->assertCount(3, $expected);
    }

    public function testTargetVerseHasStableAnchorAndChapterCanonical(): void
    {
        $result = $this->get('/bible/read/genese/1/2');
        $result->assertStatus(200);
        $body = $result->response()->getBody();
        $this->assertStringContainsString('id="verse2" class="verse selected verse-number"', $body);
        $this->assertStringNotContainsString('id="verse1" class="verse selected verse-number"', $body);
        $this->assertStringContainsString('rel="canonical" href="' . esc(site_url('bible/read'), 'attr') . '"', $body);
        $this->assertStringContainsString(esc(base_url('js/bible-reading.js'), 'attr'), $body);
        $this->assertStringContainsString('rel="manifest"', $body);
        $this->assertStringContainsString('id="save-offline-chapter"', $body);
    }

    private function addStudyUser(string $name): int
    {
        $db = Database::connect('tests');
        $now = date('Y-m-d H:i:s');
        $db->table('study_users')->insert([
            'email' => $name . '@example.test', 'password_hash' => 'unused',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        return (int) $db->insertID();
    }

    public function testTypedCitationsLinkExactVersesWithoutChangingTheNoteOrItsPassages(): void
    {
        $db = Database::connect('tests');
        BibleReadingFixture::load($db, true);
        $db->transBegin();
        try {
            $owner = $this->addStudyUser('citations');
            $this->withSession(['study_user_id' => $owner])->withHeaders(['X-Requested-With' => 'XMLHttpRequest']);
            $body = 'Étude : Mat 18:20. Jean 1:1-10, puis Mat 18:20;23. Jean 1:10-11 n’existe pas.';
            $response = $this->post('/notes/create', [csrf_token() => csrf_hash(), 'kind' => 'topic', 'body' => $body]);
            $response->assertStatus(200);
            $note = json_decode($response->response()->getBody(), true, 16, JSON_THROW_ON_ERROR)['note'];
            $this->assertSame($body, $note['body']);
            $this->assertSame([], $note['passages']);
            foreach (['darby', 'darby-revisee'] as $edition) {
                $links = array_values(array_filter($note['citations'], static fn ($c) => $c['edition'] === $edition));
                $this->assertSame([[20], range(1, 10), [20, 23]], array_column($links, 'verses'));
                foreach ($links as $c) {
                    $url = substr($c['url'], strlen(site_url()));
                    $html = $this->get($url)->response()->getBody();
                    preg_match_all('/id="verse(\d+)" class="verse selected verse-number"/', $html, $matches);
                    $this->assertSame($c['verses'], array_map('intval', $matches[1]));
                    $this->assertSame($edition === 'darby-revisee', str_contains($html, 'Révision fictive :'));
                }
            }
            $normalChapter = $this->get('/bible/read/matthieu/18');
            $normalChapter->assertHeader('X-Offline-Cacheable', 'private');
            preg_match('~id="study-citations">([^<]+)</script>~', $normalChapter->response()->getBody(), $m);
            $this->assertEqualsCanonicalizing([[20], [20, 23]], array_column(json_decode($m[1], true, 16, JSON_THROW_ON_ERROR), 'verses'));
            $public = $this->withSession([])->get('/bible/read/matthieu/18/20?verses=20%2C23');
            $public->assertHeader('X-Offline-Cacheable', 'public');
            $this->assertStringNotContainsString('study-citations', $public->response()->getBody());
            $this->assertStringNotContainsString($note['uuid'], $public->response()->getBody());
        } finally {
            $db->transRollback();
        }
    }

    public function testCitationIndexTracksOnlyTheOwnersLiveTextAndNeverLinksATruncatedPreview(): void
    {
        $db = Database::connect('tests');
        $db->transBegin();
        try {
            $repo = new StudyNoteRepository($db);
            $a = $this->addStudyUser('source');
            $b = $this->addStudyUser('independant');
            $uuid = '00000000-0000-4000-8000-000000000003';
            $passage = [['edition_id' => 'darby', 'book_identifier' => 'genese', 'chapter' => 2, 'start_verse' => 1,
                'end_verse' => 1, 'start_offset' => 0, 'end_offset' => 5, 'excerpt' => 'Texte']];
            $repo->save($a, $uuid, 'passage', 'Source A', 'Gn 1:1 ' . str_repeat('é', 230) . ' Gn 1:2', $passage);
            $repo->save($b, $uuid, 'topic', 'Source B', 'Gn 1:2', []);
            $cited = static fn ($id) => $repo->citedInChapter($id, 'darby', 'genese', 1);
            $this->assertCount(1, $repo->forChapter($a, 'darby', 'genese', 2)[0]['citations']);
            $this->assertEqualsCanonicalizing([[1], [2]], array_column($cited($a), 'verses'));
            $this->assertSame([['uuid' => $uuid, 'title' => 'Source B', 'verses' => [2]]], $cited($b));
            $repo->save($a, $uuid, 'passage', 'Source A', 'Gn 1:1', $passage);
            $this->assertSame([[1]], array_column($cited($a), 'verses'));
            $repo->delete($a, $uuid);
            $this->assertSame([], $cited($a));
            $this->assertSame([[2]], array_column($cited($b), 'verses'));
            $repo->restore($a, $uuid);
            $this->assertSame([[1]], array_column($cited($a), 'verses'));
            // Import can replace an existing UUID, including with another kind of item.
            $replace = function (string $kind, string $body) use ($a, $uuid, $passage): void {
                $this->withSession(['study_user_id' => $a, 'study_import_preview' => [
                    'expires' => time() + 600, 'notes' => [[
                        'uuid' => $uuid, 'kind' => $kind, 'title' => '', 'body' => $body,
                        'color' => $kind === 'highlight' ? 'green' : null,
                        'passages' => $kind === 'highlight' ? $passage : [],
                    ]],
                ]])->post('/notes/import/confirm', [csrf_token() => csrf_hash(), 'conflicts' => 'replace'])
                    ->assertRedirectTo(site_url('notes'));
            };
            $replace('highlight', '');
            $this->assertSame([], $cited($a));
            $replace('topic', 'Relire Gn 1:1-2.');
            $this->assertSame([[1, 2]], array_column($cited($a), 'verses'));
            $export = json_decode($this->get('/notes/export')->response()->getBody(), true, 16, JSON_THROW_ON_ERROR);
            $this->assertSame('Relire Gn 1:1-2.', $export['notes'][0]['body']);
            $this->assertArrayNotHasKey('citations', $export['notes'][0]);
        } finally {
            $db->transRollback();
        }
    }

    public function testOpeningAnAnnotatedNoteShowsOnlyItsOwnersPassage(): void
    {
        $db = Database::connect('tests');
        $repository = new StudyNoteRepository($db);
        $uuid = '00000000-0000-4000-8000-000000000001';
        $longBody = 'Observation lecteur ' . str_repeat('é', 250) . ' fin du texte privé';
        $db->transBegin();
        try {
            foreach (['autre', 'lecteur'] as $name) {
                $userId = $this->addStudyUser($name);
                $repository->save($userId, $uuid, 'passage', 'Note ' . $name, $name === 'lecteur' ? $longBody : 'Observation autre', [[
                    'edition_id' => 'darby', 'book_identifier' => 'genese', 'chapter' => 1,
                    'start_verse' => 1, 'end_verse' => 1, 'start_offset' => 0, 'end_offset' => 5,
                    'excerpt' => 'Extrait ' . $name,
                ]]);
            }

            $this->withSession(['study_user_id' => $userId]);
            $this->get('/notes')->assertSeeLink('Note lecteur', '[href=' . site_url('notes/' . $uuid) . ']');
            $note = $this->get('/notes/' . $uuid);
            $note->assertStatus(200);
            $note->assertSee('Note lecteur', 'h1');
            $note->assertSee('Observation lecteur', 'textarea');
            $note->assertSee('Extrait lecteur', 'blockquote');
            $note->assertDontSee('Extrait autre');

            $reader = $this->get('/bible/read/genese/1');
            $reader->assertHeader('X-Offline-Cacheable', 'private');
            $this->assertStringContainsString('id="study-panel"', $reader->getBody());
            $html = $reader->response()->getBody();
            $this->assertSame(1, preg_match('~<script type="application/json" id="study-annotations">([^<]+)</script>~', $html, $match));
            $annotations = json_decode($match[1], true, 16, JSON_THROW_ON_ERROR);
            $this->assertSame([mb_substr($longBody, 0, 241)], array_column($annotations, 'preview'));
            $this->assertStringNotContainsString('fin du texte privé', $html);
            $this->assertStringNotContainsString('Observation autre', $html);
            $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest']);
            $detail = $this->get('/notes/' . $uuid);
            $directives = array_map('trim', explode(',', $detail->response()->getHeaderLine('Cache-Control')));
            $this->assertContains('private', $directives);
            $this->assertContains('no-store', $directives);
            $payload = json_decode($detail->response()->getBody(), true, 16, JSON_THROW_ON_ERROR);
            $this->assertSame($longBody, $payload['note']['body']);
            $this->assertSame(['Extrait lecteur'], array_column($payload['note']['passages'], 'excerpt'));
            $this->assertSame(site_url('bible/read/genese/1/1'), $payload['note']['passages'][0]['reader_url']);
            $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'X-Study-Owner' => '0']);
            $this->get('/notes/' . $uuid)->assertStatus(409);
            $this->withSession([])->get('/notes/' . $uuid)->assertStatus(401);
            $public = $this->withHeaders([])->get('/bible/read/genese/1');
            $public->assertHeader('X-Offline-Cacheable', 'public');
            $this->assertStringNotContainsString('Observation lecteur', $public->response()->getBody());
        } finally {
            $db->transRollback();
        }
    }

    public function testPanelCanCreateCorrectAndTrashATopicWithoutLeavingTheReader(): void
    {
        $db = Database::connect('tests');
        $db->transBegin();
        try {
            $userId = $this->addStudyUser('lecteur');
            $this->withSession(['study_user_id' => $userId])->withHeaders(['X-Requested-With' => 'XMLHttpRequest']);
            $created = $this->post('/notes/create', [csrf_token() => csrf_hash(),
                'kind' => 'topic', 'title' => 'Sujet du volet', 'body' => '']);
            $created->assertStatus(200);
            $payload = json_decode($created->response()->getBody(), true, 16, JSON_THROW_ON_ERROR);
            $uuid = $payload['note']['uuid'];
            $this->assertSame([], $payload['note']['passages']);
            $form = ['title' => '', 'body' => 'Saisie modifiée', 'kind' => 'topic', 'passages' => '[]'];
            $invalid = $this->post('/notes/' . $uuid . '/save', ['title' => str_repeat('a', 201), csrf_token() => $payload['csrf']] + $form);
            $invalid->assertStatus(422);
            $failed = json_decode($invalid->response()->getBody(), true, 16, JSON_THROW_ON_ERROR);
            $this->assertNotEmpty($failed['errors']);
            $saved = $this->post('/notes/' . $uuid . '/save', [csrf_token() => $failed['csrf']] + $form);
            $saved->assertStatus(200);
            $repository = new StudyNoteRepository($db);
            $this->assertSame('Saisie modifiée', $repository->find($userId, $uuid)['body']);
            $savedNote = json_decode($saved->response()->getBody(), true, 16, JSON_THROW_ON_ERROR);
            $this->assertSame($uuid, $savedNote['note']['uuid']);
            $this->assertSame('', $savedNote['note']['title']);
            $this->assertSame('Saisie modifiée', $savedNote['note']['label']);
            $this->post('/notes/' . $uuid . '/delete', [csrf_token() => $savedNote['csrf']])->assertStatus(200);
            $this->assertNull($repository->find($userId, $uuid));
        } finally {
            $db->transRollback();
        }
    }

    public function testStandaloneHighlightCoexistsWithAnUntitledPassageAndIsPrivate(): void
    {
        $db = Database::connect('tests');
        $db->transBegin();
        try {
            $owner = $this->addStudyUser('surligneur');
            $other = $this->addStudyUser('autre');
            $this->withSession(['study_user_id' => $owner])->withHeaders(['X-Requested-With' => 'XMLHttpRequest']);
            $range = ['edition' => 'darby', 'book' => 'genese', 'chapter' => '1', 'end_chapter' => '2',
                'start_verse' => '2', 'end_verse' => '1', 'start_offset' => '1', 'end_offset' => '4', 'excerpt' => 'exte … Text'];
            $this->post('/notes/create', [csrf_token() => csrf_hash(), 'kind' => 'highlight'])->assertStatus(422);
            $this->post('/notes/create', [csrf_token() => csrf_hash(), 'kind' => 'highlight', 'body' => 'une note'] + $range)->assertStatus(422);
            $saved = $this->post('/notes/create', [csrf_token() => csrf_hash(), 'kind' => 'highlight'] + $range);
            $saved->assertStatus(200);
            $highlight = json_decode($saved->response()->getBody(), true, 16, JSON_THROW_ON_ERROR)['note'];
            $this->assertSame('', $highlight['title']);
            $this->assertSame('', $highlight['body']);
            $this->assertSame('yellow', $highlight['color']);
            $this->post('/notes/create', [csrf_token() => csrf_hash(), 'kind' => 'passage', 'body' => 'Sans titre imposé'] + $range)->assertStatus(200);
            $entries = json_decode($this->get('/notes/export')->response()->getBody(), true, 16, JSON_THROW_ON_ERROR)['notes'];
            $this->assertEqualsCanonicalizing(['passage', 'highlight'], array_column($entries, 'kind'));
            $this->assertSame(['', ''], array_column($entries, 'title'));
            $this->assertSame(2, $entries[0]['passages'][0]['end_chapter']);
            $this->get('/notes')->assertSee('Sans titre imposé', 'a');
            $repository = new StudyNoteRepository($db);
            $this->assertSame(1, $repository->listing($owner, '', 1)['total']);
            $this->assertSame(['passage'], array_column($repository->listing($owner, 'exte', 1)['notes'], 'kind'));
            $this->assertEqualsCanonicalizing(['highlight', 'passage'], array_column($repository->forChapter($owner, 'darby', 'genese', 2), 'kind'));
            $this->assertSame([], $repository->forChapter($other, 'darby', 'genese', 1));
            $this->withSession(['study_user_id' => $other])->post('/notes/' . $highlight['uuid'] . '/delete', [csrf_token() => csrf_hash()])->assertStatus(404);
            $this->withSession(['study_user_id' => $owner])->post('/notes/' . $highlight['uuid'] . '/delete', [csrf_token() => csrf_hash()])->assertStatus(200);
            $this->assertSame(['passage'], array_column($repository->forChapter($owner, 'darby', 'genese', 1), 'kind'));
        } finally {
            $db->transRollback();
        }
    }

    public function testEditingHighlightPersistsColorAndReplacesOnlyItsRange(): void
    {
        $db = Database::connect('tests');
        $db->transBegin();
        try {
            $owner = $this->addStudyUser('surligneur');
            $other = $this->addStudyUser('autre');
            $this->withSession(['study_user_id' => $owner])->withHeaders(['X-Requested-With' => 'XMLHttpRequest']);
            $created = $this->post('/notes/create', [csrf_token() => csrf_hash(), 'kind' => 'highlight', 'color' => 'blue',
                'edition' => 'darby', 'book' => 'genese', 'chapter' => '1', 'end_chapter' => '2',
                'start_verse' => '2', 'end_verse' => '1', 'start_offset' => '1', 'end_offset' => '4', 'excerpt' => 'exte … Text']);
            $created->assertStatus(200);
            $original = json_decode($created->response()->getBody(), true, 16, JSON_THROW_ON_ERROR)['note'];
            $this->assertSame('blue', $original['color']);
            $saveUrl = '/notes/' . $original['uuid'] . '/save';
            $p = array_merge($original['passages'][0], ['end_chapter' => 1, 'end_verse' => 2, 'start_offset' => 2, 'end_offset' => 6, 'excerpt' => 'xte ']);
            $form = ['kind' => 'highlight', 'color' => 'pink', 'passages' => json_encode([$p], JSON_THROW_ON_ERROR)];
            $this->post($saveUrl, [csrf_token() => csrf_hash(), 'color' => 'invalid'] + $form)->assertStatus(422);
            $repository = new StudyNoteRepository($db);
            $this->assertSame(['blue'], array_column($repository->forChapter($owner, 'darby', 'genese', 2), 'color'));
            $this->post($saveUrl, [csrf_token() => csrf_hash()] + $form)->assertStatus(200);
            $this->assertSame([], $repository->forChapter($owner, 'darby', 'genese', 2));
            $this->assertSame(['pink'], array_column($repository->forChapter($owner, 'darby', 'genese', 1), 'color'));
            $export = json_decode($this->get('/notes/export')->response()->getBody(), true, 16, JSON_THROW_ON_ERROR)['notes'];
            $this->assertSame([$original['uuid']], array_column($export, 'uuid'));
            $this->assertSame('pink', $export[0]['color']);
            $range = $export[0]['passages'][0];
            $this->assertSame([2, 6, 'xte '], [$range['start_offset'], $range['end_offset'], $range['excerpt']]);
            $this->expectException(PageNotFoundException::class);
            $this->withSession(['study_user_id' => $other])->post($saveUrl, [csrf_token() => csrf_hash()] + $form);
        } finally {
            $db->transRollback();
        }
    }

    public function testTextAndHeadingsAreEscapedWithoutLosingCharacters(): void
    {
        $body = $this->get('/bible/read')->response()->getBody();
        $this->assertStringContainsString('&lt;script&gt;', $body);
        $this->assertStringContainsString('&amp; [note].', $body);
        $this->assertStringContainsString('&lt;b&gt;En-tête fictif&lt;/b&gt;', $body);
        $this->assertStringNotContainsString('<script>alert(', $body);
        $this->assertStringNotContainsString('<b>En-tête', $body);
    }

    public function testOtherChapterPreservesAccentsAndNewlines(): void
    {
        $result = $this->get('/bible/read/genese/2/1');
        $result->assertStatus(200);
        $body = $result->response()->getBody();
        $this->assertStringContainsString("été.\nSuite fictive.", $body);
        $this->assertStringContainsString('rel="prev" href="' . esc(site_url('bible/read/genese/1'), 'attr') . '"', $body);
        $this->assertStringContainsString('rel="canonical" href="' . esc(site_url('bible/read/genese/2'), 'attr') . '"', $body);
        $this->assertStringContainsString('aria-current="page">2</a>', $body);
    }

    public function testInlineContextIsBoundedToFiveVersesOfSameChapterAndEdition(): void
    {
        $db = Database::connect('tests');
        for ($verse = 2; $verse <= 7; $verse++) {
            $db->table('bible_edition_verses')->insert([
                'edition_id' => 'darby', 'bible_book_id' => 1, 'chapter' => 2,
                'verse' => $verse, 'text' => 'Contexte fictif ' . $verse,
            ]);
        }
        foreach ([1 => [1, 2, 3], 4 => [2, 3, 4, 5, 6], 7 => [5, 6, 7]] as $target => $expected) {
            $response = $this->get('/bible/context/genese/2/' . $target);
            $response->assertStatus(200);
            $response->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $html = $response->response()->getBody();
            preg_match_all('/<li value="(\d+)"/', $html, $matches);
            $this->assertSame($expected, array_map('intval', $matches[1]));
            $this->assertStringContainsString('value="' . $target . '" class="search-context-current" aria-current="true"', $html);
        }
        $revised = $this->get('/bible/context/genese/1/1?version=darby-revisee');
        $revised->assertStatus(200);
        $html = $revised->response()->getBody();
        $this->assertStringContainsString('Révision fictive', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('En-tête', $html);
    }

    public function testInlineContextRejectsMissingVerse(): void
    {
        $this->expectException(PageNotFoundException::class);
        $this->get('/bible/context/genese/1/3');
    }

    public function testSingleChapterBookAndPsalmTitles(): void
    {
        $this->get('/bible/read/jude')->assertSee('Jude', 'h1');
        $this->assertStringNotContainsString('rel="next"', $this->get('/bible/read/jude')->getBody());
        $this->get('/bible/read/psaumes')->assertSee('Psaume 1', 'h1');
    }

    /** @return list<array{string}> */
    public static function invalidPaths(): array
    {
        return [
            ['/bible/read/inconnu'],
            ['/bible/read/genese/0'],
            ['/bible/read/genese/4'],
            ['/bible/read/genese/999999999999999999999'],
            ['/bible/read/genese/-1'],
            ['/bible/read/genese/abc'],
            ['/bible/read/genese/1/0'],
            ['/bible/read/genese/1/3'],
            ['/bible/read/genese/1/256'],
            ['/bible/read/genese/1/1/extra'],
            ['/bible/read/genese/1/1?verses=1,3'],
            ['/bible/read/genese/1/2?verses=1-2'],
            ['/bible/read/genese/1/2?verses=2-1'],
        ];
    }

    #[DataProvider('invalidPaths')]
    public function testInvalidReadingRequestsAreNotFound(string $uri): void
    {
        $this->expectException(PageNotFoundException::class);

        $this->get($uri);
    }

    public function testMissingDataForExistingChapterIsUnavailable(): void
    {
        $result = $this->get('/bible/read/genese/3');
        $result->assertStatus(503);
        $result->assertSee('Contenu indisponible', 'h1');
        $result->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function testEmptyIndexIsUnavailable(): void
    {
        Database::connect('tests')->table('bible_editions')->where('edition_id', 'darby')->delete();

        $result = $this->get('/bible');
        $result->assertStatus(503);
        $result->assertSee('Contenu indisponible', 'h1');
    }

    public function testEditionSelectionIsPreservedByReadingNavigationAndCanonical(): void
    {
        $body = $this->get('/bible/read/genese/1/2?version=darby-revisee')->response()->getBody();
        $this->assertStringContainsString('Révision fictive', $body);
        foreach (['bible', 'bible/search', 'bible/read/genese/2', 'bible/read/genese/1/1'] as $path) {
            $this->assertStringContainsString(esc(BibleRepository::url($path, 'darby-revisee'), 'attr'), $body);
        }
        $this->assertStringContainsString(
            'data-offline-url="' . esc(BibleRepository::url('bible/read/genese/1', 'darby-revisee'), 'attr') . '"',
            $body,
        );
        $this->assertStringContainsString('rel="canonical" href="' . esc(BibleRepository::url('bible/read', 'darby-revisee'), 'attr') . '"', $body);
        $index = $this->get('/bible?version=darby-revisee')->response()->getBody();
        $this->assertStringContainsString(esc(BibleRepository::url('bible/read/genese', 'darby-revisee'), 'attr'), $index);
    }

    public function testReaderToolbarSwitchesEditionWithoutButtonAndKeepsTargetedVerses(): void
    {
        $body = $this->get('/bible/read/genese/1/1?verses=1-2&version=darby-revisee')->response()->getBody();
        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $body);
        libxml_clear_errors();
        $xpath = new \DOMXPath($dom);
        $toolbar = '//div[@class="reader-toolbar"]';
        $form = $xpath->query($toolbar . '//form[@class="edition-picker"]')->item(0);

        $this->assertNotNull($form);
        $this->assertSame('1-2', $xpath->evaluate('string(input[@name="verses"]/@value)', $form));
        $this->assertSame('darby-revisee', $xpath->evaluate('string(.//select[@name="version"]/option[@selected]/@value)', $form));
        $this->assertSame(0, $xpath->query($toolbar . '//button[@type="submit"][not(ancestor::noscript)]')->length);
    }

    public function testReaderKeepsTheNoteMarginUnlessTheDeviceTurnedNotesOff(): void
    {
        $db = Database::connect('tests');
        $db->transBegin();
        $globals = service('superglobals');
        try {
            $owner = $this->addStudyUser('marge');
            $state = function (array $session, ?string $cookie) use ($globals): array {
                $cookie === null ? $globals->unsetCookie('reader_notes') : $globals->setCookie('reader_notes', $cookie);
                $dom = new \DOMDocument();
                libxml_use_internal_errors(true);
                $dom->loadHTML('<?xml encoding="UTF-8">' . $this->withSession($session)->get('/bible/read/genese/1')->response()->getBody());
                libxml_clear_errors();
                $xpath = new \DOMXPath($dom);
                return [$xpath->evaluate('string(//div[@id="reader-shell"]/@class)'),
                    $xpath->evaluate('string(//div[@class="reader-toolbar"]//button[@id="toggle-notes"]/@aria-checked)')];
            };

            $this->assertSame(['notes-on', 'true'], $state(['study_user_id' => $owner], null));
            $this->assertSame(['', 'false'], $state(['study_user_id' => $owner], 'off'));
            $this->assertSame(['', ''], $state([], null));
        } finally {
            $globals->unsetCookie('reader_notes');
            $db->transRollback();
        }
    }

    public function testReaderNoteActionsHaveAccessibleIconButtons(): void
    {
        $db = Database::connect('tests');
        $db->transBegin();
        try {
            $owner = $this->addStudyUser('icons');
            $body = $this->withSession(['study_user_id' => $owner])->get('/bible/read/genese/1')->response()->getBody();
            $dom = new \DOMDocument();
            libxml_use_internal_errors(true);
            $dom->loadHTML('<?xml encoding="UTF-8">' . $body);
            libxml_clear_errors();
            $xpath = new \DOMXPath($dom);
            foreach ([
                'close-study-note' => 'Refermer le volet',
                'edit-study-note' => 'Modifier',
                'trash-study-note' => 'Mettre à la corbeille',
                'cancel-note-edit' => 'Annuler',
                'add-topic-passage' => 'Ajouter la sélection à ce sujet',
                'remove-highlight' => 'Retirer le surlignage',
            ] as $id => $label) {
                $button = $xpath->query('//button[@id="' . $id . '"]')->item(0);
                $this->assertNotNull($button);
                $this->assertSame($label, $button->getAttribute('aria-label'));
                $this->assertSame($label, $button->getAttribute('title'));
                $this->assertSame(1, $xpath->query('./svg[@aria-hidden="true"]', $button)->length);
            }
            $this->assertSame(1, $xpath->query('//form[@id="study-editor"]//button[@type="submit"][@aria-label="Enregistrer"]/svg[@aria-hidden="true"]')->length);
        } finally {
            $db->transRollback();
        }
    }

    public function testUnknownEditionIsNotFound(): void
    {
        $this->expectException(PageNotFoundException::class);
        $this->get('/bible/read?version=inconnue');
    }

    public function testMissingEditionDoesNotFallBackToAnotherText(): void
    {
        Database::connect('tests')->table('bible_editions')->where('edition_id', 'darby-revisee')->delete();
        $this->get('/bible/read?version=darby-revisee')->assertStatus(503);
        $this->get('/bible/search?query=Texte&version=darby-revisee')->assertStatus(503);
    }

    public function testOsisImportIsRepeatableIsolatedAndRejectsIncompleteReplacement(): void
    {
        $xml = '<osis xmlns="http://www.bibletechnologies.net/2003/OSIS/namespace"><osisText osisIDWork="Fixture">'
            . '<header><work osisWork="Fixture"><rights>Éditeur fictif</rights></work></header>'
            . '<div type="bookGroup"><div type="book" osisID="Gen"><title type="main">Genèse fictive</title>'
            . '<chapter osisID="Gen.1"><p><verse sID="Gen.1.1" osisID="Gen.1.1" n="1"/>'
            . 'nouveautefictive<note n="a">noteseulefictive</note>.'
            . '<verse eID="Gen.1.1"/> <verse sID="Gen.1.2" osisID="Gen.1.2" n="2"/>'
            . 'Suite fictive.<verse eID="Gen.1.2"/></p></chapter></div></div></osisText></osis>';
        $metadata = config(\Config\BibleEditions::class)->sources['darby'];
        $metadata = array_replace($metadata, ['work' => 'Fixture', 'books' => 1, 'chapters' => 1, 'verses' => 2]);
        $db = Database::connect('tests');
        $other = (new BibleRepository($db, 'darby-revisee'))->chapter(1, 1);
        $importer = new BibleImporter($db);
        $expected = ['books' => 1, 'chapters' => 1, 'verses' => 2];
        $this->assertSame($expected, $importer->import('darby', $xml, $metadata));
        $this->assertSame($expected, $importer->import('darby', $xml, $metadata));
        $this->assertSame($other, (new BibleRepository($db, 'darby-revisee'))->chapter(1, 1));
        $engine = new SearchEngine($db);
        $this->assertSame(1, $engine->search(new SearchQuery('nouveautefictive', 'and', false, true, 1))['count']);
        $this->assertSame(0, $engine->search(new SearchQuery('noteseulefictive', 'and', false, true, 1))['count']);
        $body = $this->get('/bible/read')->response()->getBody();
        $this->assertStringContainsString('noteseulefictive', $body);
        $this->assertStringContainsString('id="note1"', $body);
        $before = (new BibleRepository($db))->chapter(1, 1);
        try {
            $importer->import('darby', $xml, array_replace($metadata, ['verses' => 3]));
            $this->fail('An incomplete import must be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('count mismatch', $exception->getMessage());
        }
        $this->assertSame($before, (new BibleRepository($db))->chapter(1, 1));
    }
}
