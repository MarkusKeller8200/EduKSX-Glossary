<?php

namespace Tests\Feature;

use App\Access\Audit;
use EduKSX\Core\Security\SecurityRetention;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Frist des Sicherheitsprotokolls: 1 Jahr für alle Kategorien bis Architektur #232 (#736, Auflagen 7 und 39). */
class SicherheitsprotokollFristTest extends TestCase
{
    public function test_alle_kategorien_hoechstens_ein_jahr(): void
    {
        foreach (array_keys(SecurityRetention::DAYS) as $category) {
            $this->assertLessThanOrEqual(365, SecurityRetention::days($category), $category);
        }
        $this->assertLessThanOrEqual(365, config('eduksx.security_log.max_days'));
        $this->assertSame('roles', SecurityRetention::category('role.assigned'));
    }

    public function test_rollenvergabe_wird_nach_einem_jahr_zur_huelle(): void
    {
        $admin = $this->admin();
        $user = $this->userWithRoles([], 'remo@schule.example', false);
        Audit::log($admin, $user, 'role.assigned', ['role' => 'moderator']);
        $this->travel(300)->days();
        Audit::log($admin, $user, 'account.blocked');

        $this->travel(66)->days();
        SecurityRetention::run();

        $rows = DB::table('security_events')->orderBy('id')->get();
        $this->assertNotNull($rows[0]->erased_at, 'Rollenvergabe nach 366 Tagen geleert');
        $this->assertNull($rows[0]->action);
        $blocked = $rows->firstWhere('action', 'account.blocked');
        $this->assertNotNull($blocked, 'Sperre nach 66 Tagen noch da');
        $this->assertNull($blocked->erased_at);
    }
}
