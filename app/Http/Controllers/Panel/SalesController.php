<?php

namespace App\Http\Controllers\Panel;

use App\Models\AccountingDocument;
use App\Models\LegalEntity;
use App\Models\Order;
use App\Services\Audit;
use App\Services\Documents\DocumentService;
use App\Services\Vouchers\ClearingService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class SalesController extends PanelController
{
    public function orders(Request $request)
    {
        $this->requireAdmin();
        $q = Order::forCompany($this->company())->withCount('vouchers')->latest();
        if ($s = $request->query('status')) {
            $q->where('status', $s);
        }

        return view('panel.sales.orders', ['orders' => $q->paginate(40)->withQueryString()]);
    }

    public function order(int $id)
    {
        $this->requireAdmin();

        return view('panel.sales.order', ['order' => Order::forCompany($this->company())->with('vouchers', 'gateway')->findOrFail($id)]);
    }

    public function documents(Request $request)
    {
        $this->requireAdmin();
        $q = AccountingDocument::forCompany($this->company())->with('legalEntity', 'voucher')->latest();
        if ($t = $request->query('type')) {
            $q->where('type', $t);
        }

        return view('panel.sales.documents', ['documents' => $q->paginate(50)->withQueryString()]);
    }

    public function clearing(Request $request, ClearingService $clearing)
    {
        $this->requireAdmin();
        $month = $request->query('month', now()->subMonth()->format('Y-m'));
        $from = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        $to = $from->copy()->endOfMonth();

        return view('panel.sales.clearing', [
            'month' => $month,
            'entities' => $clearing->legalEntityMatrix($this->company(), $from, $to),
            'locations' => $clearing->locationMatrix($this->company(), $from, $to),
            'notes' => AccountingDocument::forCompany($this->company())->where('type', 'INTERCOMPANY_NOTE')->where('meta->period', $month)->get(),
        ]);
    }

    /** Issue monthly inter-company debit notes from the net compensation matrix (idempotent per month). */
    public function issueNotes(Request $request, ClearingService $clearing, DocumentService $documents)
    {
        $this->requireAdmin();
        $month = $request->validate(['month' => ['required', 'date_format:Y-m']])['month'];
        $existing = AccountingDocument::forCompany($this->company())->where('type', 'INTERCOMPANY_NOTE')->where('meta->period', $month)->exists();
        if ($existing) {
            return back()->with('error', 'Noty za ten miesiąc zostały już wystawione.');
        }
        $from = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        $net = $clearing->legalEntityMatrix($this->company(), $from, $from->copy()->endOfMonth())['net'];
        foreach ($net as $n) {
            // The redeeming company (payee) charges the issuing company (payer).
            $documents->intercompanyNote(LegalEntity::findOrFail($n['payee_id']), LegalEntity::findOrFail($n['payer_id']), $n['amount'], $month);
        }
        Audit::log($this->ctx($request), 'clearing.notes_issued', null, null, ['month' => $month, 'count' => count($net)]);

        return back()->with('ok', 'Wystawiono noty obciążeniowe: '.count($net).'.');
    }
}
