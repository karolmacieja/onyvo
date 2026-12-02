<?php

namespace App\Http\Controllers\Panel;

use App\Models\Company;
use App\Models\Location;
use App\Models\ReportSubscription;
use App\Models\Shift;
use App\Reports\ReportContext;
use App\Reports\ReportExporter;
use App\Reports\ReportRegistry;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** Reports for the company panel and the operator: display, print, PDF, XLSX, CSV. */
class ReportController extends PanelController
{
    public function index(Request $request)
    {
        $company = $this->operatorMode($request) ? null : $this->company();

        return view('reports.index', ['groups' => ReportRegistry::available($this->user(), $company), 'base' => $this->base($request),
            'subscriptions' => ReportSubscription::where('panel_user_id', $this->user()->id)->where('company_id', $company?->id)->get()]);
    }

    public function subscribe(Request $request, string $key)
    {
        $class = ReportRegistry::find($key) ?? abort(404);
        $company = $this->operatorMode($request) ? null : $this->company();
        abort_unless(ReportRegistry::allowed($class, $this->user(), $company), 403);
        $data = $request->validate(['frequency' => ['required', 'in:DAILY,WEEKLY,MONTHLY'], 'format' => ['required', 'in:pdf,xlsx,csv'],
            'email' => ['nullable', 'email'], 'location' => ['nullable', 'integer']]);
        if (! empty($data['location'])) {
            $this->location((int) $data['location']);
        }
        ReportSubscription::create(['panel_user_id' => $this->user()->id, 'company_id' => $company?->id, 'report_key' => $key,
            'frequency' => $data['frequency'], 'format' => $data['format'], 'email' => $data['email'] ?? null, 'location_id' => $data['location'] ?? null]);

        return back()->with('ok', 'Raport będzie wysyłany automatycznie: '.ReportSubscription::FREQUENCIES[$data['frequency']].'.');
    }

    public function unsubscribe(int $id)
    {
        ReportSubscription::where('panel_user_id', $this->user()->id)->findOrFail($id)->delete();

        return back()->with('ok', 'Wysyłka wyłączona.');
    }

    public function show(Request $request, string $key, ReportExporter $exporter)
    {
        $class = ReportRegistry::find($key) ?? abort(404);
        $company = $this->operatorMode($request) ? null : $this->company();
        abort_unless(ReportRegistry::allowed($class, $this->user(), $company), 403);

        $from = Carbon::parse($request->query('from', now()->startOfMonth()->toDateString()))->startOfDay();
        $to = Carbon::parse($request->query('to', now()->toDateString()))->endOfDay();
        $locationId = $request->query('location') ? (int) $request->query('location') : null;
        $shiftId = $request->query('shift') ? (int) $request->query('shift') : null;
        if ($shiftId && $company) {
            abort_unless(Shift::forCompany($company)->whereKey($shiftId)->exists(), 404);
        }
        $ctx = new ReportContext($company, $from, $to, $company ? $this->user()->locationScope() : null, $locationId, $shiftId,
            $request->only(['staff_id']));
        $result = (new $class)->build($ctx);
        $title = $class::title();
        $meta = ['company' => $company?->name ?? 'ORYVO — platforma', 'from' => $from, 'to' => $to,
            'location' => $locationId ? Location::find($locationId)?->name : null, 'generated_by' => $this->user()->name];

        return match ($request->query('format')) {
            'csv' => $exporter->csv($title, $result),
            'xlsx' => $exporter->xlsx($title, $result),
            'pdf' => $exporter->pdf($title, $result, $meta),
            'print' => view('reports.print', ['title' => $title, 'result' => $result, 'meta' => $meta, 'forPdf' => false]),
            default => view('reports.show', ['class' => $class, 'title' => $title, 'result' => $result, 'meta' => $meta,
                'locations' => $company ? $this->locations() : collect(), 'base' => $this->base($request)]),
        };
    }

    private function operatorMode(Request $request): bool
    {
        return $request->is('operator/*');
    }

    private function base(Request $request): string
    {
        return $this->operatorMode($request) ? '/operator/raporty' : '/raporty';
    }

    protected function company(): Company
    {
        return app('panelCompany');
    }
}
