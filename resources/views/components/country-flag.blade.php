@props(['code', 'decorative' => false])
@php
    $countryCode = strtoupper((string) $code);
    $flagPath = preg_match('/^[A-Z]{2}$/', $countryCode)
        ? public_path('images/flags/'.strtolower($countryCode).'.svg')
        : null;
@endphp

@if ($flagPath && is_file($flagPath))
    @php($flagAlt = $decorative ? '' : (\App\Support\Countries::localizedName($countryCode, app()->getLocale()) ?? ''))
    <img class="country-flag" src="{{ asset('images/flags/'.strtolower($countryCode).'.svg') }}" width="18" height="13" alt="{{ $flagAlt }}" @if ($flagAlt === '') aria-hidden="true" @endif loading="lazy" decoding="async">
@endif
