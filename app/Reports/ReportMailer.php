<?php

namespace App\Reports;

use App\Mail\BrandedMail;
use App\Models\Location;
use App\Models\ReportSubscription;
use App\Services\Notifications\Messenger;
use Carbon\CarbonInterface;

/** Recurring report e-mails (PDF / XLSX / CSV attachment), permissions re-checked at every send. */
final class ReportMailer
{
    public function __construct(private readonly ReportExporter $exporter, private readonly Messenger $messenger) {}

    /** @return array{0: CarbonInterface, 1: CarbonInterface}|null period to send today, null when not due */
    public function period(ReportSubscription $s, CarbonInterface $today): ?array
    {
        return match ($s->frequency) {
            'DAILY' => [$today->copy()->subDay()->startOfDay(), $today->copy()->subDay()->endOfDay()],
            'WEEKLY' => $today->isMonday() ? [$today->copy()->subWeek()->startOfWeek(), $today->copy()->subWeek()->endOfWeek()] : null,
            'MONTHLY' => $today->day === 1 ? [$today->copy()->subMonth()->startOfMonth(), $today->copy()->subMonth()->endOfMonth()] : null,
            default => null,
        };
    }

    public function sendDue(): int
    {
        $n = 0;
        $today = now();
        foreach (ReportSubscription::with('user', 'company')->get() as $s) {
            if ($s->last_sent_at && $s->last_sent_at->isSameDay($today)) {
                continue;
            }
            $period = $this->period($s, $today);
            if ($period && $this->send($s, ...$period)) {
                $n++;
            }
        }

        return $n;
    }

    public function send(ReportSubscription $s, CarbonInterface $from, CarbonInterface $to): bool
    {
        $class = ReportRegistry::find($s->report_key);
        $user = $s->user;
        if (! $class || ! $user || $user->blocked_at || ! ReportRegistry::allowed($class, $user, $s->company)
            || ($s->company && ! $user->isSuperAdmin() && $user->company_id !== $s->company_id)) {
            return false;
        }
        $ctx = new ReportContext($s->company, $from, $to, $s->company ? $user->locationScope() : null, $s->location_id);
        $result = (new $class)->build($ctx);
        $meta = ['company' => $s->company?->name ?? 'OVYLY — platforma', 'from' => $from, 'to' => $to,
            'location' => $s->location_id ? Location::find($s->location_id)?->name : null, 'generated_by' => 'wysyłka automatyczna'];
        [$content, $filename, $mime] = $this->exporter->render($s->format, $class::title(), $result, $meta);
        $ok = true;
        foreach (array_unique(array_filter([$user->email, $s->email])) as $to_) {
            $ok = $this->messenger->email($s->company, $to_, new BrandedMail($s->company, $class::title().' — '.$from->format('d.m.Y').'–'.$to->format('d.m.Y'),
                $class::title(), ['Raport za okres '.$from->format('d.m.Y').' – '.$to->format('d.m.Y').' w załączniku.', 'Wysyłkę zmienisz w panelu: Raporty.'],
                pdfs: [['name' => $filename, 'data' => $content, 'mime' => $mime]]), 'report_'.$s->report_key) && $ok;
        }
        $s->forceFill(['last_sent_at' => now()])->save();

        return $ok;
    }
}
