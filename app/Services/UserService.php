<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Hash;

class UserService
{
    /**
     * Génère un username unique pour un coordinateur
     */
    public function generateCoordinateurUsername(string $prenom, string $nom): string
    {
        $baseUsername = $this->createBaseUsername('coord', $prenom, $nom);
        return $this->ensureUniqueUsername($baseUsername);
    }

    /**
     * Génère un username unique pour un enseignant
     */
    public function generateEnseignantUsername(string $prenom, string $nom): string
    {
        $baseUsername = $this->createBaseUsername('prof', $prenom, $nom);
        return $this->ensureUniqueUsername($baseUsername);
    }

    /**
     * Génère un username unique pour un secrétaire
     */
    public function generateSecretaireUsername(string $prenom, string $nom): string
    {
        $baseUsername = $this->createBaseUsername('sec', $prenom, $nom);
        return $this->ensureUniqueUsername($baseUsername);
    }

    /**
     * Génère un username unique pour un comptable
     */
    public function generateComptableUsername(string $prenom, string $nom): string
    {
        $baseUsername = $this->createBaseUsername('compta', $prenom, $nom);
        return $this->ensureUniqueUsername($baseUsername);
    }

    /**
     * Génère un username unique pour un caissier
     */
    public function generateCaissierUsername(string $prenom, string $nom): string
    {
        $baseUsername = $this->createBaseUsername('caisse', $prenom, $nom);
        return $this->ensureUniqueUsername($baseUsername);
    }

    public function generateDirecteurEtudesUsername(string $prenom, string $nom): string
    {
        return $this->ensureUniqueUsername($this->createBaseUsername('de', $prenom, $nom));
    }

    public function generateResponsableScolariteUsername(string $prenom, string $nom): string
    {
        return $this->ensureUniqueUsername($this->createBaseUsername('resp', $prenom, $nom));
    }

    public function generateServiceScolariteUsername(string $prenom, string $nom): string
    {
        return $this->ensureUniqueUsername($this->createBaseUsername('scol', $prenom, $nom));
    }

    public function generateAgentInscriptionUsername(string $prenom, string $nom): string
    {
        return $this->ensureUniqueUsername($this->createBaseUsername('insc', $prenom, $nom));
    }

    /**
     * Mot de passe générique posé à la création d'un compte et à chaque
     * réinitialisation. Source unique : les contrôleurs, la règle qui le
     * refuse comme mot de passe personnel, et les vues qui l'annoncent
     * passent tous par ici, sinon ils divergent. Une école le remplace par le sien via
     * `securite.mot_de_passe_par_defaut`.
     *
     * Le repli « Bonjour@<année> » se calcule ICI et non dans config/securite.php :
     * `config:cache` figerait `date('Y')` au jour du cache, et les instances le
     * font a chaque deploiement.
     */
    public static function defaultPassword(): string
    {
        $configure = config('securite.mot_de_passe_par_defaut');

        return is_string($configure) && trim($configure) !== '' ? trim($configure) : 'Bonjour@' . date('Y');
    }

    /**
     * Génère le mot de passe générique de l'année courante
     */
    public function generateDefaultPassword(): string
    {
        return self::defaultPassword();
    }

    /**
     * Crée un utilisateur avec username auto et mot de passe générique
     */
    public function createUserWithAutoCredentials(array $userData, string $roleType): User
    {
        $username = $this->identifiantDisponible($userData['name'], $roleType);

        // Générer le mot de passe par défaut
        $defaultPassword = $this->generateDefaultPassword();

        // Créer l'utilisateur
        $user = User::create([
            'name' => $userData['name'],
            'email' => $userData['email'],
            'username' => $username,
            'password' => Hash::make($defaultPassword),
            'phone' => $userData['phone'] ?? null,
            'is_active' => true,
            'must_change_password' => true,
            'created_by' => auth()->id(),
        ]);

        return $user;
    }

