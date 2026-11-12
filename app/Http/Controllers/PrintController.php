<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Services\LoginSheet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Printable replicas of the paper forms, and the login sheet CSV export.
 */
class PrintController extends Controller
{
    public function transactionForm(Ticket $ticket): View
    {
        Gate::authorize('print', $ticket);

        $ticket->load(['category.parent', 'assignee', 'resolvedBy', 'closedBy']);
        $groups = TicketCategory::whereNull('parent_id')->ordered()
            ->with(['children' => fn ($q) => $q->ordered()])->get();

        return view('print.transaction-form', compact('ticket', 'groups'));
    }

    public function loginSheet(Request $request, LoginSheet $sheet): View
    {
        Gate::authorize(Permission::LoginSheetView->value);

        $filters = $request->only(['from', 'to', 'status', 'group', 'search']);
        [$from, $to] = $sheet->range($filters);
        $rows = $sheet->query($filters)->get()->map(fn ($t) => $sheet->row($t));

        return view('print.login-sheet', compact('rows', 'from', 'to'));
    }

    public function loginSheetCsv(Request $request, LoginSheet $sheet): StreamedResponse
    {
        Gate::authorize(Permission::LoginSheetView->value);

        $filters = $request->only(['from', 'to', 'status', 'group', 'search']);
        [$from, $to] = $sheet->range($filters);
        $filename = sprintf('clients-login-sheet_%s_%s.csv', $from->format('Ymd'), $to->format('Ymd'));

        return response()->streamDownload(function () use ($sheet, $filters) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows ñ correctly
            fputcsv($out, ['Date of Transaction', 'Time of Transaction', 'Transaction Number', 'Client Name', 'Sex', 'Service Availed', 'Status of Transaction', 'Contact Number', 'Client Confirmed (online)', 'System Ticket No.']);

            $sheet->query($filters)->chunk(500, function ($tickets) use ($out, $sheet) {
                foreach ($tickets as $t) {
                    $r = $sheet->row($t);
                    fputcsv($out, array_map(fn ($v) => $this->safeCell($v), [
                        $r['date'], $r['time'], $r['number'], $r['client'], $r['sex'], $r['service'], $r['status'], $r['contact'], $r['acknowledged'], $r['ticket_number'],
                    ]));
                }
            });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Neutralise spreadsheet formula injection (cells starting with = + - @). */
    private function safeCell(?string $value): string
    {
        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
