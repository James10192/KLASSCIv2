<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class LogRequests
{
    /**
     * Les champs qu'on ne recopie jamais dans un journal.
     *
     * Le mot de passe et le jeton pour des raisons evidentes ; matricule et
     * date de naissance parce qu'ils forment ensemble le facteur
     * d'identification du portail de reinscription ; `ip_client` parce que la
     * base ne conserve l'adresse du visiteur que sous forme d'empreinte, et
     * l'ecrire en clair ici annulerait cette precaution.
     */
    private const CHAMPS_MASQUES = [
        'password', 'password_confirmation', 'current_password', '_token',
        'matricule', 'date_naissance', 'ip_client',
    ];

    public function handle(Request $request, Closure $next)
    {
        // Une ligne courte par requête suffit à suivre le trafic. Le corps n'est
        // recopié que sur demande (LOG_REQUESTS_BODY=true) : une saisie de notes
        // en masse écrivait sinon des kilo-octets par requête dans le journal,
        // et l'audit l'enregistre déjà. Le nom de route n'y figure pas : ce
        // middleware est global, il passe avant le routage, il était toujours nul.
        $contexte = [
            'method' => $request->method(),
            'url' => $request->fullUrl(),
        ];
        if (config('logging.corps_des_requetes')) {
            $contexte['input'] = $this->corpsJournalisable($request);
        }

        Log::info('Incoming request', $contexte);

        return $next($request);
    }

    /**
     * Sur les routes publiques, RIEN du corps n'est journalise.
     *
     * Une liste de champs a masquer se maintient a la main, et elle derive :
     * elle a ete ecrite quand le portail transportait un matricule et une date
     * de naissance, puis la candidature en ligne y a ajoute vingt-deux champs
     * — etat civil complet d'un bachelier souvent mineur, telephone, et
     * coordonnees de son tuteur — sans que personne ne pense a la rallonger.
     * Ces champs seraient partis en clair dans storage/logs, lisibles par le
     * support et repris dans les sauvegardes, sur six ecoles.
     *
     * L'inversion est le seul reglage stable : sur `api/public/*`, on ne
     * journalise pas le corps du tout. La methode, l'URL et le nom de route
     * suffisent a suivre le trafic et a diagnostiquer une panne ; le detail de
     * ce qu'un candidat a saisi n'a rien a faire la.
     */
    private function corpsJournalisable(Request $request): array
    {
        if ($request->is('onboarding/demo/*', 'onboarding/personnel', 'onboarding/personnel/*', 'api/public/*', 'api/portail/*', 'api/mcp-bridge', 'nanan/mcp/connections/claim', 'nanan/mcp/connections/approve')) {
            return ['_masque' => 'corps non journalise (route publique)'];
        }

        // Les revues et votes du jury contiennent des preuves et des jetons
        // authentifiés de courte durée. Aucun corps ne doit être recopié.
        if ($request->is('esbtp/lmd/jurys', 'esbtp/lmd/jurys/*')) {
            return ['_masque' => 'corps non journalise (jury confidentiel)'];
        }

        return $request->except(self::CHAMPS_MASQUES);
    }
}
