<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\BusinessSetting;
use App\Models\ClubPointDetail;
use App\Models\ClubPoint;
use App\Models\Product;
use App\Models\User;
use App\Models\Wallet;
use App\Models\Order;
use Artisan;
use Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ClubPointController extends Controller
{
    public function __construct() {
        $this->middleware(function ($request, $next) {
            if (!addon_is_activated('club_point') || !Schema::hasTable('club_points')) {
                abort(404);
            }
            return $next($request);
        });

        // Staff Permission Check
        $this->middleware(['permission:club_point_configurations'])->only('configure_index');
        $this->middleware(['permission:set_club_points'])->only('set_point');
        $this->middleware(['permission:view_users_club_points'])->only('index');
    }

    public function configure_index()
    {
        return view('club_points.config');
    }

    public function index()
    {
        $club_points = ClubPoint::latest()->paginate(15);
        return view('club_points.index', compact('club_points'));
    }

    public function userpoint_index()
    {
        $club_points = ClubPoint::where('user_id', Auth::user()->id)->latest()->paginate(15);
        return view('club_points.frontend.index', compact('club_points'));
    }

    public function set_point()
    {
        $products = Product::latest()->paginate(15);
        return view('club_points.set_point', compact('products'));
    }

    public function set_products_point(Request $request)
    {
        $products = Product::whereBetween('unit_price', [$request->min_price, $request->max_price])->get();
        foreach ($products as $product) {
            $product->earn_point = $request->point;
            $product->save();
        }
        flash(translate('Point has been inserted successfully for ').count($products).translate(' products'))->success();
        return redirect()->route('set_product_points');
    }

    public function set_all_products_point(Request $request)
    {
        $products = Product::all();
        foreach ($products as $product) {;
            $product->earn_point = $product->unit_price * $request->point;
            $product->save();
        }
        flash(translate('Point has been inserted successfully for ').count($products).translate(' products'))->success();
        return redirect()->route('set_product_points');
    }

    public function set_point_edit($id)
    {
        $product = Product::findOrFail(decrypt($id));
        return view('club_points.product_point_edit', compact('product'));
    }

    public function update_product_point(Request $request, $id)
    {
        $product = Product::findOrFail($id);
        $product->earn_point = $request->point;
        $product->save();
        flash(translate('Point has been updated successfully'))->success();
        return redirect()->route('set_product_points');
    }

    public function convert_rate_store(Request $request)
    {
        \App\Utility\SettingPermissions::authorize([$request->type]);
        $club_point_convert_rate = BusinessSetting::where('type', $request->type)->first();
        if ($club_point_convert_rate != null) {
            $club_point_convert_rate->value = $request->value;
        }
        else {
            $club_point_convert_rate = new BusinessSetting;
            $club_point_convert_rate->type = $request->type;
            $club_point_convert_rate->value = $request->value;
        }
        $club_point_convert_rate->save();
        
        Artisan::call('cache:clear');
        
        flash(translate('Point convert rate has been updated successfully'))->success();
        return redirect()->route('club_points.configs');
    }

    public function processClubPoints(Order $order)
    {
        $order->loadMissing('orderDetails');
        $club_point = new ClubPoint;
        $club_point->user_id = $order->user_id;
        $club_point->points = 0;
        foreach ($order->orderDetails as $orderDetail) {
            $total_pts = ($orderDetail->earn_point) * $orderDetail->quantity;
            $club_point->points += $total_pts;
        }
        if ($club_point->points > 0) {
            $club_point->order_id = $order->id;
            $club_point->convert_status = 0;
            $club_point->save();

            $now = now();
            $detailRows = [];
            foreach ($order->orderDetails as $orderDetail) {
                $detailRows[] = [
                    'club_point_id' => $club_point->id,
                    'product_id' => $orderDetail->product_id,
                    'point' => ($orderDetail->earn_point) * $orderDetail->quantity,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            if (!empty($detailRows)) {
                ClubPointDetail::insert($detailRows);
            }
        }
    }

    public function club_point_detail($id)
    {
        $club_point_details = ClubPointDetail::where('club_point_id', decrypt($id))->paginate(12);
        return view('club_points.club_point_details', compact('club_point_details'));
    }

    public function convert_point_into_wallet(Request $request)
    {
        $userId = (int) Auth::id();
        $converted = DB::transaction(function () use ($request, $userId) {
            $club_point = ClubPoint::with('club_point_details')
                ->where('id', $request->el)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $club_point->user_id !== $userId) {
                abort(403, 'Unauthorized action.');
            }

            if ((int) $club_point->convert_status !== 0) {
                return false;
            }

            $convertRate = (float) get_setting('club_point_convert_rate');
            $amount = 0;
            foreach ($club_point->club_point_details as $club_point_detail) {
                if ($club_point_detail->refunded == 0) {
                    $club_point_detail->converted_amount = $convertRate > 0 ? floatval($club_point_detail->point / $convertRate) : 0;
                    $club_point_detail->save();
                    $amount += $club_point_detail->converted_amount;
                }
            }

            $wallet = new Wallet;
            $wallet->user_id = $userId;
            $wallet->amount = $amount;
            $wallet->payment_method = 'Club Point Convert';
            $wallet->payment_details = 'Club Point Convert';
            $wallet->save();

            User::where('id', $userId)->increment('balance', $amount);

            $club_point->convert_status = 1;
            return $club_point->save();
        }, 3);

        return $converted ? 1 : 0;
    }
}
