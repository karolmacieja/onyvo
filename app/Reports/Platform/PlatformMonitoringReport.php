<?php

namespace App\Reports\Platform;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use Illuminate\Support\Facades\DB;

class PlatformMonitoringReport extends Report
{
    public static function audience(): string
    {
        return 'superadmin';
    }

    public static function key(): string
    {
        return 'platform-monitoring';
    }

    public static function title(): string
    {
        return 'Monitoring błędów i dostarczalności';
    }

    public static function category(): string
    {
        return 'Techniczny';
    }

    public static function usesLocationFilter(): bool
    {
        return false;
    }

    public function build(ReportContext $ctx): ReportResult
    {
        $msg = DB::table('message_logs')->whereBetween('created_at', [$ctx->from, $ctx->to])
            ->groupBy('channel', 'kind')->orderBy('channel')
            ->selectRaw("channel, kind, SUM(status='SENT') as sent, SUM(status<>'SENT') as failed")
            ->get()->map(fn ($r) => (array) $r)->all();
        $int = DB::table('integration_logs')->whereBetween('created_at', [$ctx->from, $ctx->to])
            ->groupBy('integration', 'event')->orderBy('integration')
            ->selectRaw('integration, event, SUM(success=1) as ok, SUM(success=0) as errors')
            ->get()->map(fn ($r) => (array) $r)->all();
        $errors = DB::table('integration_logs')->where('success', false)->whereBetween('created_at', [$ctx->from, $ctx->to])
            ->latest('id')->limit(50)->get(['created_at', 'integration', 'event', 'http_status', 'message'])->map(fn ($r) => (array) $r)->all();

        return (new ReportResult)
            ->section('Wysyłka e-mail / SMS / push', ['channel' => ['Kanał', 'text'], 'kind' => ['Rodzaj', 'text'], 'sent' => ['Wysłane', 'int'], 'failed' => ['Błędy / odbicia', 'int']], $msg)
            ->section('Integracje (bramki płatnicze, iD POS, Google, fakturowanie)', ['integration' => ['Integracja', 'text'], 'event' => ['Zdarzenie', 'text'], 'ok' => ['OK', 'int'], 'errors' => ['Błędy', 'int']], $int)
            ->section('Ostatnie błędy', ['created_at' => ['Czas', 'datetime'], 'integration' => ['Integracja', 'text'], 'event' => ['Zdarzenie', 'text'], 'http_status' => ['HTTP', 'int'], 'message' => ['Komunikat', 'text']], $errors);
    }
}
