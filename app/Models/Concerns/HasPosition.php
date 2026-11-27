<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Ordering by gapped integers (ADR-7). Positions start at 1024 and step by 1024. A move takes the midpoint
 * between its new neighbours; when there is no room left, the list is renumbered first. Callers run moves
 * inside a transaction; the sibling rows are locked while positions are read and renumbered.
 *
 * @mixin Model
 */
trait HasPosition
{
    public const POSITION_GAP = 1024;

    /**
     * The other active rows in the same list as this one (the list it is in, or is moving to).
     *
     * @return Builder<static>
     */
    abstract public function positionSiblings(): Builder;

    /**
     * Put this row after every active sibling.
     */
    public function placeAtEnd(): void
    {
        $this->lockSiblings();
        $last = $this->positionSiblings()->max('position');

        $this->setAttribute('position', ((int) $last) + self::POSITION_GAP);
    }

    /**
     * Put this row before every active sibling.
     */
    public function placeAtStart(): void
    {
        $this->lockSiblings();
        $first = $this->positionSiblings()->orderBy('position')->first();

        $this->placeBetween(null, $first);
    }

    /**
     * Put this row between two siblings. Null for $previous means "at the start"; null for $next means
     * "at the end". The caller has checked both are siblings and that $previous comes before $next.
     */
    public function placeBetween(?Model $previous, ?Model $next): void
    {
        $this->lockSiblings();

        if ($next === null) {
            $this->setAttribute('position', ((int) $previous?->getAttribute('position')) + self::POSITION_GAP);

            return;
        }

        $lower = (int) $previous?->getAttribute('position');
        $upper = (int) $next->getAttribute('position');

        if ($upper - $lower < 2) {
            $this->renumberSiblings();
            $lower = (int) $previous?->fresh()->getAttribute('position');
            $upper = (int) $next->fresh()->getAttribute('position');
        }

        $this->setAttribute('position', intdiv($lower + $upper, 2));
    }

    /**
     * Lock the sibling rows until the transaction ends. PostgreSQL refuses FOR UPDATE on an aggregate such as
     * max(), so the rows are locked with a plain select first. SQLite (the test database) ignores locks.
     */
    protected function lockSiblings(): void
    {
        $this->positionSiblings()->lockForUpdate()->pluck($this->getKeyName());
    }

    /**
     * Spread the siblings out again at 1024, 2048, 3072, ... keeping their order.
     */
    protected function renumberSiblings(): void
    {
        $this->positionSiblings()->orderBy('position')->get()
            ->each(function (Model $sibling, int $index): void {
                $sibling->forceFill(['position' => ($index + 1) * self::POSITION_GAP])->saveQuietly();
            });
    }
}
