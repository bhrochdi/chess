<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Academy;

use LeCercle\Academy\LessonCheck;
use LeCercle\Academy\LessonEditor;
use LeCercle\Academy\LessonForm;
use LeCercle\Academy\LessonFrames;
use LeCercle\Academy\LessonStatus;
use LeCercle\Shared\Access;
use LeCercle\Shared\ConflictException;
use LeCercle\Shared\ForbiddenException;
use LeCercle\Shared\ValidationException;
use LeCercle\Tests\Support\ArrayLessonRepository;
use LeCercle\Tests\Support\FakeSession;
use LeCercle\Tests\Support\FixedClock;
use LeCercle\Tests\Support\ImmediateTransactionRunner;
use LeCercle\Tests\Support\InMemoryMembers;
use LeCercle\Tests\Support\MemberFactory;
use LeCercle\Tests\Support\RecordingAdminJournal;
use LeCercle\Tests\Support\TrackingTransactionRunner;
use LeCercle\Tests\Support\TransactionAwareAdminJournal;
use PHPUnit\Framework\TestCase;

final class LessonEditorTest extends TestCase
{
    private const ADMIN = 'u000000000009';
    private const MEMBER = 'u000000000001';
    private const START = 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1';

    private ArrayLessonRepository $repo;
    private RecordingAdminJournal $journal;
    private FakeSession $session;
    private LessonEditor $editor;

    protected function setUp(): void
    {
        $this->repo = new ArrayLessonRepository();
        $this->journal = new RecordingAdminJournal();
        $this->session = new FakeSession(self::ADMIN);
        $members = new InMemoryMembers(MemberFactory::admin(self::ADMIN), MemberFactory::user(self::MEMBER));
        $this->editor = new LessonEditor(
            $this->repo,
            LessonForm::standard(),
            LessonCheck::standard(),
            LessonFrames::standard(),
            new Access($this->session, $members),
            $this->journal,
            new FixedClock(new \DateTimeImmutable('2026-12-07 10:00:00.000', new \DateTimeZone('UTC'))),
            new ImmediateTransactionRunner(),
        );
    }

    /** @return array<string, mixed> */
    private static function input(string $title = 'Le coup du berger', string $kind = 'piege', string $play = '1.e4 e5'): array
    {
        return [
            'kind' => $kind, 'title' => $title, 'summary' => 'Un mat rapide.', 'fen' => self::START, 'orientation' => 'white',
            'steps' => [
                ['type' => 'explication', 'text' => 'Les deux camps ouvrent.', 'play' => $play],
                ['type' => 'question', 'text' => 'À toi.', 'accept' => 'Qh5 Bc4', 'hint' => 'La dame sort.', 'reply' => 'Nc6'],
            ],
        ];
    }

    public function testMemberIsRefused(): void
    {
        $this->session->logIn(self::MEMBER);
        $this->expectException(ForbiddenException::class);
        $this->editor->list();
    }

    public function testCreateMakesDraftAndJournals(): void
    {
        $created = $this->editor->create(self::input());

        self::assertSame('le-coup-du-berger', $created['lesson']['id']);
        self::assertSame('draft', $created['lesson']['status']);
        self::assertSame('e4 e5', $created['lesson']['steps'][0]['play']);
        self::assertSame('Qh5 Bc4', $created['lesson']['steps'][1]['accept']);
        self::assertSame('Nc6', $created['lesson']['steps'][1]['reply']);
        self::assertSame(LessonStatus::Draft, $this->repo->get('le-coup-du-berger')?->status);
        self::assertSame([['actor' => self::ADMIN, 'action' => 'Création de la leçon « Le coup du berger »']], $this->journal->entries);
    }

    public function testCreateWithTakenSlugAddsSuffix(): void
    {
        $this->editor->create(self::input('Le clouage'));
        $second = $this->editor->create(self::input('Le clouage'));

        self::assertSame('le-clouage-2', $second['lesson']['id']);
        self::assertCount(2, $this->repo->records);
    }

    public function testTitleWithoutLetterRefused(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Titre sans lettre ni chiffre.');
        $this->editor->create(self::input('!!!'));
    }

    public function testIllegalMoveBlocksSave(): void
    {
        $input = self::input();
        $input['steps'][1]['accept'] = 'Ke5';
        try {
            $this->editor->create($input);
            self::fail('Coup illégal attendu.');
        } catch (ValidationException $e) {
            self::assertStringContainsString('Étape 2', $e->getMessage());
            self::assertStringContainsString('« Ke5 »', $e->getMessage());
        }
        self::assertSame([], $this->repo->records);
    }

    public function testEachErrorHasItsOwnLine(): void
    {
        $input = self::input('Le coup Qh5');
        $input['summary'] = 'Un mat par Bc4.';
        try {
            $this->editor->create($input);
            self::fail('Refus attendu.');
        } catch (ValidationException $e) {
            self::assertSame([
                'Titre : coup en notation anglaise (« Qh5 ») ; écris-le à la française (R, D, T, F, C).',
                'Résumé : coup en notation anglaise (« Bc4 ») ; écris-le à la française (R, D, T, F, C).',
            ], explode("\n", $e->getMessage()));
        }
        self::assertSame([], $this->journal->entries);
    }

