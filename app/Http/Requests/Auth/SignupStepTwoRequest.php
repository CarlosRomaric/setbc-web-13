<?php

namespace App\Http\Requests\Auth;

use Log;
use Session;
use App\Models\User;
use App\Models\Farmer;
use App\Models\Agribusiness;
use App\Models\AgribusinessSign;
use Illuminate\Foundation\Http\FormRequest;

class SignupStepTwoRequest extends FormRequest
{

    public function checkIfNumberExists($phoneNumber)
    {
        $farmer = Farmer::where('phone', $phoneNumber)->first();
        if (!is_null($farmer)) {
            return true;
        } else {
            return false;
        }
    }

    /**
     * Règle des noms et prénoms (PCA et gérant) : des LETTRES, aucun chiffre.
     *
     * \pL désigne « n'importe quelle lettre » au sens Unicode : les accents
     * (é, è, ï, ô…) passent, ce que [A-Za-z] refuserait. Le drapeau /u est
     * indispensable : sans lui, PHP lit la chaîne octet par octet et coupe un
     * « é » en deux morceaux qui ne sont plus des lettres.
     *
     * \pM (les « marques ») est là pour un piège moins connu : un « é » peut
     * s'écrire en UN caractère, ou en DEUX — un « e » suivi d'un accent
     * séparé (forme dite NFD, fréquente dans un copier-coller depuis un PDF).
     * L'accent séparé n'est pas une lettre : sans \pM, « Koné » écrit ainsi
     * serait refusé.
     *
     * Trois signes restent permis, parce que de vrais noms en ont besoin :
     * l'espace (« Jean Marc »), le tiret (« Kouassi-Yao ») et l'apostrophe,
     * droite ou typographique (« N'Guetta », « N’Guessan »). Le nom commence
     * et finit par une lettre : « - », « ' » ou « Kouassi- » ne sont pas des
     * noms.
     *
     * Même liste que le filtre JavaScript de la vue signup-step-2 : si l'une
     * change, changer l'autre.
     */
    public const REGLE_NOM = "/^\pL(?:[\pL\pM '’\-]*[\pL\pM])?$/u";

    /** Les champs soumis à REGLE_NOM. */
    private const CHAMPS_NOM = ['name_pca', 'firstname_pca', 'managerlastname', 'managerfistname'];

    /**
     * Met les noms au propre AVANT la validation.
     *
     * prepareForValidation() est appelée par Laravel juste avant rules() : ce
     * qu'on y remplace est ce qui sera validé PUIS enregistré par le
     * contrôleur, qui lit $request->name_pca.
     *
     * - Les espaces multiples deviennent un seul (« Awa  Traoré »). Ceux du
     *   début et de la fin sont déjà retirés par le middleware TrimStrings.
     * - Les accents séparés sont recollés en un seul caractère (forme NFC),
     *   pour qu'un même nom soit toujours enregistré de la même façon — sinon
     *   deux « Koné » identiques à l'écran seraient différents en base, et une
     *   recherche sur l'un ne trouverait pas l'autre. Cela demande l'extension
     *   PHP intl : sans elle, on saute cette étape, et \pM dans REGLE_NOM
     *   garantit que le nom reste accepté.
     */
    protected function prepareForValidation(): void
    {
        $propres = [];

        foreach (self::CHAMPS_NOM as $champ) {
            $valeur = $this->input($champ);

            if (!is_string($valeur)) {
                continue;
            }

            $valeur = preg_replace('/\s+/u', ' ', $valeur) ?? $valeur;

            if (class_exists(\Normalizer::class)) {
                $valeur = \Normalizer::normalize($valeur, \Normalizer::FORM_C) ?: $valeur;
            }

            $propres[$champ] = $valeur;
        }

        $this->merge($propres);
    }

