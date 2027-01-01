<?php

namespace App\Modules\Reports;

use Carbon\CarbonImmutable;

/** A stretch of whole South African days, and the same length just before it. */
final readonly class Period
{
    public const array CHOICES = ['30' => 'Last 30 days', '90' => 'Last 90 days', '365' => 'Last 12 months', 'month' => 'This month', 'before' => 'Last month'];

    private function __construct(public string $id, public CarbonImmutable $from, public CarbonImmutable $to) {}

    public static function of(?string $id): self
    {
        $id = isset(self::CHOICES[$id ?? '']) ? (string) $id : '30';
        $end = CarbonImmutable::now('Africa/Johannesburg')->endOfDay();

        return match ($id) {
            'month' => new self($id, $end->startOfMonth(), $end),
            'before' => new self($id, $end->startOfMonth()->subMonth(), $end->startOfMonth()->subSecond()),
            default => new self($id, $end->startOfDay()->subDays((int) $id - 1), $end),
        };
    }

    public static function year(): self
    {
        return self::of('365');
    }

    public static function monthOf(CarbonImmutable $m): self
    {
        return new self('one', $m->startOfMonth(), $m->endOfMonth());
    }

    public function previous(): self
    {
        // A whole month compares with the whole month before it, and this month so far with the same days of last month.
        if ($this->id === 'before') {
            return new self('p', $this->from->subMonth(), $this->from->subSecond());
        }
        if ($this->id === 'month') {
            return new self('p', $this->from->subMonth(), $this->to->subMonthNoOverflow());
        }
        $days = (int) $this->from->diffInDays($this->to->addSecond());

        return new self('p', $this->from->subDays($days), $this->from->subSecond());
    }

    /** @return array{string, string} moments, as the database keeps them */
    public function moments(): array
    {
        return [$this->from->utc()->toDateTimeString(), $this->to->utc()->toDateTimeString()];
    }

    /** @return array{string, string} */
    public function days(): array
    {
        return [$this->from->toDateString(), $this->to->toDateString()];
    }

    public function text(): string
    {
        return $this->from->format('j M Y').' to '.$this->to->format('j M Y');
    }

    public function before(): string
    {
        return match ($this->id) {
            'month' => 'the same days last month', 'before' => 'the month before', '365' => 'the 12 months before', default => "the {$this->id} days before"
        };
    }
}
