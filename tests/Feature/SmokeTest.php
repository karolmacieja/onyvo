<?php

namespace Tests\Feature;

use App\Enums\Module;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\PanelUser;
use App\Models\StaffMember;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherDesign;
use App\Panel\Crud\CrudRegistry;
use App\Reports\ReportRegistry;
use App\Services\OperationContext;
use App\Services\Scanner\DeviceService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Renders every page of every host with the demo data (catches broken views and routes). */
class SmokeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function host(string $sub = ''): string
    {
        return 'http://'.($sub ? $sub.'.' : '').config('ovyly.root_domain');
    }

    public function test_marketing_pages(): void
    {
        foreach (['/', '/cennik', '/demo', '/polityka-prywatnosci', '/regulamin'] as $p) {
            $this->get($this->host().$p)->assertOk();
        }
        $this->post($this->host().'/demo', ['name' => 'A', 'email' => 'a@b.pl', 'consent' => 1])->assertRedirect();
        $this->assertDatabaseHas('demo_requests', ['email' => 'a@b.pl']);
    }

    public function test_landing_page_presents_every_module_under_its_name(): void
    {
        $page = $this->get($this->host().'/')->assertOk()->assertSee('Every interaction creates value.');
        foreach (Module::cases() as $module) {
            $page->assertSee('id="m-'.$module->value.'"', false);
        }
        $page->assertSeeInOrder(['Vouchers', 'Rewards', 'Reviews', 'Bookings', 'CRM', 'Marketing', 'Analytics', 'Payments', 'Integrations']);
    }

    public function test_company_panel_pages_as_owner(): void
    {
        $owner = PanelUser::where('email', 'owner@bistro.demo')->first();
        $voucher = Voucher::where('company_id', $owner->company_id)->first();
        $design = VoucherDesign::where('company_id', $owner->company_id)->first();
        $pages = ['/', '/vouchery', '/vouchery/'.$voucher->id, '/promo', '/dokumenty', '/zamowienia', '/clearing', '/wzory', '/wzory/nowy', '/wzory/'.$design->id,
            '/serie', '/import', '/klienci', '/lojalnosc', '/konkursy', '/karty', '/opinie', '/rezerwacje', '/kampanie', '/personel', '/urzadzenia',
            '/ustawienia', '/moduly', '/bramki', '/domeny', '/integracje', '/uzytkownicy', '/abonament', '/audyt', '/raporty', '/pracownicy', '/pracownicy/grafik'];
        foreach (array_keys(CrudRegistry::RESOURCES) as $k) {
            $pages[] = '/zasoby/'.$k;
            $pages[] = '/zasoby/'.$k.'/nowy';
        }
        $customer = CompanyMembership::where('company_id', $owner->company_id)->first();
        $pages[] = '/klienci/'.$customer->id;
        $pages[] = '/automatyzacje';
        $pages[] = '/pracownicy/'.StaffMember::where('company_id', $owner->company_id)->whereNotNull('card_code')->value('id');
        foreach ($pages as $p) {
            $this->actingAs($owner, 'panel')->get($this->host('panel').$p)->assertOk();
        }
        foreach (ReportRegistry::all() as $class) {
            if ($class::audience() === 'superadmin') {
                continue;
            }
            foreach (['', '?format=print', '?format=csv', '?format=xlsx', '?format=pdf'] as $fmt) {
                $this->actingAs($owner, 'panel')->get($this->host('panel').'/raporty/'.$class::key().$fmt)->assertOk();
            }
        }
        $this->actingAs($owner, 'panel')->get($this->host('panel').'/vouchery/'.$voucher->id.'/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($owner, 'panel')->get($this->host('panel').'/wzory/'.$design->id.'/pdf')->assertOk();
        $this->actingAs($owner, 'panel')->post($this->host('panel').'/wzory/podglad', ['background_color' => '#000000', 'el' => ['qr' => ['x' => 10, 'y' => 10, 'size' => 30, 'visible' => 1]]])->assertOk();
    }

    public function test_manager_sees_only_own_location_and_no_admin_sections(): void
    {
        $mgr = PanelUser::where('email', 'manager@bistro.demo')->first();
        $this->actingAs($mgr, 'panel')->get($this->host('panel').'/')->assertOk();
        $this->actingAs($mgr, 'panel')->get($this->host('panel').'/raporty/shift-cash')->assertOk();
        $this->actingAs($mgr, 'panel')->get($this->host('panel').'/zasoby/szablony')->assertForbidden();
        $this->actingAs($mgr, 'panel')->get($this->host('panel').'/raporty/clearing-entities')->assertForbidden();
        $this->actingAs($mgr, 'panel')->get($this->host('panel').'/ustawienia')->assertForbidden();
    }

    public function test_operator_pages(): void
    {
        $op = PanelUser::where('email', 'operator@ovyly.pl')->first();
        $company = Company::where('slug', 'bistro')->first();
        foreach (['/operator', '/operator/sieci', '/operator/sieci/nowa', '/operator/sieci/'.$company->id, '/operator/cennik', '/operator/rozliczenia', '/operator/monitoring', '/operator/demo', '/operator/raporty'] as $p) {
            $this->actingAs($op, 'panel')->get($this->host('panel').$p)->assertOk();
        }
        foreach (ReportRegistry::all() as $class) {
            if ($class::audience() === 'superadmin') {
                $this->actingAs($op, 'panel')->get($this->host('panel').'/operator/raporty/'.$class::key())->assertOk();
                $this->actingAs($op, 'panel')->get($this->host('panel').'/operator/raporty/'.$class::key().'?format=pdf')->assertOk();
            }
        }
        $this->actingAs($op, 'panel')->post($this->host('panel').'/operator/rozliczenia', ['period' => now()->format('Y-m')])->assertRedirect();
        $this->assertDatabaseHas('billing_periods', ['company_id' => $company->id]);
        $this->actingAs($op, 'panel')->withSession([])->post($this->host('panel').'/operator/sieci/'.$company->id.'/wejdz')->assertRedirect('/');
        $this->actingAs($op, 'panel')->get($this->host('panel').'/operator')->assertOk();
        // company panel requires a chosen company for the operator
        $this->actingAs($op, 'panel')->withSession(['panel_company_id' => $company->id])->get($this->host('panel').'/vouchery')->assertOk();
    }

    public function test_scanner_pages(): void
    {
        $company = Company::where('slug', 'bistro')->first();
        $loc = $company->locations()->where('code', 'LOK-01')->first();
        $svc = app(DeviceService::class);
        $pair = $svc->createPairing(OperationContext::system($company), $loc, 'Test');
        $h = $this->host('skaner');
        $this->get($h.'/parowanie')->assertOk();
        $res = $this->post($h.'/parowanie', ['code' => $pair['code']])->assertRedirect('/pin');
        $cookie = collect($res->headers->getCookies())->firstWhere(fn ($c) => $c->getName() === config('ovyly.scanner.device_cookie'))->getValue();
        $this->withUnencryptedCookie(config('ovyly.scanner.device_cookie'), $cookie);
        $this->get($h.'/')->assertRedirect('/pin');
        $this->get($h.'/pin')->assertOk();
        $this->post($h.'/pin', ['pin' => '2580'])->assertRedirect('/');
        foreach (['/', '/skanuj', '/sprzedaz', '/blankiet', '/promo', '/historia', '/zmiana', '/zmiana?format=pdf', '/zmiana?format=xlsx'] as $p) {
            $this->get($h.$p)->assertOk();
        }
        $voucher = Voucher::where('company_id', $company->id)->whereIn('status', ['ACTIVE', 'PARTIALLY_USED'])->where('type', 'MONETARY')->first();
        $this->post($h.'/podglad', ['code' => $voucher->code])->assertOk()->assertSee('FISKALIZUJ CAŁY RACHUNEK');
        $this->post($h.'/podglad', ['code' => '600111222'])->assertOk()->assertSee('Nalicz');
        $r = $this->post($h.'/realizuj', ['code' => $voucher->code, 'amount' => '10,00', 'bill_total' => '25,00', 'pos_receipt_number' => 'A/777', 'idempotency_key' => 'smoke-1']);
        $r->assertRedirect();
        $this->get($r->headers->get('Location'))->assertOk()->assertSee('ZREALIZOWANO');
        $this->get($r->headers->get('Location').'/pdf')->assertOk();
    }

    public function test_tenant_shop_and_pwa_pages(): void
    {
        $company = Company::where('slug', 'bistro')->first();
        $h = $this->host('bistro');
        foreach (['/', '/manifest.webmanifest', '/sw.js', '/sklep', '/regulamin', '/lokale', '/logowanie', '/rezerwacje', '/konto'] as $p) {
            $this->get($h.$p)->assertOk();
        }
        $design = VoucherDesign::where('company_id', $company->id)->where('is_default', true)->first();
        $this->get($h.'/sklep/wzor/'.$design->id.'?amount=100')->assertOk();
        $voucher = Voucher::where('company_id', $company->id)->where('status', 'ACTIVE')->first();
        $this->get($h.'/v/'.$voucher->public_token)->assertOk()->assertSee($voucher->code);
        $this->get($h.'/v/'.$voucher->public_token.'/pdf')->assertOk();
        $user = User::where('phone', '+48600111222')->first();
        foreach (['/karta', '/nagrody', '/misje', '/konkursy', '/vouchery', '/zgody', '/konto'] as $p) {
            $this->actingAs($user, 'customer')->get($h.$p)->assertOk();
        }
        $this->actingAs($user, 'customer')->getJson($h.'/token?target=P')->assertOk()->assertJsonStructure(['token', 'expires_at', 'qr']);
        $this->get('http://panel.'.config('ovyly.root_domain').'/sklep')->assertNotFound(); // reserved hosts never serve tenant routes
        $this->get('http://nieistnieje.'.config('ovyly.root_domain').'/')->assertNotFound();
    }

    public function test_guest_app_bottom_bar_has_at_most_five_items_with_the_card_in_the_middle(): void
    {
        $user = User::where('phone', '+48600111222')->first();
        $html = $this->actingAs($user, 'customer')->get($this->host('bistro').'/nagrody')->assertOk()->getContent();
        preg_match('~<nav class="app-nav".*?</nav>~s', $html, $nav);
        preg_match_all('~<a href="([^"]+)"~', $nav[0], $links);
        $this->assertLessThanOrEqual(5, count($links[1]));
        $this->assertSame('/karta', $links[1][intdiv(count($links[1]), 2)]);
        $this->assertStringContainsString('aria-current="page"', $nav[0]); // the Nagrody tab is marked as current
    }
}
