<?php

namespace App\Modules\Website;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** The approved building blocks. One list drives the editor form, the checks and the public page. */
final class Blocks
{
    public const int MAX = 30;

    /** @return array<string, array{label: string, about: string, fields: list<array{name: string, label: string, type: string, max: int, required: bool, options?: array<string, string>}>, items?: array{label: string, max: int}}> */
    public static function types(): array
    {
        $f = fn (string $name, string $label, string $type = 'line', int $max = 120, bool $required = false): array => compact('name', 'label', 'type', 'max', 'required');
        $title = $f('title', 'Heading', max: 120, required: true);
        $text = $f('text', 'Text', 'text', 600);
        $button = [$f('button', 'Button words', max: 40), $f('link', 'Button goes to', 'link', 200)];

        return [
            'hero' => ['label' => 'Opening', 'about' => 'The first thing people see. Ask one question.', 'fields' => [$title, $text, ...$button, $f('note', 'Small print under the button', max: 160), [...$f('tool', 'Beside the text', 'choice'), 'options' => ['margin' => 'Profit calculator', 'none' => 'Nothing']]]],
            'problems' => ['label' => 'Five problems', 'about' => 'Links every service by problem. Fills itself from Services.', 'fields' => [$title, $text]],
            'sample' => ['label' => 'Sample result', 'about' => 'Shows what a free check gives back.', 'fields' => [$title, $text], 'items' => ['label' => 'Point', 'max' => 6]],
            'checks' => ['label' => 'Free checks', 'about' => 'Every live check. Fills itself.', 'fields' => [$title, $text]],
            'steps' => ['label' => 'Steps', 'about' => 'Use only for things that happen in order.', 'fields' => [$title, $text], 'items' => ['label' => 'Step', 'max' => 6]],
            'points' => ['label' => 'Points', 'about' => 'Two to eight short points.', 'fields' => [$title, $text], 'items' => ['label' => 'Point', 'max' => 8]],
            'words' => ['label' => 'Text', 'about' => 'A heading and paragraphs. Leave an empty line between paragraphs.', 'fields' => [$title, $f('text', 'Text', 'text', 6000, true)]],
            'firststeps' => ['label' => 'First paid steps', 'about' => 'Live services with their price. Fills itself from Services.', 'fields' => [$title, $text]],
            'sectors' => ['label' => 'Sectors', 'about' => 'All public sectors. Fills itself.', 'fields' => [$title, $text]],
            'partners' => ['label' => 'Partners', 'about' => 'Shows only partners with a signed agreement who agreed to be named.', 'fields' => [$title, $text]],
            'library' => ['label' => 'Latest from the library', 'about' => 'The three newest published items.', 'fields' => [$title, $text]],
            'questions' => ['label' => 'Questions and answers', 'about' => 'Real questions people ask.', 'fields' => [$title], 'items' => ['label' => 'Question', 'max' => 12]],
            'enquiry' => ['label' => 'Enquiry form', 'about' => 'Every entry is saved in Enquiries.', 'fields' => [$title, $text]],
            'action' => ['label' => 'Call to action', 'about' => 'One clear next step. Best at the end.', 'fields' => [$title, ...$button]],
        ];
    }

    /**
     * @param  array<mixed>  $blocks
     * @return list<array<string, mixed>>
     */
    public static function clean(array $blocks, bool $forPublishing = false): array
    {
        Validator::make(['blocks' => $blocks], ['blocks' => 'array|max:'.self::MAX, 'blocks.*.type' => 'required|in:'.implode(',', array_keys(self::types())), 'blocks.*.id' => 'required|string|max:40'])->validate();
        $out = [];
        $errors = [];
        foreach (array_values($blocks) as $n => $block) {
            $type = self::types()[$block['type']];
            $clean = ['id' => (string) $block['id'], 'type' => (string) $block['type']];
            foreach ($type['fields'] as $f) {
                $value = is_string($block[$f['name']] ?? null) ? trim($block[$f['name']]) : '';
                if (mb_strlen($value) > $f['max']) {
                    $errors["blocks.{$n}.{$f['name']}"] = "{$f['label']} is too long. Keep it under {$f['max']} characters.";
                }
                if ($f['type'] === 'link' && $value !== '' && ! preg_match('~^(/(?![/\\\\])|#|https://|mailto:)~', $value)) {
                    $errors["blocks.{$n}.{$f['name']}"] = 'Start the link with / for a page here, or https:// for another site.';
                }
                if ($f['type'] === 'choice' && ! array_key_exists($value, $f['options'] ?? [])) {
                    $value = (string) array_key_first($f['options'] ?? ['' => '']);
                }
                if ($forPublishing && $f['required'] && $value === '') {
                    $errors["blocks.{$n}.{$f['name']}"] = "{$type['label']}: add the ".mb_strtolower($f['label']).'.';
                }
                $clean[$f['name']] = $value;
            }
            if (isset($type['items'])) {
                $items = is_array($block['items'] ?? null) ? array_slice(array_values($block['items']), 0, $type['items']['max']) : [];
                $clean['items'] = array_map(fn ($i): array => ['title' => mb_substr(trim((string) ($i['title'] ?? '')), 0, 160), 'text' => mb_substr(trim((string) ($i['text'] ?? '')), 0, 800)], $items);
                if ($forPublishing) {
                    $clean['items'] = array_values(array_filter($clean['items'], fn (array $i): bool => $i['title'] !== ''));
                    if ($clean['items'] === []) {
                        $errors["blocks.{$n}.items"] = "{$type['label']}: add at least one ".mb_strtolower($type['items']['label']).'.';
                    }
                }
            }
            $out[] = $clean;
        }
        if ($forPublishing && $out === []) {
            $errors['blocks'] = 'Add at least one block before you publish.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $out;
    }
}