    /**
     * L'utilisateur a-t-il coché « je suis à la fois PCA et Gérant » ?
     *
     * Une case à cocher non cochée n'est tout simplement PAS envoyée par le
     * navigateur : le champ est alors absent, et non égal à false. C'est pour
     * cela qu'on compare à la chaîne 'on', la valeur qu'un navigateur envoie
     * pour une case cochée sans attribut value.
     */
    public function estAussiLePca(): bool
    {
        return $this->input('sameAsPca') === 'on';
    }

    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        $rules = [
            // Les longueurs maximales manquaient : la colonne en base fait 255
            // caractères, et un dépassement n'était vu qu'à l'écriture. La base
            // refusait, et l'utilisateur lisait « votre demande n'a pas pu être
            // enregistrée » sans savoir quel champ corriger.
            //
            // Nom : 50 caractères, comme managerlastname. Avec la case « PCA et
            // gérant », le nom du PCA est recopié dans celui du gérant : deux
            // limites différentes refuseraient côté gérant un nom accepté côté PCA.
            'name_pca' => ['required', 'string', 'max:50', 'regex:' . self::REGLE_NOM],
            'firstname_pca' => ['required', 'string', 'max:100', 'regex:' . self::REGLE_NOM],
            'email_pca' => [
                'required',
                'email',
                'max:100',
                'different:email',
                function ($attribute, $value, $fail) {
                    $agribusinesses = AgribusinessSign::where('email_pca', $value)->get()->first();
                    $user = User::where('email', '=', $value)->get()->first();
                    if (!is_null($agribusinesses) || !is_null($user)) {
                        $fail('L\'email saisit (' . $value . ') existe déjà dans le système.');
                    }
                }
            ],
            'phone_pca' => [
                'required',
                'string',
                //'different:phone',
                function ($attribute, $value, $fail) {
                    // Custom validation logic for the phone field
                    $value = str_replace(' ', '', $value);
                    // Vérifie que ce ne sont QUE des chiffres. La longueur et le
                    // préfixe étaient contrôlés, pas le reste : « 07abcdefgh »
                    // passait dès que le masque de saisie de la page était contourné.
                    if (!ctype_digit($value)) {
                        $fail("Le numéro ne doit contenir que des chiffres.");
                        return;
                    }

                    // Vérifie la longueur exacte
                    if (strlen($value) !== 10) {
                        $fail("Le numéro doit contenir exactement 10 chiffres.");
                        return;
                    }

                    if (!in_array(substr($value, 0, 2), ['01', '05', '07'])) {
                        $fail("Le numéro doit commencer par 01, 05 ou 07.");
                        return;
                    }

                    $result = checkCustomerExistsPush($value);
                    $demande = AgribusinessSign::where('phone_pca', $value)->get();

                    if ($result || ($demande->count() > 0)) {
                        $fail('Le numéro saisit (' . $value . ') existe déjà dans le système.');
                    }
                },
            ],
            'picture_front_identity_document_pca' => 'required|image|max:2048',
            'picture_back_identity_document_pca' => 'required_unless:type_piece_pca,passeport|image|max:2048',
            'managerfistname' => ['required', 'string', 'max:100', 'regex:' . self::REGLE_NOM],
            'managerlastname' => ['required', 'string', 'max:50', 'regex:' . self::REGLE_NOM],
            'email' => [
                'required',
                'email',
                'different:email_pca',
                function ($attribute, $value, $fail) {
                    $agribusinesses = AgribusinessSign::where('email', $value)->get()->first();
                    $user = User::where('email', '=', $value)->get()->first();
                    if (!is_null($agribusinesses) || !is_null($user)) {
                        $fail('L\'email saisit (' . $value . ') existe déjà dans le système.');
                    }
                },
                'max:50'
            ],
            'phone' => [
                'required',
                'string',
                //'different:phone_pca',
                function ($attribute, $value, $fail) {
                    // Custom validation logic for the phone field
                    $value = str_replace(' ', '', $value);
                    // Vérifie que ce ne sont QUE des chiffres. La longueur et le
                    // préfixe étaient contrôlés, pas le reste : « 07abcdefgh »
                    // passait dès que le masque de saisie de la page était contourné.
                    if (!ctype_digit($value)) {
                        $fail("Le numéro ne doit contenir que des chiffres.");
                        return;
                    }

                    // Vérifie la longueur exacte
                    if (strlen($value) !== 10) {
                        $fail("Le numéro doit contenir exactement 10 chiffres.");
                        return;
                    }

                    if (!in_array(substr($value, 0, 2), ['01', '05', '07'])) {
                        $fail("Le numéro doit commencer par 01, 05 ou 07.");
                        return;
                    }

                    $result = checkCustomerExistsPush($value);
                    $demande = AgribusinessSign::where('phone', $value)->get();
                    $demande = Agribusiness::where('phone', $value)->get();

                    if ($result || ($demande->count() > 0)) {
                        $fail('Le numéro saisit (' . $value . ') existe déjà dans le système');
                    }
                },

            ],

            'portrait_photo_manager' => 'required|image|max:2048',
            'picture_front_identity_document_manager' => 'required|image|max:2048',
            'picture_back_identity_document_manager' => 'required_unless:type_piece_gerant,passeport|image|max:2048',
        ];

        if ($this->input('managerAndFocalPoint') == 'on') {
            $rules['delegueemail'] = 'nullable';
        }

        // « Je suis à la fois PCA et Gérant » : la pièce d'identité du gérant est
        // celle du PCA, déjà fournie plus haut dans le même formulaire. Le
        // navigateur ne PEUT PAS recopier un fichier d'un champ à l'autre (aucun
        // script n'a le droit de remplir un <input file>), c'est donc le
        // contrôleur qui réutilise les fichiers du PCA.
        //
        // Sans cette exception, la validation réclamerait un fichier que le
        // formulaire n'affiche même plus : la demande serait bloquée sans que
        // l'utilisateur puisse y faire quoi que ce soit.
        //
        // Attention : on n'assouplit QUE les deux pièces. La photo d'identité
        // (portrait_photo_manager) reste exigée — le PCA n'en fournit aucune,
        // il n'y a donc rien à reprendre.
        if ($this->estAussiLePca()) {
            $rules['picture_front_identity_document_manager'] = 'nullable|image|max:2048';
            $rules['picture_back_identity_document_manager'] = 'nullable|image|max:2048';
        }

