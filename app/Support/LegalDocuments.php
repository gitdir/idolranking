<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class LegalDocuments
{
    public const LOCALES = ['ko', 'en', 'ja', 'id', 'pt-BR', 'zh-CN', 'es', 'th', 'vi'];

    public static function content(string $type, string $locale): string
    {
        $locale = in_array($locale, self::LOCALES, true) ? $locale : 'en';
        if (Schema::hasTable('legal_documents')) {
            $html = DB::table('legal_documents')->where('document_type', $type)
                ->where('locale', $locale)->value('content_html');
            if ($html !== null) {
                return $html;
            }
        }

        // Existing translated legal documents remain the initial content until edited.
        $sections = trans("legal.{$type}_sections", [], $locale);
        if (!is_array($sections)) {
            $sections = trans("legal.{$type}_sections", [], 'en');
        }
        $html = '';
        foreach (is_array($sections) ? $sections : [] as $section) {
            $html .= '<section><h2>'.e($section['title'] ?? '').'</h2>';
            foreach ($section['paragraphs'] ?? [] as $paragraph) {
                $html .= '<p>'.e($paragraph).'</p>';
            }
            if (!empty($section['items'])) {
                $html .= '<ul>';
                foreach ($section['items'] as $item) {
                    $html .= '<li>'.e($item).'</li>';
                }
                $html .= '</ul>';
            }
            $html .= '</section>';
        }

        return $html;
    }
}
