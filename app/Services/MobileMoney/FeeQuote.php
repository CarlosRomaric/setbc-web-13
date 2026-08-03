<?php

namespace App\Services\MobileMoney;

use App\Models\MobileMoneyFee;

/**
 * ============================================================================
 *  LA RÉPONSE À « COMBIEN COÛTE UN TRANSFERT DE TANT ? »
 * ============================================================================
 *
 * Un petit objet de transport, sans logique : il porte le résultat du calcul de
 * FeeCalculator, de façon nommée. Pourquoi ne pas simplement renvoyer un tableau ?
 * Parce qu'un tableau se trompe en silence — « $r['fees'] » au lieu de
 * « $r['fee'] » donne null sans rien signaler, et l'application mobile affiche
 * « 0 F de frais ». Ici, une faute de frappe sur une propriété est une erreur PHP
 * immédiate.
 *
 * ⚠️ Rappel : ces frais sont INFORMATIFS. « total » est ce que l'opération coûte
 * au total (montant + frais) ; on ne retranche rien du montant versé.
 */
class FeeQuote
{
    /** Le montant du transfert sur lequel porte le calcul, en FCFA. */
    public int $amount;

    /** Les frais calculés, en FCFA (déjà arrondis au franc). */
    public int $fee;

    /** La règle tarifaire qui a servi, pour pouvoir la retrouver / l'afficher. */
    public MobileMoneyFee $rule;

    public function __construct(int $amount, int $fee, MobileMoneyFee $rule)
    {
        $this->amount = $amount;
        $this->fee = $fee;
        $this->rule = $rule;
    }

    /** Montant + frais : ce que l'opération coûte au total. */
    public function total(): int
    {
        return $this->amount + $this->fee;
    }

    /**
     * La forme envoyée à l'application mobile.
     *
     * Les libellés (« label », « formula ») sont calculés ICI, côté serveur, pour
     * que le mobile n'ait rien à réimplémenter : le jour où l'on ajoute une forme
     * de tarif, l'affichage suit sans nouvelle version de l'application.
     */
    public function toArray(): array
    {
        return [
            'amount' => $this->amount,
            'fee' => $this->fee,
            'total' => $this->total(),
            'currency' => config('mobile-money.currency', 'XOF'),
            'operator' => $this->rule->operator,
            'rule_id' => $this->rule->id,
            'label' => $this->rule->label ?: 'Frais Mobile Money',
            'formula' => $this->rule->formula_label,
        ];
    }
}
