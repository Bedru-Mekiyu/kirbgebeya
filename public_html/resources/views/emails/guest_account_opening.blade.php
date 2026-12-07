<p>{{ translate('Hi! An account has been created on').' '.config('app.name') }}</p>
<p>{{ translate('Your Email is') }}: {{ $email }}</p>
<p>{{ translate('Your Password is') }}: {{ $password }}</p>
<a class="btn btn-primary btn-md" href="{{ config('app.url') }}">{{ translate('Go to the website') }}</a>