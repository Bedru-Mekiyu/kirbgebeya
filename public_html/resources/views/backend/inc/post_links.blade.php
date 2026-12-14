{{--
    These admin, seller and customer routes change data, so they only answer POST. Views keep linking to them as before;
    a click on such a link is sent as a form carrying the CSRF token. A link on another site, or in a
    customer's message, can no longer trigger one.
--}}
@php
    $postLinkPatterns = collect([
        'affiliate_user.approve', 'affiliate_user.reject', 'affiliate.withdraw_request.reject', 'attributes.destroy',
        'auction_product_destroy.admin', 'blog-category.destroy', 'blog.destroy', 'brands.destroy', 'cache.clear',
        'carriers.destroy', 'categories.destroy', 'cities.destroy', 'classified_products.destroy', 'colors.destroy',
        'coupon.destroy', 'custom-alerts.destroy', 'customer_packages.destroy', 'customers.ban', 'customers.destroy',
        'customers.login', 'custom-pages.destroy', 'delivery-boy.ban', 'delivery-staff.ban', 'destroy-attribute-value',
        'digitalproducts.destroy', 'dynamic-popups.destroy', 'flash_deals.destroy', 'languages.destroy',
        'manual_payment_methods.destroy', 'measurement-points.destroy', 'orders.destroy', 'pick_up_points.destroy',
        'product_bids_destroy.admin', 'products.destroy', 'products.duplicate', 'roles.destroy',
        'seller_packages.destroy', 'sellers.approve', 'sellers.ban', 'sellers.destroy', 'sellers.login',
        'sellers.reject', 'size-charts.destroy', 'staffs.destroy', 'subscriber.destroy', 'tax.destroy',
        'uploaded-files.destroy', 'wholesale_product_destroy.admin', 'zones.destroy',
        'auction_product_destroy.seller', 'product_bids_destroy.seller', 'seller.addresses.destroy',
        'seller.addresses.set_default', 'seller.coupon.destroy', 'seller.digitalproducts.destroy',
        'seller.my_uploads.destroy', 'seller.products.destroy', 'seller.products.duplicate',
        'wholesale_product_destroy.seller',
        'account_delete', 'addresses.destroy', 'addresses.set_default', 'conversations.destroy',
        'customer_products.destroy', 'followed_seller.remove', 'followed_seller.store', 'purchase_history.destroy',
    ])
        // Routes of add-ons or features that are not registered are simply left out.
        ->map(fn ($name) => \Illuminate\Support\Facades\Route::getRoutes()->getByName($name))
        ->filter()
        ->map(fn ($route) => '/' . preg_replace('#\\\\\{[^}]+\\\\\}#', '[^/]+', preg_quote($route->uri(), '#')) . '$')
        ->values();
@endphp
<div id="post-links" hidden data-post-links="{{ $postLinkPatterns->toJson() }}"></div>
<script>
    (function () {
        var patterns = JSON.parse(document.getElementById('post-links').dataset.postLinks)
            .map(function (pattern) { return new RegExp(pattern); });
        var bare = function (host) { return host.replace(/^www\./, ''); };

        // Bubble phase, so a confirm dialog that cancels the click is still respected.
        document.addEventListener('click', function (event) {
            var link = !event.defaultPrevented && event.target.closest('a[href]');
            if (!link) return;
            var url = new URL(link.getAttribute('href'), window.location.href);
            if (bare(url.host) !== bare(window.location.host)
                || !patterns.some(function (pattern) { return pattern.test(url.pathname); })) return;

            event.preventDefault();
            var form = document.createElement('form');
            form.method = 'POST';
            form.action = url.pathname + url.search;
            form.target = event.ctrlKey || event.metaKey ? '_blank' : link.target;
            var token = document.createElement('input');
            token.type = 'hidden';
            token.name = '_token';
            // Storefront pages may refresh the token after loading, so prefer the one in the page head.
            var meta = document.querySelector('meta[name="csrf-token"]');
            token.value = (meta && meta.content) || @json(csrf_token());
            form.appendChild(token);
            document.body.appendChild(form);
            form.submit();
        });
    })();
</script>
