<?php

namespace App\Http\Controllers\Panel;

use App\Enums\TaxMode;
use App\Enums\VoucherStatus;
use App\Models\AccountingDocument;
use App\Models\AuditLog;
use App\Models\Voucher;
use App\Models\VoucherTemplate;
use App\Models\VoucherTransaction;
use App\Services\Audit;
use App\Services\Customers\CustomerDirectory;
use App\Services\Documents\DocumentService;
use App\Services\Vouchers\VoucherDeliveries;
use App\Services\Vouchers\VoucherIssuer;
use App\Services\Vouchers\VoucherLifecycle;
use App\Services\Vouchers\VoucherRenderer;
use App\Support\Codes;
use Illuminate\Http\Request;

class VoucherController extends PanelController
{
    public function index(Request $request)
    {
        $q = Voucher::forCompany($this->company())->with('template', 'issuingLocation')->orderByDesc('id');
        if ($s = trim((string) $request->query('q'))) {
            $norm = Voucher::normalizeCode($s);
            $q->where(fn ($w) => $w->where('code_normalized', 'like', "%{$norm}%")->orWhere('recipient_email', 'like', "%{$s}%")
                ->orWhere('recipient_phone', 'like', "%{$s}%")->orWhere('purchaser_email', 'like', "%{$s}%"));
        }
        foreach (['status', 'tax_mode', 'channel'] as $f) {
            if ($v = $request->query($f)) {
                $q->where($f, $v);
            }
        }
        if ($scope = $this->user()->locationScope()) {
            $q->where(fn ($w) => $w->whereIn('issuing_location_id', $scope)->orWhereIn('id', fn ($s) => $s->select('voucher_id')->from('voucher_transactions')->whereIn('location_id', $scope)));
        }

        return view('panel.vouchers.index', ['vouchers' => $q->paginate(40)->withQueryString()]);
    }

    public function show(int $id)
    {
        $voucher = Voucher::forCompany($this->company())->with(['transactions.location', 'transactions.staffMember', 'transactions.corrections', 'deliveries', 'owner', 'locations', 'template', 'design'])->findOrFail($id);
        $documents = AccountingDocument::where('voucher_id', $voucher->id)->get();
        $audit = AuditLog::where('company_id', $this->company()->id)
            ->where(fn ($q) => $q->where(['subject_type' => $voucher->getMorphClass(), 'subject_id' => $voucher->id])
                ->orWhere(fn ($w) => $w->where('subject_type', (new VoucherTransaction)->getMorphClass())->whereIn('subject_id', $voucher->transactions->pluck('id'))))
            ->orderByDesc('id')->get();

        return view('panel.vouchers.show', compact('voucher', 'documents', 'audit'));
    }

    public function pdf(int $id, VoucherRenderer $renderer)
    {
        $voucher = Voucher::forCompany($this->company())->findOrFail($id);
        abort_if($voucher->status === VoucherStatus::Generated && ! $this->user()->isCompanyAdmin() && ! $this->user()->isSuperAdmin(), 403);

        return response($renderer->pdf($voucher), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="voucher-'.$voucher->code_normalized.'.pdf"']);
    }

    public function resend(Request $request, int $id, VoucherDeliveries $deliveries)
    {
        $voucher = Voucher::forCompany($this->company())->findOrFail($id);
        $data = $request->validate(['email' => ['nullable', 'email'], 'phone' => ['nullable', 'string', 'max:20']]);
        $deliveries->changeAndResend($this->ctx($request), $voucher, $data['email'] ?? null, $data['phone'] ?? null);

        return back()->with('ok', 'Voucher wysłany ponownie.');
    }

    public function refund(Request $request, int $id, VoucherLifecycle $lifecycle)
    {
        $this->requireAdmin();
        $voucher = Voucher::forCompany($this->company())->findOrFail($id);
        $lifecycle->refund($this->ctx($request), $voucher, (string) $request->validate(['reason' => ['required', 'string', 'max:250']])['reason']);

        return back()->with('ok', 'Zwrot zarejestrowany (REFUND), voucher anulowany.');
    }

    public function cancelBlank(Request $request, int $id, VoucherLifecycle $lifecycle)
    {
        $this->requireAdmin();
        $voucher = Voucher::forCompany($this->company())->findOrFail($id);
        $lifecycle->cancelBlank($this->ctx($request), $voucher, (string) $request->input('reason', 'Anulowanie blankietu'));

        return back()->with('ok', 'Blankiet anulowany.');
    }

    public function assignOwner(Request $request, int $id, CustomerDirectory $customers)
    {
        $voucher = Voucher::forCompany($this->company())->findOrFail($id);
        $data = $request->validate(['identifier' => ['required', 'string', 'max:120']]);
        abort_if($voucher->owner_user_id !== null, 422, 'Voucher jest już przypisany.');
        $user = $customers->resolveIdentifier($this->company(), $data['identifier']);
        if ($user) {
            $voucher->owner_user_id = $user->id;
            $customers->ensureMembership($user, $this->company(), null, 'panel');
        } else {
            $voucher->pending_owner_phone = Codes::normalizePhone($data['identifier']);
            $voucher->pending_owner_email = Codes::normalizeEmail($data['identifier']);
            abort_if(! $voucher->pending_owner_phone && ! $voucher->pending_owner_email, 422, 'Podaj telefon, e-mail lub kod karty klienta.');
        }
        $voucher->save();
        Audit::log($this->ctx($request), 'voucher.assigned', $voucher, null, ['identifier' => $data['identifier']]);

        return back()->with('ok', $user ? 'Przypisano do konta klienta.' : 'Voucher czeka na pierwsze logowanie klienta z tym numerem / e-mailem.');
    }

    public function promoForm()
    {
        return view('panel.vouchers.promo', [
            'templates' => VoucherTemplate::forCompany($this->company())->where('tax_mode', TaxMode::Promo->value)->where('active', true)->get(),
            'designs' => $this->company()->designs()->where('active', true)->get(),
        ]);
    }

    public function issuePromo(Request $request, VoucherIssuer $issuer)
    {
        $data = $request->validate([
            'template_id' => ['required', 'integer'], 'campaign_name' => ['required', 'string', 'max:120'],
            'recipient_name' => ['nullable', 'string', 'max:120'], 'recipient_email' => ['nullable', 'email'],
            'recipient_phone' => ['nullable', 'string', 'max:20'], 'dedication' => ['nullable', 'string', 'max:300'],
            'design_id' => ['nullable', 'integer'], 'assign_to' => ['nullable', 'string', 'max:120'], 'quantity' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);
        $ctx = $this->ctx($request, $this->company()->onlineLocation());
        $n = (int) ($data['quantity'] ?? 1);
        $last = null;
        for ($i = 0; $i < $n; $i++) {
            $last = $issuer->issuePromo($ctx, $data + ['idempotency_key' => $this->idempotencyKey($request).':'.$i]);
        }

        return $n === 1 ? redirect('/vouchery/'.$last->id)->with('ok', 'Wydano voucher konkursowy.') : redirect('/vouchery?channel=PROMO')->with('ok', "Wydano {$n} voucherów konkursowych.");
    }

    public function documentPdf(int $id, DocumentService $documents)
    {
        $doc = AccountingDocument::forCompany($this->company())->findOrFail($id);

        return response($documents->pdf($doc), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.str_replace('/', '-', $doc->number).'.pdf"']);
    }
}
