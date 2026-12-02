<?php

namespace Tests\Feature;

use App\Exceptions\DomainException;
use App\Models\Booking;
use App\Models\BookingResource;
use App\Services\Bookings\BookingNotifier;
use App\Services\Bookings\BookingService;
use App\Services\Notifications\MockSmsSender;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Fixtures;
use Tests\TestCase;

class BookingTest extends TestCase
{
    use Fixtures;
    use RefreshDatabase;

    private BookingResource $table;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeTenant();
        MockSmsSender::$sent = [];
        $this->table = BookingResource::create(['company_id' => $this->company->id, 'location_id' => $this->loc1->id, 'name' => 'Stolik 1', 'capacity' => 4, 'slot_minutes' => 120,
            'opening_hours' => collect(range(1, 7))->mapWithKeys(fn ($d) => [(string) $d => ['12:00', '22:00']])->all()]);
    }

    private function book(string $at, string $phone = '600123456'): Booking
    {
        return app(BookingService::class)->book($this->company, $this->table, Carbon::parse($at), ['name' => 'Ola', 'phone' => $phone, 'party_size' => 2], null, 'pwa');
    }

    public function test_booking_lifecycle_with_messages_and_double_booking_guard(): void
    {
        $day = now()->addDays(3)->toDateString();
        $b = $this->book($day.' 18:00');
        $this->assertSame('PENDING', $b->status);
        $this->assertStringContainsString('Przyjęliśmy rezerwację', MockSmsSender::$sent[0]['text']);
        $this->assertStringContainsString('/rezerwacja/'.$b->manage_token, MockSmsSender::$sent[0]['text']);
        try {
            $this->book($day.' 18:00', '600999888');
            $this->fail('double booking');
        } catch (DomainException $e) {
            $this->assertSame('booking.slot_taken', $e->key);
        }
        app(BookingService::class)->setStatus($b, 'CONFIRMED');
        $this->assertStringContainsString('Czekamy na Ciebie', end(MockSmsSender::$sent)['text']);

        $this->travelTo(Carbon::parse($day.' 18:00')->subHours(23));
        $this->assertSame(1, app(BookingNotifier::class)->sendReminders());
        $this->assertSame(0, app(BookingNotifier::class)->sendReminders(), 'reminder only once');
        $this->assertStringContainsString('Przypominamy', end(MockSmsSender::$sent)['text']);
    }

    public function test_guest_cancels_with_link_until_deadline(): void
    {
        $this->company->update(['settings' => array_merge($this->company->settings ?? [], ['bookings' => ['auto_confirm' => true, 'cancel_hours' => 2, 'reminder_hours' => 24]])]);
        $b = $this->book(now()->addDays(2)->toDateString().' 14:00');
        $this->assertSame('CONFIRMED', $b->status);
        $host = 'http://bistro.'.config('oryvo.root_domain');
        $this->get($host.'/rezerwacja/'.$b->manage_token)->assertOk()->assertSee('Odwołaj');
        $this->post($host.'/rezerwacja/'.$b->manage_token.'/odwolaj')->assertRedirect();
        $this->assertSame('CANCELLED', $b->fresh()->status);
        $this->assertStringContainsString('odwołana', end(MockSmsSender::$sent)['text']);
        // slot is free again
        $this->book(now()->addDays(2)->toDateString().' 14:00', '600111000');

        $late = $this->book(now()->addDays(2)->toDateString().' 16:00', '600111001');
        $this->travelTo($late->starts_at->copy()->subHour());
        $this->expectException(DomainException::class);
        app(BookingService::class)->cancelByGuest($late->fresh());
    }
}
