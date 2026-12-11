@php
    // only products the shopper has not already seen in the rows above
    $shownIds = collect(get_featured_products())->pluck('id')
        ->merge(collect(get_best_selling_products(20))->pluck('id'))
        ->merge(collect($newest_products ?? [])->pluck('id'));
    $recommended_products = collect($recommended_products ?? [])->whereNotIn('id', $shownIds->all())->take(12);
@endphp
@if (count($recommended_products) > 0)
    <section class="mb-2 mb-md-3 mt-2 mt-md-3">
        <div class="container">
            <!-- Top Section -->
            <div class="d-flex mb-2 mb-md-3 align-items-baseline justify-content-between">
                <!-- Title -->
                <h3 class="fs-16 fs-md-20 fw-700 mb-2 mb-sm-0">
                    <span class="">{{ translate('Recommended For You') }}</span>
                </h3>
                <!-- Links -->
                <a href="{{ route('search') }}" class="fs-12 fw-700 text-blue hov-text-primary">{{ translate('View All') }}</a>
            </div>
            <!-- Products Grid -->
            <div class="kg-product-grid">
                @foreach ($recommended_products as $product)
                    <div class="kg-product-grid-item">
                        @include('frontend.' . get_setting('homepage_select') . '.partials.product_box_1', ['product' => $product])
                    </div>
                @endforeach
            </div>
        </div>
    </section>
@endif
