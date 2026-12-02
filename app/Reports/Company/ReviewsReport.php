<?php

namespace App\Reports\Company;

use App\Reports\Report;
use App\Reports\ReportContext;
use App\Reports\ReportResult;
use Illuminate\Support\Facades\DB;

class ReviewsReport extends Report
{
    public static function audience(): string
    {
        return 'manager';
    }

    public static function key(): string
    {
        return 'reviews';
    }

    public static function title(): string
    {
        return 'Opinie w Google';
    }

    public static function category(): string
    {
        return 'Opinie i jakość';
    }

    public static function feature(): ?string
    {
        return 'reviews';
    }

    public function build(ReportContext $ctx): ReportResult
    {
        $inv = $ctx->scope(DB::table('review_invitations as i'), 'i.company_id', 'i.location_id')->join('locations as l', 'l.id', '=', 'i.location_id')
            ->whereBetween('i.created_at', [$ctx->from, $ctx->to])->groupBy('l.name', 'i.channel')
            ->selectRaw("l.name as location, i.channel, SUM(i.status='SENT') as sent")
            ->get()->map(fn ($r) => (array) $r)->keyBy(fn ($r) => $r['location'].'|'.$r['channel']);
        $clicks = $ctx->scope(DB::table('review_clicks as c'), 'c.company_id', 'c.location_id')->join('locations as l', 'l.id', '=', 'c.location_id')
            ->whereBetween('c.created_at', [$ctx->from, $ctx->to])->groupBy('l.name', 'c.channel')
            ->selectRaw("l.name as location, c.channel, SUM(c.target='google') as google, SUM(c.target='manager') as manager")
            ->get()->map(fn ($r) => (array) $r)->keyBy(fn ($r) => $r['location'].'|'.$r['channel']);
        $rows = [];
        foreach ($inv->keys()->merge($clicks->keys())->unique() as $k) {
            [$loc, $ch] = explode('|', $k);
            $rows[] = ['location' => $loc, 'channel' => $ch, 'sent' => (int) ($inv[$k]['sent'] ?? 0),
                'google' => (int) ($clicks[$k]['google'] ?? 0), 'manager' => (int) ($clicks[$k]['manager'] ?? 0)];
        }
        $byStaff = $ctx->scope(DB::table('review_clicks as c'), 'c.company_id', 'c.location_id')->join('staff_members as s', 's.id', '=', 'c.staff_member_id')
            ->whereBetween('c.created_at', [$ctx->from, $ctx->to])->groupBy('s.name')->selectRaw('s.name as staff, COUNT(*) as clicks')
            ->get()->map(fn ($r) => (array) $r)->all();
        $ratings = $ctx->scope(DB::table('rating_snapshots as r'), 'l.company_id', 'r.location_id')->join('locations as l', 'l.id', '=', 'r.location_id')
            ->whereBetween('r.taken_on', [$ctx->from->toDateString(), $ctx->to->toDateString()])->orderBy('r.taken_on')
            ->get(['r.taken_on', 'l.name as location', 'r.rating', 'r.reviews_count'])->map(fn ($r) => (array) $r)->all();
        $feedback = $ctx->scope(DB::table('feedback_messages as f'), 'f.company_id', 'f.location_id')->join('locations as l', 'l.id', '=', 'f.location_id')
            ->whereBetween('f.created_at', [$ctx->from, $ctx->to])->orderBy('f.created_at')
            ->get(['f.created_at', 'l.name as location', 'f.contact', 'f.message'])->map(fn ($r) => (array) $r)->all();

        return (new ReportResult)
            ->section('Zaproszenia i kliknięcia (per lokal i kanał)', ['location' => ['Lokal', 'text'], 'channel' => ['Kanał', 'text'], 'sent' => ['Wysłane zaproszenia', 'int'],
                'google' => ['Przekierowania do Google', 'int'], 'manager' => ['Kontakt z managerem', 'int']], $rows, ReportResult::totals($rows, ['sent', 'google', 'manager'], ['location' => 'Razem']))
            ->section('Kliknięcia wg zmiany / pracownika', ['staff' => ['Pracownik', 'text'], 'clicks' => ['Kliknięcia', 'int']], $byStaff)
            ->section('Ocena i liczba opinii w Google (synchronizacja)', ['taken_on' => ['Dzień', 'date'], 'location' => ['Lokal', 'text'], 'rating' => ['Średnia', 'text'], 'reviews_count' => ['Liczba opinii', 'int']], $ratings)
            ->section('Wiadomości do managera', ['created_at' => ['Data', 'datetime'], 'location' => ['Lokal', 'text'], 'contact' => ['Kontakt', 'text'], 'message' => ['Wiadomość', 'text']], $feedback)
            ->note('Zgodnie z zasadami Google opinie nie są nagradzane punktami ani nagrodami, a link do Google jest zawsze dostępny (bez filtrowania opinii).');
    }
}
