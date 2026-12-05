<?php

declare(strict_types=1);

/*
 * Écrit les leçons de l'Académie à partir de leurs sources :
 *   php bin/academy-lesson.php content/academy/sources/*.json
 *
 * Une source a la forme d'une leçon (docs/architecture/academie.md), mais ses
 * coups (« play », « find.accept », « find.then ») s'écrivent en notation
 * algébrique anglaise, comme dans un PGN : une chaîne « 1.e4 e5 2.Nf3 », numéros
 * de coups permis, ou une liste. Une question peut ajouter « mate »: n pour
 * lister les mats en n coups de la position. La leçon, en UCI, est écrite dans
 * content/academy/<id>.json ; le compte rendu affiche chaque étape en SAN.
 */

require __DIR__ . '/../vendor/autoload.php';

use LeCercle\Chess\AttackDetector;
use LeCercle\Chess\Move;
use LeCercle\Chess\MoveGenerator;
use LeCercle\Chess\Position;
use LeCercle\Chess\SanFormatter;

const START = 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1';
const OUT = __DIR__ . '/../content/academy';

/** Sans numéro de coup ni signe d'échec : « 12.Nxe5+ » devient « Nxe5 ». */
function bare(string $san): string
{
    return rtrim((string) preg_replace('/^\d+\.+/', '', $san), '+#!?');
}

/** @return list<string> */
function tokens(mixed $moves): array
{
    if ($moves === null) {
        return [];
    }
    if (is_array($moves)) {
        $moves = implode(' ', array_map(static fn(mixed $m): string => is_string($m) ? $m : '', $moves));
    }
    if (!is_string($moves)) {
        throw new RuntimeException('liste de coups attendue');
    }

    return array_values(array_filter(
        array_map(static fn(string $t): string => (string) preg_replace('/^\d+\.+/', '', $t), preg_split('/\s+/', trim($moves)) ?: []),
        static fn(string $t): bool => $t !== '',
    ));
}

/** Coup légal noté en SAN (ou en UCI) ; exception sinon. */
function moveOf(MoveGenerator $gen, SanFormatter $san, Position $p, string $token): Move
{
    foreach ($gen->legalMoves($p) as $m) {
        if (bare($san->format($p, $m)) === bare($token) || $m->toUci() === $token) {
            return $m;
        }
    }
    throw new RuntimeException("coup « $token » illégal dans " . $p->toFen());
}

function isMate(MoveGenerator $gen, Position $p): bool
{
    return $gen->legalMoves($p) === [] && $gen->isInCheck($p);
}

/** Le camp au trait mate-t-il en $n coups au plus, quoi que réponde l'adversaire ? */
function forcesMate(MoveGenerator $gen, Position $p, int $n): bool
{
    foreach ($gen->legalMoves($p) as $m) {
        if (mateAfter($gen, $p->apply($m), $n)) {
            return true;
        }
    }

    return false;
}

/** Position après un coup du camp qui attaque : mat, ou mat forcé dans le reste des $n coups. */
function mateAfter(MoveGenerator $gen, Position $after, int $n): bool
{
    $replies = $gen->legalMoves($after);
    if ($replies === []) {
        return $gen->isInCheck($after);
    }
    if ($n === 1) {
        return false;
    }
    foreach ($replies as $r) {
        if (!forcesMate($gen, $after->apply($r), $n - 1)) {
            return false;
        }
    }

    return true;
}

/** @param array<mixed> $a */
function text(array $a, string $key): string
{
    $v = $a[$key] ?? null;
    if (!is_string($v) || $v === '') {
        throw new RuntimeException("champ « $key » manquant");
    }

    return $v;
}

/** @return array<mixed> */
function readJson(string $file): array
{
    if (!is_file($file)) {
        throw new RuntimeException('fichier introuvable');
    }
    $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    if (!is_array($data)) {
        throw new RuntimeException('objet JSON attendu');
    }

    return $data;
}

/** JSON indenté de deux espaces, listes de coups sur une ligne, comme les leçons écrites à la main. */
function pretty(mixed $data): string
{
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $json = (string) preg_replace_callback('/^( +)/m', static fn(array $m): string => str_repeat(' ', intdiv(strlen($m[1]), 2)), $json);

    return (string) preg_replace_callback(
        '/\[\s*("[^"\]]*"(?:,\s*"[^"\]]*")*)\s*\]/',
        static fn(array $m): string => '[' . preg_replace('/,\s+/', ', ', $m[1]) . ']',
        $json,
    ) . "\n";
}

