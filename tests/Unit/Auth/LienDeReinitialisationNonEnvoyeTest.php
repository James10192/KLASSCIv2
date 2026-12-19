<?php

namespace Tests\Unit\Auth;

use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Symfony\Component\Mailer\Exception\TransportException;
use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Mockery;
use Tests\TestCase;

class LienDeReinitialisationNonEnvoyeTest extends TestCase
{
    use DatabaseTransactions;

    public function test_un_courriel_refuse_devient_un_message_a_l_ecran_et_une_ligne_au_journal(): void
    {
        $compte = User::factory()->create(['is_active' => true]);
        $courtier = Mockery::mock(PasswordBroker::class);
        $courtier->shouldReceive('sendResetLink')->once()->with(['email' => $compte->email])
            ->andThrow(new TransportException('plafond'));
        Password::shouldReceive('broker')->andReturn($courtier);
        Log::spy();

        $demander = function (string $email): string {
            $reponse = (new ForgotPasswordController())->sendResetLinkEmail(
                Request::create('/password/email', 'POST', ['email' => $email])
            );
            $this->assertTrue($reponse->isRedirect());

            return $reponse->getSession()->pull('status');
        };
        $message = $demander($compte->email);
        $this->assertSame($message, $demander('inconnu-'.uniqid().'@example.test'));
        $this->assertStringContainsString('contactez votre établissement', $message);
        $this->assertStringNotContainsString('a été envoyé', $message);
        Log::shouldHaveReceived('warning')->with('Réinitialisation du compte partagé non envoyée', [
            'user_id' => $compte->id, 'exception' => TransportException::class,
        ])->once();
    }
}
