<?php

namespace App\Services\Auth;

use App\Models\User;

/**
 * ============================================================================
 *  LE « VIDEUR » DE L'ESPACE D'ADMINISTRATION
 * ============================================================================
 *
 * Image mentale : imaginez le videur à l'entrée d'un bâtiment. Il a en main une
 * LISTE de contrôles à effectuer, dans l'ordre :
 *
 *      1. « Ta coopérative est-elle encore active ? »
 *      2. « Ton compte est-il encore actif ? »
 *      3. « Ton rôle a-t-il le droit d'entrer ici ? »
 *
 * Dès qu'UN seul contrôle échoue, il vous arrête : inutile de faire les
 * suivants, vous n'entrerez pas. C'est exactement ce que fait denialFor()
 * ci-dessous : elle renvoie le PREMIER refus rencontré.
 *
 * ----------------------------------------------------------------------------
 *  LE POINT IMPORTANT : LE VIDEUR NE CONNAÎT AUCUN CONTRÔLE
 * ----------------------------------------------------------------------------
 *
 * Regardez bien : nulle part dans ce fichier on ne parle de coopérative, de
 * compte désactivé ou de rôle. Cette classe ne sait qu'une chose : on lui a
 * remis une liste d'objets qui savent répondre à denialFor(). Point.
 *
 * On lui DONNE sa liste de règles au moment de sa construction (regardez le
 * constructeur) : c'est ce qu'on appelle l'INJECTION DE DÉPENDANCES. La liste
 * est construite une seule fois, dans AppServiceProvider.
 *
 * Conséquence très concrète : on peut tester cette classe en lui donnant de
 * FAUSSES règles (« refuse toujours », « accepte toujours »), sans base de
 * données, sans utilisateur réel. Voir tests/Unit/Auth/LoginGuardTest.php.
 */
class LoginGuard
{
    /**
     * La liste des contrôles à effectuer, DANS L'ORDRE.
     *
     * Le commentaire « @var LoginRule[] » indique à l'éditeur et aux relecteurs
     * que ce tableau ne contient que des objets respectant le contrat LoginRule.
     *
     * @var LoginRule[]
     */
    private $rules;

    /** @param LoginRule[] $rules Les règles à appliquer, dans l'ordre voulu. */
    public function __construct(array $rules)
    {
        $this->rules = $rules;
    }

    /**
     * Passe les règles en revue et renvoie le PREMIER motif de refus trouvé.
     *
     * @return LoginDenial|null null = aucune règle ne s'y oppose, l'utilisateur entre.
     */
    public function denialFor(User $user): ?LoginDenial
    {
        foreach ($this->rules as $rule) {
            $denial = $rule->denialFor($user);

            // Une règle a parlé : on s'arrête là. Les règles suivantes ne sont
            // même pas exécutées — l'utilisateur est déjà refusé, et lui faire
            // subir d'autres contrôles ne changerait rien au résultat.
            if ($denial !== null) {
                return $denial;
            }
        }

        // Aucune règle n'a rien trouvé à redire : la connexion est autorisée.
        return null;
    }
}
