@extends('layouts.app')

@section('title', __('legal.terms_seo_title'))

@section('content')
<div class="terms-page">
    <header class="terms-page-header">
        <p class="terms-page-label">{{ __('legal.document_label') }}</p>
        <h1>{{ __('legal.terms_title') }}</h1>
        <p class="terms-page-subtitle">{{ __('legal.terms_intro') }}</p>
        <p class="terms-page-date"><strong>{{ __('legal.effective_date_label') }}</strong> {{ __('legal.effective_date_placeholder') }}</p>
    </header>

    <article class="terms-document-card">
        <div class="legal-section-body sun-editor-editable">{!! $legalHtml !!}</div>
    </article>
</div>
@endsection