/** Convertit une source, écrit la leçon et renvoie le compte rendu. */
function convert(MoveGenerator $gen, SanFormatter $san, string $file): string
{
    $src = readJson($file);
    $id = text($src, 'id');
    $fen = is_string($src['fen'] ?? null) ? $src['fen'] : START;
    $p = Position::fromFen($fen);
    $rawSteps = $src['steps'] ?? null;
    if (!is_array($rawSteps)) {
        throw new RuntimeException('champ « steps » manquant');
    }
    $report = "== $id\n";
    $steps = [];
    foreach (array_values($rawSteps) as $i => $s) {
        if (!is_array($s)) {
            throw new RuntimeException('étape ' . ($i + 1) . ' : objet attendu');
        }
        $step = ['text' => text($s, 'text')];
        $line = [];
        if (isset($s['play'])) {
            $step['play'] = [];
            foreach (tokens($s['play']) as $t) {
                $m = moveOf($gen, $san, $p, $t);
                $line[] = $san->format($p, $m);
                $step['play'][] = $m->toUci();
                $p = $p->apply($m);
            }
        }
        if (isset($s['find'])) {
            $f = is_array($s['find']) ? $s['find'] : throw new RuntimeException('étape ' . ($i + 1) . ' : « find » invalide');
            $accept = array_map(static fn(string $t): Move => moveOf($gen, $san, $p, $t), tokens($f['accept'] ?? null));
            if ($accept === []) {
                throw new RuntimeException('étape ' . ($i + 1) . ' : aucun coup accepté');
            }
            $answer = $san->format($p, $accept[0]);
            $line[] = "[?$answer]";
            $depth = is_int($f['mate'] ?? null) ? $f['mate'] : (str_ends_with($answer, '#') ? 1 : 0);
            if ($depth > 0) {
                $mates = [];
                foreach ($gen->legalMoves($p) as $m) {
                    if (mateAfter($gen, $p->apply($m), $depth)) {
                        $mates[] = $m;
                    }
                }
                $line[] = '{mats en ' . $depth . ' : ' . implode(', ', array_map(static fn(Move $m): string => $san->format($p, $m), $mates)) . '}';
                $missing = array_diff(array_map(static fn(Move $m): string => $m->toUci(), $mates), array_map(static fn(Move $m): string => $m->toUci(), $accept));
                if ($missing !== []) {
                    $line[] = 'ATTENTION, mats non acceptés : ' . implode(', ', $missing);
                }
            }
            $p = $p->apply($accept[0]);
            $then = [];
            foreach (tokens($f['then'] ?? null) as $t) {
                $m = moveOf($gen, $san, $p, $t);
                $line[] = $san->format($p, $m);
                $then[] = $m->toUci();
                $p = $p->apply($m);
            }
            $step['find'] = ['accept' => array_map(static fn(Move $m): string => $m->toUci(), $accept), 'hint' => text($f, 'hint')];
            if ($then !== []) {
                $step['find']['then'] = $then;
            }
        }
        $steps[] = $step;
        $report .= sprintf("  %2d %s\n", $i + 1, implode(' ', $line));
    }
    $end = isMate($gen, $p) ? ' (mat)' : ($gen->isInCheck($p) ? ' (échec)' : '');
    $report .= '  fin : ' . $p->toFen() . $end . "\n";

    $lesson = ['id' => $id, 'kind' => text($src, 'kind'), 'title' => text($src, 'title'), 'summary' => text($src, 'summary'), 'fen' => $fen];
    if (isset($src['orientation'])) {
        $lesson['orientation'] = $src['orientation'];
    }
    $lesson['steps'] = $steps;
    file_put_contents(OUT . "/$id.json", pretty($lesson));

    return $report;
}

$files = array_slice($argv, 1);
if ($files === []) {
    fwrite(STDERR, "Usage : php bin/academy-lesson.php content/academy/sources/<id>.json…\n");
    exit(1);
}
$gen = new MoveGenerator(new AttackDetector());
$san = new SanFormatter($gen);
foreach ($files as $file) {
    try {
        echo convert($gen, $san, $file);
    } catch (Throwable $e) {
        fwrite(STDERR, basename($file) . ' : ' . $e->getMessage() . "\n");
        exit(1);
    }
}
