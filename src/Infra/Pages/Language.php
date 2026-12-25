<?php

declare(strict_types=1);

namespace LeCercle\Infra\Pages;

/**
 * Langue d'une page publique ou d'un e-mail : ses adresses et ses textes. Comme dans le navigateur, le texte français
 * est la clé de sa traduction (docs/architecture/langues.md) ; les autres langues sont dans words/<code>.php.
 */
enum Language: string
{
    case French = 'fr';
    case English = 'en';

    /** Premier segment des adresses anglaises, d'après le segment français. Une page absente d'ici n'existe qu'en français. */
    private const ENGLISH_SEGMENTS = ['blog' => 'blog', 'tournoi' => 'tournament', 'partie' => 'game', 'lecon' => 'lesson', 'probleme' => 'puzzle', 'aide' => 'help',
        'confidentialite' => 'privacy', 'conditions' => 'terms'];

    /** Langue annoncée par le navigateur (« en ») ; le français pour un code inconnu ou absent. */
    public static function ofCode(string $code): self
    {
        return self::tryFrom($code) ?? self::French;
    }

    /**
     * Langue et page demandées : « en/tournament/t1 » donne l'anglais et « tournoi/t1 », « en » son accueil (« »).
     *
     * @return array{Language, ?string} page sous son nom français ; null si l'adresse n'existe pas dans cette langue
     */
    public static function ofRoute(string $route): array
    {
        if ($route !== 'en' && !str_starts_with($route, 'en/')) {
            return [self::French, $route];
        }
        if ($route === 'en') {
            return [self::English, ''];
        }
        $parts = explode('/', $route);
        $page = array_search($parts[1], self::ENGLISH_SEGMENTS, true);

        return [self::English, $page === false ? null : implode('/', [$page, ...\array_slice($parts, 2)])];
    }

    /** Adresse d'une page (« tournoi/t1 », « » pour l'accueil) dans cette langue ; null si elle n'y existe pas. */
    public function path(string $page): ?string
    {
        if ($this === self::French) {
            return '/' . $page;
        }
        $parts = explode('/', $page);
        if ($page !== '' && !isset(self::ENGLISH_SEGMENTS[$parts[0]])) {
            return null;
        }

        return $page === '' ? '/en' : '/en/' . implode('/', [self::ENGLISH_SEGMENTS[$parts[0]], ...\array_slice($parts, 1)]);
    }

    /**
     * Adresse de l'application (« #/tournoi/t1 »), qui s'ouvre dans la langue de la page.
     *
     * @param array<string, string> $query autres paramètres de l'adresse
     */
    public function app(string $fragment, array $query = []): string
    {
        if ($this !== self::French) {
            $query = ['lang' => $this->value] + $query;
        }

        return '/' . ($query === [] ? '' : '?' . http_build_query($query, '', '&')) . $fragment;
    }

    public function label(): string
    {
        return match ($this) {
            self::French => 'Français',
            self::English => 'English',
        };
    }

    /** Code des balises Open Graph. */
    public function locale(): string
    {
        return match ($this) {
            self::French => 'fr_FR',
            self::English => 'en_GB',
        };
    }

    public function decimal(): string
    {
        return $this === self::French ? ',' : '.';
    }

    /** Coup en notation algébrique, avec les initiales de la langue : « Cf3 » en français, « Nf3 » en anglais (sanText() dans l'application). */
    public function san(string $san): string
    {
        return $this === self::French ? strtr($san, ['K' => 'R', 'Q' => 'D', 'R' => 'T', 'B' => 'F', 'N' => 'C']) : $san;
    }

    /** « 09/12/2026 » en français, « 9 December 2026 » en anglais, où l'ordre des chiffres prête à confusion. */
    public function day(int $timestamp): string
    {
        return gmdate($this === self::French ? 'd/m/Y' : 'j F Y', $timestamp);
    }

    /** Texte dans cette langue ; {0}, {1}… reçoivent les arguments. Rien n'est échappé ici. */
    public function tx(string $text, string|int ...$args): string
    {
        $holes = [];
        foreach (array_values($args) as $i => $arg) {
            $holes['{' . $i . '}'] = (string) $arg;
        }

        return strtr($this->words()[$text] ?? $text, $holes);
    }

    /** Singulier ou pluriel ; {n} reçoit le nombre. Zéro est singulier en français, pluriel en anglais. */
    public function txn(int|float $n, string $one, string $many): string
    {
        $single = $this === self::French ? $n < 2 : (float) $n === 1.0;

        return str_replace('{n}', str_replace('.', $this->decimal(), (string) $n), $this->tx($single ? $one : $many));
    }

    /** @return array<string, string> texte français → traduction */
    public function words(): array
    {
        /** @var array<string, array<string, string>> $loaded */
        static $loaded = [];

        return $loaded[$this->value] ??= $this === self::French ? [] : require __DIR__ . '/words/' . $this->value . '.php';
    }
}
