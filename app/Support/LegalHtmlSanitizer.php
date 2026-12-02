<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

final class LegalHtmlSanitizer
{
    private const ALLOWED = ['section', 'div', 'span', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'strike', 'ul', 'ol', 'li', 'blockquote', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'a', 'hr'];

    public function clean(string $html): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="UTF-8"><div id="legal-root">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
            $root = $document->getElementById('legal-root');
            if (!$root) {
                return '';
            }
            $this->sanitizeChildren($root);
            $result = '';
            foreach ($root->childNodes as $child) {
                $result .= $document->saveHTML($child);
            }
            return $result;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function sanitizeChildren(DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if (!$node instanceof DOMElement) {
                if (!in_array($node->nodeType, [XML_TEXT_NODE], true)) {
                    $parent->removeChild($node);
                }
                continue;
            }
            $tag = strtolower($node->tagName);
            if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'form', 'img'], true)) {
                $parent->removeChild($node);
                continue;
            }
            $this->sanitizeChildren($node);
            if (!in_array($tag, self::ALLOWED, true)) {
                while ($node->firstChild) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);
                continue;
            }
            $href = $tag === 'a' ? trim($node->getAttribute('href')) : '';
            $style = $this->safeStyle($node->getAttribute('style'));
            foreach (iterator_to_array($node->attributes) as $attribute) {
                $node->removeAttributeNode($attribute);
            }
            if ($style !== '') {
                $node->setAttribute('style', $style);
            }
            if ($tag === 'a' && (preg_match('~^https?://~i', $href)
                || (strncasecmp($href, 'mailto:', 7) === 0 && filter_var(substr($href, 7), FILTER_VALIDATE_EMAIL)))) {
                $node->setAttribute('href', $href);
                $node->setAttribute('rel', 'noopener noreferrer');
            }
        }
    }

    private function safeStyle(string $style): string
    {
        $safe = [];
        foreach (explode(';', $style) as $declaration) {
            $parts = explode(':', $declaration, 2);
            if (count($parts) !== 2) {
                continue;
            }
            $property = strtolower(trim($parts[0]));
            $value = strtolower(trim($parts[1]));
            if ($property === 'text-align' && in_array($value, ['left', 'right', 'center', 'justify'], true)
                || $property === 'font-size' && preg_match('/^(?:[8-9]|[1-6][0-9]|7[0-2])px$/', $value)
                || in_array($property, ['color', 'background-color'], true) && preg_match('/^#[0-9a-f]{3}(?:[0-9a-f]{3})?$/', $value)
                || $property === 'width' && preg_match('/^(?:100|[1-9]?[0-9])%$/', $value)) {
                $safe[] = $property.': '.$value;
            }
        }

        return implode('; ', $safe);
    }
}
