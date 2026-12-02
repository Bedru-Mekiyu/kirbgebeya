<?php

namespace App\Http\Controllers\Api\V2;

use Illuminate\Foundation\Bus\DispatchesJobs;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

class Controller extends BaseController
{
    use AuthorizesRequests, DispatchesJobs, ValidatesRequests;

    /**
     * Resolve the caller's cart ownership scope.
     * Any non-null user_id requires a matching authenticated Sanctum user;
     * unauthenticated callers may only operate on guest temp_user_id carts.
     *
     * @return array{user_id: int|null, temp_user_id: string|null}
     */
    protected function resolveCartActor(Request $request): array
    {
        $sanctumUser = auth('sanctum')->user();
        $requestedUserId = $request->input('user_id');

        if ($requestedUserId !== null && $requestedUserId !== '') {
            if (!$sanctumUser || (int) $sanctumUser->id !== (int) $requestedUserId) {
                abort(response()->json([
                    'result' => false,
                    'message' => translate('Unauthorized action.'),
                ], 403));
            }

            return ['user_id' => (int) $sanctumUser->id, 'temp_user_id' => null];
        }

        if ($sanctumUser && !$request->filled('temp_user_id')) {
            return ['user_id' => (int) $sanctumUser->id, 'temp_user_id' => null];
        }

        $tempUserId = $request->input('temp_user_id');
        return [
            'user_id' => null,
            'temp_user_id' => ($tempUserId !== null && $tempUserId !== '') ? (string) $tempUserId : null,
        ];
    }

    public function success($message)
    {
        return response()->json([
            'result' => true,
            'message' => $message 
        ]);
    }

    public function failed($message)
    {
        return response()->json([
            'result' => false,
            'message' => $message 
        ]);
    }

    /**
     * Verify the authenticated seller owns the target model, returning a 403 JSON response otherwise.
     */
    protected function authorizeSellerOwnership($model, string $ownerColumn = 'user_id', string $message = 'Unauthorized')
    {
        if (!$model || (int) $model->{$ownerColumn} !== (int) auth()->id()) {
            return response()->json([
                'result' => false,
                'message' => translate($message),
            ], 403);
        }

        return null;
    }
}
