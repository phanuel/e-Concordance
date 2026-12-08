<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

final class Authenticated implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (! is_int(session()->get('study_user_id')) && ! ctype_digit((string) session()->get('study_user_id'))) {
            if ($request->isAJAX()) {
                return service('response')->setStatusCode(401)->setHeader('Cache-Control', 'private, no-store');
            }
            return redirect()->to(site_url('account/login'));
        }
        if ($request->hasHeader('X-Study-Owner')
            && $request->getHeaderLine('X-Study-Owner') !== (string) session()->get('study_user_id')) {
            return service('response')->setStatusCode(409)->setHeader('Cache-Control', 'private, no-store');
        }
        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
