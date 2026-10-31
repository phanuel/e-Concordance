<?php

namespace App\Controllers;

use App\Models\BibleRepository;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;

final class Bible extends BaseController
{
    public function index(): ResponseInterface
    {
        $books = (new BibleRepository())->books();

        if ($books === []) {
            log_message('error', 'Bible index: no books found in bible_books_v.');

            return $this->response->setStatusCode(503)
                ->setHeader('X-Robots-Tag', 'noindex, nofollow')
                ->setBody(view('bible/unavailable'));
        }

        return $this->response
            ->setHeader('X-Robots-Tag', 'noindex, nofollow')
            ->setBody(view('bible/index', ['books' => $books]));
    }

    public function read(string $identifier = 'genese', string $chapter = '1', ?string $verse = null): ResponseInterface
    {
        $chapterNumber = $this->number($chapter);
        $targetVerse = $verse === null ? null : $this->number($verse);
        $repository = new BibleRepository();
        $book = $repository->book($identifier);

        if ($book === null || $chapterNumber > (int) $book['chapters']) {
            throw PageNotFoundException::forPageNotFound();
        }

        $verses = $repository->chapter((int) $book['bible_book_id'], $chapterNumber);

        if ($verses === []) {
            log_message('error', 'Bible chapter missing: {identifier}/{chapter}.', [
                'identifier' => $identifier,
                'chapter' => $chapterNumber,
            ]);

            return $this->response->setStatusCode(503)
                ->setHeader('X-Robots-Tag', 'noindex, nofollow')
                ->setBody(view('bible/unavailable'));
        }

        if ($targetVerse !== null && ! in_array($targetVerse, array_map(
            static fn (array $row): int => (int) $row['verse'],
            $verses,
        ), true)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $canonical = $identifier === 'genese' && $chapterNumber === 1
            ? 'bible/read'
            : 'bible/read/' . $identifier . '/' . $chapterNumber;

        return $this->response
            ->setHeader('X-Robots-Tag', 'noindex, nofollow')
            ->setBody(view('bible/read', [
                'book' => $book,
                'chapter' => $chapterNumber,
                'verses' => $verses,
                'targetVerse' => $targetVerse,
                'canonical' => $canonical,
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
