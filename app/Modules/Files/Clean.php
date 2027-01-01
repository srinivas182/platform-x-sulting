<?php

namespace App\Modules\Files;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use RuntimeException;

/** Every uploaded file passes here. When we cannot check, we do not accept. */
final class Clean implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            return;
        }
        $scanner = app(Scanner::class);
        if (! $scanner->on()) {
            if (app()->isProduction()) {
                $fail('We cannot check files for viruses right now, so we do not accept them. Please try again later.');
            }

            return;
        }
        try {
            if (! $scanner->safe($value->getRealPath())) {
                $fail('This file holds a virus, so we did not keep it. Please check your device.');
            }
        } catch (RuntimeException $e) {
            report($e);
            $fail('We cannot check files for viruses right now, so we do not accept them. Please try again later.');
        }
    }
}
