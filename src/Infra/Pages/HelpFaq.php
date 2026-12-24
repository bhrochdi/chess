<?php

declare(strict_types=1);

namespace LeCercle\Infra\Pages;

/**
 * Les questions fréquentes de l'aide, lues dans public/index.html : le texte reste écrit une seule fois,
 * la page d'aide publique et les données structurées FAQPage le reprennent. Dans une autre langue, chaque phrase passe
 * par le catalogue de l'application (public/js/i18n/<code>.js), avec la même clé que dans le navigateur.
 */
final class HelpFaq
{
    /** Balises qui ne coupent pas une phrase : INLINE_TAGS de public/js/core/i18n.js. */
    private const INLINE = ['a', 'abbr', 'b', 'code', 'em', 'i', 'kbd', 'small', 'span', 'strong', 'sub', 'sup'];

    /**
     * Textes d'un catalogue de l'application : ses lignes « 'texte français': 'traduction' ».
     *
     * @return array<string, string>
     */
    public static function words(string $catalogue): array
    {
        preg_match_all("/^\s*'((?:[^'\\\\]|\\\\.)*)':\s*'((?:[^'\\\\]|\\\\.)*)'/mu", $catalogue, $found, PREG_SET_ORDER);
        $plain = static fn(string $text): string => strtr($text, ['\\u00a0' => "\u{A0}", "\\'" => "'", '\\\\' => '\\']);
        $words = [];
        foreach ($found as [, $key, $text]) {
            $words[$plain($key)] ??= $plain($text);
        }

        return $words;
    }

    /**
     * @param array<string, string> $words texte français → traduction ; vide en français
     *
     * @return list<array{q: string, a: string}>
     */
    public static function fromHtml(string $html, array $words = []): array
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
                    $question = self::clean(self::text($child, $words));
                } else {
                    $answer .= ' ' . self::text($child, $words);
                }
            }
            $answer = self::clean($answer);
            if ($question !== '' && $answer !== '') {
                $items[] = ['q' => $question, 'a' => $answer];
            }
        }

        return $items;
    }

    /** @param array<string, string> $words */
    private static function text(\DOMNode $node, array $words): string
    {
        if ($words === [] || !$node instanceof \DOMElement) {
            return $node->textContent;
        }
        $children = iterator_to_array($node->childNodes, false);
        $sentence = array_filter($children, static fn(\DOMNode $n): bool => $n instanceof \DOMText && trim($n->textContent) !== '');
        if ($sentence === []) {
            return implode(' ', array_map(static fn(\DOMNode $n): string => self::text($n, $words), $children));
        }
        // Une phrase coupée par des balises se traduit d'un bloc, comme dans le navigateur ; ses repères ne s'affichent pas.
        $number = 0;
        $key = self::clean(self::marked($children, $number));

        return preg_replace('#</?\d+/?>#', '', $words[$key] ?? $key) ?? '';
    }

    /**
     * « Clique sur <1>Rejoindre</1>. » : markedText() de public/js/core/i18n.js.
     *
     * @param list<\DOMNode> $nodes
     */
    private static function marked(array $nodes, int &$number): string
    {
        $text = '';
        foreach ($nodes as $node) {
            if (!$node instanceof \DOMElement) {
                $text .= $node instanceof \DOMText ? $node->textContent : '';
                continue;
            }
            $n = ++$number;
            $spoken = \in_array($node->tagName, self::INLINE, true) && trim($node->textContent) !== '';
            $text .= $spoken ? "<$n>" . self::marked(iterator_to_array($node->childNodes, false), $number) . "</$n>" : "<$n/>";
        }

        return $text;
    }

    private static function clean(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }
}
