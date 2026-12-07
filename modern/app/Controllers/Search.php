<?php

namespace App\Controllers;

use App\Libraries\SearchEngine;
use App\Libraries\BibleReference;
use App\Libraries\BibleWordIndex;
use App\Libraries\SearchQuery;
use App\Libraries\SemanticSearch;
use App\Libraries\SemanticSearchException;
use App\Models\SongRepository;
use App\Models\BibleRepository;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;
use InvalidArgumentException;

final class Search extends BaseController
{
    public function bible(): ResponseInterface
    {
        return $this->renderSearch(null);
    }

    public function songs(string $identifier): ResponseInterface
    {
        $book = (new SongRepository())->book($identifier);
        if ($book === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->renderSearch($book);
    }

    /** @param array<string, mixed>|null $book */
    private function renderSearch(?array $book): ResponseInterface
    {
        $params = $this->request->getGet();
        $result = null;
        $error = null;
        $query = null;
        $status = 200;
        $edition = $book === null ? BibleRepository::selected($params['version'] ?? null) : null;
        $editions = $book === null ? (new BibleRepository())->editions() : [];
        $repository = $book === null ? new BibleRepository(null, $edition) : null;
        $bibleBooks = $repository?->books() ?? [];
        $filteredBook = null;
        $editionInfo = $book === null
            ? (array_values(array_filter($editions, static fn (array $row): bool => $row['edition_id'] === $edition))[0] ?? null)
            : null;
        if ($book === null && $editionInfo === null) {
            log_message('error', 'Bible search: edition {edition} has not been imported.', ['edition' => $edition]);
            return $this->response->setStatusCode(503)->setHeader('X-Robots-Tag', 'noindex, nofollow')
                ->setBody(view('bible/unavailable'));
        }
        try {
            $query = SearchQuery::fromArray($params);
            if ($book !== null && $query->mode === 'semantic') {
                throw new InvalidArgumentException('La recherche par sens est réservée à la Bible.');
            }
            if ($book !== null && $query->sort !== 'bible') {
                throw new InvalidArgumentException('Le tri par pertinence est réservé à la Bible.');
            }
            if ($query->bibleBook !== '') {
                $filteredBook = array_values(array_filter($bibleBooks,
                    static fn (array $row): bool => $row['identifier'] === $query->bibleBook))[0] ?? null;
                if ($filteredBook === null) {
                    throw new InvalidArgumentException('Livre biblique inconnu pour cette recherche.');
                }
            }
            if (trim($query->text) !== '') {
                $reference = $book === null ? BibleReference::parse($query->text, $bibleBooks) : null;
                if ($reference !== null) {
                    $verses = $repository->context((int) $reference['book']['bible_book_id'],
                        $reference['chapter'], $reference['verse'] ?? 1);
                    if ($reference['verse'] === null ? $verses === [] : ! in_array($reference['verse'],
                        array_map(static fn (array $row): int => (int) $row['verse'], $verses), true)) {
                        throw new InvalidArgumentException('Cette référence biblique n’existe pas dans l’édition choisie.');
                    }
                    return redirect()->to(BibleRepository::url('bible/read/' . $reference['book']['identifier']
                        . '/' . $reference['chapter'] . ($reference['verse'] === null ? '' : '/' . $reference['verse']), $edition));
                }
                if ($book !== null && ctype_digit($query->text)) {
                    $number = (int) $query->text;
                    if (strlen($query->text) > 5 || $number < 1 || $number > 65535
                        || (new SongRepository())->song((int) $book['hymn_book_id'], $number) === null) {
                        throw new InvalidArgumentException('Ce numéro de cantique n’existe pas dans ce recueil.');
                    }

                    return redirect()->to(site_url('songs/read/' . $book['identifier'] . '/' . $number));
                }
                $result = $query->mode === 'semantic'
                    ? (new SemanticSearch())->search($query, $edition, $editionInfo['source_sha256'])
                    : (new SearchEngine(null, cache(), new BibleWordIndex()))->search($query, $book['name'] ?? null, $edition, $editionInfo['source_sha256'] ?? null);
            }
        } catch (InvalidArgumentException $exception) {
            $status = 422;
            $error = $exception->getMessage();
            log_message('notice', 'Search input rejected: {reason}', ['reason' => $error]);
        } catch (SemanticSearchException $exception) {
            $status = 503;
            $error = 'La recherche par sens est temporairement indisponible. Réessayez ou utilisez un mode classique.';
            log_message('error', 'Semantic search unavailable: {reason}', ['reason' => $exception->getMessage()]);
        }

        return $this->response->setStatusCode($status)
            ->setHeader('X-Robots-Tag', 'noindex, nofollow')
            ->setBody(view('search/index', [
                'book' => $book, 'query' => $query, 'result' => $result, 'error' => $error,
                'edition' => $edition, 'editions' => $editions, 'editionInfo' => $editionInfo,
                'bibleBooks' => $bibleBooks, 'filteredBook' => $filteredBook,
                'path' => $book === null ? 'bible/search' : 'songs/search/' . $book['identifier'],
            ]));
    }
}
