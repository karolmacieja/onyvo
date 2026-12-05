<?php

use App\Http\Controllers\Operator\OperatorController as Op;
use App\Http\Controllers\Panel;
use Illuminate\Support\Facades\Route;

// panel.{root}: SuperAdmin operator panel + OVYLY Business (company admins and location managers).

Route::get('/logowanie', [Panel\AuthController::class, 'form'])->name('login');
Route::post('/logowanie', [Panel\AuthController::class, 'login'])->middleware('throttle:panel-login');
Route::post('/wyloguj', [Panel\AuthController::class, 'logout']);
Route::get('/nie-pamietam-hasla', [Panel\AuthController::class, 'forgotForm']);
Route::post('/nie-pamietam-hasla', [Panel\AuthController::class, 'forgot'])->middleware('throttle:public-forms');
Route::get('/reset-hasla/{token}', [Panel\AuthController::class, 'resetForm']);
Route::post('/reset-hasla', [Panel\AuthController::class, 'reset']);

Route::middleware('panel.auth')->group(function () {
    // --- Operator (SuperAdmin) ---
    Route::middleware('panel.role:SUPERADMIN')->prefix('operator')->group(function () {
        Route::get('/', [Op::class, 'dashboard']);
        Route::get('/sieci', [Op::class, 'companies']);
        Route::get('/sieci/nowa', [Op::class, 'createCompany']);
        Route::post('/sieci', [Op::class, 'storeCompany']);
        Route::get('/sieci/{id}', [Op::class, 'editCompany'])->whereNumber('id');
        Route::post('/sieci/{id}', [Op::class, 'updateCompany'])->whereNumber('id');
        Route::post('/sieci/{id}/wejdz', [Op::class, 'enter'])->whereNumber('id');
        Route::post('/wyjdz', [Op::class, 'leave']);
        Route::get('/cennik', [Op::class, 'pricing']);
        Route::post('/cennik/pakiet', [Op::class, 'savePlan']);
        Route::post('/cennik/moduly', [Op::class, 'saveModulePrices']);
        Route::post('/cennik/dodatek', [Op::class, 'saveAddon']);
        Route::post('/cennik/koszty', [Op::class, 'saveCosts']);
        Route::get('/rozliczenia', [Op::class, 'billing']);
        Route::post('/rozliczenia', [Op::class, 'generateBilling']);
        Route::post('/rozliczenia/{id}/oplacone', [Op::class, 'markPaid']);
        Route::get('/monitoring', [Op::class, 'monitoring']);
        Route::get('/demo', [Op::class, 'demos']);
        Route::post('/demo/{id}', [Op::class, 'handleDemo']);
        Route::get('/raporty', [Panel\ReportController::class, 'index']);
        Route::get('/raporty/{key}', [Panel\ReportController::class, 'show']);
        Route::post('/raporty/{key}/wysylka', [Panel\ReportController::class, 'subscribe']);
        Route::post('/raporty/wysylki/{id}/usun', [Panel\ReportController::class, 'unsubscribe'])->whereNumber('id');
    });

    // --- OVYLY Business (company context) ---
    Route::middleware('panel.company')->group(function () {
        Route::get('/', Panel\DashboardController::class);

        Route::middleware('feature:vouchers')->group(function () {
            Route::get('/vouchery', [Panel\VoucherController::class, 'index']);
            Route::get('/vouchery/{id}', [Panel\VoucherController::class, 'show'])->whereNumber('id');
            Route::get('/vouchery/{id}/pdf', [Panel\VoucherController::class, 'pdf'])->whereNumber('id');
            Route::post('/vouchery/{id}/wyslij-ponownie', [Panel\VoucherController::class, 'resend'])->whereNumber('id');
            Route::post('/vouchery/{id}/zwrot', [Panel\VoucherController::class, 'refund'])->whereNumber('id');
            Route::post('/vouchery/{id}/anuluj-blankiet', [Panel\VoucherController::class, 'cancelBlank'])->whereNumber('id');
            Route::post('/vouchery/{id}/przypisz', [Panel\VoucherController::class, 'assignOwner'])->whereNumber('id');
            Route::get('/promo', [Panel\VoucherController::class, 'promoForm'])->middleware('feature:vouchers.promo');
            Route::post('/promo', [Panel\VoucherController::class, 'issuePromo'])->middleware('feature:vouchers.promo');
            Route::get('/dokumenty', [Panel\SalesController::class, 'documents']);
            Route::get('/dokumenty/{id}/pdf', [Panel\VoucherController::class, 'documentPdf'])->whereNumber('id');
            Route::get('/zamowienia', [Panel\SalesController::class, 'orders'])->middleware('feature:vouchers.online');
            Route::get('/zamowienia/{id}', [Panel\SalesController::class, 'order'])->whereNumber('id');
            Route::get('/clearing', [Panel\SalesController::class, 'clearing']);
            Route::post('/clearing/noty', [Panel\SalesController::class, 'issueNotes']);
            Route::get('/wzory', [Panel\DesignController::class, 'index']);
            Route::get('/wzory/nowy', [Panel\DesignController::class, 'edit']);
            Route::post('/wzory/nowy', [Panel\DesignController::class, 'save']);
            Route::post('/wzory/podglad', [Panel\DesignController::class, 'preview']);
            Route::post('/wzory/czcionki', [Panel\DesignController::class, 'uploadFont']);
            Route::get('/wzory/{id}', [Panel\DesignController::class, 'edit'])->whereNumber('id');
            Route::post('/wzory/{id}', [Panel\DesignController::class, 'save'])->whereNumber('id');
            Route::get('/wzory/{id}/pdf', [Panel\DesignController::class, 'previewPdf'])->whereNumber('id');
            Route::post('/wzory/{id}/usun', [Panel\DesignController::class, 'destroy'])->whereNumber('id');
            Route::middleware('feature:vouchers.paper')->group(function () {
                Route::get('/serie', [Panel\PaperController::class, 'series']);
                Route::post('/serie', [Panel\PaperController::class, 'generate']);
                Route::get('/serie/{id}/csv', [Panel\PaperController::class, 'exportCsv'])->whereNumber('id');
                Route::get('/serie/{id}/druk', [Panel\PaperController::class, 'printSheet'])->whereNumber('id');
            });
            Route::middleware('feature:vouchers.legacy')->group(function () {
                Route::get('/import', [Panel\PaperController::class, 'imports']);
                Route::post('/import', [Panel\PaperController::class, 'upload']);
                Route::get('/import/wzor/{mode}', [Panel\PaperController::class, 'sample'])->whereIn('mode', ['IN_CIRCULATION', 'BLANK_POOL']);
                Route::get('/import/{id}', [Panel\PaperController::class, 'batch'])->whereNumber('id');
                Route::post('/import/{id}/zatwierdz', [Panel\PaperController::class, 'commit'])->whereNumber('id');
                Route::post('/import/{id}/cofnij', [Panel\PaperController::class, 'rollback'])->whereNumber('id');
            });
        });

        Route::get('/klienci', [Panel\CustomerController::class, 'index']);
        Route::get('/klienci/{id}', [Panel\CustomerController::class, 'show'])->whereNumber('id');
        Route::post('/klienci/{id}', [Panel\CustomerController::class, 'update'])->whereNumber('id');
        Route::middleware('feature:rewards')->group(function () {
            Route::post('/klienci/przyznaj', [Panel\CustomerController::class, 'award'])->middleware('feature:rewards.manual');
            Route::get('/lojalnosc', [Panel\CustomerController::class, 'rules']);
            Route::post('/lojalnosc', [Panel\CustomerController::class, 'saveRules']);
            Route::middleware('feature:rewards.contests')->group(function () {
                Route::get('/konkursy', [Panel\CustomerController::class, 'contests']);
                Route::post('/konkursy', [Panel\CustomerController::class, 'storeContest']);
                Route::get('/konkursy/{id}', [Panel\CustomerController::class, 'contest'])->whereNumber('id');
                Route::post('/konkursy/{id}/rozstrzygnij', [Panel\CustomerController::class, 'resolveContest'])->whereNumber('id');
            });
            Route::middleware('feature:rewards.cards')->group(function () {
                Route::get('/karty', [Panel\CustomerController::class, 'cards']);
                Route::post('/karty', [Panel\CustomerController::class, 'generateCards']);
                Route::get('/karty/csv', [Panel\CustomerController::class, 'exportCards']);
                Route::post('/karty/{id}/blokada', [Panel\CustomerController::class, 'blockCard'])->whereNumber('id');
            });
        });

        Route::middleware('feature:reviews')->group(function () {
            Route::get('/opinie', [Panel\EngagementController::class, 'reviews']);
            Route::post('/opinie', [Panel\EngagementController::class, 'saveReviewSettings']);
            Route::post('/opinie/wiadomosci/{id}', [Panel\EngagementController::class, 'markFeedbackRead'])->whereNumber('id');
        });
        Route::middleware('feature:bookings')->group(function () {
            Route::get('/rezerwacje', [Panel\EngagementController::class, 'bookings']);
            Route::post('/rezerwacje', [Panel\EngagementController::class, 'storeBooking']);
            Route::post('/rezerwacje/ustawienia', [Panel\EngagementController::class, 'saveBookingSettings']);
            Route::post('/rezerwacje/{id}/status', [Panel\EngagementController::class, 'bookingStatus'])->whereNumber('id');
        });
        Route::middleware('feature:marketing')->group(function () {
            Route::get('/kampanie', [Panel\EngagementController::class, 'campaigns']);
            Route::post('/kampanie', [Panel\EngagementController::class, 'storeCampaign']);
            Route::post('/kampanie/{id}/wyslij', [Panel\EngagementController::class, 'sendCampaign'])->whereNumber('id');
            Route::get('/automatyzacje', [Panel\EngagementController::class, 'automations']);
            Route::post('/automatyzacje/{kind}', [Panel\EngagementController::class, 'saveAutomation'])->whereIn('kind', ['WELCOME', 'BIRTHDAY', 'REACTIVATION']);
            Route::post('/automatyzacje/{kind}/podglad', [Panel\EngagementController::class, 'previewAutomation'])->whereIn('kind', ['WELCOME', 'BIRTHDAY', 'REACTIVATION']);
        });

        Route::get('/personel', [Panel\StructureController::class, 'staff']);
        Route::post('/personel', [Panel\StructureController::class, 'storeStaff']);
        Route::post('/personel/{id}/pin', [Panel\StructureController::class, 'setPin'])->whereNumber('id');
        Route::post('/personel/{id}/blokada', [Panel\StructureController::class, 'toggleStaff'])->whereNumber('id');
        Route::post('/personel/przypisanie/{id}', [Panel\StructureController::class, 'toggleAssignment'])->whereNumber('id');
        Route::middleware('feature:staff')->group(function () {
            Route::get('/pracownicy', [Panel\EmployeeController::class, 'index']);
            Route::post('/pracownicy', [Panel\EmployeeController::class, 'store']);
            Route::get('/pracownicy/grafik', [Panel\EmployeeController::class, 'schedule']);
            Route::post('/pracownicy/grafik', [Panel\EmployeeController::class, 'saveSchedule']);
            Route::get('/pracownicy/{id}', [Panel\EmployeeController::class, 'show'])->whereNumber('id');
            Route::post('/pracownicy/{id}/grupa', [Panel\EmployeeController::class, 'assignGroup'])->whereNumber('id');
            Route::post('/pracownicy/{id}/karta', [Panel\EmployeeController::class, 'issueCard'])->whereNumber('id');
            Route::post('/pracownicy/{id}/karta/uniewaznij', [Panel\EmployeeController::class, 'revokeCard'])->whereNumber('id');
            Route::post('/pracownicy/swiadczenia/{id}/storno', [Panel\EmployeeController::class, 'voidBenefit'])->whereNumber('id');
        });
        Route::get('/urzadzenia', [Panel\StructureController::class, 'devices']);
        Route::post('/urzadzenia', [Panel\StructureController::class, 'createPairing']);
        Route::post('/urzadzenia/{id}/odepnij', [Panel\StructureController::class, 'revoke'])->whereNumber('id');

        Route::get('/zasoby/{key}', [Panel\CrudController::class, 'index']);
        Route::get('/zasoby/{key}/nowy', [Panel\CrudController::class, 'create']);
        Route::post('/zasoby/{key}', [Panel\CrudController::class, 'store']);
        Route::get('/zasoby/{key}/{id}', [Panel\CrudController::class, 'edit'])->whereNumber('id');
        Route::post('/zasoby/{key}/{id}', [Panel\CrudController::class, 'update'])->whereNumber('id');
        Route::post('/zasoby/{key}/{id}/usun', [Panel\CrudController::class, 'destroy'])->whereNumber('id');

        Route::get('/ustawienia', [Panel\SettingsController::class, 'settings']);
        Route::post('/ustawienia', [Panel\SettingsController::class, 'save']);
        Route::get('/moduly', [Panel\SettingsController::class, 'modules']);
        Route::post('/moduly', [Panel\SettingsController::class, 'toggleModule']);
        Route::get('/bramki', [Panel\SettingsController::class, 'gateways'])->middleware('feature:payments');
        Route::post('/bramki', [Panel\SettingsController::class, 'storeGateway'])->middleware('feature:payments');
        Route::get('/domeny', [Panel\SettingsController::class, 'domains']);
        Route::post('/domeny', [Panel\SettingsController::class, 'storeDomain']);
        Route::post('/domeny/{id}/sprawdz', [Panel\SettingsController::class, 'verifyDomain'])->whereNumber('id');
        Route::post('/domeny/{id}/usun', [Panel\SettingsController::class, 'deleteDomain'])->whereNumber('id');
        Route::get('/integracje', [Panel\SettingsController::class, 'integrations'])->middleware('feature:integrations');
        Route::post('/integracje', [Panel\SettingsController::class, 'storeIntegration'])->middleware('feature:integrations');
        Route::get('/uzytkownicy', [Panel\SettingsController::class, 'users']);
        Route::post('/uzytkownicy', [Panel\SettingsController::class, 'storeUser']);
        Route::post('/uzytkownicy/{id}', [Panel\SettingsController::class, 'updateUser'])->whereNumber('id');
        Route::get('/abonament', [Panel\SettingsController::class, 'billing']);
        Route::get('/audyt', [Panel\SettingsController::class, 'audit']);

        Route::get('/raporty', [Panel\ReportController::class, 'index']);
        Route::get('/raporty/{key}', [Panel\ReportController::class, 'show']);
        Route::post('/raporty/{key}/wysylka', [Panel\ReportController::class, 'subscribe']);
        Route::post('/raporty/wysylki/{id}/usun', [Panel\ReportController::class, 'unsubscribe'])->whereNumber('id');
    });
});
