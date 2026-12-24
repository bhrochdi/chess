<?php

declare(strict_types=1);

namespace LeCercle\Tests\Unit\Shared;

use LeCercle\Shared\JournalLine;
use PHPUnit\Framework\TestCase;

final class JournalLineTest extends TestCase
{
    public function testValuesTakeTheirPlaceInTheSentence(): void
    {
        self::assertSame('Aucune valeur', JournalLine::of('Aucune valeur'));
        self::assertSame('Tournoi « Hiver » : passage à la ronde 2', JournalLine::of('Tournoi « {0} » : passage à la ronde {1}', 'Hiver', 2));
    }

    public function testAValueIsNeverReadAsAHole(): void
    {
        self::assertSame('Salon « {1} » renommé « {0} »', JournalLine::of('Salon « {0} » renommé « {1} »', '{1}', '{0}'));
    }
}
