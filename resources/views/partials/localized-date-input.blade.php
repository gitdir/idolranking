@once
    <script type="application/json" data-idol-date-months>@json(\App\Support\PartialIdolDate::MONTH_NAMES)</script>
@endonce
@if ($locale === 'en')
    <div class="idol-request-date-control" data-iso-date-control>
        <input @if ($id) id="{{ $id }}" @endif type="text" name="{{ $name }}" value="{{ $value }}" autocomplete="off" placeholder="YYYY / YYYY-MM / YYYY-MM-DD" data-iso-date-text aria-label="{{ $ariaLabel }}" @required($required ?? false) @disabled($disabled ?? false)>
        <button type="button" class="idol-request-date-picker-button" data-open-iso-date-picker aria-label="{{ $ariaLabel }}">
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg>
        </button>
        <input class="visually-hidden" type="date" max="{{ $max }}" lang="en" tabindex="-1" aria-hidden="true" data-iso-date-picker>
    </div>
@else
    <input @if ($id) id="{{ $id }}" @endif type="text" data-iso-date-text placeholder="YYYY / YYYY-MM / YYYY-MM-DD" autocomplete="off" name="{{ $name }}" value="{{ $value }}" @if ($locale) lang="{{ $locale }}" @endif aria-label="{{ $ariaLabel }}" @required($required ?? false) @disabled($disabled ?? false)>
@endif
