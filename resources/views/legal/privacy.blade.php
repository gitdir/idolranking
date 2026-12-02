@extends('layouts.app')

@section('title', __('legal.privacy_seo_title'))

@section('content')
<article class="legal-document">
    @if ($showDefaultHeader)
    <header class="legal-document-header">
        <p class="legal-document-label">{{ __('legal.document_label') }}</p>
        <h1>{{ __('legal.privacy_title') }}</h1>
        <p class="legal-document-intro">{{ __('legal.privacy_intro') }}</p>
        <p class="legal-document-effective-date"><strong>{{ __('legal.effective_date_label') }}</strong> {{ __('legal.effective_date_placeholder') }}</p>
    </header>
    @endif

    <div class="legal-section-body">{!! $legalHtml !!}</div>
    {{-- The stored HTML is sanitized before saving; existing translations remain the fallback. --}}
</article>
@endsection
