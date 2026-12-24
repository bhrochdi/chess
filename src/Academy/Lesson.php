<?php

declare(strict_types=1);

namespace LeCercle\Academy;

use LeCercle\Chess\Position;
use LeCercle\Shared\ValidationException;

/** Leçon de l'Académie, lue depuis son fichier JSON. Seule la forme est vérifiée ici ; les coups, par LessonFrames. */
final readonly class Lesson
{
    /**
     * @param list<Step> $steps
     * @param string|null $slug son nom dans l'adresse de sa page traduite ; null en français, où c'est $id, et sans traduction
     */
    public function __construct(
        public string $id,
        public LessonKind $kind,
        public string $title,
        public string $summary,
        public string $fen,
        public string $orientation,
        public array $steps,
        public ?string $slug = null,
    ) {}

    /** @param array<mixed> $data */
    public static function fromArray(array $data): self
    {
        $id = \is_string($data['id'] ?? null) ? $data['id'] : '';
        $fail = static fn(string $why): ValidationException => new ValidationException("Leçon « $id » : $why");

        if (preg_match('/\A[a-z0-9-]{1,64}\z/', $id) !== 1) {
            throw $fail('identifiant invalide (minuscules, chiffres et tirets, 64 au plus).');
        }
        $kind = LessonKind::tryFrom(\is_string($data['kind'] ?? null) ? $data['kind'] : '') ?? throw $fail('genre inconnu.');
        $title = self::text($data, 'title') ?? throw $fail('titre manquant.');
        $summary = self::text($data, 'summary') ?? throw $fail('résumé manquant.');
        $orientation = $data['orientation'] ?? 'white';
        if ($orientation !== 'white' && $orientation !== 'black') {
            throw $fail('orientation « white » ou « black » attendue.');
        }
        $fen = \is_string($data['fen'] ?? null) ? $data['fen'] : '';
        try {
            Position::fromFen($fen);
        } catch (\InvalidArgumentException) {
            throw $fail('position de départ (FEN) invalide.');
        }

        $rawSteps = $data['steps'] ?? null;
        if (!\is_array($rawSteps) || $rawSteps === [] || !array_is_list($rawSteps)) {
            throw $fail('au moins une étape attendue.');
        }
        $steps = [];
        foreach ($rawSteps as $i => $raw) {
            $where = 'étape ' . ($i + 1) . ', ';
            if (!\is_array($raw)) {
                throw $fail($where . 'objet attendu.');
            }
            $text = self::text($raw, 'text') ?? throw $fail($where . 'texte manquant.');
            $play = self::moves($raw, 'play') ?? throw $fail($where . 'liste de coups « play » invalide.');
            $find = null;
            if (\array_key_exists('find', $raw)) {
                $f = $raw['find'];
                $accept = \is_array($f) ? self::moves($f, 'accept') : null;
                if ($accept === null || $accept === []) {
                    throw $fail($where . 'question sans coup accepté.');
                }
                $hint = self::text($f, 'hint') ?? throw $fail($where . 'question sans indice.');
                $then = self::moves($f, 'then') ?? throw $fail($where . 'liste de coups « then » invalide.');
                $find = new Find($accept, $hint, $then);
            }
            $steps[] = new Step($text, $play, $find);
        }

        return new self($id, $kind, $title, $summary, $fen, $orientation, $steps);
    }

    public function count(): int
    {
        return \count($this->steps);
    }

    /** @param array<mixed> $data */
    private static function text(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return \is_string($value) && trim($value) !== '' ? $value : null;
    }

    /**
     * @param array<mixed> $data
     *
     * @return list<string>|null null si la clé est présente mais n'est pas une liste de chaînes
     */
    private static function moves(array $data, string $key): ?array
    {
        $value = $data[$key] ?? [];
        if (!\is_array($value) || !array_is_list($value)) {
            return null;
        }
        foreach ($value as $move) {
            if (!\is_string($move)) {
                return null;
            }
        }

        /** @var list<string> $value */
        return $value;
    }
}
