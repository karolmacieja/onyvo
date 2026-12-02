<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Models\Addon;
use App\Models\DemoRequest;
use App\Models\ModulePrice;
use App\Models\Plan;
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

    public function privacy()
    {
        return view('marketing.privacy');
    }

    public function terms()
    {
        return view('marketing.terms');
    }
}
