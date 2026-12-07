<div class="col-lg-6">
    <div class="card">
        <div class="card-header">
            <h5 class="mb-0 h6">{{ translate('Fast2SMS Credential') }}</h5>
        </div>
        <div class="card-body">
            <form class="form-horizontal" action="{{ route('update_credentials') }}" method="POST">
                <input type="hidden" name="otp_method" value="fast2sms">
                @csrf
                <div class="form-group row">
                    <input type="hidden" name="types[]" value="AUTH_KEY">
                    <div class="col-lg-3">
                        <label class="col-from-label">{{ translate('AUTH KEY') }}</label>
                    </div>
                    <div class="col-lg-6">
                        <input type="text" class="form-control" name="AUTH_KEY"
                            value="{{ config('otp.fast2sms.auth_key') }}" placeholder="AUTH KEY" required>
                    </div>
                </div>
                <div class="form-group row">
                    <input type="hidden" name="types[]" value="ENTITY_ID">
                    <div class="col-lg-3">
                        <label class="col-from-label">{{ translate('ENTITY ID') }}</label>
                    </div>
                    <div class="col-lg-6">
                        <input type="text" class="form-control" name="ENTITY_ID"
                            value="{{ config('otp.fast2sms.entity_id') }}" placeholder="{{ translate('Entity ID') }}">
                    </div>
                </div>
                <div class="form-group row">
                    <input type="hidden" name="types[]" value="ROUTE">
                    <div class="col-lg-3">
                        <label class="col-from-label">{{ translate('ROUTE') }}</label>
                    </div>
                    <div class="col-lg-6">
                        <select class="form-control aiz-selectpicker" name="ROUTE" required>
                            <option value="dlt_manual" @if (config('otp.fast2sms.route') == 'dlt_manual') selected @endif>
                                {{ translate('DLT Manual') }}</option>
                            <option value="p" @if (config('otp.fast2sms.route') == 'p') selected @endif>
                                {{ translate('Promotional Use') }}</option>
                            <option value="t" @if (config('otp.fast2sms.route') == 't') selected @endif>
                                {{ translate('Transactional Use') }}</option>
                        </select>
                    </div>
                </div>
                <div class="form-group row">
                    <input type="hidden" name="types[]" value="LANGUAGE">
                    <div class="col-lg-3">
                        <label class="col-from-label">{{ translate('LANGUAGE') }}</label>
                    </div>
                    <div class="col-lg-6">
                        <select class="form-control aiz-selectpicker" name="LANGUAGE" required>
                            <option value="english" @if (config('otp.fast2sms.language') == 'english') selected @endif>English
                            </option>
                            <option value="unicode" @if (config('otp.fast2sms.language') == 'unicode') selected @endif>Unicode
                            </option>
                        </select>
                    </div>
                </div>
                <div class="form-group row">
                    <input type="hidden" name="types[]" value="SENDER_ID">
                    <div class="col-lg-3">
                        <label class="col-from-label">{{ translate('SENDER ID') }}</label>
                    </div>
                    <div class="col-lg-6">
                        <input type="text" class="form-control" name="SENDER_ID"
                            value="{{ config('otp.fast2sms.sender_id') }}" placeholder="6 digit SENDER ID">
                    </div>
                </div>
                <div class="form-group mb-0 text-right">
                    <button type="submit" class="btn btn-sm btn-primary">{{ translate('Save') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>