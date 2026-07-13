<?php

namespace App\Services\Auth;

/**
 * ============================================================================
 *  LE « MOTIF DE REFUS » DE CONNEXION
 * ============================================================================
 *
 * Cette classe ne fait presque rien : elle TRANSPORTE une information, à savoir
 * le message à afficher à l'utilisateur qu'on vient de refuser.
 *
 * On appelle ça un « objet-valeur » : un petit objet dont le seul rôle est de
 * représenter une donnée, proprement.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI UN OBJET, ET PAS SIMPLEMENT UNE CHAÎNE DE CARACTÈRES ?
 * ----------------------------------------------------------------------------
 *
 * On aurait pu faire renvoyer une simple string aux règles. Mais alors, comment
 * dire « pas de refus » ? En renvoyant une chaîne vide "" ? C'est fragile : une
 * chaîne vide peut aussi être un message qu'on a oublié de remplir, et personne
 * ne verrait la différence.
 *
 * Avec un objet, la distinction est nette et sans ambiguïté :
 *      - un objet LoginDenial => il y a un refus ;
 *      - null                 => il n'y en a pas.
 *
 * Et si demain on veut ajouter une information au refus (un code d'erreur, une
 * date de déblocage...), on l'ajoute ICI, sans toucher à toutes les règles.
 */
class LoginDenial
{
    /** @var string Le message destiné à l'utilisateur refusé. */
    private $message;

    /**
     * Le constructeur est « private » : on ne peut donc PAS écrire
     * « new LoginDenial(...) » depuis l'extérieur de cette classe.
     *
     * On passe obligatoirement par la méthode halting() juste en dessous.
     * Pourquoi s'imposer ça ? Parce que « LoginDenial::halting("compte
     * désactivé") » se lit comme une phrase, alors que « new LoginDenial(...) »
     * ne dit rien de ce qui va se passer. Le nom de la méthode documente
     * l'intention.
     */
    private function __construct(string $message)
    {
        $this->message = $message;
    }

    /**
     * Crée un refus. « halting » = qui interrompt : la connexion s'arrête ici,
     * l'utilisateur est déconnecté et renvoyé au formulaire avec ce message.
     *
     * (Le mot « self » désigne la classe courante, ici LoginDenial.)
     */
    public static function halting(string $message): self
    {
        return new self($message);
    }

    /** Le message à afficher à l'utilisateur. */
    public function message(): string
    {
        return $this->message;
    }
}
