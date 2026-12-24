<?php

declare(strict_types=1);

namespace LeCercle\Tests\Support;

use LeCercle\Academy\Lesson;
use LeCercle\Infra\Academy\PdoLessons;
use LeCercle\Infra\Db\DbConfig;
use LeCercle\Infra\Db\Driver;
use LeCercle\Infra\Db\Migrator;
use LeCercle\Infra\Db\PdoFactory;

/** Les leçons livrées par les migrations, lues dans une base SQLite neuve, à part de celle des tests d'intégration. */
final class SeedLessons
{
    private static ?PdoLessons $library = null;

    public static function library(): PdoLessons
    {
        if (self::$library === null) {
            $path = sys_get_temp_dir() . '/academy_seed_test.sqlite';
            if (is_file($path)) {
                unlink($path);
            }
            $pdo = PdoFactory::create(DbConfig::sqlite($path));
            (new Migrator($pdo, Driver::Sqlite->migrationsDirectory()))->migrate();
            self::$library = new PdoLessons($pdo);
        }

        return self::$library;
    }

    /** @return list<string> titre, résumé, puis texte et indice de chaque étape */
    public static function texts(Lesson $lesson): array
    {
        $texts = [$lesson->title, $lesson->summary];
        foreach ($lesson->steps as $step) {
            $texts[] = $step->text;
            if ($step->find !== null) {
                $texts[] = $step->find->hint;
            }
        }

        return $texts;
    }
}
