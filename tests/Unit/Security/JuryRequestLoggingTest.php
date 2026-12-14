<?php

declare(strict_types=1);

namespace Tests\Unit\Security;

use App\Http\Middleware\LogRequests;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class JuryRequestLoggingTest extends TestCase
{
    public function test_le_corps_du_jury_ne_reproduit_ni_jeton_ni_vote(): void
    {
        $methode = new ReflectionMethod(LogRequests::class, 'corpsJournalisable');
        $request = Request::create('/esbtp/lmd/jurys/7/decisions/auto', 'POST', [
            'jeton_revue' => 'jeton-test', 'votes' => [['motif' => 'Motif confidentiel']],
        ]);
        self::assertSame(['_masque' => 'corps non journalise (jury confidentiel)'],
            $methode->invoke(new LogRequests, $request));
        self::assertSame(['filtre' => 'actif'], $methode->invoke(new LogRequests,
            Request::create('/esbtp/classes', 'POST', ['filtre' => 'actif', 'password' => 'secret'])));
    }
}
