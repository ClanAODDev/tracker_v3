<?php

namespace Tests\Unit\Authorization;

use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

class UnitLeadershipChecksAreCentralizedTest extends TestCase
{
    private const string PATTERN = '/isPlatoonLeader\(|isSquadLeader\(|leader(_member)?_id\s*(===|==|!==|!=)|(===|==|!==|!=)\s*\$[a-zA-Z_>()?-]*leader(_member)?_id|Position::(PLATOON_LEADER|SQUAD_LEADER)/';

    private const array ALLOWED = [
        'Authorization/UnitTreeHierarchy.php'  => 2,
        'Http/Controllers/UnitController.php'  => 4,
        'Models/Member.php'                    => 4,
        'Services/Units/UnitAssignment.php'    => 8,
        'Transformers/OrgChartTransformer.php' => 2,
    ];

    #[Test]
    public function unit_leadership_is_only_checked_through_the_hierarchy(): void
    {
        $root  = app_path() . '/';
        $found = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $count = preg_match_all(self::PATTERN, file_get_contents($file->getPathname()));

            if ($count > 0) {
                $found[substr($file->getPathname(), strlen($root))] = $count;
            }
        }

        ksort($found);
        $allowed = self::ALLOWED;
        ksort($allowed);

        $this->assertSame(
            $allowed,
            $found,
            'Direct platoon/squad leadership checks changed. Authorization belongs in App\Authorization\UnitHierarchy; only leadership assignment and display code may read positions or leader_member_id directly.',
        );
    }
}
