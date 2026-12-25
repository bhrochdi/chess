<?php

declare(strict_types=1);

namespace LeCercle\Infra\Pages;

/** Ce que les pages publiques d'une langue lisent : des vues déjà prêtes, jamais d'écriture ni de donnée privée. */
interface PublicData
{
    /** @return list<array<string, mixed>> résumés de tournois (id, name, format, tc, status, playerCount, startedAt) */
    public function tournaments(): array;

    /** @return array<string, mixed>|null le tournoi vu par un visiteur anonyme, ou null s'il n'existe pas */
    public function tournament(string $id): ?array;

    /**
     * Leçons publiées qui ont une page dans cette langue. `slug` : le nom de la leçon dans l'adresse de cette page, l'identifiant en français.
     * `modified` : jour (UTC) de sa dernière modification dans l'administration.
     *
     * @return list<array{id: string, slug: string, kind: string, title: string, summary: string, modified?: string|null}>
     */
    public function lessons(): array;

    /**
     * Une leçon publiée et toutes ses étapes, sans les indices ; null si elle n'existe pas. `place` et `total` : son rang
     * dans son genre ; `previous` et `next` : ses voisines dans la liste ; `alternates` : son nom dans chaque langue où elle a une page.
     *
     * D'une étape : `start`, la position d'avant ses coups ; `played`, ces coups ; `fen` et `last`, la position montrée et le
     * dernier coup (UCI) ; `answer`, la réponse à sa question et la réplique, vide sans question ; `others`, les autres coups
     * acceptés. Les coups sont en notation algébrique anglaise. `end` : la position finale d'une leçon qui s'achève sur une
     * question, donc sans étape pour la montrer ; null sinon.
     *
     * @return array{id: string, slug: string, alternates?: array<string, string>, kind: string, title: string, summary: string, place: int, total: int, orientation: string, steps: non-empty-list<array{text: string, start: string, played: list<string>, fen: string, last: string|null, answer: list<string>, others: list<string>}>, end: array{fen: string, last: string}|null, previous: array{slug: string, title: string}|null, next: array{slug: string, title: string}|null}|null
     */
    public function lesson(string $slug): ?array;

    /**
     * L'énoncé du problème du jour, sans aucun indice, et celui de la veille avec sa solution : coups en notation
     * algébrique (`line`), nombre de réponses possibles au coup clé (`replies`), dernier coup (UCI) et position du mat.
     *
     * @return array{today: array{day: string, fen: string, side: string, mateIn: int}, yesterday: array{day: string, fen: string, side: string, mateIn: int, line: list<string>, replies: int, last: string, final: string}|null}
     */
    public function puzzle(): array;

    /** Jour (UTC, « 2026-12-25 ») du problème en cours : la page du problème change chaque nuit. */
    public function puzzleDay(): string;

    /** @return list<array{q: string, a: string}> questions fréquentes de l'aide, réponses en texte brut */
    public function faq(): array;

    /**
     * Articles du blog, du plus récent au plus ancien. `modified` : null tant que l'article est celui du jour de sa publication. `alternates` : le nom de l'article dans chaque langue où il existe.
     *
     * @return list<array{slug: string, title: string, description: string, published: string, modified?: string|null, lesson: string|null, alternates?: array<string, string>}>
     */
    public function articles(): array;

    /** @return array{slug: string, title: string, description: string, published: string, modified?: string|null, lesson: string|null, alternates?: array<string, string>, body: string}|null */
    public function article(string $slug): ?array;

    /** @return string|null texte (HTML) de la politique de confidentialité ou des conditions d'utilisation, `confidentialite` ou `conditions` */
    public function legal(string $page): ?string;

    /** @return array<string, mixed>|null une partie en ligne vue par un visiteur anonyme, ou null si elle n'existe pas ou n'est pas publique */
    public function game(string $id): ?array;
}
