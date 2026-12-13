<!doctype html>
@if(\App\Models\Language::where('code', Session::get('locale', Config::get('app.locale')))->first()->rtl == 1)
<html dir="rtl" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
@else
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
@endif
<head>
	<meta name="csrf-token" content="{{ csrf_token() }}">
	<meta name="app-url" content="{{ getBaseURL() }}">
	<meta name="file-base-url" content="{{ getFileBaseURL() }}">

	<!-- Required meta tags -->
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">

	<!-- Favicon -->
	<link rel="icon" href="{{ uploaded_asset(get_setting('site_icon')) }}">
	<title>{{ get_setting('website_name').' | '.get_setting('site_motto') }}</title>

	<!-- google font -->
	<link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Poppins:300,400,500,600,700">

	<!-- aiz core css -->
	<link rel="stylesheet" href="{{ static_asset('assets/css/vendors.css') }}">
    @if(\App\Models\Language::where('code', Session::get('locale', Config::get('app.locale')))->first()->rtl == 1)
    <link rel="stylesheet" href="{{ static_asset('assets/css/bootstrap-rtl.min.css') }}">
    @endif
	<link rel="stylesheet" href="{{ static_asset('assets/css/aiz-seller.css') }}">

    <style>
        body {
            font-size: 12px;
        }
        #map{
            width: 100%;
            height: 250px;
        }
        #edit_map{
            width: 100%;
            height: 250px;
        }
        .pac-container{
            z-index: 100000;
        }

        /* Seller panel in the store's own brand colour (Website Setup > Appearance) instead of the
           theme's default purple. Only the seller panel loads this layout, so admin is unaffected. */
        :root {
            --primary: {{ get_setting('base_color', '#13814C') }};
            --hov-primary: {{ get_setting('base_hov_color', '#0f6f41') }};
            --soft-primary: color-mix(in srgb, var(--primary) 7%, #fff);
        }
        /* the theme's icons carry the old purple as a fill attribute; CSS outranks it */
        .aiz-main-content svg [fill="#2E294E"], .aiz-main-content svg [fill="#2e294e"] { fill: var(--primary); }

        /* Shop not verified yet */
        .kg-verify-notice {
            display: flex; align-items: center; gap: 14px;
            padding: 14px 18px; border-radius: 10px;
            background: #fff8e6; border: 1px solid #f5d98b; color: #5c4400;
        }
        .kg-verify-notice__icon {
            flex: 0 0 40px; height: 40px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            background: #ffeeba; color: #8a6500;
        }
        .kg-verify-notice__text { flex: 1 1 auto; min-width: 0; font-size: 13px; line-height: 1.5; }
        .kg-verify-notice__text strong { display: block; font-size: 14px; color: #3d2d00; }
        .kg-verify-notice__btn { flex: 0 0 auto; white-space: nowrap; }
        @media (max-width: 575.98px) {
            .kg-verify-notice { flex-wrap: wrap; }
            .kg-verify-notice__btn { width: 100%; }
        }

        /* Dashboard stat tiles: two per row and compact on phones */
        .kg-stat { border-radius: 12px; }
        .kg-stat .kg-stat__value { overflow-wrap: anywhere; }
        @media (max-width: 575.98px) {
            .kg-stat { padding-top: .25rem !important; padding-bottom: .25rem !important; margin-bottom: 12px !important; }
            .kg-stat .card-body { padding: 14px; }
            .kg-stat .col-auto { display: none; }
            .kg-stat .fs-14 { font-size: 12px !important; }
            .kg-stat .kg-stat__value { font-size: 20px !important; }
            .kg-stat-row { margin-left: -6px; margin-right: -6px; }
            .kg-stat-row > [class*="col-"] { padding-left: 6px; padding-right: 6px; }
        }

    </style>
	<script>
    	var AIZ = AIZ || {};
        AIZ.local = {
            nothing_selected: '{!! translate('Nothing selected', null, true) !!}',
            nothing_found: '{!! translate('Nothing found', null, true) !!}',
            choose_file: '{{ translate('Choose file') }}',
            file_selected: '{{ translate('File selected') }}',
            files_selected: '{{ translate('Files selected') }}',
            add_more_files: '{{ translate('Add more files') }}',
            adding_more_files: '{{ translate('Adding more files') }}',
            drop_files_here_paste_or: '{{ translate('Drop files here, paste or') }}',
            browse: '{{ translate('Browse') }}',
            upload_complete: '{{ translate('Upload complete') }}',
            upload_paused: '{{ translate('Upload paused') }}',
            resume_upload: '{{ translate('Resume upload') }}',
            pause_upload: '{{ translate('Pause upload') }}',
            retry_upload: '{{ translate('Retry upload') }}',
            cancel_upload: '{{ translate('Cancel upload') }}',
            uploading: '{{ translate('Uploading') }}',
            processing: '{{ translate('Processing') }}',
            complete: '{{ translate('Complete') }}',
            file: '{{ translate('File') }}',
            files: '{{ translate('Files') }}',
        }
	</script>

</head>
<body class="">

	<div class="aiz-main-wrapper">
        @include('seller.inc.seller_sidenav')
		<div class="aiz-content-wrapper">
            @include('seller.inc.seller_nav')
			<div class="aiz-main-content">
				<div class="px-15px px-lg-25px">
                    @yield('panel_content')
				</div>
				<div class="bg-white text-center py-3 px-15px px-lg-25px mt-auto border-sm-top">
					<p class="mb-0">&copy; {{ get_setting('site_name') }} v{{ get_setting('current_version') }}</p>
				</div>
			</div><!-- .aiz-main-content -->
		</div><!-- .aiz-content-wrapper -->
	</div><!-- .aiz-main-wrapper -->

    @yield('modal')


	<script src="{{ static_asset('assets/js/vendors.js') }}" ></script>
	<script src="{{ static_asset('assets/js/aiz-core.js') }}" ></script>

    @yield('script')

    <script type="text/javascript">
	    @foreach ($errors->all() as $error)
	        AIZ.plugins.notify('danger', @json(e($error)));
	    @endforeach
	    @foreach (session('flash_notification', collect())->toArray() as $message)
	        AIZ.plugins.notify('{{ $message['level'] }}', '{{ $message['message'] }}');
            @if ($message['message'] == translate('Product has been inserted successfully'))
                localStorage.setItem('tempdataproduct', '{}');
                localStorage.setItem('tempload', 'no');
            @endif
	    @endforeach

        $('.dropdown-menu a[data-toggle="tab"]').click(function(e) {
            e.stopPropagation()
            $(this).tab('show')
        })
        
        if ($('#lang-change').length > 0) {
            $('#lang-change .dropdown-menu a').each(function() {
                $(this).on('click', function(e){
                    e.preventDefault();
                    var $this = $(this);
                    var locale = $this.data('flag');
                    $.post('{{ route('language.change') }}',{_token:'{{ csrf_token() }}', locale:locale}, function(data){
                        location.reload();
                    });

                });
            });
        }
        function menuSearch(){
			var filter, item;
			filter = $("#menu-search").val().toUpperCase();
			items = $("#main-menu").find("a");
			items = items.filter(function(i,item){
				if($(item).find(".aiz-side-nav-text")[0].innerText.toUpperCase().indexOf(filter) > -1 && $(item).attr('href') !== '#'){
					return item;
				}
			});

			if(filter !== ''){
				$("#main-menu").addClass('d-none');
				$("#search-menu").html('')
				if(items.length > 0){
					for (i = 0; i < items.length; i++) {
						const text = $(items[i]).find(".aiz-side-nav-text")[0].innerText;
						const link = $(items[i]).attr('href');
						 $("#search-menu").append(`<li class="aiz-side-nav-item"><a href="${link}" class="aiz-side-nav-link"><i class="las la-ellipsis-h aiz-side-nav-icon"></i><span>${text}</span></a></li`);
					}
				}else{
					$("#search-menu").html(`<li class="aiz-side-nav-item"><span	class="text-center text-muted d-block">{{ translate('Nothing Found') }}</span></li>`);
				}
			}else{
				$("#main-menu").removeClass('d-none');
				$("#search-menu").html('')
			}
        }
    </script>

    @include('backend.inc.post_links')
</body>
</html>
