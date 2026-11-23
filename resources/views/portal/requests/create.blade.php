@extends('layouts.portal')
@section('title', __('Certificate request'))
@section('content')
@include('filament.certificate-dues-notice', ['result' => app(\App\Services\CertificateDuesEligibility::class)->inspect(auth()->user()->homeowner), 'homeownerView' => true])
<header class="page-header"><h1 data-i18n="Certificate request">{{ __('Certificate request') }}</h1><p data-i18n="Certificates must be collected at the HOA office with the required signature and dry seal.">{{ __('Certificates must be collected at the HOA office with the required signature and dry seal.') }}</p></header>
<form class="form-card" method="POST" action="{{ route('portal.requests.store') }}" enctype="multipart/form-data" data-certificate-request-fields>
    @csrf
    <div class="form-grid">
        <div class="field">
            <label for="request_type" data-i18n="Request type">{{ __('Request type') }}</label>
            <select id="request_type" name="request_type" required>
                <option value="" data-i18n="Select an option">{{ __('Select an option') }}</option>
                @foreach(app(\App\Services\CertificateTypeCatalog::class)->requestTypes() as $value)
                    <option value="{{ $value }}" @selected(old('request_type') === $value)>{{ $value }}</option>
                @endforeach
            </select>
            @error('request_type')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div class="field">
            <label for="subject" data-request-subject-label data-i18n="Purpose">{{ __('Purpose') }}</label>
            <input id="subject" name="subject" data-request-subject-input value="{{ old('subject') }}" maxlength="255" required aria-describedby="subject-hint">
            <p class="hint" id="subject-hint" data-request-subject-hint hidden data-i18n="Maximum 255 characters; the purpose must fit on one printed line.">{{ __('Maximum 255 characters; the purpose must fit on one printed line.') }}</p>
            @error('subject')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div class="field">
            <label for="details" data-request-details-label data-i18n="Description">{{ __('Description') }}</label>
            <textarea id="details" name="details" maxlength="3000" required aria-describedby="details-hint">{{ old('details') }}</textarea>
            <p class="hint" id="details-hint" data-request-details-hint hidden data-i18n="Additional details are for HOA review and will not be printed on the certificate.">{{ __('Additional details are for HOA review and will not be printed on the certificate.') }}</p>
            @error('details')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div class="field">
            <label for="attachments" data-i18n="Supporting attachments">{{ __('Supporting attachments') }}</label>
            <input id="attachments" name="attachments[]" type="file" multiple accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" aria-describedby="attachments-hint">
            <p id="attachments-hint" class="hint"><span data-i18n="Up to 3 PDF, image, or Word files; 5 MB each.">{{ __('Up to 3 PDF, image, or Word files; 5 MB each.') }}</span></p>
            @error('attachments')<p class="error">{{ $message }}</p>@enderror
            @error('attachments.*')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div class="field">
            <label for="cohabitant_one">{{ __('First resident full name (Cohabitation only)') }}</label>
            <input id="cohabitant_one" name="cohabitant_one" maxlength="160" value="{{ old('cohabitant_one') }}">
            @error('cohabitant_one')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div class="field">
            <label for="cohabitant_two">{{ __('Second resident full name (Cohabitation only)') }}</label>
            <input id="cohabitant_two" name="cohabitant_two" maxlength="160" value="{{ old('cohabitant_two') }}">
            @error('cohabitant_two')<p class="error">{{ $message }}</p>@enderror
        </div>
    </div>
    <div class="form-actions">
        <button class="button button-primary" type="submit">@svg('heroicon-o-paper-airplane', 'hoa-action-icon', ['aria-hidden' => 'true'])<span data-i18n="Submit request">{{ __('Submit request') }}</span></button>
        <a class="button button-secondary" href="{{ route('portal.requests.index') }}"><span data-i18n="Cancel">{{ __('Cancel') }}</span></a>
    </div>
</form>
<p>{{ __('For Cohabitation requests, provide both residents in the form above. Draft certificates are not valid until HOA template approval.') }}</p>
@endsection
