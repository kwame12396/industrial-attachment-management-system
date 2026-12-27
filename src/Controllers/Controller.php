<?php

declare(strict_types=1);

namespace App\Controllers;

use App\App;
use App\Core\HttpException;
use App\Core\Response;
use App\Domain\User;

abstract class Controller
{
    protected const PER_PAGE = 25;

    final public function __construct(protected readonly App $app)
    {
    }

    protected function user(): User
    {
        return $this->app->auth->user() ?? throw HttpException::forbidden();
    }

    protected function done(string $path, string $message): Response
    {
        $this->app->session->flash('success', $message);

        return Response::redirect($path);
    }

    /** Escapes the wildcard characters, so a search for "50%" means exactly that. */
    protected static function like(string $term): string
    {
        return '%' . addcslashes($term, '%_\\') . '%';
    }
}
