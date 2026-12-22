<?php

declare(strict_types=1);

namespace LeCercle\Chess;

use InvalidArgumentException;

/** Position d'une partie : échiquier, trait, droits de roque, prise en passant et compteurs. Immuable. */
final readonly class Position
{
    /**
     * @param array<int, ?Piece> $board Pièces indexées par Square::index() (0 à 63)
     * @param array<string, int> $kings Case de chaque roi (clé Color::value) ; absente si le roi a été pris
     */
    private function __construct(
        private array $board,
        private Color $sideToMove,
        private CastlingRights $castling,
        private ?Square $enPassant,
        private int $halfmoveClock,
        private int $fullmoveNumber,
        private array $kings,
        private bool $chess960 = false,
    ) {}

    public static function initial(): self
    {
        return self::fromFen('rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1');
    }

    /** Départ des échecs960 de numéro $id (0 à 959, numérotation de Scharnagl ; 518 est la position classique). */
    public static function chess960(int $id): self
    {
        if ($id < 0 || $id > 959) {
            throw new InvalidArgumentException("Numéro de position échecs960 invalide (0 à 959) : {$id}");
        }
        $back = array_fill(0, 8, '');
        $n = intdiv($id, 4);
        $back[2 * ($id % 4) + 1] = 'B';
        $back[2 * ($n % 4)] = 'B';
        $n = intdiv($n, 4);
        $back[self::emptyFiles($back)[$n % 6]] = 'Q';
        $n = intdiv($n, 6);
        $free = self::emptyFiles($back);
        foreach ([[0, 1], [0, 2], [0, 3], [0, 4], [1, 2], [1, 3], [1, 4], [2, 3], [2, 4], [3, 4]][$n] as $i) {
            $back[$free[$i]] = 'N';
        }
        foreach (self::emptyFiles($back) as $rank => $file) {
            $back[$file] = $rank === 1 ? 'K' : 'R';
        }
        $white = implode('', $back);

        return self::fromFen(strtolower($white) . '/pppppppp/8/8/8/8/PPPPPPPP/' . $white . ' w KQkq - 0 1', true);
    }

    /**
     * Colonnes encore libres de la première rangée, de gauche à droite.
     *
     * @param array<int, string> $back
     *
     * @return list<int>
     */
    private static function emptyFiles(array $back): array
    {
        return array_keys($back, '', true);
    }

    /** Vrai si la partie suit les règles des échecs960 : le roque se joue « roi sur sa tour » (e1h1). */
    public function isChess960(): bool
    {
        return $this->chess960;
    }

    /** @param bool $chess960 règles des échecs960 : roque depuis des colonnes quelconques, coup noté « roi sur sa tour » */
    public static function fromFen(string $fen, bool $chess960 = false): self
    {
        $fields = explode(' ', $fen);
        if (count($fields) !== 6) {
            throw new InvalidArgumentException("FEN invalide (6 champs attendus) : '{$fen}'");
        }
        [$placement, $side, $castling, $ep, $halfmove, $fullmove] = $fields;

        $ranks = explode('/', $placement);
        if (count($ranks) !== 8) {
            throw new InvalidArgumentException("FEN invalide (8 rangées attendues) : '{$fen}'");
        }

        $board = array_fill(0, 64, null);
        foreach ($ranks as $i => $row) {
            $rank = 7 - $i;
            $file = 0;
            foreach (str_split($row) as $c) {
                if ($c >= '1' && $c <= '8') {
                    $file += (int) $c;
                    continue;
                }
                if ($file > 7) {
                    throw new InvalidArgumentException("FEN invalide (rangée trop longue) : '{$row}'");
                }
                $board[Square::at($file, $rank)->index()] = Piece::fromFenChar($c);
                ++$file;
            }
            if ($file !== 8) {
                throw new InvalidArgumentException("FEN invalide (rangée de 8 cases attendue) : '{$row}'");
            }
        }

        $kings = [];
        foreach ([Color::White, Color::Black] as $kingColor) {
            $squares = array_keys(array_filter(
                $board,
                static fn(?Piece $p): bool => $p !== null && $p->type === PieceType::King && $p->color === $kingColor,
            ));
            if (count($squares) !== 1) {
                throw new InvalidArgumentException("FEN invalide (un roi exactement par camp attendu) : '{$fen}'");
            }
            $kings[$kingColor->value] = $squares[0];
        }

        $color = match ($side) {
            'w' => Color::White,
            'b' => Color::Black,
            default => throw new InvalidArgumentException("FEN invalide (trait) : '{$side}'"),
        };

        $enPassant = null;
        if ($ep !== '-') {
            if (preg_match('/^[a-h][36]\z/', $ep) !== 1) {
                throw new InvalidArgumentException("FEN invalide (prise en passant) : '{$ep}'");
            }
            // Les blancs au trait : la case est en rangée 6 ; les noirs : rangée 3.
            if ($ep[1] !== ($color === Color::White ? '6' : '3')) {
                throw new InvalidArgumentException("FEN invalide (prise en passant incohérente avec le trait) : '{$ep}'");
            }
            $enPassant = Square::fromAlgebraic($ep);
        }

        if (preg_match('/^(0|[1-9][0-9]{0,8})\z/', $halfmove) !== 1) {
            throw new InvalidArgumentException("FEN invalide (demi-coups) : '{$halfmove}'");
        }
        if (preg_match('/^[1-9][0-9]{0,8}\z/', $fullmove) !== 1) {
            throw new InvalidArgumentException("FEN invalide (numéro de coup) : '{$fullmove}'");
        }

        return new self(
            $board,
            $color,
            $chess960 ? self::chess960Castling($castling, $board, $kings) : CastlingRights::fromFen($castling),
            $enPassant,
            (int) $halfmove,
            (int) $fullmove,
            $kings,
            $chess960,
        );
    }

    /**
     * Droits de roque d'une position échecs960 : « KQkq » désigne la tour la plus éloignée du roi de son côté
     * (X-FEN), une lettre de colonne (« HAha », Shredder-FEN) désigne la tour de cette colonne.
     *
     * @param array<int, ?Piece> $board
     * @param array<string, int> $kings
     */
    private static function chess960Castling(string $field, array $board, array $kings): CastlingRights
    {
        if ($field === '-') {
            return new CastlingRights(false, false, false, false);
        }
        if (preg_match('/^[A-Ha-hKQkq]{1,4}\z/', $field) !== 1 || strlen(count_chars($field, 3)) !== strlen($field)) {
            throw new InvalidArgumentException("Droits de roque FEN invalides : '{$field}'");
        }
        $held = ['K' => false, 'Q' => false, 'k' => false, 'q' => false];
        $files = [];
        foreach (str_split($field) as $letter) {
            $color = ctype_upper($letter) ? Color::White : Color::Black;
            $rank = $color === Color::White ? 0 : 7;
            $kingFile = $kings[$color->value] % 8;
            if ($kings[$color->value] >> 3 !== $rank) {
                throw new InvalidArgumentException("Roque FEN impossible : le roi n'est pas sur sa rangée de départ : '{$field}'");
            }
            $rooks = [];
            for ($file = 0; $file < 8; ++$file) {
                $piece = $board[$file + 8 * $rank];
                if ($piece?->type === PieceType::Rook && $piece->color === $color) {
                    $rooks[] = $file;
                }
            }
            $upper = strtoupper($letter);
            if ($upper === 'K' || $upper === 'Q') {
                $side = $upper;
                $candidates = array_values(array_filter($rooks, static fn(int $f): bool => $side === 'K' ? $f > $kingFile : $f < $kingFile));
                $rookFile = $candidates === [] ? ($side === 'K' ? 7 : 0) : ($side === 'K' ? max($candidates) : min($candidates));
            } else {
                $rookFile = ord($upper) - ord('A');
                if (!in_array($rookFile, $rooks, true) || $rookFile === $kingFile) {
                    throw new InvalidArgumentException("Roque FEN impossible : pas de tour sur cette colonne : '{$field}'");
                }
                $side = $rookFile > $kingFile ? 'K' : 'Q';
            }
            $key = $color === Color::White ? $side : strtolower($side);
            $held[$key] = true;
            $files[$key] = $rookFile;
        }

        return (new CastlingRights($held['K'], $held['Q'], $held['k'], $held['q']))->withRookFiles($files);
    }

    /** Champ FEN des droits de roque : « KQkq » classique, lettre de colonne si la tour n'est pas la plus éloignée du roi. */
    private function castlingField(): string
    {
        if ($this->castling->hasStandardFiles()) {
            return $this->castling->toFen();
        }
        $out = $this->castlingLetter(Color::White, MoveFlag::CastleKingside, 'K')
            . $this->castlingLetter(Color::White, MoveFlag::CastleQueenside, 'Q')
            . $this->castlingLetter(Color::Black, MoveFlag::CastleKingside, 'k')
            . $this->castlingLetter(Color::Black, MoveFlag::CastleQueenside, 'q');

        return $out === '' ? '-' : $out;
    }

    /** Lettre FEN d'un droit de roque, vide s'il est perdu. */
    private function castlingLetter(Color $color, MoveFlag $side, string $letter): string
    {
        if (!$this->castling->allows($color, $side)) {
            return '';
        }
        $rank = $color === Color::White ? 0 : 7;
        $kingFile = ($this->kings[$color->value] ?? 4) % 8;
        $file = $this->castling->rookFile($color, $side);
        // Une autre tour du même camp plus loin du roi rendrait « K » ou « Q » ambigu.
        $step = $side === MoveFlag::CastleKingside ? 1 : -1;
        for ($f = $file + $step; $f >= 0 && $f < 8 && $f !== $kingFile; $f += $step) {
            $piece = $this->board[$f + 8 * $rank];
            if ($piece !== null && $piece->type === PieceType::Rook && $piece->color === $color) {
                $name = Square::at($file, 0)->toAlgebraic()[0];

                return $color === Color::White ? strtoupper($name) : $name;
            }
        }

        return $letter;
    }

    public function toFen(): string
    {
        return $this->fenFields($this->enPassant) . ' ' . $this->halfmoveClock . ' ' . $this->fullmoveNumber;
    }

    /** La prise en passant distingue deux positions seulement si elle est légale. */
    public function repetitionKey(): string
    {
        $target = $this->enPassant;
        if ($target !== null) {
            $moves = new MoveGenerator(new AttackDetector());
            $back = $this->sideToMove === Color::White ? -1 : 1;
            foreach ([-1, 1] as $file) {
                $from = $target->offset($file, $back);
                if ($from === null || $this->pieceAt($from)?->type !== PieceType::Pawn) {
                    continue;
                }
                foreach ($moves->legalMovesFrom($this, $from) as $move) {
                    if ($move->flag === MoveFlag::EnPassant) {
                        return $this->fenFields($target);
                    }
                }
            }
        }

        return $this->fenFields(null);
    }

    private function fenFields(?Square $target): string
    {
        $rows = [];
        for ($rank = 7; $rank >= 0; --$rank) {
            $row = '';
            $empty = 0;
            for ($file = 0; $file < 8; ++$file) {
                $piece = $this->board[$file + 8 * $rank];
                if ($piece === null) {
                    ++$empty;
                    continue;
                }
                $row .= ($empty > 0 ? (string) $empty : '') . $piece->toFenChar();
                $empty = 0;
            }
            $rows[] = $row . ($empty > 0 ? (string) $empty : '');
        }

        return implode('/', $rows)
            . ' ' . $this->sideToMove->value
            . ' ' . $this->castlingField()
            . ' ' . ($target?->toAlgebraic() ?? '-');
    }

    public function pieceAt(Square $s): ?Piece
    {
        return $this->board[$s->index()];
    }

    public function sideToMove(): Color
    {
        return $this->sideToMove;
    }

    public function castling(): CastlingRights
    {
        return $this->castling;
    }

    public function enPassant(): ?Square
    {
        return $this->enPassant;
    }

    public function halfmoveClock(): int
    {
        return $this->halfmoveClock;
    }

    public function fullmoveNumber(): int
    {
        return $this->fullmoveNumber;
    }

    public function kingSquare(Color $c): ?Square
    {
        $index = $this->kings[$c->value] ?? null;

        return $index === null ? null : Square::fromIndex($index);
    }

    /** Joue le coup sans vérifier sa légalité. */
    public function apply(Move $m): self
    {
        $piece = $this->board[$m->from->index()];
        if ($piece === null) {
            throw new InvalidArgumentException('Aucune pièce sur la case de départ : ' . $m->toUci());
        }

        if ($this->chess960 && ($m->flag === MoveFlag::CastleKingside || $m->flag === MoveFlag::CastleQueenside)) {
            return $this->applyCastling960($m, $piece);
        }

        $board = $this->board;
        $victim = $board[$m->to->index()];
        $captured = $victim !== null || $m->flag === MoveFlag::EnPassant;

        $kings = $this->kings;
        if ($victim?->type === PieceType::King) {
            unset($kings[$victim->color->value]);
        }
        if ($piece->type === PieceType::King) {
            $kings[$piece->color->value] = $m->to->index();
        }

        $board[$m->from->index()] = null;
        $board[$m->to->index()] = $m->promotion === null ? $piece : new Piece($m->promotion, $piece->color);

        if ($m->flag === MoveFlag::EnPassant) {
            $board[Square::at($m->to->file(), $m->from->rank())->index()] = null;
        } elseif ($m->flag === MoveFlag::CastleKingside || $m->flag === MoveFlag::CastleQueenside) {
            $rank = $m->from->rank();
            $kingside = $m->flag === MoveFlag::CastleKingside;
            $rookFrom = Square::at($kingside ? 7 : 0, $rank)->index();
            $rookTo = Square::at($kingside ? 5 : 3, $rank)->index();
            $board[$rookTo] = $board[$rookFrom];
            $board[$rookFrom] = null;
        }

        $castling = $this->castling;
        if ($piece->type === PieceType::King) {
            $castling = $castling->withoutColor($piece->color);
        }
        $castling = $castling->withoutRookSquare($m->from)->withoutRookSquare($m->to);

        $enPassant = null;
        if ($m->flag === MoveFlag::DoublePush) {
            $enPassant = Square::at($m->from->file(), intdiv($m->from->rank() + $m->to->rank(), 2));
        }

        $resetClock = $piece->type === PieceType::Pawn || $captured;

        return new self(
            $board,
            $this->sideToMove->opponent(),
            $castling,
            $enPassant,
            $resetClock ? 0 : $this->halfmoveClock + 1,
            $this->fullmoveNumber + ($this->sideToMove === Color::Black ? 1 : 0),
            $kings,
            $this->chess960,
        );
    }

    /**
     * Roque des échecs960 : le coup désigne la case de la tour ($m->to). Le roi finit en g (petit roque) ou c
     * (grand roque), la tour en f ou d ; l'un ou l'autre peut déjà y être, ou la tour être sur la case du roi d'arrivée.
     */
    private function applyCastling960(Move $m, Piece $king): self
    {
        $rank = $m->from->rank();
        $kingside = $m->flag === MoveFlag::CastleKingside;
        $kingTo = Square::at($kingside ? 6 : 2, $rank)->index();
        $rookTo = Square::at($kingside ? 5 : 3, $rank)->index();
        $board = $this->board;
        $rook = $board[$m->to->index()];
        $board[$m->from->index()] = null;
        $board[$m->to->index()] = null;
        $board[$kingTo] = $king;
        $board[$rookTo] = $rook;
        $kings = $this->kings;
        $kings[$king->color->value] = $kingTo;

        return new self(
            $board,
            $this->sideToMove->opponent(),
            $this->castling->withoutColor($king->color),
            null,
            $this->halfmoveClock + 1,
            $this->fullmoveNumber + ($this->sideToMove === Color::Black ? 1 : 0),
            $kings,
            true,
        );
    }
}
