<?php

declare(strict_types=1);

namespace LeCercle\Admin;

use LeCercle\Shared\Access;
use LeCercle\Shared\AdminJournal;
use LeCercle\Shared\Clock;
use LeCercle\Shared\ConflictException;
use LeCercle\Shared\JournalLine;
use LeCercle\Shared\Members;
use LeCercle\Shared\Millis;
use LeCercle\Shared\NotFoundException;
use LeCercle\Shared\TransactionRunner;
use LeCercle\Shared\ValidationException;
use LeCercle\Shared\LoginPolicy;

final readonly class SecurityService
{
    private const BLOCK_MS = 3_600_000;
    private const MIN_FAILURES = 5;

    public function __construct(
        private Access $access,
        private Members $members,
        private Clock $clock,
        private AdminJournal $journal,
        private TransactionRunner $transactions,
        private SecurityStore $store,
        private string $address,
    ) {}

    /** @return array<string, mixed> */
    public function dashboard(): array
    {
        $this->access->admin();
        $date = $this->clock->now();
        $now = Millis::of($date);
        $rows = [];
        $blocked = 0;
        foreach ($this->store->sources($now) as $row) {
            $key = $row['key'];
            unset($row['key']);
            $blocked += $row['until'] === null ? 0 : 1;
            $rows[] = $row + ['source' => self::alias($key), 'own' => $key === LoginPolicy::addressKey($this->address)];
        }

        return $this->store->totals($now) + [
            'at' => $now, 'sources' => $rows, 'blocked' => $blocked,
            'minFailures' => self::MIN_FAILURES, 'automaticLimit' => LoginPolicy::MAX_PER_ADDRESS,
            'audience' => $this->store->audience($date),
        ];
    }

    public function changeBlock(string $source, bool $block): void
    {
        $admin = $this->access->admin();
        if (!preg_match('/\A[0-9a-f]{16}\z/', $source)) {
            throw new ValidationException('Source invalide.');
        }
        $this->transactions->run(function () use ($admin, $source, $block): void {
            $now = Millis::of($this->clock->now());
            foreach ($this->store->sources($now) as $row) {
                $key = $row['key'];
                if (self::alias($key) !== $source) {
                    continue;
                }
                if ($block) {
                    if ($this->address === '' || $key === LoginPolicy::addressKey($this->address)) {
                        throw new ConflictException('Impossible de bloquer ta propre connexion.');
                    }
                    if ($row['until'] !== null || $row['failures'] < self::MIN_FAILURES) {
                        throw new ConflictException('Cette source ne peut pas être bloquée.');
                    }
                    $this->store->block($key, $now, $now + self::BLOCK_MS);
                } else {
                    $this->store->unblock($key, $now);
                }
                $short = substr($source, 0, 10);
                $this->journal->record($admin->id, $block
                    ? JournalLine::of('Blocage 1 h de la source {0}', $short)
                    : JournalLine::of('Déblocage de la source {0}', $short));

                return;
            }
            throw new NotFoundException('Source absente ou expirée.');
        });
    }

    public function revoke(string $targetId): void
    {
        $admin = $this->access->admin();
        $this->transactions->run(function () use ($admin, $targetId): void {
            $target = $this->members->find($targetId) ?? throw new NotFoundException('Compte introuvable.');
            if ($target->id === $admin->id || $target->guest) {
                throw new ConflictException('Choisis un autre compte inscrit.');
            }
            $this->store->revoke($target->id);
            $this->journal->record($admin->id, JournalLine::of('Fermeture des sessions de {0}', $target->pseudo));
        });
    }

    private static function alias(string $key): string
    {
        return substr(hash('sha256', 'source:' . $key), 0, 16);
    }
}
