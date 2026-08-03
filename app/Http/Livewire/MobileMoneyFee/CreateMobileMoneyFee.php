<?php

namespace App\Http\Livewire\MobileMoneyFee;

use App\Models\MobileMoneyFee;
use Illuminate\Validation\Rule;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use LivewireUI\Modal\ModalComponent;

/**
 * ============================================================================
 *  LE FORMULAIRE D'UNE RÈGLE DE FRAIS — DANS UN POPUP
 * ============================================================================
 *
 * Ce composant est une FENÊTRE MODALE (il étend ModalComponent). Il s'ouvre
 * par-dessus la grille quand on clique sur « Ajouter une règle », ou sur
 * « Éditer » d'une ligne. Le même popup sert donc à CRÉER et à MODIFIER : c'est
 * la présence d'un id au montage qui fait la différence.
 *
 * ----------------------------------------------------------------------------
 *  L'APERÇU EN DIRECT (previewAmount)
 * ----------------------------------------------------------------------------
 *
 * Le formulaire affiche, pendant la saisie, ce que la règle donnerait sur un
 * montant d'exemple. Ce n'est pas un gadget : « 1,5 % plafonné à 2 000 F » est
 * une phrase qu'on croit comprendre jusqu'à voir le résultat sur 500 000 F. Le
 * gestionnaire vérifie donc son tarif AVANT d'enregistrer, pas après un
 * signalement du terrain.
 *
 * ⚠️ SÉCURITÉ : un composant Livewire reçoit ses propres requêtes réseau SANS
 * repasser par la route du contrôleur. On reprotège l'ouverture du popup ET
 * l'enregistrement avec la même permission.
 */
class CreateMobileMoneyFee extends ModalComponent
{
    use LivewireAlert;
    use AuthorizesMobileMoneyFeeManagement;

    /** null = on crée ; sinon = l'UUID de la règle en cours d'édition. */
    public ?string $editingId = null;

    // Champs du formulaire.
    // Les champs facultatifs ne sont PAS typés : un champ vidé par l'utilisateur
    // arrive du navigateur en chaîne vide, qu'un typage « ?int » refuserait avec
    // une erreur PHP illisible avant même d'atteindre la validation.
    public ?string $operator = null;
    public string $kind = MobileMoneyFee::KIND_FIXED;
    public $minAmount = 0;
    public $maxAmount = null;
    public $fixedAmount = 0;
    public $percentRate = 0;
    public $minFee = null;
    public $maxFee = null;
    public ?string $label = null;
    public bool $isActive = true;

    /** Le montant d'exemple de l'aperçu. Ne part jamais en base. */
    public $previewAmount = 100000;

    protected function rules(): array
    {
        return [
            // null est permis : c'est la règle générale, valable pour tous les
            // opérateurs. Rule::in interdit toute autre valeur libre.
            'operator' => ['nullable', Rule::in(array_keys(config('mobile-money.operators', [])))],
            'kind' => ['required', Rule::in(array_keys(MobileMoneyFee::kinds()))],

            'minAmount' => 'required|integer|min:0',
            // gte:minAmount — une tranche « de 10 000 à 5 000 » ne couvrirait
            // jamais aucun montant, et personne ne s'en apercevrait.
            'maxAmount' => 'nullable|integer|gte:minAmount',

            'fixedAmount' => 'required|integer|min:0',
            // Bornée à 100 % : au-delà, c'est forcément une confusion entre
            // pourcentage et fraction (0,015 saisi pour 1,5 %, ou l'inverse).
            'percentRate' => 'required|numeric|min:0|max:100',

            'minFee' => 'nullable|integer|min:0',

            /**
             * ⚠️ « gte:minFee » N'EST AJOUTÉ QUE SI UN PLANCHER EST SAISI.
             *
             * Posée en permanence, cette règle refusait le cas le plus courant :
             * « 1 %, au maximum 2 000 F », un plafond SANS plancher. Laravel
             * compare alors 2000 au champ minFee vide et conclut à un échec, avec
             * un message qui ne veut rien dire pour le gestionnaire.
             *
             * On ne compare donc que lorsqu'il y a bien deux valeurs à comparer.
             */
            'maxFee' => array_merge(
                ['nullable', 'integer', 'min:0'],
                $this->minFee === null ? [] : ['gte:minFee']
            ),

            'label' => 'nullable|string|max:120',
        ];
    }

    protected function messages(): array
    {
        return [
            'kind.required' => 'Choisissez une forme de tarif.',
            'minAmount.required' => 'Le début de tranche est obligatoire (0 si la règle part de zéro).',
            'maxAmount.gte' => 'La fin de tranche doit être supérieure ou égale au début.',
            'fixedAmount.required' => 'Indiquez la part fixe (0 si le tarif est uniquement un pourcentage).',
            'percentRate.required' => 'Indiquez le taux (0 si le tarif est uniquement un montant fixe).',
            'percentRate.max' => 'Le taux est un pourcentage : 1,5 pour 1,5 %. Il ne peut pas dépasser 100.',
            'maxFee.gte' => 'Le plafond de frais doit être supérieur ou égal au plancher.',
        ];
    }

