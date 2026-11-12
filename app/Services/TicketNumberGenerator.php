<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Generates transaction numbers: PREFIX-YEAR-00001.
 *
 * The 5-digit sequence is the "Transaction Number" column of the Clients'
 * Login Sheet: a continuous sequence (configurable to restart each year).
 * A row lock on ticket_sequences makes concurrent submissions safe; must be
 * called inside the transaction that inserts the ticket.
 */
class TicketNumberGenerator
{
    /** @return array{0:int,1:string} [sequence number, ticket number] */
    public function next(): array
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('TicketNumberGenerator::next() must run inside a database transaction.');
        }

        $year = (int) now()->format('Y');
        $bucket = config('helpdesk.sequence_reset') === 'never' ? 0 : $year;

        DB::table('ticket_sequences')->insertOrIgnore(['year' => $bucket, 'last_number' => 0]);

        $current = DB::table('ticket_sequences')->where('year', $bucket)->lockForUpdate()->value('last_number');
        $sequence = $current + 1;
        DB::table('ticket_sequences')->where('year', $bucket)->update(['last_number' => $sequence]);

        $digits = (int) config('helpdesk.sequence_digits', 5);
        $number = sprintf('%s-%d-%s', config('helpdesk.ticket_prefix', 'MIS'), $year, str_pad((string) $sequence, $digits, '0', STR_PAD_LEFT));

        return [$sequence, $number];
    }
}
