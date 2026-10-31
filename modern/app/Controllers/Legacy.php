<?php

namespace App\Controllers;

use App\Libraries\Partitions;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;

final class Legacy extends BaseController
{
    public function bible(): ResponseInterface
    {
        return $this->redirectTo('bible/search');
    }

    public function contact(): ResponseInterface
    {
        return $this->redirectTo('index/contact');
    }

    public function hymns(): ResponseInterface
    {
        return $this->songs('hymnes-et-cantiques', 'hetc', true);
    }

    public function children(): ResponseInterface
    {
        return $this->songs('cantiques-pour-les-enfants', 'cpe', false);
    }

    public function partition(string $filename): ResponseInterface
    {
        if (! Partitions::validFilename($filename)) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->redirectTo('pdf/' . $filename);
    }

    private function songs(string $identifier, string $searchPage, bool $extended): ResponseInterface
    {
        $params = $this->request->getGet();
        foreach (['page', 'lettre', 'no', 'chiffres', 'partition'] as $key) {
            if (isset($params[$key]) && ! is_string($params[$key])) {
                throw PageNotFoundException::forPageNotFound();
            }
        }
        $page = $params['page'] ?? null;
        if ($page === null && isset($params['partition'])) {
            return $this->partition($params['partition']);
        }
        $path = 'songs/index/' . $identifier;
        if ($page === $searchPage) {
            $path = 'songs/search/' . $identifier;
        } elseif ($page === 'cantique') {
            $path = 'songs/read/' . $identifier;
            if (isset($params['no'])) {
                $path .= '/' . $this->number($params['no'], 65535);
            }
        } elseif ($page === 'index-paroles' || ($extended && $page === 'index-melodies')) {
            $path = 'songs/' . ($page === 'index-paroles' ? 'index' : 'index_melodies') . '/' . $identifier;
            if (isset($params['lettre'])) {
                $letter = strtolower($params['lettre']);
                if (preg_match('/^[a-z]$/D', $letter) !== 1) {
                    throw PageNotFoundException::forPageNotFound();
                }
                $path .= '/' . $letter;
            }
        } elseif ($extended && $page === 'index-metres') {
            $path = 'songs/index_meters/' . $identifier;
            if (isset($params['chiffres'])) {
                $path .= '/' . $this->number($params['chiffres'], 255);
            }
        }

        return $this->redirectTo($path);
    }

    private function number(string $value, int $maximum): int
    {
        if (! ctype_digit($value) || strlen($value) > 5 || (int) $value < 1 || (int) $value > $maximum) {
            throw PageNotFoundException::forPageNotFound();
        }

        return (int) $value;
    }

    private function redirectTo(string $path): ResponseInterface
    {
        return redirect()->to(site_url($path), 301)
            ->setHeader('X-Robots-Tag', 'noindex, nofollow');
    }
}
