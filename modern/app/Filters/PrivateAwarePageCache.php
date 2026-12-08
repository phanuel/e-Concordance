<?php

namespace App\Filters;

use CodeIgniter\Filters\PageCache;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

final class PrivateAwarePageCache extends PageCache
{
    public function before(RequestInterface $request, $arguments = null)
    {
        return $this->isPrivatePath($request) ? null : parent::before($request, $arguments);
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return $this->isPrivatePath($request) ? null : parent::after($request, $response, $arguments);
    }

    private function isPrivatePath(RequestInterface $request): bool
    {
        $path = trim($request->getUri()->getPath(), '/');
        return preg_match('~(?:^|/)(?:notes(?:/|$)|account/(?:register|login|logout)(?:/|$)|bible/read(?:/|$))~', $path) === 1;
    }
}
