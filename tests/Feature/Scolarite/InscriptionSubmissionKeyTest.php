<?php

namespace Tests\Feature\Scolarite;

use App\Http\Controllers\ESBTPInscriptionController;
use App\Http\Requests\Inscription\StoreInscriptionRequest;
use App\Models\ESBTPInscription;
use App\Models\User;
use App\Services\StudentDuplicateDetector;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class InscriptionSubmissionKeyTest extends TestCase
{
    use DatabaseTransactions;

    public function test_une_soumission_deja_enregistree_renvoie_vers_la_meme_fiche(): void
    {
        $user = User::factory()->create();
        $token = (string) Str::uuid();
        $key = hash('sha256', $user->getAuthIdentifier().':'.$token);
        $inscription = ESBTPInscription::factory()->create([
            'created_by' => $user->id,
            'creation_request_key' => $key,
        ]);
        $request = \Mockery::mock(StoreInscriptionRequest::class);
        $request->shouldReceive('validated')->with('submission_token')->andReturn($token);
        $request->shouldReceive('user')->andReturn($user);
        $request->shouldReceive('expectsJson')->andReturn(false);
        $response = app(ESBTPInscriptionController::class)->store($request, app(StudentDuplicateDetector::class));

        $this->assertSame(route('esbtp.inscriptions.show', $inscription->id), $response->getTargetUrl());
        $this->assertSame(1, ESBTPInscription::where('creation_request_key', $key)->count());
    }

    public function test_la_base_refuse_une_seconde_inscription_avec_la_meme_cle(): void
    {
        $key = hash('sha256', (string) Str::uuid());
        $first = ESBTPInscription::factory()->create(['creation_request_key' => $key]);
        $second = ESBTPInscription::factory()->create();
        $this->expectException(UniqueConstraintViolationException::class);
        $second->update(['creation_request_key' => $first->creation_request_key]);
    }
}
