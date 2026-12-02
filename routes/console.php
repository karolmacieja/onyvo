<?php

use App\Models\PanelUser;
use App\Reports\ReportMailer;
use App\Services\Billing\PricingCalculator;
use App\Services\Bookings\BookingNotifier;
use App\Services\Loyalty\DynamicToken;
use App\Services\Marketing\AutomationService;
use App\Services\Marketing\CampaignService;
use App\Services\Reviews\PlacesProvider;
use App\Services\Reviews\ReviewService;
use App\Services\Vouchers\VoucherDeliveries;
use App\Services\Vouchers\VoucherLifecycle;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Minishlink\WebPush\VAPID;

/*
 * Background jobs. On SeoHost / DirectAdmin add ONE cron job:  * * * * * php /path/artisan schedule:run
 */

Artisan::command('oryvo:expire-vouchers', function (VoucherLifecycle $lifecycle) {
    $this->info('Expired: '.$lifecycle->expireDue());
})->purpose('EXPIRE vouchers past their validity (breakage)');

Artisan::command('oryvo:send-deliveries', function (VoucherDeliveries $d) {
    $this->info('Deliveries: '.$d->sendDue());
})->purpose('Send scheduled voucher e-mails / SMS (gift date)');

Artisan::command('oryvo:review-invitations', function (ReviewService $r) {
    $this->info('Invitations: '.$r->sendDue());
})->purpose('Send Google review invitations after visits');

Artisan::command('oryvo:sync-ratings', function (ReviewService $r, PlacesProvider $p) {
    $this->info('Locations synced: '.$r->syncRatings($p));
})->purpose('Sync Google rating and review count per location');

Artisan::command('oryvo:campaigns', function (CampaignService $c) {
    $this->info('Campaigns sent: '.$c->sendDue());
})->purpose('Send scheduled marketing campaigns');

Artisan::command('oryvo:billing {period?}', function (PricingCalculator $p, ?string $period = null) {
    $period ??= now()->subMonth()->format('Y-m');
    $this->info("Billing {$period}: ".$p->generatePeriod($period).' companies');
})->purpose('Generate monthly subscription charges (base fee + users + add-ons)');

Artisan::command('oryvo:booking-reminders', function (BookingNotifier $n) {
    $this->info('Reminders: '.$n->sendReminders());
})->purpose('Send booking reminders before visits');

Artisan::command('oryvo:automations', function (AutomationService $a) {
    $this->info('Automation runs: '.$a->runDue());
})->purpose('Run marketing automations (welcome, birthday, reactivation)');

Artisan::command('oryvo:report-emails', function (ReportMailer $m) {
    $this->info('Reports sent: '.$m->sendDue());
})->purpose('Send recurring report e-mails (daily / weekly / monthly)');

Artisan::command('oryvo:purge-tokens', function () {
    $this->info('Purged: '.DynamicToken::purgeExpired());
})->purpose('Remove used dynamic QR tokens past expiry');

Artisan::command('oryvo:superadmin {email} {name} {--password=}', function (string $email, string $name) {
    $password = $this->option('password') ?: $this->secret('Hasło (min. 10 znaków)');
    if (strlen((string) $password) < 10) {
        $this->error('Hasło musi mieć co najmniej 10 znaków.');

        return 1;
    }
    PanelUser::updateOrCreate(['email' => strtolower($email)], ['name' => $name, 'password' => $password, 'role' => PanelUser::SUPERADMIN, 'company_id' => null]);
    $this->info('Operator (SuperAdmin) zapisany: '.$email);
})->purpose('Create or update the platform operator account');

Artisan::command('oryvo:vapid', function () {
    $keys = VAPID::createVapidKeys();
    $this->line('VAPID_PUBLIC_KEY='.$keys['publicKey']);
    $this->line('VAPID_PRIVATE_KEY='.$keys['privateKey']);
})->purpose('Generate Web Push VAPID keys for .env');

Schedule::command('oryvo:send-deliveries')->everyMinute()->withoutOverlapping();
Schedule::command('oryvo:campaigns')->everyMinute()->withoutOverlapping();
Schedule::command('oryvo:review-invitations')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('oryvo:expire-vouchers')->dailyAt('00:05')->withoutOverlapping();
Schedule::command('oryvo:sync-ratings')->dailyAt('04:10');
Schedule::command('oryvo:purge-tokens')->hourly();
Schedule::command('oryvo:report-emails')->dailyAt('06:20')->withoutOverlapping();
Schedule::command('oryvo:automations')->dailyAt('10:15')->withoutOverlapping();
Schedule::command('oryvo:booking-reminders')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('oryvo:billing')->monthlyOn(1, '03:00');
Schedule::command('queue:work --stop-when-empty --max-time=50')->everyMinute()->withoutOverlapping();
