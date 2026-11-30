<?php

namespace App\Controllers;

use App\Libraries\Partitions;
use App\Models\SongRepository;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;
use RuntimeException;

final class Songs extends BaseController
{
    public function index(): ResponseInterface
    {
        return $this->response->setHeader('X-Robots-Tag', 'noindex, nofollow')
            ->setBody(view('songs/collections', ['books' => (new SongRepository())->books()]));
    }

    public function read(string $identifier, string $number = '1', ?string $verse = null): ResponseInterface
    {
        return $this->renderReading($identifier, $number, $verse, false);
    }

    public function readAll(string $identifier, ?string $number = null, ?string $verse = null): ResponseInterface
    {
        return $this->renderReading($identifier, $number, $verse, true);
    }

    private function renderReading(string $identifier, ?string $number, ?string $verse, bool $all): ResponseInterface
    {
        $songNumber = $number === null ? null : $this->number($number, 65535, false);
        $targetVerse = $verse === null ? null : $this->number($verse, 255, true);
        $repository = new SongRepository();
        $book = $repository->book($identifier);

        if ($book === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $numbers = $repository->numbers((int) $book['hymn_book_id']);

        if ($songNumber !== null && ! in_array($songNumber, $numbers, true)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $verses = $repository->verses($book['name'], $all ? null : $songNumber);
        $details = $repository->details((int) $book['hymn_book_id'], $all ? null : $songNumber);
        $groups = [];

        foreach ($verses as $row) {
            $groups[(int) $row['song_number']][] = $row;
        }
        foreach ($details as $number => $detail) {
            if ($detail['lyrics_status'] === 'reference') {
                $groups[$number] = [];
            }
        }
        ksort($groups, SORT_NUMERIC);

        if ($numbers === [] || ($all && array_diff($numbers, array_keys($groups)) !== [])
            || (! $all && ! isset($groups[$songNumber]))) {
            log_message('error', 'Song reading data incomplete for {identifier}.', ['identifier' => $identifier]);

            return $this->response->setStatusCode(503)
                ->setHeader('X-Robots-Tag', 'noindex, nofollow')
                ->setBody(view('songs/unavailable'));
        }

        $song = $all ? null : ($details[$songNumber] ?? null);
        if ($targetVerse !== null && ($details[$songNumber]['lyrics_status'] ?? null) === 'reference') {
            return redirect()->to(site_url('songs/' . ($all ? 'readall' : 'read') . '/' . $identifier . '/' . $songNumber));
        }
        if ($targetVerse !== null && ! in_array($targetVerse, array_map(
            static fn (array $row): int => (int) $row['verse'],
            $groups[$songNumber],
        ), true)) {
            throw PageNotFoundException::forPageNotFound();
        }

        if (! $all && $song === null) {
            log_message('error', 'Song metadata missing for {identifier}/{number}.', [
                'identifier' => $identifier, 'number' => $songNumber,
            ]);

            return $this->response->setStatusCode(503)
                ->setHeader('X-Robots-Tag', 'noindex, nofollow')
                ->setBody(view('songs/unavailable'));
        }

        $position = $songNumber === null ? null : array_search($songNumber, $numbers, true);
        $melodyLetter = null;
        if ($song !== null && $song['song_melody_name1'] !== null) {
            $letter = transliterator_transliterate('Latin-ASCII; Lower()', mb_substr($song['song_melody_name1'], 0, 1));
            if ($letter === false) {
                throw new RuntimeException('Unable to normalize the melody index letter.');
            }
            if (preg_match('/^[a-z]$/D', $letter) === 1) {
                $melodyLetter = $letter;
            }
        }
        $canonical = $all ? 'songs/readall/' . $identifier
            : 'songs/read/' . $identifier . ($songNumber === 1 ? '' : '/' . $songNumber);

        return $this->response->setHeader('X-Robots-Tag', 'noindex, nofollow')
            ->setBody(view('songs/read', [
                'book' => $book, 'song' => $song, 'groups' => $groups,
                'details' => $details,
                'numbers' => $numbers, 'songNumber' => $songNumber,
                'targetVerse' => $targetVerse, 'all' => $all,
                'previous' => $position !== null && $position > 0 ? $numbers[$position - 1] : null,
                'next' => $position !== null ? ($numbers[$position + 1] ?? null) : null,
                'canonical' => $canonical,
                'melodyLetter' => $melodyLetter,
                'partitionAvailable' => $song !== null && $song['pdf_file'] !== null
                    && $song['pdf_file'] !== '' && (new Partitions())->available($song['pdf_file']),
            ]));
    }

    private function number(string $value, int $maximum, bool $allowZero): int
    {
        if (! ctype_digit($value) || strlen($value) > 5
            || (int) $value < ($allowZero ? 0 : 1) || (int) $value > $maximum) {
            throw PageNotFoundException::forPageNotFound();
        }

        return (int) $value;
    }
}
