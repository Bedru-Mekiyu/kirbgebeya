{{-- Right panel of the "All" categories menu: subcategory links, then the category's products as round images --}}
<div class="kg-cat-panel">
    <div class="d-flex align-items-center justify-content-between mb-3">
        <h5 class="fs-16 fw-700 mb-0 text-dark">{{ $categories->getTranslation('name') }}</h5>
        <a href="{{ route('products.category', $categories->slug) }}"
            class="fs-12 fw-700 text-primary hov-text-primary animate-underline-primary text-nowrap">{{ translate('View All') }}</a>
    </div>

    @if ($categories->childrenCategories->count())
        <div class="d-flex flex-wrap mb-3">
            @foreach ($categories->childrenCategories as $child_category)
                <a href="{{ route('products.category', $child_category->slug) }}"
                    class="kg-cat-chip fs-12 fw-600 text-reset mr-2 mb-2">{{ $child_category->getTranslation('name') }}</a>
            @endforeach
        </div>
    @endif

    @if (isset($category_products) && $category_products->count())
        <div class="kg-cat-circles">
            @foreach ($category_products as $product)
                @php $product_name = $product->getTranslation('name'); @endphp
                <a href="{{ route('product', $product->slug) }}" class="kg-cat-circle text-reset text-center"
                    title="{{ $product_name }}">
                    <span class="kg-cat-circle-img">
                        <img src="{{ get_image($product->thumbnail) }}" alt="{{ $product_name }}" loading="lazy"
                            onerror="this.onerror=null;this.src='{{ static_asset('assets/img/placeholder.jpg') }}';">
                    </span>
                    <span class="kg-cat-circle-name fs-12 mt-2">{{ $product_name }}</span>
                </a>
            @endforeach
        </div>
    @else
        <p class="fs-14 text-secondary mb-0">{{ translate('No products in this category yet.') }}</p>
    @endif
</div>
