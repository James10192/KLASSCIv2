<?php

namespace App\Services\Personnel;

use App\Enums\TeacherStatus;
use App\Mail\Personnel\InvitationPersonnel;
use App\Mail\Transport\MailerDeLEcole;
use App\Models\ESBTPTeacher;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class InvitationsPersonnel
{
    private const TABLE = 'invitations_personnel';

    public function ouvrir(User $user, string $fonction): int
    {
        return DB::table(self::TABLE)->insertGetId([
            'user_id' => $user->id,
            'created_by' => $user->created_by,
            'fonction' => $fonction,
            'empreinte' => $this->empreinte($user),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** Une modification du compte entre l'envoi et l'ouverture invalide le lien. */
    private function empreinte(User $user): string
    {
        return hash('sha256', implode('|', [config('app.tenant_code'), $user->id, $user->email, $user->password]));
    }

    private function destinataire(object $invitation): ?User
    {
        $user = User::lockForUpdate()->find($invitation->user_id);
        if (! $user || $user->is_active || $user->first_login_at || ! $user->must_change_password
            || ! hash_equals($invitation->empreinte, $this->empreinte($user))
            || ! in_array($invitation->fonction, CreationPersonnel::FONCTIONS, true)
            || $user->roles->pluck('name')->all() !== [$invitation->fonction]
            || $user->permissions()->exists()) {
            return null;
        }

        return $user;
    }

    public function enAttente(User $acteur, array $fonctions)
    {
        return DB::table(self::TABLE.' as i')
            ->join('users as u', 'u.id', '=', 'i.user_id')
            ->where('i.created_by', $acteur->id)->whereNull('i.activee_le')
            ->whereIn('i.fonction', array_keys($fonctions))
            ->where('u.is_active', false)->whereNull('u.deleted_at')
            ->select(['i.id', 'u.name', 'i.fonction', 'i.envoyee_le', 'i.expire_le'])
            ->orderByDesc('i.id')->simplePaginate(10, ['*'], 'invitations')->withQueryString();
    }

    /** Interdit de transformer le renvoi en une réinitialisation d'un autre compte. */
    public function fonction(int $id, User $acteur): ?string
    {
        return DB::table(self::TABLE)->where('id', $id)->where('created_by', $acteur->id)
            ->whereNull('activee_le')->value('fonction');
    }

    /** Le compte est déjà enregistré. Un échec de livraison ne doit pas déclencher sa recréation. */
    public function envoyer(int $id, User $acteur, string $ecole): bool
    {
        $jeton = Str::random(64);
        $empreinte = hash('sha256', $jeton);
        try {
            $user = DB::transaction(function () use ($id, $acteur, $empreinte) {
                $invitation = DB::table(self::TABLE)->where('id', $id)->where('created_by', $acteur->id)
                    ->whereNull('activee_le')->lockForUpdate()->first();
                if (! $invitation || ! ($user = $this->destinataire($invitation))) {
                    return null;
                }
                DB::table(self::TABLE)->where('id', $id)->update([
                    'jeton_hash' => $empreinte,
                    'expire_le' => now()->addHours(24),
                    'envoyee_le' => null,
                    'updated_at' => now(),
                ]);

                return $user;
            });
            if (! $user) {
                return false;
            }

            // Le secret après # n'apparaît ni dans l'URL reçue par le serveur, ni dans le Referer.
            // L'hôte vient de l'installation, jamais de l'en-tête Host de la requête.
            $base = rtrim((string) config('app.url'), '/');
            $transport = config('mail.mailers.'.app(MailerDeLEcole::class)->parDefaut().'.transport');
            if (! $base || (app()->isProduction() && ! str_starts_with($base, 'https://'))
                || in_array($transport, ['log', 'failover'], true)) {
                return false;
            }
            $url = $base.route('onboarding.personnel.activation', [], false).'#'.$jeton;
            $envoi = Mail::to($user->email)->send(new InvitationPersonnel($ecole, $url));
            if ($envoi === null) {
                return false;
            }

            return (bool) DB::table(self::TABLE)->where('id', $id)->where('jeton_hash', $empreinte)
                ->update(['envoyee_le' => now(), 'updated_at' => now()]);
        } catch (Throwable $exception) {
            Log::warning('Invitation du personnel indisponible', ['invitation' => $id, 'exception' => $exception::class]);

            return false;
        }
    }

    public function activer(string $jeton, string $motDePasse): void
    {
        DB::transaction(function () use ($jeton, $motDePasse) {
            $invitation = DB::table(self::TABLE)->where('jeton_hash', hash('sha256', $jeton))
                ->whereNull('activee_le')->whereNotNull('envoyee_le')->where('expire_le', '>', now())
                ->lockForUpdate()->first();
            if (! $invitation || ! ($user = $this->destinataire($invitation))) {
                throw ValidationException::withMessages([
                    'invitation' => 'Cette invitation est expirée, remplacée ou déjà utilisée. Demandez un nouvel envoi à votre établissement.',
                ]);
            }
            $user->forceFill([
                'password' => Hash::make($motDePasse),
                'email_verified_at' => now(),
                'is_active' => true,
            ])->save();
            if ($invitation->fonction === 'enseignant') {
                $fiche = ESBTPTeacher::where('user_id', $user->id)->lockForUpdate()->firstOrFail();
                $fiche->update(['status' => TeacherStatus::Active->value]);
            }
            DB::table(self::TABLE)->where('id', $invitation->id)->update([
                'jeton_hash' => null, 'expire_le' => null, 'activee_le' => now(), 'updated_at' => now(),
            ]);
        });
    }
}
