<?php

namespace App\Modules\Api\Http;

use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** Every problem has the same shape, and says nothing about how we are built. */
final class ApiProblem
{
    public static function say(Throwable $e, int $status, Response $response): Response
    {
        $out = match (true) {
            $e instanceof ValidationException => WithKey::error(422, 'not_valid', 'Some details are missing or wrong.', $e->errors()),
            $status === 404 => WithKey::error(404, 'not_found', 'There is nothing here.'),
            $status === 405 => WithKey::error(405, 'wrong_method', 'This address does not accept this kind of request.'),
            $status === 429 => WithKey::error(429, 'too_many', 'Too many requests. Wait a minute.'),
            $status >= 500 => WithKey::error($status, 'our_problem', 'Something went wrong on our side. Try again later.'),
            default => WithKey::error($status, 'refused', 'This request was not accepted.'),
        };
        foreach (['Retry-After', 'Allow'] as $h) {
            if ($response->headers->has($h)) {
                $out->headers->set($h, $response->headers->get($h));
            }
        }

        return $out;
    }
}