    /** Le parcours par invitation ne crée jamais de mot de passe générique. */
    public function identifiantDisponible(string $nomComplet, string $roleType): string
    {
        // Extraire prenom et nom du nom complet
        $nameParts = $this->extractNameParts($nomComplet);
        
        // Générer le username selon le type
        switch ($roleType) {
            case 'coordinateur':
                $username = $this->generateCoordinateurUsername($nameParts['prenom'], $nameParts['nom']);
                break;
            case 'enseignant':
                $username = $this->generateEnseignantUsername($nameParts['prenom'], $nameParts['nom']);
                break;
            case 'secretaire':
                $username = $this->generateSecretaireUsername($nameParts['prenom'], $nameParts['nom']);
                break;
            case 'comptable':
                $username = $this->generateComptableUsername($nameParts['prenom'], $nameParts['nom']);
                break;
            case 'caissier':
                $username = $this->generateCaissierUsername($nameParts['prenom'], $nameParts['nom']);
                break;
            case 'directeurEtudes':
                $username = $this->generateDirecteurEtudesUsername($nameParts['prenom'], $nameParts['nom']);
                break;
            case 'responsableScolarite':
                $username = $this->generateResponsableScolariteUsername($nameParts['prenom'], $nameParts['nom']);
                break;
            case 'serviceScolarite':
                $username = $this->generateServiceScolariteUsername($nameParts['prenom'], $nameParts['nom']);
                break;
            case 'agentInscription':
                $username = $this->generateAgentInscriptionUsername($nameParts['prenom'], $nameParts['nom']);
                break;
            default:
                throw new \InvalidArgumentException("Type de rôle non supporté: {$roleType}");
        }

        return $username;
    }

    /**
     * Extrait prénom et nom d'un nom complet
     * Prend le premier prénom et le dernier nom de famille pour éviter des usernames trop longs
     */
    private function extractNameParts(string $fullName): array
    {
        $parts = explode(' ', trim($fullName));
        
        if (count($parts) >= 2) {
            $prenom = $parts[0]; // Premier prénom
            $nom = end($parts); // Dernier nom de famille
        } else {
            $prenom = $parts[0];
            $nom = $parts[0]; // Utilise le même nom si un seul mot
        }

        return [
            'prenom' => $this->cleanString($prenom),
            'nom' => $this->cleanString($nom)
        ];
    }

    /**
     * Crée le username de base selon le format
     */
    private function createBaseUsername(string $prefix, string $prenom, string $nom): string
    {
        return "{$prefix}.{$prenom}.{$nom}";
    }

    /**
     * S'assure que le username est unique
     */
    private function ensureUniqueUsername(string $baseUsername): string
    {
        $username = strtolower($baseUsername);
        $originalUsername = $username;
        $counter = 1;

        while (User::withTrashed()->where('username', $username)->exists()) {
            $username = $originalUsername . '.' . $counter;
            $counter++;
        }

        return $username;
    }

    /**
     * Nettoie une chaîne pour créer un username
     */
    private function cleanString(string $string): string
    {
        // Convertir en minuscules
        $string = strtolower($string);
        
        // Supprimer les accents
        $string = $this->removeAccents($string);
        
        // Remplacer les espaces et caractères spéciaux par des tirets
        $string = preg_replace('/[^a-z0-9]/', '-', $string);
        
        // Supprimer les tirets multiples consécutifs
        $string = preg_replace('/-+/', '-', $string);
        
        // Supprimer les tirets en début et fin
        $string = trim($string, '-');
        
        return $string;
    }

