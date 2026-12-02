<?php

namespace App\Http\Controllers\Api\V2\Seller;

use App\Http\Resources\V2\RefundRequestCollection;
use Illuminate\Http\Request;

use App\Models\RefundRequest;


class RefundController extends Controller
{
    public function index(){
        $sellerId = auth()->user()->id;

        $refunds = RefundRequest::where('seller_id',$sellerId)->latest()->paginate(10);
        return new RefundRequestCollection($refunds);
    }
    
    public function request_approval_vendor(Request $request)
    {
        $refund = RefundRequest::findOrFail($request->refund_id);
        $user = auth()->user();

        if (in_array($user->user_type, ['admin', 'staff'], true)) {
            $refund->seller_approval = 1;
            $refund->admin_approval = 1;
        } elseif ($user->user_type == 'seller' && (int) $refund->seller_id === (int) $user->id) {
            $refund->seller_approval = 1;
        } else {
            return response()->json([
                'result' => false,
                'message' => translate('Unauthorized'),
            ], 403);
        }

        if ($refund->save()) 
        {
           return $this->success(translate('Refund Status has been change successfully'))  ;
        }
        else {
              return $this->failed(translate('Refund Status change failed!'));
        }
    }

    public function reject_refund_request(Request $request){
      $refund = RefundRequest::findOrFail($request->refund_id);
      $user = auth()->user();

      if (in_array($user->user_type, ['admin', 'staff'], true)) {
          $refund->admin_approval = 2;
          $refund->refund_status  = 2;
      } elseif ($user->user_type == 'seller' && (int) $refund->seller_id === (int) $user->id) {
          $refund->seller_approval = 2;
      } else {
          return response()->json([
              'result' => false,
              'message' => translate('Unauthorized'),
          ], 403);
      }

      $refund->reject_reason = $request->reject_reason;
      
      if ($refund->save()) 
        {
           return $this->success(translate('Refund Status has been change successfully'))  ;
        }
        else {
              return $this->failed(translate('Refund Status change failed!'));
        }
    }

}
