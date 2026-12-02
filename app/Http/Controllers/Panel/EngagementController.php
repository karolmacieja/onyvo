<?php

namespace App\Http\Controllers\Panel;

use App\Models\Booking;
use App\Models\BookingResource;
use App\Models\Campaign;
use App\Models\FeedbackMessage;
use App\Models\Location;
use App\Models\RatingSnapshot;
use App\Services\Audit;
use App\Services\Bookings\BookingService;
use App\Services\Crm\Segments;
use App\Services\Marketing\CampaignService;
use App\Support\Hosts;
use App\Support\Qr;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Google reviews module, bookings and marketing campaigns. */
class EngagementController extends PanelController
{
    public function reviews()
    {
        $locations = $this->locations()->where('is_virtual', false);
        $since = now()->subDays(30);
        $clicks = DB::table('review_clicks')->where('company_id', $this->company()->id)->where('created_at', '>=', $since)
            ->groupBy('location_id')->selectRaw("location_id, SUM(target='google') as google, SUM(target='manager') as manager")->get()->keyBy('location_id');
        $sent = DB::table('review_invitations')->where('company_id', $this->company()->id)->where('created_at', '>=', $since)->where('status', 'SENT')
            ->groupBy('location_id')->selectRaw('location_id, COUNT(*) as n')->pluck('n', 'location_id');
        $ratings = RatingSnapshot::whereIn('location_id', $locations->pluck('id'))->orderByDesc('taken_on')->get()->unique('location_id')->keyBy('location_id');
        $feedback = FeedbackMessage::forCompany($this->company())->whereIn('location_id', $locations->pluck('id'))->with('location')->latest()->limit(50)->get();

        return view('panel.reviews.index', compact('locations', 'clicks', 'sent', 'ratings', 'feedback') + [
            'qr' => fn (Location $l) => Qr::svg(Hosts::url(Hosts::tenant($this->company()->slug), 'opinia/lokal/'.$l->id.'?c=print')),
            'delay' => (int) $this->company()->setting('reviews.delay_minutes', 120),
        ]);
    }

    public function saveReviewSettings(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate(['delay_minutes' => ['required', 'integer', 'min:0', 'max:4320'], 'show_manager_link' => ['nullable', 'boolean']]);
        $s = $this->company()->settings ?? [];
        $s['reviews'] = ['delay_minutes' => (int) $data['delay_minutes'], 'show_manager_link' => (bool) ($data['show_manager_link'] ?? false)];
        $this->company()->update(['settings' => $s]);

        return back()->with('ok', 'Zapisano.');
    }

    public function markFeedbackRead(int $id)
    {
        FeedbackMessage::forCompany($this->company())->findOrFail($id)->update(['read_at' => now()]);

        return back();
    }

    public function bookings(Request $request)
    {
        $date = Carbon::parse($request->query('date', now()->toDateString()));
        $locIds = $this->locations()->pluck('id');

        return view('panel.bookings.index', [
            'date' => $date,
            'resources' => BookingResource::forCompany($this->company())->whereIn('location_id', $locIds)->where('active', true)->with('location')->get(),
            'bookings' => Booking::forCompany($this->company())->whereIn('location_id', $locIds)->whereDate('starts_at', $date)->with('resource')->orderBy('starts_at')->get(),
        ]);
    }

    public function saveBookingSettings(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate(['auto_confirm' => ['nullable', 'boolean'], 'reminder_hours' => ['required', 'integer', 'min:0', 'max:168'],
            'cancel_hours' => ['required', 'integer', 'min:0', 'max:168']]);
        $s = $this->company()->settings ?? [];
        $s['bookings'] = ['auto_confirm' => (bool) ($data['auto_confirm'] ?? false), 'reminder_hours' => (int) $data['reminder_hours'], 'cancel_hours' => (int) $data['cancel_hours']];
        $this->company()->update(['settings' => $s]);

        return back()->with('ok', 'Ustawienia rezerwacji zapisane.');
    }

    public function storeBooking(Request $request, BookingService $svc)
    {
        $data = $request->validate(['resource_id' => ['required', 'integer'], 'date' => ['required', 'date'], 'time' => ['required', 'date_format:H:i'],
            'name' => ['required', 'string', 'max:120'], 'phone' => ['nullable', 'string', 'max:20'], 'email' => ['nullable', 'email'],
            'party_size' => ['required', 'integer', 'min:1'], 'note' => ['nullable', 'string', 'max:500']]);
        $resource = BookingResource::forCompany($this->company())->findOrFail($data['resource_id']);
        $this->location($resource->location_id);
        $svc->book($this->company(), $resource, Carbon::parse($data['date'].' '.$data['time']), $data, null, 'panel');

        return back()->with('ok', 'Rezerwacja dodana.');
    }

    public function bookingStatus(Request $request, int $id, BookingService $svc)
    {
        $b = Booking::forCompany($this->company())->findOrFail($id);
        $this->location($b->location_id);
        $svc->setStatus($b, (string) $request->input('status'));

        return back()->with('ok', 'Status zmieniony.');
    }

    public function campaigns(CampaignService $svc)
    {
        $this->requireAdmin();

        return view('panel.campaigns.index', ['campaigns' => Campaign::forCompany($this->company())->latest()->get(), 'segments' => Segments::LABELS]);
    }

    public function storeCampaign(Request $request, CampaignService $svc)
    {
        $this->requireAdmin();
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'channel' => ['required', 'in:email,sms,push'],
            'subject' => ['nullable', 'string', 'max:150'], 'body' => ['required', 'string', 'max:5000'], 'rfm' => ['nullable', 'string'],
            'tag' => ['nullable', 'string', 'max:40'], 'inactive_days' => ['nullable', 'integer', 'min:1'], 'scheduled_at' => ['nullable', 'date', 'after:now'],
            'action' => ['required', 'in:draft,schedule,send']]);
        $c = Campaign::create([
            'company_id' => $this->company()->id, 'name' => $data['name'], 'channel' => $data['channel'], 'subject' => $data['subject'] ?? null,
            'body' => $data['body'], 'segment' => array_filter(['rfm' => $data['rfm'] ?? null, 'tag' => $data['tag'] ?? null, 'inactive_days' => $data['inactive_days'] ?? null]),
            'status' => $data['action'] === 'schedule' && ! empty($data['scheduled_at']) ? 'SCHEDULED' : 'DRAFT',
            'scheduled_at' => $data['scheduled_at'] ?? null, 'created_by' => $this->user()->id,
        ]);
        [$targets, $skipped] = $svc->audience($c);
        if ($data['action'] === 'send') {
            $svc->send($c);
            Audit::log($this->ctx($request), 'campaign.sent', $c);

            return back()->with('ok', "Wysłano do {$c->fresh()->recipients_count} odbiorców (pominięto bez zgody: {$skipped->count()}).");
        }

        return back()->with('ok', "Zapisano. Odbiorcy ze zgodą: {$targets->count()}, bez zgody: {$skipped->count()}.");
    }

    public function sendCampaign(Request $request, int $id, CampaignService $svc)
    {
        $this->requireAdmin();
        $c = $svc->send(Campaign::forCompany($this->company())->findOrFail($id));

        return back()->with('ok', "Wysłano do {$c->recipients_count} odbiorców.");
    }
}
