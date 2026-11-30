@props(['value'])

@if ($value === null)
    <strong>집계 안 함</strong>
@else
    @php($formatted = preg_replace('/\B(?=(?:[0-9]{3})+(?![0-9]))/', ',', (string) $value))
    <strong class="admin-stat-value" style="--number-length: {{ strlen($formatted) }}">{{ $formatted }}</strong>
@endif
