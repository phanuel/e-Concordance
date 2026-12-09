<?php

namespace App\Controllers;

use App\Models\BibleRepository;
use App\Models\StudyNoteRepository;
use App\Libraries\OsisChapter;
use App\Libraries\BibleReference;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;

final class Bible extends BaseController
{
    protected $helpers = ['study'];

    public function index(): ResponseInterface
    {
        $edition = BibleRepository::selected($this->request->getGet('version'));
        $repository = new BibleRepository(null, $edition);
        $books = $repository->books();
        $editions = $repository->editions();

        if ($books === []) {
            log_message('error', 'Bible edition {edition}: no imported books found.', ['edition' => $edition]);

            return $this->response->setStatusCode(503)
                ->setHeader('X-Robots-Tag', 'noindex, nofollow')
                ->setBody(view('bible/unavailable'));
        }

        return $this->response
            ->setHeader('X-Robots-Tag', 'noindex, nofollow')
            ->setBody(view('bible/index', [
                'books' => $books, 'edition' => $edition, 'editions' => $editions,
                'editionInfo' => array_values(array_filter($editions, static fn (array $row): bool => $row['edition_id'] === $edition))[0],
            ]));
    }

    public function read(string $identifier = 'genese', string $chapter = '1', ?string $verse = null): ResponseInterface
    {
        $chapterNumber = $this->number($chapter);
        $targetVerse = $verse === null ? null : $this->number($verse);
        $edition = BibleRepository::selected($this->request->getGet('version'));
        $repository = new BibleRepository(null, $edition);
        $editions = $repository->editions();
        $editionInfo = array_values(array_filter($editions, static fn (array $row): bool => $row['edition_id'] === $edition))[0] ?? null;
        if ($editionInfo === null) {
            log_message('error', 'Bible edition {edition} has not been imported.', ['edition' => $edition]);
            return $this->response->setStatusCode(503)
                ->setHeader('X-Robots-Tag', 'noindex, nofollow')
                ->setBody(view('bible/unavailable'));
        }
        $book = $repository->book($identifier);

        if ($book === null || $chapterNumber > (int) $book['chapters']) {
            throw PageNotFoundException::forPageNotFound();
        }

        $verses = $repository->chapter((int) $book['bible_book_id'], $chapterNumber);
        $xml = $repository->chapterXml((int) $book['bible_book_id'], $chapterNumber);

        if ($verses === [] || $xml === null) {
            log_message('error', 'Bible chapter missing: {identifier}/{chapter}.', [
                'identifier' => $identifier,
                'chapter' => $chapterNumber,
            ]);

            return $this->response->setStatusCode(503)
                ->setHeader('X-Robots-Tag', 'noindex, nofollow')
                ->setBody(view('bible/unavailable'));
        }

        $selection = $targetVerse === null ? [] : [$targetVerse];
        $spec = $this->request->getGet('verses');
        if ($spec !== null) {
            $selection = is_string($spec) && strlen($spec) <= 1024 ? BibleReference::verseNumbers($spec) : [];
            if ($selection === [] || $selection[0] !== $targetVerse) {
                throw PageNotFoundException::forPageNotFound();
            }
        }
        if (array_diff($selection, array_column($verses, 'verse')) !== []) {
            throw PageNotFoundException::forPageNotFound();
        }

        $canonical = $identifier === 'genese' && $chapterNumber === 1
            ? 'bible/read'
            : 'bible/read/' . $identifier . '/' . $chapterNumber;

        $studyUserId = session()->get('study_user_id');
        $annotations = [];
        $citations = [];
        $topics = [];
        $isLoggedIn = is_int($studyUserId) || (is_string($studyUserId) && ctype_digit($studyUserId));
        if ($isLoggedIn) {
            $studyNotes = new StudyNoteRepository();
            $annotations = $studyNotes->forChapter((int) $studyUserId, $edition, $identifier, $chapterNumber);
            $citations = $studyNotes->citedInChapter((int) $studyUserId, $edition, $identifier, $chapterNumber);
            foreach ($annotations as $i => $entry) {
                $annotations[$i]['label'] = study_label($entry);
            }
            $topics = $studyNotes->topics((int) $studyUserId);
        }
        return $this->response
            ->setHeader('X-Robots-Tag', 'noindex, nofollow')
            ->setHeader('Cache-Control', $isLoggedIn ? 'private, no-store' : 'public')
            ->setHeader('X-Offline-Cacheable', $isLoggedIn ? 'private' : 'public')
            ->setBody(view('bible/read', [
                'book' => $book,
                'books' => $repository->books(),
                'chapter' => $chapterNumber,
                'verses' => $verses,
                'targetVerse' => $targetVerse,
                'edition' => $edition, 'editions' => $editions, 'editionInfo' => $editionInfo,
                'offlineUrl' => BibleRepository::url(
                    'bible/read/' . $identifier . '/' . $chapterNumber, $edition,
                ),
                'chapterHtml' => (new OsisChapter($xml))->render(
                    'bible/read/' . $identifier . '/' . $chapterNumber, $selection, $edition,
                ),
                'annotations' => $annotations, 'topics' => $topics, 'citations' => $citations, 'verseSpec' => $spec,
                'isLoggedIn' => $isLoggedIn,
                'notesVisible' => $isLoggedIn && $this->request->getCookie('reader_notes') !== 'off',
                'canonical' => $canonical . ($edition === config(\Config\BibleEditions::class)->defaultEdition
                    ? '' : '?' . http_build_query(['version' => $edition])),
            ]));
    }

    public function context(string $identifier, string $chapter, string $verse): ResponseInterface
    {
        $chapterNumber = $this->number($chapter);
        $targetVerse = $this->number($verse);
        $edition = BibleRepository::selected($this->request->getGet('version'));
        $repository = new BibleRepository(null, $edition);
        $book = $repository->book($identifier);
        if ($book === null || $chapterNumber > (int) $book['chapters']) {
            throw PageNotFoundException::forPageNotFound();
        }
        $verses = $repository->context((int) $book['bible_book_id'], $chapterNumber, $targetVerse);
        if (! in_array($targetVerse, array_map(static fn (array $row): int => (int) $row['verse'], $verses), true)) {
            throw PageNotFoundException::forPageNotFound();
        }
        return $this->response->setHeader('X-Robots-Tag', 'noindex, nofollow')
            ->setBody(view('bible/context', [
                'verses' => $verses, 'targetVerse' => $targetVerse,
                'reference' => $book['name'] . ' ' . $chapterNumber,
            ]));
    }

    private function number(string $value): int
    {
        if (! ctype_digit($value) || strlen($value) > 3 || (int) $value < 1 || (int) $value > 255) {
            throw PageNotFoundException::forPageNotFound();
        }

        return (int) $value;
    }
}
