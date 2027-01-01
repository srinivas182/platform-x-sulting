<?php

namespace App\Modules\Sharing;

use App\Modules\Settings\Settings;
use App\Modules\Sharing\Models\Card;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use GdImage;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** Draws a card. The words, logo and colours are fixed. Only the sharer's first name and code are added. */
final class CardImage
{
    /** Width and height for each place a card is used. */
    public const array SIZES = ['wide' => [1200, 630], 'post' => [1080, 1350], 'story' => [1080, 1920]];

    private const array COLOURS = ['navy' => ['back' => '0c172b', 'text' => 'ffffff', 'soft' => 'c9d4e6', 'button' => 'fdbb2d', 'on' => '0c172b', 'our' => 'fdbb2d', 'logo' => 'brand.logo_on_dark'], 'light' => ['back' => 'ffffff', 'text' => '0c172b', 'soft' => '46546d', 'button' => 'fdbb2d', 'on' => '0c172b', 'our' => '9a6a00', 'logo' => 'brand.logo_on_light'], 'gold' => ['back' => 'fdbb2d', 'text' => '0c172b', 'soft' => '2b2410', 'button' => '0c172b', 'on' => 'ffffff', 'our' => '0c172b', 'logo' => 'brand.logo_on_light']];

    public function __construct(private Settings $settings) {}

    public function png(Card $c, string $size, ?string $url = null, ?string $name = null): string
    {
        $key = hash('sha256', json_encode([6, $c->headline, $c->line, $c->look, $size, $url, $name, $this->settings->text('brand.slogan')], JSON_THROW_ON_ERROR));
        $disk = Storage::disk('local');
        $path = "cards/{$key}.png";
        if (! $disk->exists($path)) {
            $disk->put($path, $this->draw($c, $size, $url, $name));
        }

        return (string) $disk->get($path);
    }

