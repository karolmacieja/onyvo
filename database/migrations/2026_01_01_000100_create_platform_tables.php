<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tenancy and monetization: plans, add-ons, companies (tenants), legal entities (NIP), locations, domains, billing.
 * Every amount is an integer in grosze.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->json('modules'); // module keys included (entitlements preset)
            $table->unsignedBigInteger('base_fee'); // monthly, net
            $table->unsignedBigInteger('per_user_fee')->default(0); // per active customer, monthly
            $table->json('user_tiers')->nullable(); // [{up_to: 500, fee: 0}, {up_to: null, fee: 10}] (grosze per user)
            $table->unsignedInteger('included_users')->default(0);
            $table->boolean('is_custom')->default(false); // "Własny pakiet" composer
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('module_prices', function (Blueprint $table) {
            $table->id();
            $table->string('module')->unique();
            $table->unsignedBigInteger('base_fee'); // price of the module in the custom composer
            $table->timestamps();
        });

        Schema::create('addons', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique(); // custom_domain | idpos_integration | oryvo_app | enterprise_app
            $table->string('name');
            $table->unsignedBigInteger('monthly_fee');
            $table->unsignedBigInteger('setup_fee')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique(); // public tenant id (X-Tenant-ID)
            $table->string('name');
            $table->string('slug')->unique(); // subdomain
            $table->string('industry', 30)->default('gastro');
            $table->string('status', 20)->default('ACTIVE'); // TRIAL | ACTIVE | SUSPENDED | CANCELLED
            $table->foreignId('plan_id')->nullable()->constrained();
            $table->json('entitled_modules'); // level 1 (SuperAdmin): what the company bought
            $table->json('disabled_features')->nullable(); // level 2 (company admin): switched off modules/submodules
            $table->json('pricing')->nullable(); // {base_fee?, per_user_fee?, discount_percent?}
            $table->json('branding')->nullable(); // colors, logo path, app name, short name
            $table->json('settings')->nullable(); // receipt regex, POS payment name, reply-to, sender name, loyalty rules...
            $table->boolean('in_oryvo_app')->default(true); // presence in the shared ORYVO App
            $table->string('contact_email')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('company_addons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('addon_id')->constrained();
            $table->unsignedBigInteger('monthly_fee')->nullable(); // override
            $table->timestamps();
            $table->unique(['company_id', 'addon_id']);
        });

        Schema::create('legal_entities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('nip', 20);
            $table->string('regon', 20)->nullable();
            $table->string('address')->nullable();
            $table->string('bank_account', 40)->nullable();
            $table->boolean('vat_payer')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'nip']);
        });

        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('legal_entity_id')->constrained();
            $table->string('name');
            $table->string('code', 20); // e.g. LOK-01
            $table->boolean('is_virtual')->default(false); // "Sklep Online / Centrala"
            $table->string('address')->nullable();
            $table->string('city')->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->string('google_place_id')->nullable();
            $table->string('google_review_url')->nullable();
            $table->string('manager_email')->nullable();
            $table->string('receipt_regex')->nullable(); // overrides company setting
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('hostname')->unique();
            $table->string('status', 20)->default('PENDING'); // PENDING | ACTIVE | ERROR | DISABLED
            $table->string('provider', 20)->default('directadmin'); // directadmin | cloudflare | manual
            $table->string('verification_token', 64);
            $table->timestamp('verified_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        Schema::create('billing_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('period', 7); // YYYY-MM
            $table->unsignedBigInteger('base_fee');
            $table->unsignedInteger('active_users');
            $table->unsignedBigInteger('users_fee');
            $table->unsignedBigInteger('addons_fee');
            $table->unsignedBigInteger('discount');
            $table->unsignedBigInteger('total');
            $table->json('breakdown');
            $table->string('status', 20)->default('ISSUED'); // ISSUED | PAID | OVERDUE | VOID
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'period']);
        });

        Schema::create('platform_costs', function (Blueprint $table) {
            $table->id();
            $table->string('period', 7)->unique();
            $table->unsignedBigInteger('marketing_spend')->default(0); // for CAC
            $table->unsignedBigInteger('sales_spend')->default(0);
            $table->timestamps();
        });

        Schema::create('demo_requests', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('phone')->nullable();
            $table->string('company')->nullable();
            $table->string('industry')->nullable();
            $table->unsignedInteger('locations_count')->nullable();
            $table->text('message')->nullable();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['demo_requests', 'platform_costs', 'billing_periods', 'domains', 'locations', 'legal_entities',
            'company_addons', 'companies', 'addons', 'module_prices', 'plans'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
