<?php

declare(strict_types=1);

namespace LeCercle\Infra\Pages;

/**
 * Les questions fréquentes de l'aide, lues dans public/index.html : le texte reste écrit une seule fois,
 * la page d'aide publique et les données structurées FAQPage le reprennent.
 */
final class HelpFaq
{
    /** @return list<array{q: string, a: string}> */
    public static function fromHtml(string $html): array
    {
        $previous = libxml_use_internal_errors(true);
        $doc = new \DOMDocument();
        $doc->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $items = [];
        foreach ($doc->getElementsByTagName('details') as $details) {
            if (!str_contains(' ' . $details->getAttribute('class') . ' ', ' faq-item ')) {
                continue;
            }
            $question = '';
            $answer = '';
            $summaryFound = false;
            foreach ($details->childNodes as $child) {
                if (!$summaryFound && $child instanceof \DOMElement && $child->tagName === 'summary') {
                    $summaryFound = true;
                    $question = self::clean($child->textContent);
                } else {
                    $answer .= ' ' . $child->textContent;
                }
            }
            $answer = self::clean($answer);
            if ($question !== '' && $answer !== '') {
                $items[] = ['q' => $question, 'a' => $answer];
            }
        }

        return $items;
    }

    private static function clean(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }
}
