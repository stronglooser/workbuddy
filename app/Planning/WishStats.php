<?php

namespace App\Planning;

use App\Models\Absence;
use App\Models\FreeWish;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Auswertung der Freiwünsche eines Jahres: Was wurde genehmigt, was abgelehnt?
 */
final class WishStats
{
    public const WEEKDAYS = [1 => 'Mo', 2 => 'Di', 3 => 'Mi', 4 => 'Do', 5 => 'Fr', 6 => 'Sa', 7 => 'So'];

    /** @param Collection<int, FreeWish> $wishes */
    private function __construct(public readonly int $year, public readonly Collection $wishes) {}

    public static function for(User $user, int $year): self
    {
        return new self($year, $user->freeWishes()
            ->whereDate('date', '>=', "{$year}-01-01")
            ->whereDate('date', '<=', "{$year}-12-31")
            ->orderBy('date')
            ->get());
    }

    public function total(): int
    {
        return $this->wishes->count();
    }

    /**
     * @return array{total: int, approved: int, rejected: int, open: int, rate: ?int} rate: Anteil genehmigt an den entschiedenen, in Prozent
     */
    public function summary(?callable $filter = null): array
    {
        $wishes = $filter ? $this->wishes->filter($filter) : $this->wishes;
        $approved = $wishes->where('status', Absence::STATUS_APPROVED)->count();
        $rejected = $wishes->where('status', Absence::STATUS_REJECTED)->count();

        return [
            'total' => $wishes->count(),
            'approved' => $approved,
            'rejected' => $rejected,
            'open' => $wishes->count() - $approved - $rejected,
            'rate' => $approved + $rejected > 0 ? (int) round($approved / ($approved + $rejected) * 100) : null,
        ];
    }

    /** @return array<string, array{total: int, approved: int, rejected: int, open: int, rate: ?int}> je Art */
    public function byKind(): array
    {
        $rows = [];

        foreach (FreeWish::KINDS as $kind => $label) {
            $rows[$label] = $this->summary(fn (FreeWish $wish) => $wish->kind === $kind);
        }

        return $rows;
    }

    /** @return array<string, array{total: int, approved: int, rejected: int, open: int, rate: ?int}> Wochentage mit Wünschen */
    public function byWeekday(): array
    {
        $rows = [];

        foreach (self::WEEKDAYS as $number => $label) {
            $row = $this->summary(fn (FreeWish $wish) => $wish->date->isoWeekday() === $number);

            if ($row['total'] > 0) {
                $rows[$label] = $row;
            }
        }

        return $rows;
    }

    /** @return array<int, array{total: int, approved: int, rejected: int, open: int, rate: ?int}> Monate mit Wünschen */
    public function byMonth(): array
    {
        $rows = [];

        for ($month = 1; $month <= 12; $month++) {
            $row = $this->summary(fn (FreeWish $wish) => $wish->date->month === $month);

            if ($row['total'] > 0) {
                $rows[$month] = $row;
            }
        }

        return $rows;
    }

    /** @return array{total: int, approved: int, rejected: int, open: int, rate: ?int} */
    public function weekends(): array
    {
        return $this->summary(fn (FreeWish $wish) => $wish->date->isoWeekday() >= 6);
    }
}
