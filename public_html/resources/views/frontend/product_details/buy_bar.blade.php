{{-- Price and buy buttons that appear once the main buttons are scrolled out of view. --}}
@if ($detailedProduct->auction_product != 1 && $detailedProduct->external_link == null)
    @php $canBuy = Auth::check() || get_setting('guest_checkout_activation') == 1; @endphp
    <div id="kg-buybar" class="kg-buybar" hidden>
        <div class="container d-flex align-items-center">
            <div class="flex-grow-1 minw-0 mr-2">
                <div class="d-none d-md-block text-truncate fs-13">{{ $detailedProduct->getTranslation('name') }}</div>
                <strong class="kg-buybar-price fs-16 text-primary">{{ home_discounted_price($detailedProduct) }}</strong>
            </div>
            <button type="button" class="btn btn-secondary-base text-white fw-600 rounded-0 add-to-cart mr-2"
                @if ($canBuy) onclick="addToCart()" @else onclick="showLoginModal()" @endif>{{ translate('Add to cart') }}</button>
            <button type="button" class="btn btn-primary fw-600 rounded-0 add-to-cart"
                @if ($canBuy) onclick="buyNow()" @else onclick="showLoginModal()" @endif>{{ translate('Buy Now') }}</button>
            <button type="button" class="btn btn-secondary fw-600 out-of-stock d-none" disabled>{{ translate('Out of Stock') }}</button>
        </div>
    </div>
    <script>
        (function () {
            var bar = document.getElementById('kg-buybar');
            var main = document.getElementById('kg-main-buy');
            if (!bar || !main || !('IntersectionObserver' in window)) return;
            new IntersectionObserver(function (entries) {
                bar.hidden = entries[0].isIntersecting;
            }).observe(main);

            var chosen = document.getElementById('chosen_price');
            if (chosen) {
                new MutationObserver(function () {
                    var text = chosen.textContent.trim();
                    if (text) bar.querySelector('.kg-buybar-price').textContent = text;
                }).observe(chosen, { childList: true, characterData: true, subtree: true });
            }
        })();
    </script>
@endif