    public function testUpdateKeepsIdAndStatus(): void
    {
        $id = $this->editor->create(self::input())['lesson']['id'];
        $this->editor->setStatus($id, 'published');

        $updated = $this->editor->update($id, self::input('Le berger, revu'));

        self::assertSame($id, $updated['lesson']['id']);
        self::assertSame('published', $updated['lesson']['status']);
        self::assertSame('Le berger, revu', $this->repo->get($id)?->lesson->title);
    }

    public function testDeletePublishedRefused(): void
    {
        $id = $this->editor->create(self::input())['lesson']['id'];
        $this->editor->setStatus($id, 'published');

        $this->expectException(ConflictException::class);
        $this->expectExceptionMessage('Dépublie la leçon avant de la supprimer.');
        $this->editor->delete($id);
    }

    public function testDeleteDraft(): void
    {
        $id = $this->editor->create(self::input())['lesson']['id'];
        $this->editor->delete($id);

        self::assertNull($this->repo->get($id));
    }

    public function testPreviewReportsErrorsWithoutThrowing(): void
    {
        $preview = $this->editor->preview(self::input(play: 'e4 Ke5'));

        self::assertSame([], $preview['steps']);
        self::assertStringContainsString('« Ke5 »', $preview['errors'][0]);
    }

    public function testPreviewGivesEachStepPosition(): void
    {
        $preview = $this->editor->preview(self::input());

        self::assertSame([], $preview['errors']);
        self::assertCount(2, $preview['steps']);
        self::assertSame('rnbqkbnr/pppp1ppp/8/4p3/4P3/8/PPPP1PPP/RNBQKBNR w KQkq e6 0 2', $preview['steps'][0]['fen']);
        self::assertSame('e7e5', $preview['steps'][0]['lastMove']);
    }

    public function testPreviewGivesLegalMovesAndReplyPosition(): void
    {
        $steps = $this->editor->preview(self::input())['steps'];

        self::assertSame('Nf3', $steps[0]['legal']['g1f3']);
        self::assertArrayNotHasKey('replyFen', $steps[0]);
        self::assertSame('Qh5', $steps[1]['legal']['d1h5']);
        // Après 1.e4 e5, premier coup accepté Qh5 : les Noirs jouent.
        self::assertSame('rnbqkbnr/pppp1ppp/8/4p2Q/4P3/8/PPPP1PPP/RNB1KBNR b KQkq - 1 2', $steps[1]['replyFen'] ?? null);
        self::assertSame('Nc6', ($steps[1]['replyLegal'] ?? [])['b8c6'] ?? null);
    }

    /** Une leçon qu'on commence à écrire est incomplète : l'échiquier doit pourtant pouvoir jouer. */
    public function testPreviewOfUnfinishedLessonStillGivesPositions(): void
    {
        $input = self::input('');
        $input['summary'] = '';
        $input['steps'][0]['text'] = '';
        $input['steps'][1]['accept'] = '';
        $input['steps'][1]['hint'] = '';

        $preview = $this->editor->preview($input);

        self::assertNotSame([], $preview['errors']);
        self::assertCount(2, $preview['steps']);
        self::assertSame('Qh5', $preview['steps'][1]['legal']['d1h5']);
        self::assertArrayNotHasKey('replyFen', $preview['steps'][1]);
    }

    public function testMoveSwapsWithinKind(): void
    {
        $a = $this->editor->create(self::input('A'))['lesson']['id'];
        $b = $this->editor->create(self::input('B'))['lesson']['id'];
        $this->editor->create(self::input('C', 'cours'));

        $list = $this->editor->move($b, 'up');

        $pieges = array_values(array_filter($list, static fn(array $l): bool => $l['kind'] === 'piege'));
        self::assertSame([$b, $a], array_column($pieges, 'id'));
    }

    /** Le journal s'écrit dans la même transaction que la leçon : l'un ne va pas sans l'autre. */
    public function testJournalWrittenInsideTheTransaction(): void
    {
        $runner = new TrackingTransactionRunner();
        $journal = new TransactionAwareAdminJournal($runner);
        $members = new InMemoryMembers(MemberFactory::admin(self::ADMIN));
        $editor = new LessonEditor(
            $this->repo,
            LessonForm::standard(),
            LessonCheck::standard(),
            LessonFrames::standard(),
            new Access($this->session, $members),
            $journal,
            new FixedClock(new \DateTimeImmutable('2026-12-07 10:00:00.000', new \DateTimeZone('UTC'))),
            $runner,
        );

        $id = $editor->create(self::input())['lesson']['id'];
        $editor->update($id, self::input());
        $editor->setStatus($id, 'published');
        $editor->setStatus($id, 'draft');
        $editor->delete($id);

        self::assertCount(5, $journal->entries);
        foreach ($journal->entries as $entry) {
            self::assertTrue($entry['inside'], $entry['action']);
        }
    }
}
