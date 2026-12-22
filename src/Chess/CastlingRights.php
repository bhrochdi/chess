<?php

declare(strict_types=1);

namespace LeCercle\Chess;

use InvalidArgumentException;

/**
 * Droits de roque des deux camps. La colonne de la tour de chaque droit est a ou h aux échecs classiques ;
 * aux échecs960 elle vient de la position de départ (`$rookFiles`, clés `K`, `Q`, `k`, `q`).
 */
final readonly class CastlingRights
{
    /** @param array<string, int>|null $rookFiles colonne (0 à 7) de la tour de chaque droit ; null = a et h */
    public function __construct(
        public bool $whiteKingside,
        public bool $whiteQueenside,
        public bool $blackKingside,
        public bool $blackQueenside,
        private ?array $rookFiles = null,
    ) {}

    /**
     * Mêmes droits, avec les colonnes de tour données ; sans effet si ce sont les colonnes classiques.
     *
     * @param array<string, int> $files
     */
    public function withRookFiles(array $files): self
    {
        $standard = ($files['K'] ?? 7) === 7 && ($files['Q'] ?? 0) === 0 && ($files['k'] ?? 7) === 7 && ($files['q'] ?? 0) === 0;

        return $standard ? $this : new self($this->whiteKingside, $this->whiteQueenside, $this->blackKingside, $this->blackQueenside, $files);
    }

    /** Vrai si les tours de roque sont celles des échecs classiques (colonnes a et h). */
    public function hasStandardFiles(): bool
    {
        return $this->rookFiles === null;
    }

    /** Colonne de la tour du roque $side de $c (0 à 7). */
    public function rookFile(Color $c, MoveFlag $side): int
    {
        $key = match ($side) {
            MoveFlag::CastleKingside => $c === Color::White ? 'K' : 'k',
            MoveFlag::CastleQueenside => $c === Color::White ? 'Q' : 'q',
            default => throw new InvalidArgumentException('Pas un roque.'),
        };

        return $this->rookFiles[$key] ?? ($side === MoveFlag::CastleKingside ? 7 : 0);
    }

    /** Champ FEN : sous-ensemble de « KQkq » sans doublon, ou « - ». */
    public static function fromFen(string $s): self
    {
        if ($s === '-') {
            return new self(false, false, false, false);
        }
        if (preg_match('/^[KQkq]{1,4}\z/', $s) !== 1 || strlen(count_chars($s, 3)) !== strlen($s)) {
            throw new InvalidArgumentException("Droits de roque FEN invalides : '{$s}'");
        }

        return new self(
            str_contains($s, 'K'),
            str_contains($s, 'Q'),
            str_contains($s, 'k'),
            str_contains($s, 'q'),
        );
    }

    public function toFen(): string
    {
        $fen = ($this->whiteKingside ? 'K' : '')
            . ($this->whiteQueenside ? 'Q' : '')
            . ($this->blackKingside ? 'k' : '')
            . ($this->blackQueenside ? 'q' : '');

        return $fen === '' ? '-' : $fen;
    }

    public function withoutColor(Color $c): self
    {
        return $c === Color::White
            ? new self(false, false, $this->blackKingside, $this->blackQueenside, $this->rookFiles)
            : new self($this->whiteKingside, $this->whiteQueenside, false, false, $this->rookFiles);
    }

    /** Retire le droit lié à la tour d'origine posée sur cette case (a1, h1, a8, h8 aux échecs classiques). */
    public function withoutRookSquare(Square $s): self
    {
        $rights = [
            [Color::White, MoveFlag::CastleKingside, $this->whiteKingside],
            [Color::White, MoveFlag::CastleQueenside, $this->whiteQueenside],
            [Color::Black, MoveFlag::CastleKingside, $this->blackKingside],
            [Color::Black, MoveFlag::CastleQueenside, $this->blackQueenside],
        ];
        $keep = [$this->whiteKingside, $this->whiteQueenside, $this->blackKingside, $this->blackQueenside];
        $changed = false;
        foreach ($rights as $i => [$color, $side, $held]) {
            $rank = $color === Color::White ? 0 : 7;
            if ($held && $s->rank() === $rank && $s->file() === $this->rookFile($color, $side)) {
                $keep[$i] = false;
                $changed = true;
            }
        }

        return $changed ? new self($keep[0], $keep[1], $keep[2], $keep[3], $this->rookFiles) : $this;
    }

    /** Vrai si le camp conserve le droit de roque du côté donné ; faux pour tout autre drapeau. */
    public function allows(Color $c, MoveFlag $side): bool
    {
        return match ($side) {
            MoveFlag::CastleKingside => $c === Color::White ? $this->whiteKingside : $this->blackKingside,
            MoveFlag::CastleQueenside => $c === Color::White ? $this->whiteQueenside : $this->blackQueenside,
            default => false,
        };
    }
}
