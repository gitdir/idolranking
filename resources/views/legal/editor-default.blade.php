<p>{{ __('legal.document_label', [], $locale) }}</p>
<h1>{{ __("legal.{$type}_title", [], $locale) }}</h1>
<p>{{ __("legal.{$type}_intro", [], $locale) }}</p>
<p><strong>{{ __('legal.effective_date_label', [], $locale) }}</strong> {{ __('legal.effective_date_placeholder', [], $locale) }}</p>
{!! $legalHtml !!}
