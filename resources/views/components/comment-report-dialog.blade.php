@props(['title', 'action' => null, 'commentOnly' => false])

<dialog id="fan-post-report-modal" class="fan-post-report-modal" aria-labelledby="fan-post-report-title">
    <button class="fan-post-report-close" type="button" data-fan-post-report-cancel aria-label="{{ __('ui.report_dialog_close') }}">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
    </button>
    <h2 id="fan-post-report-title">{{ $title }}</h2>
    <form data-fan-post-report-form @if ($action) action="{{ $action }}" @endif method="post">
        @csrf
        <fieldset>
            <legend>{{ __('ui.reason') }} <span>*</span></legend>
            <div class="fan-post-report-reasons">
                @foreach ([
                    'spam' => __('ui.report_spam'),
                    'harassment_hate' => __('ui.report_harassment'),
                    'inappropriate_content' => __('ui.report_inappropriate'),
                    'copyright' => __('ui.report_copyright'),
                    'misinformation' => __('ui.report_misinformation'),
                    'other' => __('ui.report_other'),
                ] as $value => $label)
                    @continue($commentOnly && in_array($value, ['copyright', 'misinformation'], true))
                    <label><input type="radio" name="reason" value="{{ $value }}" required><span>{{ $label }}</span></label>
                @endforeach
            </div>
        </fieldset>
        <label class="fan-post-report-details" for="fan-post-report-details">{{ __('ui.details') }}</label>
        <textarea id="fan-post-report-details" name="details" rows="5" maxlength="2000" placeholder="{{ __('ui.report_details_placeholder') }}"></textarea>
        <p class="fan-post-report-error" data-fan-post-report-error role="alert" hidden></p>
        <div class="fan-post-report-actions">
            <button type="button" data-fan-post-report-cancel>{{ __('ui.cancel') }}</button>
            <button type="submit">{{ __('ui.submit_report') }}</button>
        </div>
    </form>
</dialog>
