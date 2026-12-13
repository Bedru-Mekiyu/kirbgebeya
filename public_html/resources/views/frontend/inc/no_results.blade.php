{{-- Shown when a search, category or brand has no products: say so and offer somewhere to go. --}}
@php
    $popular_products = \Illuminate\Support\Facades\Cache::remember('no_results_popular', 300, function () {
        return filter_products(\App\Models\Product::with(['thumbnail', 'taxes', 'product_translations']))
            ->orderBy('num_of_sale', 'desc')->orderBy('id', 'desc')->limit(8)->get();
    });
@endphp
<div id="kg-no-results" class="py-3">
    <div class="text-center border rounded p-4 mb-4">
        <h2 class="fs-18 fw-700 text-dark mb-2">{{ translate('No products found') }}</h2>
        <p class="fs-14 text-secondary mb-3">{{ translate('Try a shorter or different word, or browse the categories.') }}</p>
        <a href="{{ route('categories.all') }}" class="btn btn-primary mb-2 mr-2">{{ translate('All categories') }}</a>
        <a href="{{ route('search') }}" class="btn btn-soft-primary mb-2">{{ translate('All Products') }}</a>
    </div>
    @if (count($popular_products) > 0)
        <h2 class="fs-16 fw-700 text-dark mb-3">{{ translate('Popular products') }}</h2>
        <div class="row gutters-16 row-cols-xl-4 row-cols-md-3 row-cols-2">
            @foreach ($popular_products as $product)
                <div class="col mb-3">
                    @include('frontend.' . get_setting('homepage_select') . '.partials.product_box_1', ['product' => $product])
                </div>
            @endforeach
        </div>
    @endif
</div>
