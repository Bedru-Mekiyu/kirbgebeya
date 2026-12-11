<a href="{{ route('compare') }}" class="kg-hicon" data-toggle="tooltip" data-title="{{ translate('Compare') }}" data-placement="bottom" aria-label="{{ translate('Compare') }}">
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 3 4 7l4 4"/><path d="M4 7h16"/><path d="m16 21 4-4-4-4"/><path d="M20 17H4"/></svg>
    @if(Session::has('compare') && count(Session::get('compare')) > 0)
        <span class="kg-hbadge">{{ count(Session::get('compare')) }}</span>
    @endif
</a>
