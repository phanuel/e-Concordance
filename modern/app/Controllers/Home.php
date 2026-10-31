<?php

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;

class Home extends BaseController
{
    public function index(): ResponseInterface
    {
        return $this->response
            ->setHeader('X-Robots-Tag', 'noindex, nofollow')
            ->setBody(view('home'));
    }
}
