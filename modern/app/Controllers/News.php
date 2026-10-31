<?php

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

final class News extends BaseController
{
    public function index(): ResponseInterface
    {
        $db = Database::connect();
        $db->query("SET lc_time_names = 'fr_FR'");
        $news = $db->query(
            "SELECT date, DATE_FORMAT(date, '%d %M %Y') AS date_fr, version, content
             FROM news ORDER BY date DESC, news_id DESC",
        )->getResultArray();

        return $this->response->setHeader('X-Robots-Tag', 'noindex, nofollow')
            ->setBody(view('news/index', ['news' => $news]));
    }
}
