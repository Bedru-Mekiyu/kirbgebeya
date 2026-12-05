<?php

namespace App\Http\Controllers\Api\V2;

use App\Models\ClubPoint;
use App\Http\Resources\V2\ClubpointCollection;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ClubpointController extends Controller
{

    public function get_list()
    {
        if (!addon_is_activated('club_point') || !Schema::hasTable('club_points')) {
            return response()->json([
                'success' => false,
                'data' => [],
                'message' => translate('Club point is not available'),
            ], 404);
        }

        $club_points = ClubPoint::where('user_id', auth()->user()->id)->latest()->paginate(10);

        return new ClubpointCollection($club_points);
    }

    public function convert_into_wallet(Request $request)
    {
        if (!addon_is_activated('club_point') || !Schema::hasTable('club_points')) {
            return response()->json([
                'success' => false,
                'message' => translate('Club point is not available'),
            ], 404);
        }

        $rate = (float) get_setting('club_point_convert_rate');
        if ($rate <= 0) {
            return response()->json([
                'success' => false,
                'message' => translate('Invalid club point conversion rate'),
            ], 422);
        }

        $userId = auth()->id();

        return DB::transaction(function () use ($request, $userId, $rate) {
            $club_point = ClubPoint::where('id', $request->id)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();

            if (!$club_point) {
                return response()->json([
                    'success' => false,
                    'message' => translate('Club point not found'),
                ], 404);
            }

            if ((int) $club_point->convert_status !== 0) {
                return response()->json([
                    'success' => false,
                    'message' => translate('Club point already converted'),
                ], 400);
            }

            $amount = 0.0;
            foreach ($club_point->club_point_details as $club_point_detail) {
                if ((int) $club_point_detail->refunded === 0) {
                    $club_point_detail->converted_amount = floatval($club_point_detail->point / $rate);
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

            $user = User::where('id', $userId)->lockForUpdate()->firstOrFail();
            $user->balance = $user->balance + $amount;
            $user->save();

            $club_point->convert_status = 1;
            $club_point->save();

            return response()->json([
                'success' => true,
                'message' => translate('Successfully converted'),
            ]);
        });
    }
}
