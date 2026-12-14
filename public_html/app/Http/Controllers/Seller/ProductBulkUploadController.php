<?php

namespace App\Http\Controllers\Seller;

use Illuminate\Http\Request;
use App\Models\Category;
use App\Models\Brand;
use Auth;
use App\Models\ProductsImport;
use PDF;
use Excel;

class ProductBulkUploadController extends Controller
{
    public function index()
    {
        if(Auth::user()->shop->verification_status){
            return view('seller.product.product_bulk_upload.index');
        }
        else{
            flash(translate('Verify your shop to upload products in bulk.'))->warning();
            return Auth::user()->shop->verification_info == null
                ? redirect()->route('seller.shop.verify')
                : redirect()->route('seller.dashboard');
        }
    }

    public function pdf_download_category()
    {
        $categories = Category::all();

        return PDF::loadView('backend.downloads.category',[
            'categories' => $categories,
        ], [], [])->download('category.pdf');
    }

    public function pdf_download_brand()
    {
        $brands = Brand::all();

        return PDF::loadView('backend.downloads.brand',[
            'brands' => $brands,
        ], [], [])->download('brands.pdf');
    }

    public function bulk_upload(Request $request)
    {
        if (!Auth::user()->shop->verification_status) {
            flash(translate('Verify your shop to upload products in bulk.'))->warning();
            return redirect()->route('seller.shop.verify');
        }
        if ($request->hasFile('bulk_file')) {
            // All rows or none, so a corrected file can simply be uploaded again.
            try {
                \Illuminate\Support\Facades\DB::transaction(function () {
                    Excel::import(new ProductsImport, request()->file('bulk_file'));
                });
            } catch (\Exception $e) {
                report($e);
                flash(translate('Nothing was imported. Check the file for missing or invalid values.'))->error();
            }
        } else {
            flash(translate('Choose a file to import.'))->error();
        }
        
        return back();
    }

}
