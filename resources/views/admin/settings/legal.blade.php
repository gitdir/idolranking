@extends('layouts.admin')

@section('title', $type === 'privacy' ? '개인정보 처리방침' : '이용약관')

@section('content')
<div class="admin-legal-settings">
    <header class="admin-page-heading"><div><h1>{{ $type === 'privacy' ? '개인정보 처리방침' : '이용약관' }}</h1><p>언어별 공개 문서를 편집합니다.</p></div></header>
    @include('admin.settings.legal-tabs', ['activeLegalType' => $type])
    @if (session('admin_success')) <div class="admin-alert-success">{{ session('admin_success') }}</div> @endif
    @if ($errors->any()) <div class="admin-alert-error" role="alert">{{ $errors->first() }}</div> @endif
    <form method="post" action="{{ route('admin.legal.update', $type) }}" data-legal-editor>
        @csrf @method('put')
        <label for="legal-locale">언어</label>
        <select id="legal-locale" name="locale" data-legal-locale data-current-locale="{{ $locale }}" data-url="{{ route('admin.legal.edit', $type) }}">
            @foreach (['ko' => '한국어', 'en' => '영어', 'ja' => '일본어', 'id' => '인도네시아어', 'pt-BR' => '브라질 포르투갈어', 'zh-CN' => '중국어 간체', 'zh-TW' => '중국어 번체', 'es' => '스페인어', 'th' => '태국어', 'vi' => '베트남어'] as $code => $label)
                <option value="{{ $code }}" @selected($locale === $code)>{{ $label }}</option>
            @endforeach
        </select>
        <p class="admin-legal-updated">마지막 수정: {{ $updatedAt ? \Illuminate\Support\Carbon::parse($updatedAt, 'UTC')->timezone(\App\Support\BusinessTime::ZONE)->format('Y-m-d H:i') : '저장 전 (기존 번역 문구 표시)' }}</p>
        <p>제목과 도입부를 포함한 전체 문서를 편집합니다. 저장하면 선택한 언어의 문서가 교체됩니다.</p>
        <textarea name="content_html" data-admin-rich-text aria-label="문서 내용">{{ old('content_html', $html) }}</textarea>
        <button class="admin-settings-save" type="submit">문서 저장</button>
    </form>
</div>
@endsection
