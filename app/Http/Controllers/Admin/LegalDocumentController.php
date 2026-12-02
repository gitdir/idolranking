<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\LegalDocuments;
use App\Support\LegalHtmlSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LegalDocumentController extends Controller
{
    public function edit(Request $request, string $type)
    {
        abort_unless(in_array($type, ['privacy', 'terms'], true), 404);
        $locale = in_array($request->query('locale'), LegalDocuments::LOCALES, true) ? $request->query('locale') : 'ko';
        $record = DB::table('legal_documents')->where('document_type', $type)->where('locale', $locale)->first();
        $html = $record?->content_html;
        if ($html === null) {
            $html = view('legal.editor-default', [
                'type' => $type,
                'locale' => $locale,
                'legalHtml' => LegalDocuments::defaultBody($type, $locale),
            ])->render();
        }

        return view('admin.settings.legal', [
            'type' => $type,
            'locale' => $locale,
            'html' => $html,
            'updatedAt' => $record?->updated_at,
        ]);
    }

    public function update(Request $request, string $type, LegalHtmlSanitizer $sanitizer)
    {
        abort_unless(in_array($type, ['privacy', 'terms'], true), 404);
        $data = $request->validate([
            'locale' => ['required', Rule::in(LegalDocuments::LOCALES)],
            'content_html' => ['required', 'string', 'max:1000000'],
        ]);
        $html = $sanitizer->clean($data['content_html']);
        if (trim(strip_tags($html)) === '') {
            return back()->withErrors(['content_html' => '내용을 입력해 주세요.'])->withInput();
        }
        DB::table('legal_documents')->upsert([[
            'document_type' => $type,
            'locale' => $data['locale'],
            'content_html' => $html,
            'updated_by_member_idx' => $request->attributes->get('currentMember')->idx,
            'updated_at' => now(),
        ]], ['document_type', 'locale'], ['content_html', 'updated_by_member_idx', 'updated_at']);

        return redirect()->route('admin.legal.edit', ['type' => $type, 'locale' => $data['locale']])
            ->with('admin_success', '문서를 저장했습니다.');
    }
}
