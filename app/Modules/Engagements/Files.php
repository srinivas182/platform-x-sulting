<?php

namespace App\Modules\Engagements;

use App\Modules\Files\Clean;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Private files. They are only ever sent through a checked page. */
final class Files
{
    private const string TYPES = 'pdf,doc,docx,xls,xlsx,csv,ppt,pptx,txt,jpg,jpeg,png';

    /** @return list<mixed> */
    public static function rules(bool $required = false): array
    {
        return [$required ? 'required' : 'nullable', 'file', 'max:20480', 'mimes:'.self::TYPES, 'extensions:'.self::TYPES, new Clean];
    }

    /** @return array<string, string> */
    public static function words(): array
    {
        $types = 'Use a PDF, Word, Excel, PowerPoint, text or picture file.';

        return ['file.max' => 'Keep files under 20 MB.', 'file.mimes' => $types, 'file.extensions' => $types, 'file.required' => 'Choose a file.'];
    }

    public static function name(UploadedFile $f): string
    {
        return Str::limit((string) preg_replace('/[^\pL\pN ._()-]/u', '', $f->getClientOriginalName()), 120, '');
    }

    /** @return array{path: string, name: string, size: int} */
    public static function keep(UploadedFile $f, int $engagement): array
    {
        return ['path' => (string) $f->store("engagements/{$engagement}", 'local'), 'name' => self::name($f), 'size' => (int) $f->getSize()];
    }

    /** @param array{path: string, name: string, size: int}|null $file */
    public static function send(?array $file): StreamedResponse
    {
        abort_unless($file !== null && Storage::disk('local')->exists($file['path']), 404);

        return Storage::disk('local')->download($file['path'], $file['name'], ['Cache-Control' => 'private, no-store']);
    }
}
