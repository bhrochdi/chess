<?php

declare(strict_types=1);

namespace LeCercle\Tests\Integration\Infra\Db;

use LeCercle\Infra\Db\Driver;
use LeCercle\Infra\Db\Migrator;
use LeCercle\Tests\Integration\DatabaseTestCase;
use LeCercle\Tests\Integration\TestDatabase;
use PDO;

final class InitialSchemaTest extends DatabaseTestCase
{
    private const ROOT = __DIR__ . '/../../../..';
    private const ADOPT_TABLE = 'schema_migrations_adopt';
    private const TEMP_DIR = __DIR__ . '/../../../../build/tests/initial-schema';

    protected function tearDown(): void
    {
        $pdo = self::pdo();
        $pdo->exec('DROP TABLE IF EXISTS ' . self::ADOPT_TABLE);
        if (TestDatabase::driver() === Driver::Sqlite) {
            return;
        }
        // Laisse la base entièrement migrée, comme TestDatabase la fournit aux autres tests.
        self::dropDataTables();
        $pdo->exec('DELETE FROM schema_migrations');
        (new Migrator($pdo, self::ROOT . '/sql/migrations'))->migrate();
        if (is_dir(self::TEMP_DIR)) {
            array_map('unlink', glob(self::TEMP_DIR . '/*') ?: []);
            rmdir(self::TEMP_DIR);
        }
    }

    public function testTablesExistAfterMigration(): void
    {
        $tables = self::tableNames();

        foreach (['users', 'schema_migrations'] as $table) {
            self::assertContains($table, $tables);
        }
        $first = TestDatabase::driver() === Driver::Sqlite ? '503-schema-complet' : '001-schema-initial';
        self::assertContains($first, self::column('SELECT name FROM schema_migrations'));
    }

    /** Les deux moteurs ont les mêmes tables et les mêmes colonnes. */
    public function testSchemaMatchesTheOtherEngine(): void
    {
        $expected = [
            'academy_lessons' => 'id,kind,title,summary,fen,orientation,status,position,created_by,created_at,updated_at',
            'academy_progress' => 'user_id,lesson_id,step_reached,wrong_answers,solutions_shown,started_at,updated_at,finished_at',
            'academy_steps' => 'lesson_id,idx,body,play,accept,hint,reply',
            'admin_log' => 'id,actor_id,action,created_at',
            'archived_stats' => 'user_id,wins,losses,draws',
            'audience_daily' => 'visit_day,screen,visits',
            'direct_messages' => 'id,sender_id,recipient_id,body,created_at',
            'dm_reads' => 'user_id,peer_id,last_read_id',
            'email_confirmations' => 'token_hash,user_id,expires_at',
            'game_analysis' => 'game_id,data,created_at',
            'game_comments' => 'id,game_id,author_id,body,created_at',
            'game_moves' => 'game_id,ply,uci,san,white_ms,black_ms,played_at',
            'games' => 'id,mode,status,owner_id,white_id,black_id,ai_level,tc_base,tc_inc,white_ms,black_ms,clock_running,clock_since,draw_offer,result,reason,created_at,updated_at,rematch_of,invited_id,start_fen',
            'google_accounts' => 'google_id,user_id,linked_at',
            'google_holds' => 'token_hash,google_id,email,expires_at',
            'login_attempts' => 'attempt_key,attempted_at',
            'password_resets' => 'token_hash,user_id,expires_at',
            'puzzle_solves' => 'user_id,day,solved_at',
            'rating_history' => 'id,user_id,game_id,rating,delta,created_at',
            'room_messages' => 'id,room_id,author_id,body,created_at',
            'rooms' => 'id,name,description,position,archived,created_by,created_at',
            'schema_migrations' => 'name,applied_at',
            'security_blocks' => 'attempt_key,expires_at',
            'throttle_hits' => 'id,hit_key,hit_at',
            'tournament_pairings' => 'tournament_id,round,board,white_id,black_id,result,game_id',
            'tournament_players' => 'tournament_id,user_id,seq',
            'tournaments' => 'id,name,description,format,tc_base,tc_inc,status,registration_open,planned_rounds,current_round,created_by,created_at,started_at,finished_at',
            'users' => 'id,pseudo,email,provider,role,pass_hash,banned,created_at,last_seen_at,session_version,email_confirmed_at,rating,bio,avatar_url',
        ];
        $actual = [];
        foreach (self::tableNames() as $table) {
            if ($table !== 'sqlite_sequence') {
                $actual[$table] = implode(',', self::columnNames($table));
            }
        }
        ksort($actual);

        self::assertSame($expected, $actual);
    }

    public function testOldTablesAreGoneAfterAllMigrations(): void
    {
        $tables = self::tableNames();

        self::assertNotContains('kv_store', $tables);
        self::assertNotContains('stat_records', $tables);
    }

    public function testUnusedUserColumnsAreGoneAfterAllMigrations(): void
    {
        $columns = self::columnNames('users');

        foreach (['stats', 'legacy_salt', 'legacy_hash'] as $column) {
            self::assertNotContains($column, $columns);
        }
    }

    public function testInitialMigrationAdoptsExistingSchema(): void
    {
        self::requireMysql('historique des migrations MySQL, que le schéma SQLite reprend d\'un bloc');
        // Seule 001 est rejouée : les migrations suivantes n'ont pas à être ré-exécutables.
        if (!is_dir(self::TEMP_DIR)) {
            mkdir(self::TEMP_DIR, 0777, true);
        }
        copy(self::ROOT . '/sql/migrations/001-schema-initial.sql', self::TEMP_DIR . '/001-schema-initial.sql');
        $migrator = new Migrator(self::pdo(), self::TEMP_DIR, self::ADOPT_TABLE);

        self::assertSame(['001-schema-initial'], $migrator->migrate());
    }

    /** Supprime toutes les tables sauf celles de suivi des migrations. */
    private static function dropDataTables(): void
    {
        $pdo = self::pdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (self::column("SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'") as $table) {
            if (\is_string($table) && !str_starts_with($table, 'schema_migrations')) {
                $pdo->exec("DROP TABLE `$table`");
            }
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    /** @return list<mixed> */
    private static function column(string $sql): array
    {
        $statement = self::pdo()->query($sql);
        self::assertNotFalse($statement);

        return array_values($statement->fetchAll(PDO::FETCH_COLUMN));
    }
}
