<?php

namespace App\Controllers;

use App\Models\SongIndexRepository;
use App\Models\SongRepository;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;

final class SongIndexes extends BaseController
{
    public function index(string $identifier, string $letter = 'a'): ResponseInterface
    {
        $this->letter($letter);
        $book = $this->book($identifier);

        return $this->page($book, 'index', 'Index alphabétique',
            (new SongIndexRepository())->incipits($book['name'], $letter), $letter);
    }

    public function authorsLyrics(string $identifier, ?string $target = null): ResponseInterface
    {
        return $this->authors($identifier, $target, false);
    }

    public function authorsMusic(string $identifier, ?string $target = null): ResponseInterface
    {
        return $this->authors($identifier, $target, true);
    }

    public function melodies(string $identifier, string $letter = 'a', ?string $target = null): ResponseInterface
    {
        $this->letter($letter);
        $book = $this->book($identifier);

        return $this->page($book, 'index_melodies', 'Mélodies',
            (new SongIndexRepository())->melodies((int) $book['hymn_book_id'], $letter), $letter, $target);
    }

    public function meters(string $identifier, string $digits = '4', ?string $target = null): ResponseInterface
    {
        if (! ctype_digit($digits) || strlen($digits) > 3 || (int) $digits < 1 || (int) $digits > 255) {
            throw PageNotFoundException::forPageNotFound();
        }
        $book = $this->book($identifier);
        $repository = new SongIndexRepository();

        return $this->page($book, 'index_meters', 'Mètres',
            $repository->meters((int) $book['hymn_book_id'], (int) $digits),
            (string) (int) $digits, $target, $repository->meterDigits((int) $book['hymn_book_id']));
    }

    public function csv(string $identifier): ResponseInterface
    {
        $book = $this->book($identifier);
        $repository = new SongIndexRepository();
        $csv = '';
        foreach (range('a', 'z') as $letter) {
            foreach ($repository->incipits($book['name'], $letter) as $row) {
                $text = $row['text'] . '...';
                if (preg_match('/^[\s]*[=+@-]/u', $text) === 1) {
                    $text = "'" . $text;
                }
                $csv .= '"' . str_replace('"', '""', $text) . '";'
                    . (int) $row['song_number'] . ';' . (int) $row['verse'] . "\n";
            }
        }

        // The attachment name must not inherit arbitrary characters from a stored identifier.
        $filename = preg_replace('/[^a-zA-Z0-9_-]/', '_', $identifier) . '_index.csv';

        return $this->response->setHeader('X-Robots-Tag', 'noindex, nofollow')
            ->setContentType('text/csv', 'UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setBody($csv);
    }

    private function authors(string $identifier, ?string $target, bool $music): ResponseInterface
    {
        $book = $this->book($identifier);

        return $this->page($book, $music ? 'index_authors_melodies' : 'index_authors_lyrics',
            $music ? 'Auteurs des mélodies' : 'Auteurs des paroles',
            (new SongIndexRepository())->authors((int) $book['hymn_book_id'], $music), null, $target);
    }

    /** @return array<string, mixed> */
    private function book(string $identifier): array
    {
        $book = (new SongRepository())->book($identifier);
        if ($book === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $book;
    }

    private function letter(string $letter): void
    {
        if (preg_match('/^[a-z]$/D', $letter) !== 1) {
            throw PageNotFoundException::forPageNotFound();
        }
    }

    /** @param array<string, mixed> $book
     *  @param list<array<string, mixed>> $rows
     *  @param list<int> $digits
     */
    private function page(array $book, string $kind, string $label, array $rows, ?string $selection,
        ?string $target = null, array $digits = []): ResponseInterface
    {
        $targetId = null;
        if ($target !== null) {
            if (! ctype_digit($target) || strlen($target) > 5 || (int) $target < 1
                || ! in_array((int) $target, array_column($rows, 'id'), true)) {
                throw PageNotFoundException::forPageNotFound();
            }
            $targetId = (int) $target;
        }
        $canonical = 'songs/' . $kind . '/' . $book['identifier'];
        if ($selection !== null && ! ($kind === 'index' && $selection === 'a')
            && ! ($kind === 'index_meters' && $selection === '4')) {
            $canonical .= '/' . $selection;
        }

        return $this->response->setHeader('X-Robots-Tag', 'noindex, nofollow')
            ->setBody(view('songs/index', [
                'book' => $book, 'kind' => $kind, 'label' => $label, 'rows' => $rows,
                'selection' => $selection, 'targetId' => $targetId,
                'digits' => $digits, 'canonical' => $canonical,
            ]));
    }
}
