<div class="col-lg-6">
    <div class="card">
        <div class="card-header">
            <h5 class="mb-0 h6">{{ translate('MIMSMS Credential') }}</h5>
        </div>
        <div class="card-body">
            <form class="form-horizontal" action="{{ route('update_credentials') }}" method="POST">
                <input type="hidden" name="otp_method" value="mimsms">
                @csrf
                <div class="form-group row">
                    <input type="hidden" name="types[]" value="MIM_USER_NAME">
                    <div class="col-lg-3">
                        <label class="col-from-label">{{ translate('User Name') }}</label>
                    </div>
                    <div class="col-lg-6">
                        <input type="text" class="form-control" name="MIM_USER_NAME"
                            value="{{ config('otp.mimsms.username') }}" placeholder="{{ translate('User Name') }}" required>
                    </div>
                </div>
                <div class="form-group row">
                    <input type="hidden" name="types[]" value="MIM_API_KEY">
                    <div class="col-lg-3">
                        <label class="col-from-label">{{ translate('API Key') }}</label>
                    </div>
                    <div class="col-lg-6">
                        <input type="text" class="form-control" name="MIM_API_KEY"
                            value="{{ config('otp.mimsms.api_key') }}" placeholder="{{ translate('MIM API Key') }}" required>
                    </div>
                </div>
                <div class="form-group row">
                    <input type="hidden" name="types[]" value="MIM_SENDER_ID">
                    <div class="col-lg-3">
                        <label class="col-from-label">{{ translate('Sender ID') }}</label>
                    </div>
                    <div class="col-lg-6">
                        <input type="text" class="form-control" name="MIM_SENDER_ID"
                            value="{{ config('otp.mimsms.sender_id') }}" placeholder="{{ translate('MIM Sender ID') }}" required>
                    </div>
                </div>
                
                <div class="form-group mb-0 text-right">
                    <button type="submit" class="btn btn-sm btn-primary">{{ translate('Save') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>