    /**
     * Supprime les accents d'une chaîne
     */
    private function removeAccents(string $string): string
    {
        $accents = [
            'à' => 'a', 'á' => 'a', 'ä' => 'a', 'â' => 'a', 'ā' => 'a', 'ã' => 'a',
            'è' => 'e', 'é' => 'e', 'ë' => 'e', 'ê' => 'e', 'ē' => 'e',
            'ì' => 'i', 'í' => 'i', 'ï' => 'i', 'î' => 'i', 'ī' => 'i',
            'ò' => 'o', 'ó' => 'o', 'ö' => 'o', 'ô' => 'o', 'ō' => 'o', 'õ' => 'o',
            'ù' => 'u', 'ú' => 'u', 'ü' => 'u', 'û' => 'u', 'ū' => 'u',
            'ç' => 'c', 'ñ' => 'n',
            'À' => 'A', 'Á' => 'A', 'Ä' => 'A', 'Â' => 'A', 'Ā' => 'A', 'Ã' => 'A',
            'È' => 'E', 'É' => 'E', 'Ë' => 'E', 'Ê' => 'E', 'Ē' => 'E',
            'Ì' => 'I', 'Í' => 'I', 'Ï' => 'I', 'Î' => 'I', 'Ī' => 'I',
            'Ò' => 'O', 'Ó' => 'O', 'Ö' => 'O', 'Ô' => 'O', 'Ō' => 'O', 'Õ' => 'O',
            'Ù' => 'U', 'Ú' => 'U', 'Ü' => 'U', 'Û' => 'U', 'Ū' => 'U',
            'Ç' => 'C', 'Ñ' => 'N',
        ];

        return strtr($string, $accents);
    }

    /**
     * Marque qu'un utilisateur a changé son mot de passe
     */
    public function markPasswordChanged(User $user): void
    {
        $user->update([
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);
    }

    /**
     * Marque la première connexion d'un utilisateur
     */
    public function markFirstLogin(User $user): void
    {
        if (!$user->first_login_at) {
            $user->update([
                'first_login_at' => now(),
            ]);
        }
    }

    /**
     * Vérifie si un utilisateur doit changer son mot de passe
     */
    public function mustChangePassword(User $user): bool
    {
        return (bool) $user->must_change_password;
    }

    /**
     * Vérifie si le mot de passe est expiré (> X mois)
     */
    public static function isPasswordExpired(User $user, ?int $months = null): bool
    {
        $months = $months ?? (int) (\App\Models\Setting::get('password_expiry_months', 6));
        if ($months <= 0) {
            return false; // Feature désactivée
        }

        // Si must_change_password est déjà true, le middleware gère via first_login
        if ($user->must_change_password) {
            return false;
        }

        // Date de référence : password_changed_at si dispo, sinon created_at du compte
        $referenceDate = $user->password_changed_at ?? $user->created_at;
        if (!$referenceDate) {
            return true; // Pas de date du tout → expiré
        }

        return $referenceDate->copy()->addMonths($months)->isPast();
    }

    /**
     * Vérifie si le mot de passe expire bientôt (dans le dernier mois avant expiration)
     */
    public static function isPasswordExpiringSoon(User $user, ?int $months = null): bool
    {
        $months = $months ?? (int) (\App\Models\Setting::get('password_expiry_months', 6));
        if ($months <= 0 || $user->must_change_password) {
            return false;
        }

        $referenceDate = $user->password_changed_at ?? $user->created_at;
        if (!$referenceDate) {
            return false;
        }

        $expiresAt = $referenceDate->copy()->addMonths($months);
        $warningStart = $expiresAt->copy()->subMonth();

        return now()->between($warningStart, $expiresAt);
    }

    /**
     * Retourne la raison du changement de mot de passe forcé
     */
    public static function getPasswordChangeReason(User $user): string
    {
        if ($user->must_change_password) {
            return 'first_login';
        }
        if (self::isPasswordExpired($user)) {
            return 'expired';
        }
        return 'none';
    }

    /**
     * Génère les informations d'affichage des credentials
     */
    public function getCredentialsInfo(string $username, string $password): array
    {
        return [
            'username' => $username,
            'password' => $password,
            'login_url' => route('login'),
            'message' => "Nom d'utilisateur: {$username}\nMot de passe temporaire: {$password}\n\nVous devrez changer votre mot de passe lors de la première connexion."
        ];
    }

}
