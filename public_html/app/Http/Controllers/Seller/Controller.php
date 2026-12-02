<?php

namespace App\Http\Controllers\Seller;

use Illuminate\Foundation\Bus\DispatchesJobs;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

class Controller extends BaseController
{
    use AuthorizesRequests, DispatchesJobs, ValidatesRequests;

    /**
     * Abort with 403 unless the authenticated seller owns the given model record.
     */
    protected function authorizeSellerOwner($model, string $ownerColumn = 'user_id'): void
    {
        if (!$model || (int) $model->{$ownerColumn} !== (int) auth()->id()) {
            abort(403, 'Unauthorized action.');
        }
    }
}
