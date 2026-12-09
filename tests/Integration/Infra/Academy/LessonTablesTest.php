<?php

declare(strict_types=1);

namespace LeCercle\Tests\Integration\Infra\Academy;

use LeCercle\Tests\Integration\DatabaseTestCase;

/** Migration 601 : les leçons et leurs étapes, sur les deux moteurs. */
final class LessonTablesTest extends DatabaseTestCase
{
    public function testTablesExist(): void
    {
        self::assertContains('academy_lessons', self::tableNames());
        self::assertContains('academy_steps', self::tableNames());
        self::assertSame(
            ['id', 'kind', 'title', 'summary', 'fen', 'orientation', 'status', 'position', 'created_by', 'created_at', 'updated_at'],
            self::columnNames('academy_lessons'),
        );
        self::assertSame(
            ['lesson_id', 'idx', 'body', 'play', 'accept', 'hint', 'reply'],
            self::columnNames('academy_steps'),
        );
    }

    public function testStepsGoWithTheirLesson(): void
    {
        $pdo = self::pdo();
        $pdo->exec("INSERT INTO academy_lessons (id, kind, title, summary, fen, orientation, status, position, created_by, created_at, updated_at)
                    VALUES ('essai', 'cours', 'Essai', 'Résumé', '8/8/8/8/8/8/8/K6k w - - 0 1', 'white', 'draft', 0, NULL,
                            '2026-12-07 10:00:00.000', '2026-12-07 10:00:00.000')");
        $insertStep = $pdo->prepare("INSERT INTO academy_steps (lesson_id, idx, body, play, accept, hint, reply) VALUES ('essai', ?, 'Texte', '', '', NULL, '')");
        $insertStep->execute([0]);
        $insertStep->execute([1]);

        $pdo->exec("DELETE FROM academy_lessons WHERE id = 'essai'");

        $count = $pdo->query('SELECT COUNT(*) FROM academy_steps');
        self::assertNotFalse($count);
        self::assertSame(0, (int) $count->fetchColumn());
    }
}
