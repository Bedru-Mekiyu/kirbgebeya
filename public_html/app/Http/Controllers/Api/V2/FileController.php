<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Resources\V2\UploadedFileCollection;
use App\Models\Upload;
use App\Utility\SecureUploadUtility;
use Illuminate\Http\Request;

class FileController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        $all_uploads = in_array($user->user_type, ['admin', 'staff'], true)
            ? Upload::query()
            : Upload::where('user_id', $user->id);

        $all_uploads = $all_uploads->paginate(20)->appends(request()->query());

        return new UploadedFileCollection($all_uploads);
    }

    // any base 64 image through uploader
    public function imageUpload(Request $request)
    {
        $saved = SecureUploadUtility::storeBase64Image((int) auth()->id(), $request->filename, $request->image);
        if (!$saved['ok']) {
            return response()->json([
                'result' => false,
                'message' => translate($saved['message']),
                'path' => "",
                'upload_id' => 0
            ], 400);
        }

        $upload = $saved['upload'];

        return response()->json([
            'result' => true,
            'message' => translate("Image updated"),
            'path' => uploaded_asset($upload->id),
            'upload_id' => $upload->id
        ]);
    }
}