    private function draw(Card $c, string $size, ?string $url, ?string $name): string
    {
        [$w, $h] = self::SIZES[$size];
        $k = self::COLOURS[$c->look] ?? self::COLOURS['navy'];
        $im = imagecreatetruecolor($w, $h);
        imagefilledrectangle($im, 0, 0, $w, $h, $this->ink($im, $k['back']));
        $wide = $size === 'wide';
        $pad = $wide ? 64 : 84;
        // Instagram covers the top and bottom of a story, so everything stays clear of them.
        $top = $size === 'story' ? 250 : $pad;
        $foot = $size === 'story' ? $h - 300 : $h - $pad;

        $logo = imagecreatefrompng(public_path(ltrim(str_replace('.webp', '.png', (string) config($k['logo'])), '/')));
        if ($logo === false) {
            throw new RuntimeException('The logo could not be read.');
        }
        $lh = $wide ? 62 : 84;
        $lw = (int) round(imagesx($logo) * $lh / imagesy($logo));
        imagecopyresampled($im, $logo, $pad, $top, 0, 0, $lw, $lh, imagesx($logo), imagesy($logo));

        // The four logo corners hold the question, as everywhere else in the brand.
        $boxTop = $top + $lh + ($wide ? 42 : 90);
        $qr = $url !== null && ! $wide ? 230 : 0;
        $boxBottom = $foot - ($wide ? 86 : max($qr, 100) + 70);
        $this->corners($im, $pad, $boxTop, $w - $pad, $boxBottom, $wide ? 11 : 15, $wide ? 74 : 110, $c->look === 'gold');
        $in = $pad + ($wide ? 48 : 64);
        $room = $w - 2 * $in;
        $gap = $wide ? 16 : 40;
        $space = $boxBottom - $boxTop - ($wide ? 64 : 120);
        [$small, $spt] = $this->fit($c->line, 400, $room, $wide ? 24 : 36, 4);
        $slead = (int) round($spt * 1.85);
        $start = $wide ? 54 : 84;
        do {
            [$lines, $pt] = $this->fit($c->headline, 600, $room, $start, $wide ? 3 : 6);
            $lead = (int) round($pt * 1.58);
            $start = $pt - 2;
        } while ($pt > 18 && count($lines) * $lead + $gap + count($small) * $slead > $space);
        $y = (int) round($boxTop + ($boxBottom - $boxTop - count($lines) * $lead - $gap - count($small) * $slead) / 2 + $pt * 1.25);
        foreach ($lines as $l) {
            $this->text($im, $l, 600, $pt, $in, $y, $k['text']);
            $y += $lead;
        }
        $y += $gap - (int) round($pt * 1.25) + (int) round($spt * 1.35);
        foreach ($small as $l) {
            $this->text($im, $l, 400, $spt, $in, $y, $k['soft']);
            $y += $slead;
        }

        $words = 'Take the free check';
        $bpt = $wide ? 21 : 30;
        $bh = $wide ? 62 : 92;
        $bw = $this->width($words, 600, $bpt) + ($wide ? 56 : 84);
        $by = $qr ? $foot - $bh : $foot - $bh + ($wide ? 8 : 0);
        imagefilledrectangle($im, $pad, $by, $pad + $bw, $by + $bh, $this->ink($im, $k['button']));
        $this->text($im, $words, 600, $bpt, $pad + ($wide ? 28 : 42), $by + (int) round($bh / 2 + $bpt * 0.5), $k['on']);
        if ($qr) {
            if ($name) {
                $this->text($im, 'Shared by '.$this->plain($name), 400, 27, $pad, $by - 42, $k['soft']);
            }
            $this->qr($im, (string) $url, $w - $pad - $qr, $foot - $qr, $qr);
        } else {
            $s = $this->settings->text('brand.slogan');
            $x = $w - $pad - $this->width($s, 400, 19);
            foreach (preg_split('/(OUR)/', $s, flags: PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $bit) {
                $this->text($im, $bit, 400, 19, $x, $by + (int) round($bh / 2 + 10), $bit === 'OUR' ? $k['our'] : $k['soft']);
                // Spaces have no ink, so they are measured between two letters.
                $x += $this->width("n{$bit}n", 400, 19) - $this->width('nn', 400, 19);
            }
        }
        ob_start();
        imagepng($im, null, 7);

        return (string) ob_get_clean();
    }

    private function corners(GdImage $im, int $l, int $t, int $r, int $b, int $thick, int $long, bool $gold): void
    {
        foreach ([[$l, $t, 1, 1, '1573e6'], [$r, $t, -1, 1, 'ee4a38'], [$l, $b, 1, -1, '16a550'], [$r, $b, -1, -1, $gold ? 'ffffff' : 'fdbb2d']] as [$x, $y, $dx, $dy, $hex]) {
            $c = $this->ink($im, $hex);
            imagefilledrectangle($im, min($x, $x + $dx * $long), min($y, $y + $dy * $thick), max($x, $x + $dx * $long), max($y, $y + $dy * $thick), $c);
            imagefilledrectangle($im, min($x, $x + $dx * $thick), min($y, $y + $dy * $long), max($x, $x + $dx * $thick), max($y, $y + $dy * $long), $c);
        }
    }

    private function qr(GdImage $im, string $url, int $x, int $y, int $size): void
    {
        $m = Encoder::encode($url, ErrorCorrectionLevel::M())->getMatrix();
        $cells = $m->getWidth() + 8;
        $cell = intdiv($size, $cells);
        $real = $cell * $cells;
        $x += $size - $real;
        $y += $size - $real;
        imagefilledrectangle($im, $x, $y, $x + $real, $y + $real, $this->ink($im, 'ffffff'));
        $dark = $this->ink($im, '0c172b');
        for ($r = 0; $r < $m->getHeight(); $r++) {
            for ($c = 0; $c < $m->getWidth(); $c++) {
                if ($m->get($c, $r) === 1) {
                    imagefilledrectangle($im, $x + ($c + 4) * $cell, $y + ($r + 4) * $cell, $x + ($c + 5) * $cell - 1, $y + ($r + 5) * $cell - 1, $dark);
                }
            }
        }
    }

    /**
     * Breaks words over lines, and makes the letters smaller only when they do not fit.
     *
     * @return array{list<string>, int}
     */
    private function fit(string $text, int $weight, int $room, int $pt, int $most): array
    {
        $text = $this->plain($text);
        for (; ; $pt -= 2) {
            $lines = $this->wrap($text, $weight, $room, $pt);
            if ($pt <= 16 || (count($lines) <= $most && $this->widest($lines, $weight, $pt) <= $room)) {
                return [$this->balance($text, $lines, $weight, $room, $pt), $pt];
            }
        }
    }

    /**
     * Makes lines about equally long, so no word is left alone at the end.
     *
     * @param  list<string>  $lines
     * @return list<string>
     */
    private function balance(string $text, array $lines, int $weight, int $room, int $pt): array
    {
        for ($r = $room - 20; $r > $room / 2; $r -= 20) {
            $try = $this->wrap($text, $weight, $r, $pt);
            if (count($try) > count($lines) || $this->widest($try, $weight, $pt) > $r) {
                break;
            }
            $lines = $try;
        }

        return $lines;
    }

    /** @return list<string> */
    private function wrap(string $text, int $weight, int $room, int $pt): array
    {
        $lines = [''];
        foreach (explode(' ', $text) as $word) {
            $last = array_key_last($lines);
            $try = trim("{$lines[$last]} {$word}");
            if ($lines[$last] === '' || $this->width($try, $weight, $pt) <= $room) {
                $lines[$last] = $try;
            } else {
                $lines[] = $word;
            }
        }

        return $lines;
    }

    /** The font holds Latin letters only, so anything else is written the simple way. */
    private function plain(string $t): string
    {
        return preg_match('/^[\x{20}-\x{17F}\x{2013}-\x{2026}\x{20AC}]*$/u', $t) ? $t : Str::ascii($t);
    }

    private function text(GdImage $im, string $t, int $weight, int $pt, int $x, int $y, string $hex): void
    {
        imagettftext($im, $pt, 0, $x, $y, $this->ink($im, $hex), $this->font($weight), $t);
    }

    /** @param list<string> $lines */
    private function widest(array $lines, int $weight, int $pt): int
    {
        return max(0, ...array_map(fn (string $l): int => $this->width($l, $weight, $pt), $lines));
    }

    private function width(string $t, int $weight, int $pt): int
    {
        $b = imagettfbbox($pt, 0, $this->font($weight), $t);

        return $b === false ? 0 : (int) abs($b[2] - $b[0]);
    }

    private function font(int $weight): string
    {
        return resource_path("fonts/poppins-{$weight}.ttf");
    }

    private function ink(GdImage $im, string $hex): int
    {
        $v = (int) hexdec($hex);

        return (int) imagecolorallocate($im, ($v >> 16) & 255, ($v >> 8) & 255, $v & 255);
    }
}
