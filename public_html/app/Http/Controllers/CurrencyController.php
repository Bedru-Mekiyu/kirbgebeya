<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use App\Models\Currency;

class CurrencyController extends Controller
{
    public function __construct() {
        // Staff Permission Check
        $this->middleware(['permission:currency_setup'])->only('currency','create','edit');
    }

    public function changeCurrency(Request $request)
    {
        $currencyCode = $request->input('currency_code');
        $currency = is_string($currencyCode) && $currencyCode !== ''
            ? Currency::where('code', $currencyCode)->where('status', 1)->first()
            : null;
        if (!$currency) {
            abort(404);
        }

        $isoCode = currency_iso_code($currency->code);
        $request->session()->put('currency_code', $currency->code);
        $request->session()->put('currency_symbol', $isoCode);
        $request->session()->put('currency_exchange_rate', $currency->exchange_rate);
        flash(translate('Currency changed to ') . $isoCode)->success();
    }

    public function currency(Request $request)
    {
        $sort_search =null;
        $currencies = Currency::orderBy('created_at', 'desc');
        if ($request->has('search')){
            $sort_search = $request->search;
            $currencies = $currencies->where('name', 'like', '%'.$sort_search.'%');
        }
        $currencies = $currencies->paginate(10);

        $active_currencies = Currency::where('status', 1)->get();
        return view('backend.setup_configurations.currencies.index', compact('currencies', 'active_currencies','sort_search'));
    }

    private function clearCurrencyCache(): void
    {
        Cache::forget('active_currencies_by_code_v1');
        Cache::forget('all_currencies_by_code_v1');
        Cache::forget('active_currencies_v1');
        Cache::forget('system_default_currency');
        if (app()->bound('kirb_default_currency')) {
            app()->forgetInstance('kirb_default_currency');
        }
        if (app()->bound('kirb_currencies_by_code')) {
            app()->forgetInstance('kirb_currencies_by_code');
        }
    }

    public function updateYourCurrency(Request $request)
    {
        if (!in_array(auth()->user()->user_type, ['admin', 'staff'])) {
            abort(403, 'Unauthorized action.');
        }
        $currency = Currency::findOrFail($request->id);
        $currency->name = $request->name;
        $currency->symbol = $request->symbol;
        $currency->code = $request->code;
        $currency->exchange_rate = $request->exchange_rate;
        $currency->status = $currency->status;
        if($currency->save()){
            $this->clearCurrencyCache();
            flash(translate('Currency updated successfully'))->success();
            return redirect()->route('currency.index');
        }
        else {
            flash(translate('Something went wrong'))->error();
            return redirect()->route('currency.index');
        }
    }

    public function create()
    {
        return view('backend.setup_configurations.currencies.create');
    }

    public function edit(Request $request)
    {
        $currency = Currency::findOrFail($request->id);
        return view('backend.setup_configurations.currencies.edit', compact('currency'));
    }

    public function store(Request $request)
    {
        if (!in_array(auth()->user()->user_type, ['admin', 'staff'])) {
            abort(403, 'Unauthorized action.');
        }
        $currency = new Currency;
        $currency->name = $request->name;
        $currency->symbol = $request->symbol;
        $currency->code = $request->code;
        $currency->exchange_rate = $request->exchange_rate;
        $currency->status = '0';
        if($currency->save()){
            $this->clearCurrencyCache();
            flash(translate('Currency updated successfully'))->success();
            return redirect()->route('currency.index');
        }
        else {
            flash(translate('Something went wrong'))->error();
            return redirect()->route('currency.index');
        }
    }

    public function update_status(Request $request)
    {
        if (!in_array(auth()->user()->user_type, ['admin', 'staff'])) {
            abort(403, 'Unauthorized action.');
        }
        $currency = Currency::findOrFail($request->id);
        if($request->status == 0){
            if (get_setting('system_default_currency') == $currency->id) {
                return 0;
            }
        }
        $currency->status = $request->status;
        $currency->save();
        $this->clearCurrencyCache();
        return 1;
    }
}