        return $rules;
    }

    public function messages()
    {
        return [
            'name_pca.required' => 'Ce champ est obligatoire',
            'firstname_pca.required' => 'Ce champ est obligatoire',
            'name_pca.max' => 'Ce champ ne doit contenir que 50 caractères',
            // Clé générique : elle vaut pour TOUTE règle regex de ce formulaire.
            // Aujourd'hui, seuls les quatre champs de nom en ont une. Si un autre
            // champ en reçoit une, lui donner sa propre clé « champ.regex ».
            'regex' => 'Ce champ ne doit contenir que des lettres (espaces, tirets et apostrophes acceptés)',
            'firstname_pca.max' => 'Ce champ ne doit contenir que 100 caractères',
            'email_pca.max' => 'ce champ email ne doit contenir que 100 caractères',
            'managerfistname.max' => 'Ce champ ne doit contenir que 100 caractères',
            'managerlastname.max' => 'Ce champ ne doit contenir que 50 caractères',
            'email_pca.required' => 'Ce champ est obligatoire',
            'email_pca.email' => 'vous devez renseignez une adresse email correcte',
            'email_pca.different' => 'L\'email du pca saisit doit être différent de celui du Gérant.',
            'phone_pca.required' => 'Ce champ est obligatoire',
            //'phone_pca.different' => 'Le numéro du pca saisit doit être different de celui du Gérant.',
            'managerfistname.required' => 'Ce champ est obligatoire',
            'managerlastname.required' => 'Ce champ est obligatoire',
            'email.required' => 'Ce champ est obligatoire',
            'email.email' => 'vous devez renseignez une adresse email correcte',
            'email.max' => 'ce champ email ne doit contenir que 50 caractères',
            'email.different' => 'L\'email du Gérant saisit doit être différent de celui du Pca.',
            'phone.required' => 'Ce champ est obligatoire',
            //'phone.different' => 'Le numéro du Gérant saisit doit être different de celui du Pca.',
            'picture_front_identity_document_pca.required' => 'Ce champ est obligatoire',
            'picture_front_identity_document_pca.image' => 'Ce fichier doit être une image',
            'picture_front_identity_document_pca.max' => 'La taille maximale de ce fichier doit être de 2 M0',
            'picture_back_identity_document_pca.required_unless' => 'Le verso de la pièce du PCA est obligatoire',
            'picture_back_identity_document_pca.image' => 'Ce fichier doit être une image',
            'picture_back_identity_document_pca.max' => 'La taille maximale de ce fichier doit être de 2 M0',
            'portrait_photo_manager.required' => 'Ce champ est obligatoire',
            'portrait_photo_manager.image' => 'Ce fichier doit être une image',
            'portrait_photo_manager.max' => 'La taille maximale de ce fichier doit être de 2 M0',
            'picture_front_identity_document_manager.required' => 'Ce champ est obligatoire',
            'picture_front_identity_document_manager.image' => 'Ce fichier doit être une image',
            'picture_front_identity_document_manager.max' => 'La taille maximale de ce fichier doit être de 2 M0',
            'picture_back_identity_document_manager.required_unless' => 'Le verso de la pièce du Gérant est obligatoire',
            'picture_back_identity_document_manager.image' => 'Ce fichier doit être une image',
            'picture_back_identity_document_manager.max' => 'La taille maximale de ce fichier doit être de 2 M0',
            'deleguelastname.required_if' => 'Ce champ est obligatoire',
            'deleguefirstname.required_if' => 'Ce champ est obligatoire ',
            'delegueemail.required_if' => 'Ce champ est obligatoire ',
            'delegueemail.email' => 'vous devez renseignez une adresse email correcte',
            'delegueemail.unique' => 'cette une adresse email a déjà été utilisé',
            'deleguecontact.required_if' => 'Cet champ est obligatoire ',
            'picture_front_identity_document_focal_point.required_if' => 'Ce champ est obligatoire',
            'picture_front_identity_document_focal_point.image' => 'Ce fichier doit être une image',
            'picture_front_identity_document_focal_point.max' => 'La taille maximale de ce fichier doit être de 2 M0',
            'picture_back_identity_document_focal_point.image' => 'Ce fichier doit être une image',
            'picture_back_identity_document_focal_point.max' => 'La taille maximale de ce fichier doit être de 2 M0',
        ];
    }
}
