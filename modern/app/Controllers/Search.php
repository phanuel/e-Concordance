<?php

namespace App\Controllers;

use App\Libraries\SearchEngine;
use App\Libraries\SearchQuery;
use App\Models\SongRepository;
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
        try {
            $query = SearchQuery::fromArray($params);
            if (trim($query->text) !== '') {
                if ($book !== null && ctype_digit($query->text)) {
                    $number = (int) $query->text;
                    if (strlen($query->text) > 5 || $number < 1 || $number > 65535
                        || (new SongRepository())->song((int) $book['hymn_book_id'], $number) === null) {
                        throw new InvalidArgumentException('Ce numéro de cantique n’existe pas dans ce recueil.');
                    }

                    return redirect()->to(site_url('songs/read/' . $book['identifier'] . '/' . $number));
                }
                $result = (new SearchEngine())->search($query, $book['name'] ?? null);
            }
        } catch (InvalidArgumentException $exception) {
            $status = 422;
            $error = $exception->getMessage();
            log_message('notice', 'Search input rejected: {reason}', ['reason' => $error]);
        }

        return $this->response->setStatusCode($status)
            ->setHeader('X-Robots-Tag', 'noindex, nofollow')
            ->setBody(view('search/index', [
                'book' => $book, 'query' => $query, 'result' => $result, 'error' => $error,
                'path' => $book === null ? 'bible/search' : 'songs/search/' . $book['identifier'],
            ]));
    }
}
