<?php

declare(strict_types=1);

namespace LeCercle\Infra\Analysis;

use LeCercle\Game\AnalysisRepository;
use LeCercle\Infra\Db\Driver;
use LeCercle\Shared\Millis;

/** Analyses de parties, une ligne par partie dans `game_analysis` ; le contenu est du JSON. */
final class PdoAnalysisRepository implements AnalysisRepository
{
    public function __construct(private readonly \PDO $pdo) {}

    public function find(string $gameId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT data FROM game_analysis WHERE game_id = ?');
        $stmt->execute([$gameId]);
        $data = $stmt->fetchColumn();
        if (!\is_string($data)) {
            return null;
        }
        $analysis = json_decode($data, true, 16, JSON_THROW_ON_ERROR);

        return \is_array($analysis) ? $analysis : null;
    }

    public function save(string $gameId, array $analysis, \DateTimeImmutable $at): void
    {
        $insert = match (Driver::of($this->pdo)) {
            Driver::Mysql => 'INSERT IGNORE INTO game_analysis (game_id, data, created_at) VALUES (?, ?, ?)',
            Driver::Sqlite => 'INSERT OR IGNORE INTO game_analysis (game_id, data, created_at) VALUES (?, ?, ?)',
        };
        $this->pdo->prepare($insert)->execute([
            $gameId,
            json_encode($analysis, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            Millis::of($at),
        ]);
    }
}
