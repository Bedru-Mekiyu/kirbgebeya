<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\ProductQuery;
use Auth;
use Illuminate\Http\Request;

class ProductQueryController extends Controller
{
    /** Only the seller whose product was asked about may see or answer the question. */
    private function authorizeQuery(ProductQuery $query): void
    {
        if ((int) $query->seller_id !== (int) Auth::id()) {
            abort(403, 'Unauthorized action.');
        }
    }

    /**
     * Retrieve queries that belongs to current seller
     */
    public function index()
    {
        $queries = ProductQuery::where('seller_id', Auth::id())->latest()->paginate(20);
        return view('seller.product_query.index', compact('queries'));
    }
    /**
     * Retrieve specific query using query id.
     */
    public function show($id)
    {
        $query = ProductQuery::findOrFail(decrypt($id));
        $this->authorizeQuery($query);
        return view('seller.product_query.show', compact('query'));
    }
    /**
     * Store reply against the question from seller panel
     */

    public function reply(Request $request, $id)
    {
        $this->validate($request, [
            'reply' => 'required',
        ]);
        $query = ProductQuery::findOrFail($id);
        $this->authorizeQuery($query);
        $query->reply = $request->reply;
        $query->save();
        flash(translate('Replied successfully!'))->success();
        return redirect()->route('seller.product_query.index');
    }
}
