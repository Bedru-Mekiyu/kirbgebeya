<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Utility\SecureUploadUtility;
use Illuminate\Http\Request;

class FileUploadController extends Controller
{
    public function image_upload(Request $request)
    {
        $user = User::find(auth()->user()->id);
        if (!$user) {
            return response()->json([
                'result' => false,
                'message' => translate("User not found."),
                'path' => ""
            ], 404);
        }

        $saved = SecureUploadUtility::storeBase64Image($user->id, $request->filename, $request->image);
        if (!$saved['ok']) {
            return response()->json([
                'result' => false,
                'message' => translate($saved['message']),
                'path' => ""
            ], 400);
        }

        $upload = $saved['upload'];
        $user->avatar_original = $upload->id;
        $user->save();

        return response()->json([
            'result' => true,
            'message' => translate("Image updated"),
            'path' => uploaded_asset($upload->id)
        ]);
    }
}