    public function mount(?string $feeId = null): void
    {
        $this->authorizeManager();

        if ($feeId !== null) {
            $fee = MobileMoneyFee::findOrFail($feeId);

            $this->editingId = $fee->id;
            $this->operator = $fee->operator;
            $this->kind = $fee->kind;
            $this->minAmount = (int) $fee->min_amount;
            $this->maxAmount = $fee->max_amount;
            $this->fixedAmount = (int) $fee->fixed_amount;
            $this->percentRate = (float) $fee->percent_rate;
            $this->minFee = $fee->min_fee;
            $this->maxFee = $fee->max_fee;
            $this->label = $fee->label;
            $this->isActive = (bool) $fee->is_active;
        }
    }

    public function save(): void
    {
        $this->authorizeManager();

        // Un champ facultatif vidé arrive en chaîne vide ; en base on veut NULL
        // (« pas de plafond »), pas 0 (« plafond à zéro franc », soit aucun frais).
        // La nuance est invisible à l'écran et change tout au calcul.
        $this->maxAmount = $this->nullIfBlank($this->maxAmount);
        $this->minFee = $this->nullIfBlank($this->minFee);
        $this->maxFee = $this->nullIfBlank($this->maxFee);
        $this->operator = $this->nullIfBlank($this->operator);
        $this->label = $this->nullIfBlank($this->label);

        $this->validate();

        // On refuse deux règles qui commencent au même montant pour le même
        // opérateur : elles se recouvriraient, et c'est le résolveur qui
        // trancherait — de façon parfaitement exacte, mais que personne ne saurait
        // expliquer devant une grille à l'écran.
        if ($this->duplicateExists()) {
            $this->addError('minAmount', "Une règle existe déjà pour cet opérateur à partir de ce montant. Modifiez-la plutôt que d'en créer une seconde.");
            return;
        }

        $payload = [
            'operator' => $this->operator,
            'kind' => $this->kind,
            'min_amount' => (int) $this->minAmount,
            'max_amount' => $this->maxAmount === null ? null : (int) $this->maxAmount,
            'fixed_amount' => (int) $this->fixedAmount,
            'percent_rate' => (float) $this->percentRate,
            'min_fee' => $this->minFee === null ? null : (int) $this->minFee,
            'max_fee' => $this->maxFee === null ? null : (int) $this->maxFee,
            'label' => $this->label,
            'is_active' => $this->isActive,
        ];

        $wasEditing = $this->editingId !== null;

        if ($wasEditing) {
            MobileMoneyFee::findOrFail($this->editingId)->update($payload);
        } else {
            MobileMoneyFee::create($payload + ['created_by' => auth()->id()]);
        }

        // Le cache de la grille est vidé par le modèle lui-même (crochet saved) :
        // rien à faire ici, et rien à oublier.
        $this->closeModal();
        $this->emit('refreshList');

        $this->alert('success', $wasEditing ? 'Règle mise à jour.' : 'Règle ajoutée.', [
            'position' => 'top-end',
            'timer' => 3000,
            'toast' => true,
        ]);
    }

    /**
     * Les frais que la règle EN COURS DE SAISIE donnerait sur le montant
     * d'exemple. Calculé sur un modèle NON ENREGISTRÉ : l'aperçu ne touche jamais
     * la base, et reflète les valeurs à l'écran, pas celles du dernier
     * enregistrement.
     */
    public function getPreviewFeeProperty(): ?int
    {
        $amount = (int) $this->previewAmount;

        if ($amount < 0) {
            return null;
        }

        $draft = new MobileMoneyFee([
            'kind' => $this->kind,
            'fixed_amount' => (int) $this->fixedAmount,
            'percent_rate' => (float) $this->percentRate,
            'min_fee' => $this->nullIfBlank($this->minFee),
            'max_fee' => $this->nullIfBlank($this->maxFee),
        ]);

        return $draft->computeFee($amount);
    }

    public function render()
    {
        return view('livewire.mobile-money-fee.create-mobile-money-fee', [
            'operators' => config('mobile-money.operators', []),
            'kinds' => MobileMoneyFee::kinds(),

            // Quels champs de tarif afficher. La décision est prise ICI, avec les
            // constantes du modèle, plutôt que dans la vue avec les chaînes
            // 'FIXED'/'MIXED' recopiées : renommer une forme de tarif ne doit pas
            // obliger à fouiller les gabarits Blade.
            'showFixed' => in_array($this->kind, [MobileMoneyFee::KIND_FIXED, MobileMoneyFee::KIND_MIXED], true),
            'showPercent' => in_array($this->kind, [MobileMoneyFee::KIND_PERCENT, MobileMoneyFee::KIND_MIXED], true),
        ]);
    }

    // ------------------------------------------------------------------------
    // OUTILS INTERNES
    // ------------------------------------------------------------------------

    /** Une chaîne vide (ou faite d'espaces) devient null ; le reste ne bouge pas. */
    private function nullIfBlank($value)
    {
        if ($value === null) {
            return null;
        }

        return trim((string) $value) === '' ? null : $value;
    }

    /** Existe-t-il déjà une règle pour le même opérateur et la même tranche ? */
    private function duplicateExists(): bool
    {
        return MobileMoneyFee::query()
            ->where('min_amount', '=', (int) $this->minAmount)
            ->when(
                $this->operator === null,
                function ($query) {
                    // ⚠️ « where('operator', null) » ne trouve RIEN en SQL :
                    // NULL n'est jamais égal à NULL. Il faut whereNull.
                    $query->whereNull('operator');
                },
                function ($query) {
                    $query->where('operator', '=', $this->operator);
                }
            )
            // En édition, la règle qu'on modifie n'est pas son propre doublon.
            ->when($this->editingId !== null, function ($query) {
                $query->where('id', '!=', $this->editingId);
            })
            ->exists();
    }
}
