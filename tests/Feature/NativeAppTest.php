<?php

namespace Tests\Feature;

use App\Models\NativePushToken;
use App\Models\OtpCode;
use App\Models\User;
use App\Services\Notifications\PushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\Support\Fixtures;
use Tests\TestCase;

/** Stage 4A (shared ORYVO App) and 4B (dedicated white-label apps). */
class NativeAppTest extends TestCase
{
    use Fixtures;
    use RefreshDatabase;

    private function api(string $p): string
    {
        return 'http://api.'.config('oryvo.root_domain').'/v1'.$p;
    }

    private function token(string $phone): string
    {
        $this->postJson($this->api('/auth/otp'), ['identifier' => $phone]);
        OtpCode::latest('id')->first()->update(['code_hash' => Hash::make('111111')]);

        return $this->postJson($this->api('/auth/verify'), ['identifier' => $phone, 'code' => '111111'])->json('token');
    }

    public function test_discover_lists_only_companies_present_in_shared_app(): void
    {
        $this->makeTenant('bistro');
        $this->makeTenant('ukryta');
        $this->company->update(['in_oryvo_app' => false]);
        $list = $this->getJson($this->api('/discover'))->assertOk()->json();
        $this->assertSame(['bistro'], array_column($list, 'slug'));
        $this->getJson($this->api('/companies/bistro'))->assertOk()->assertJsonStructure(['tenant_id', 'locations', 'rewards', 'colors']);
    }

    public function test_join_from_catalog_and_history(): void
    {
        $this->makeTenant();
        $h = ['Authorization' => 'Bearer '.$this->token('600222333'), 'X-Tenant-ID' => $this->company->uuid];
        $this->postJson($this->api('/me/memberships'), ['consent_terms' => true, 'push' => true], $h)->assertCreated();
        $m = User::where('phone', '+48600222333')->first()->membershipFor($this->company);
        $this->assertTrue($m->consent_marketing_push);
        $this->getJson($this->api('/me/history'), $h)->assertOk()->assertJsonPath('0.type', 'MEMBERSHIP_JOINED');
    }

    public function test_native_push_routing_shared_vs_white_label(): void
    {
        $this->makeTenant('bistro');
        $bistro = $this->company;
        $this->makeTenant('kawa');
        $kawa = $this->company;
        $kawa->update(['in_oryvo_app' => false]);
        $t = $this->token('600222444');
        $auth = ['Authorization' => 'Bearer '.$t];
        $this->postJson($this->api('/me/push-tokens'), ['token' => 'bad', 'platform' => 'ios'], $auth)->assertStatus(422);
        $this->postJson($this->api('/me/push-tokens'), ['token' => 'ExponentPushToken[shared]', 'platform' => 'ios'], $auth)->assertCreated();
        $this->postJson($this->api('/me/push-tokens'), ['token' => 'ExponentPushToken[kawa]', 'platform' => 'android', 'tenant_id' => $kawa->uuid], $auth)->assertCreated();
        $user = User::where('phone', '+48600222444')->first();
        $push = app(PushService::class);
        $this->assertSame(['ExponentPushToken[shared]'], $push->nativeTokens($user->id, $bistro)->pluck('token')->all());
        $this->assertSame(['ExponentPushToken[kawa]'], $push->nativeTokens($user->id, $kawa)->pluck('token')->all(), 'company outside the shared app reaches only its own app');

        Http::fake(['exp.host/*' => Http::sequence()->push(['data' => [['status' => 'ok']]])
            ->push(['data' => [['status' => 'error', 'message' => 'gone', 'details' => ['error' => 'DeviceNotRegistered']]]])]);
        $this->assertSame(1, $push->send($user->id, $bistro, 'Hej', 'Nowa nagroda', 'https://x', 'test'));
        Http::assertSent(fn ($r) => $r[0]['to'] === 'ExponentPushToken[shared]' && $r[0]['data']['tenant_id'] === $bistro->uuid);

        $push->send($user->id, $kawa, 'Hej', 'x', 'https://x', 'test');
        $this->assertFalse(NativePushToken::where('token', 'ExponentPushToken[kawa]')->exists(), 'dead tokens are removed');

        $this->postJson($this->api('/me/logout'), ['token' => 'ExponentPushToken[shared]'], $auth)->assertOk();
        $this->assertSame(0, NativePushToken::count());
    }

    public function test_venue_qr_landing_and_app_links(): void
    {
        $this->makeTenant();
        config(['oryvo.app.ios_app_id' => 'TEAM.pl.oryvo.app', 'oryvo.app.android_sha256' => 'AA:BB']);
        $root = 'http://'.config('oryvo.root_domain');
        $this->get($root.'/c/bistro?l='.$this->loc1->id)->assertOk()->assertSee('oryvo://c/bistro?l='.$this->loc1->id, false);
        $this->get($root.'/c/nieznana')->assertNotFound();
        $this->getJson($root.'/.well-known/apple-app-site-association')->assertJsonPath('applinks.details.0.appIDs.0', 'TEAM.pl.oryvo.app');
        $this->getJson($root.'/.well-known/assetlinks.json')->assertJsonPath('0.target.package_name', 'pl.oryvo.app');
        $this->getJson($this->api('/config'), ['X-Tenant-ID' => $this->company->uuid])->assertJsonStructure(['apps' => ['oryvo_app', 'dedicated']]);
    }
}
