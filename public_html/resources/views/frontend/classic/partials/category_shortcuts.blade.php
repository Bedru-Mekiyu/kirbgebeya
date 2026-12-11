{{-- Scrollable row of top-level categories for phones and tablets; desktop has the "All categories" menu. --}}
@php
    $kgCategories = \App\Models\Category::with('category_translations')->where('level', 0)
        ->orderBy('order_level', 'desc')->limit(16)->get();
@endphp
@if ($kgCategories->count() > 0)
    <nav class="kg-cats d-xl-none" aria-label="{{ translate('Categories') }}">
        <div class="container">
            <ul class="list-unstyled d-flex mb-0">
                @foreach ($kgCategories as $kgCategory)
                    <li>
                        <a href="{{ route('products.category', $kgCategory->slug) }}" class="text-reset d-block text-center">
                            <span class="kg-cats-icon">
                                @if ($kgCategory->icon)
                                    <img src="{{ uploaded_asset($kgCategory->icon) }}" alt="" width="28" height="28"
                                        onerror="this.replaceWith(document.createTextNode('{{ mb_strtoupper(mb_substr($kgCategory->getTranslation('name'), 0, 1)) }}'))">
                                @else
                                    {{ mb_strtoupper(mb_substr($kgCategory->getTranslation('name'), 0, 1)) }}
                                @endif
                            </span>
                            <span class="kg-cats-name">{{ $kgCategory->getTranslation('name') }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    </nav>
@endif
