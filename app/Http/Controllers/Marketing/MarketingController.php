<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Models\Addon;
use App\Models\Company;
use App\Models\DemoRequest;
use App\Models\ModulePrice;
use App\Models\Plan;
use App\Support\Hosts;
use Illuminate\Http\Request;

class MarketingController extends Controller
{
    public function home()
    {
        return view('marketing.home', ['plans' => Plan::where('active', true)->orderBy('position')->get()]);
    }

    public function pricing()
    {
        return view('marketing.pricing', ['plans' => Plan::where('active', true)->orderBy('position')->get(), 'modules' => ModulePrice::pluck('base_fee', 'module'), 'addons' => Addon::where('active', true)->get()]);
    }

    public function demoForm()
    {
        return view('marketing.demo');
    }

    public function demo(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email'], 'phone' => ['nullable', 'string', 'max:30'],
            'company' => ['nullable', 'string', 'max:160'], 'industry' => ['nullable', 'string', 'max:30'], 'locations_count' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'message' => ['nullable', 'string', 'max:3000'], 'consent' => ['accepted'], 'website' => ['prohibited']]);
        unset($data['consent'], $data['website']);
        DemoRequest::create($data);

        return redirect('/demo')->with('ok', 'Dziękujemy! Odezwiemy się w ciągu jednego dnia roboczego.');
    }

    public function appLink(Request $request, string $slug)
    {
        $company = Company::where('slug', $slug)->whereIn('status', ['ACTIVE', 'TRIAL'])->firstOrFail();
        $location = $request->integer('l') ?: null;
        $scheme = config('ovyly.app.scheme');

        return view('marketing.app-link', [
            'company' => $company,
            'deepLink' => $scheme.'://c/'.$company->slug.($location ? '?l='.$location : ''),
            'pwa' => Hosts::url(Hosts::tenant($company->slug), $location ? '/?l='.$location : '/'),
            'stores' => $company->in_ovyly_app ? ['ios' => config('ovyly.app.app_store_url'), 'android' => config('ovyly.app.play_store_url')] : [],
            'dedicated' => ['ios' => $company->setting('enterprise_app.app_store_url'), 'android' => $company->setting('enterprise_app.play_url')],
        ]);
    }

    public function appleAssociation()
    {
        $appId = config('ovyly.app.ios_app_id');

        return response()->json(['applinks' => ['apps' => [], 'details' => $appId ? [['appIDs' => [$appId], 'components' => [['/' => '/c/*']]]] : []]]);
    }

    public function assetLinks()
    {
        $sha = config('ovyly.app.android_sha256');

        return response()->json($sha ? [['relation' => ['delegate_permission/common.handle_all_urls'],
            'target' => ['namespace' => 'android_app', 'package_name' => config('ovyly.app.android_package'), 'sha256_cert_fingerprints' => [$sha]]]] : []);
    }

    public function privacy()
    {
        return view('marketing.privacy');
    }

    public function terms()
    {
        return view('marketing.terms');
    }
}
