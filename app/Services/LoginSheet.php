<?php

namespace App\Services;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Builds the Clients' Login Sheet from transaction records, so the paper log
 * no longer has to be filled in by hand. Shared by the screen, print and CSV views.
 */
class LoginSheet
{
    public const STATUSES = ['Completed', 'Pending', 'Processing', 'Canceled'];

    /**
     * @param  array{from?:?string, to?:?string, status?:?string, group?:?string, search?:?string}  $filters
     */
    public function query(array $filters): Builder
    {
        [$from, $to] = $this->range($filters);

        return Ticket::query()
            ->with(['category.parent', 'assignee'])
            ->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])
            ->when($filters['group'] ?? null, fn (Builder $q, $group) => $q->whereHas('category', fn ($c) => $c->where('parent_id', (int) $group)))
            ->when($filters['status'] ?? null, function (Builder $q, $status) {
                $statuses = collect(TicketStatus::cases())
                    ->filter(fn ($s) => $s->loginSheetLabel() === $status)
                    ->map->value->all();
                $q->whereIn('status', $statuses);
            })
            ->when(trim((string) ($filters['search'] ?? '')) !== '', function (Builder $q) use ($filters) {
                $term = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($filters['search'])).'%';
                $q->where(fn (Builder $q) => $q->where('client_last_name', 'like', $term)
                    ->orWhere('client_first_name', 'like', $term)
                    ->orWhere('ticket_number', 'like', $term)
                    ->orWhere('client_id_number', 'like', $term));
            })
            ->orderBy('created_at')
            ->orderBy('id');
    }

    /** @return array{0:CarbonImmutable,1:CarbonImmutable} */
    public function range(array $filters): array
    {
        $parse = fn ($v, $fallback) => rescue(fn () => CarbonImmutable::parse($v), $fallback, false);

        $from = filled($filters['from'] ?? null) ? $parse($filters['from'], today()->toImmutable()) : today()->toImmutable();
        $to = filled($filters['to'] ?? null) ? $parse($filters['to'], $from) : $from;

        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }

        // Keep a single sheet/export to at most one year.
        if ($from->diffInDays($to) > 366) {
            $to = $from->addDays(366);
        }

        return [$from, $to];
    }

    /**
     * One row as it appears on the paper sheet.
     *
     * @return array<string, string>
     */
    public function row(Ticket $t): array
    {
        return [
            'date' => $t->created_at->format('Y/m/d'),
            'time' => $t->created_at->format('g:i A'),
            'number' => $t->sequence_label,
            'ticket_number' => $t->ticket_number,
            'client' => $t->client_name,
            'sex' => $t->client_sex?->value ?? '',
            'service' => $this->service($t),
            'service_group' => $t->category?->parent?->name ?? '',
            'status' => $t->status->loginSheetLabel(),
            'contact' => $t->client_contact_number ?? '',
            'acknowledged' => $t->client_acknowledged_at ? $t->client_acknowledged_at->format('Y/m/d g:i A') : '',
        ];
    }

    /** "Service availed": the transaction type, plus the specified text for "Others". */
    private function service(Ticket $t): string
    {
        $specify = collect($t->category_details ?? [])->firstWhere('key', 'specify')['value'] ?? null;

        return $specify ? 'Others: '.$specify : (string) $t->category?->name;
    }
}
