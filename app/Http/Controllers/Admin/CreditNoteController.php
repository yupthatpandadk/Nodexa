<?php

namespace Pterodactyl\Http\Controllers\Admin;

use RuntimeException;
use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Prologue\Alerts\AlertsMessageBag;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\Nodexa\CreditNoteService;
use Pterodactyl\Services\Nodexa\CreditNotePdf;

class CreditNoteController extends Controller
{
    public function __construct(private AlertsMessageBag $alert, private CreditNoteService $notes)
    {
    }

    public function index(): View
    {
        return view('admin.credit-notes.index', [
            'notes' => DB::table('nodexa_credit_notes as c')
                ->join('nodexa_invoices as i', 'i.id', '=', 'c.invoice_id')
                ->leftJoin('users as u', 'u.id', '=', 'c.user_id')
                ->select('c.*', 'i.number as invoice_number', 'u.username', 'u.email', 'u.name_first', 'u.name_last')
                ->orderByDesc('c.id')->paginate(30),
        ]);
    }

    public function create(int $invoice): View
    {
        $row = DB::table('nodexa_invoices')->where('id', $invoice)->first();
        abort_unless($row, 404);

        return view('admin.credit-notes.create', [
            'invoice' => $row,
            'items' => DB::table('nodexa_invoice_items')->where('invoice_id', $invoice)->orderBy('id')->get(),
            'customer' => DB::table('users')->where('id', $row->user_id)->first(['id', 'username', 'email', 'name_first', 'name_last']),
            'remaining' => CreditNoteService::remaining($row),
            'methods' => CreditNoteService::methodsFor($row),
            'existing' => DB::table('nodexa_credit_notes')->where('invoice_id', $invoice)->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request, int $invoice): RedirectResponse
    {
        $data = $request->validate([
            'lines' => 'required|array|min:1|max:50',
            'lines.*.description' => 'nullable|string|max:255',
            'lines.*.quantity' => 'nullable|numeric|min:0.01',
            'lines.*.unit_price' => 'nullable|numeric|min:0',
            'refund_method' => 'required|in:' . implode(',', array_keys(CreditNoteService::METHODS)),
            'reason' => 'nullable|string|max:500',
        ]);
        try {
            $this->notes->issue($invoice, $data['lines'], $data['refund_method'], $data['reason'] ?? null, $request->user()->id);
            $this->alert->success('Kreditnotaen er oprettet' . ($data['refund_method'] === 'bank_transfer' ? '. Husk at overføre beløbet til kunden, og markér det som refunderet.' : ' og beløbet er refunderet.'))->flash();
        } catch (RuntimeException $e) {
            $this->alert->danger($e->getMessage())->flash();

            return back()->withInput();
        }

        return redirect()->route('admin.credit-notes.create', $invoice);
    }

    public function refund(Request $request, int $note): RedirectResponse
    {
        $row = DB::table('nodexa_credit_notes')->where('id', $note)->first();
        abort_unless($row, 404);
        try {
            if ($row->refund_method === 'bank_transfer') {
                $this->notes->markRefunded($note, $request->input('reference'));
            } else {
                $this->notes->refund($row);
            }
            $this->alert->success('Refunderingen er registreret.')->flash();
        } catch (RuntimeException $e) {
            $this->alert->danger($e->getMessage())->flash();
        }

        return redirect()->route('admin.credit-notes.create', $row->invoice_id);
    }

    public function pdf(int $note, CreditNotePdf $pdf): Response
    {
        $row = DB::table('nodexa_credit_notes')->where('id', $note)->first();
        abort_unless($row, 404);

        return $pdf->response($row, request()->boolean('download'));
    }
}
