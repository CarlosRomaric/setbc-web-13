<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name') }} - Enregistrement Coopérative</title>
    <link rel="shortcut icon" type="image/png" href="{{ asset('assets/images/favicon.png') }}" alt="banner" />
    <!-- Fonts -->
    <link href="https://fonts.googleapis.com/css?family=Nunito:200,600" rel="stylesheet">
    <link href="{{ asset('assets/vendor/select2-4.1.0-rc.0/css/select2.min.css') }}" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.3.0/css/all.min.css"
        integrity="sha512-SzlrxWUlpfuzQ+pcUCosxcglQRNAq/DZjVsC0lE40xsADsfeQoEypE+enwcOiGjk/bSuGGKHEyjSoQ1zVisanQ=="
        crossorigin="anonymous" referrerpolicy="no-referrer" />
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap-5.1.3/css/bootstrap.min.css') }}">



    <script src="https://code.jquery.com/jquery-3.6.3.js"
        integrity="sha256-nQLuAZGRRcILA+6dMBOvcRh5Pe310sBpanc6+QBmyVM=" crossorigin="anonymous"></script>

    <script src="{{ asset('assets/vendor/sweetalert2-11.7.3/sweetalert2.all.min.js') }}"></script>
    <link href="{{ asset('assets/vendor/sweetalert2-11.7.3/sweetalert2.min.css') }}" rel="stylesheet">
    <link href="{{ asset('assets/css/formCoop.css') }}" rel="stylesheet">

</head>

<body>
    <div class="container">
        <img src="{{ asset('assets/images/banner-hm-3.png') }}" alt="banner"" style=" transform: scaleX(1.5);
            width:20%;">
        <div class="mt-3">
            <h4 class="text-blue">Formulaire d'enregistrement au Système National de Traçabilité Bord-Champ :
                {{$myRequest['matricule']}}</h4>
            {{-- Retour à l'étape 1 : formulaire séparé (POST + jeton CSRF), placé
                 HORS de #formCoop pour ne pas être envoyé avec l'étape 2. --}}
            <form method="post" action="{{ route('backend.auth.signup-edit-step-1') }}" class="mb-2"
                  onsubmit="return confirm('Revenir à l\'étape 1 ? Le texte saisi sera conservé, mais les fichiers (registre de commerce, DFE) seront à joindre de nouveau.');">
                @csrf
                <button type="submit" class="btn btn-link p-0 text-blue">&larr; Modifier les informations de la coopérative</button>
            </form>
            <div class="text-green row">

                <form id="formCoop" method="post" enctype="multipart/form-data">
                    @csrf
                    <div class="row">

                        <div class="my-4 row">
                            <div class="col col-md-4">
                                <label class="inline-block ">Président du conseil d'administration</label>
                            </div>
                            <div class="col-md-8">
                                <hr class="text-green">
                            </div>
                        </div>

                        <div class="col col-md-6">

                            <div class="my-3 form-group row">
                                <label for="name_pca" class="py-2 text-right text-blue col-md-6 text-end">Nom <i
                                        class="mr-3 text-danger champ-obligatoire">*</i> :</label>
                                <div class="input-with-image col-md-6 name_pca">
                                    <input type="text" name="name_pca" id="name_pca" value="{{ old('name_pca') }}"
                                        class="lettres-seulement input-custom form-control" maxlength="50">
                                    <img src="{{ asset('assets/images/pencil.png') }}" alt="banner" class="image-icon"
                                        alt="Icône">
                                </div>
                            </div>

                            <div class="my-3 form-group row">
                                <label for="firstname_pca" class="py-2 text-right text-blue col-md-6 text-end">Prénoms
                                    <i class="mr-3 text-danger champ-obligatoire">*</i> :</label>
                                <div class="input-with-image col-md-6 firstname_pca">
                                    <input type="text" name="firstname_pca" id="firstname_pca"
                                        value="{{ old('firstname_pca') }}" class="lettres-seulement input-custom form-control" maxlength="100">
                                    <img src="{{ asset('assets/images/pencil.png') }}" alt="banner" class="image-icon"
                                        alt="Icône">

                                </div>
                            </div>

                            <div class="my-3 form-group row">
                                <label for="email_pca" class="pt-2 text-right text-blue col-md-6 text-end ">Email Personnelle <i
                                        class="mr-3 text-danger champ-obligatoire">*</i> :</label>
                                <div class="input-with-image col-md-6 email_pca">
                                    <input type="text" name="email_pca" id="email_pca" value="{{ old('email_pca') }}"
                                        class="input-custom form-control">
                                    <img src="{{ asset('assets/images/pencil.png') }}" alt="banner" class="image-icon"
                                        alt="Icône">
                                </div>

                            </div>

                            <div class="my-3 form-group row">
                                <label for="phone_pca" class="py-2 text-right text-blue col-md-6 text-end">Contact <i
                                        class="mr-3 text-danger champ-obligatoire">*</i> : </label>
                                <div class="input-with-image col-md-6 phone_pca">
                                    <input type="text" name="phone_pca" id="phone_pca"
                                        class=" ci-phone input-custom form-control">
                                    <img src="{{ asset('assets/images/pencil.png') }}" alt="banner"
                                        class="image-icon-phone" value="{{ old('phone_pca') }}" alt="Icône">
                                    <small class="text-gray">Si vous détenez une carte de producteur, veuillez
                                        renseigner un contact différent de celui fourni au retrait de la carte</small>
                                </div>
                                <p class="text-danger pl-54" id="errorPhonePca"></p>
                            </div>

                        </div>
                        <div class="col col-md-6">
                            <div class="my-3 form-group row">
                                <label for="type_piece_pca" class="py-2 text-right text-blue col-md-6 text-end">Type de
                                    pièce <i class="mr-3 text-danger champ-obligatoire">*</i> : </label>
                                <div class="input-with-image col-md-6 type_piece_pca">
                                    <select id="type_piece_pca" name="type_piece_pca"
                                        class="select2 input-custom form-control">
                                        <option value=""></option>
                                        <option value="CNI">(CNI) Carte National d'Identité </option>
                                        <option value="passeport">Passeport</option>
                                        <option value="PC">(PC) Permis de conduire B</option>
                                        <option value="CC">(CC) Carte consulaire </option>
                                        <option value="CR">(CR) Carte de résident </option>
                                        <option value="ADI">Attestation d'Identité </option>
                                        <option value="PID-CEDEAO">Pièce d’identité d’un pays de la CEDEAO </option>
                                    </select>
                                    <img src="{{ asset('assets/images/icon-select.png') }}" alt="banner"
                                        class="image-icon" alt="Icône">
                                </div>
                            </div>


                            <div class="my-3 form-group row picture_front_identity_document_pca"
                                id="input-front-identity-pca">
                                <label for="picture_front_identity_document_pca"
                                    class="py-2 text-right text-blue col-md-6 text-end">Pièce (recto) <i
                                        class="mr-3 text-danger champ-obligatoire">*</i> : </label>
                                <div class="col-md-6 ">
                                    <div class="input-group">
                                        <input type="text" class="input-custom form-control"
                                            placeholder="Choisir un fichier" readonly>
                                        <input type="file" name="picture_front_identity_document_pca"
                                            id="picture_front_identity_document_pca" class="hidden-file-input"
                                            onchange="updateFilename(this)" data-max-file-size="2M">
                                        <label for="picture_front_identity_document_pca"
                                            class="text-white border-0 input-group-text bg-gray file-input-button"
                                            id="basic-addon2">Parcourir</label>
                                    </div>
                                    <small class="text-gray">Fichiers autorisés png,jpeg (Taille maximale 2Mo)</small>
                                </div>
                            </div>
                            <div class="my-3 form-group picture_back_identity_document_pca row"
                                id="input-back-identity-pca">
                                <label for="picture_back_identity_document_pca"
                                    class="py-2 text-right text-blue col-md-6 text-end">Pièce (verso) <i class="mr-3 text-danger champ-obligatoire" id="pca-verso-required-star">*</i> : </label>
                                <div class="col-md-6 ">
                                    <div class="input-group">
                                        <input type="text" class="input-custom form-control"
                                            placeholder="Choisir un fichier" readonly>
                                        <input type="file" name="picture_back_identity_document_pca"
                                            id="picture_back_identity_document_pca" class="hidden-file-input"
                                            onchange="updateFilename(this)" data-max-file-size="2M">
                                        <label for="picture_back_identity_document_pca"
                                            class="text-white border-0 input-group-text bg-gray file-input-button"
                                            id="basic-addon2">Parcourir</label>
                                    </div>
                                    <small class="text-gray">Fichiers autorisés png,jpeg (Taille maximale 2Mo)</small>
                                </div>
                            </div>




                        </div>

                        <div class="mb-3 form-check">
                                <input class="form-check-input" type="checkbox" id="sameAsPCA" name="sameAsPca">
                                <label class="form-check-label" for="sameAsPCA">

                                    Cochez la case, si vous êtes à la fois PCA et Gérant de la société.
                                </label>

                        </div>

                        <div class="my-4 row">
                            <div class="col col-md-1">
                                <label class="inline-block ">Gérant</label>
                            </div>
                            <div class="col-md-11">
                                <hr class="text-green">
                            </div>
                        </div>

                        <div class="col col-md-6">

                            <div class="my-3 form-group row">
                                <label for="managername" class="py-2 text-right text-blue col-md-6 text-end">Nom <i
                                        class="mr-3 text-danger champ-obligatoire">*</i> :</label>
                                <div class="input-with-image col-md-6 managerlastname">
                                    <input type="text" name="managerlastname" value="{{ old('managerlastname') }}"
                                        id="managerlastname" class="lettres-seulement input-custom form-control" maxlength="50">
                                    <img src="{{ asset('assets/images/pencil.png') }}" alt="banner" class="image-icon"
                                        alt="Icône">
                                </div>
                            </div>

                            <div class="my-3 form-group row">
                                <label for="" class="py-2 text-right text-blue col-md-6 text-end">Prénoms <i
                                        class="mr-3 text-danger champ-obligatoire">*</i> :</label>
                                <div class="input-with-image col-md-6 managerfistname">
                                    <input type="text" name="managerfistname" id="managerfistname"
                                        value="{{ old('managerfistname') }}" class="lettres-seulement input-custom form-control"
                                        maxlength="100">
                                    <img src="{{ asset('assets/images/pencil.png') }}" alt="banner" class="image-icon"
                                        alt="Icône">
                                </div>
                            </div>

                            <div class="my-3 form-group row">
                                <label for="coopemail" class="py-2 text-right text-blue col-md-6 text-end">Email Cooéprative<i
                                        class="mr-3 text-danger champ-obligatoire">*</i> :</label>
                                <div class="input-with-image col-md-6 email">
                                    <input type="text" name="email" id="coopemail" class="input-custom form-control">
                                    <img src="{{ asset('assets/images/pencil.png') }}" alt="banner" class="image-icon"
                                        alt="Icône">

                                </div>
                                <p class="text-danger pl-54" id="errorCoopEmailContainer"></p>
                            </div>

                            <div class="my-3 form-group row">
                                <label for="phonecoop" class="py-2 text-right text-blue col-md-6 text-end">Contact <i
                                        class="mr-3 text-danger champ-obligatoire">*</i> :</label>
                                <div class="input-with-image col-md-6 phone">
                                    <input type="text" name="phone" id="phonecoop"
                                        class="ci-phone input-custom form-control">
                                    <img src="{{ asset('assets/images/pencil.png') }}" alt="banner"
                                        class="image-icon-phone" alt="Icône">
                                    <small class="text-gray">Si vous détenez une carte de producteur, veuillez
                                        renseigner un contact différent de celui fourni au retrait de la carte</small>
                                </div>
                                <p class="text-danger pl-54" id="errorCoopPhoneContainer"></p>
                            </div>

                        </div>

                        <div class="col col-md-6">

                             <div class="my-3 form-group portrait_photo_manager row">
                                <label for="portrait_photo_manager"
                                    class="py-2 text-right text-blue col-md-6 text-end">Photo d'identité <i
                                        class="mr-3 text-danger champ-obligatoire">*</i> :</label>
                                <div class="col-md-6 ">
                                    <div class="input-group">
                                        <input type="text" class="input-custom form-control"
                                            placeholder="Choisir un fichier" readonly>
                                        <input type="file" name="portrait_photo_manager" id="portrait_photo_manager"
                                            class="hidden-file-input" onchange="updateFilename(this)"
                                            data-max-file-size="2M">
                                        <label for="portrait_photo_manager"
                                            class="text-white border-0 input-group-text bg-gray file-input-button"
                                            id="basic-addon2">Parcourir</label>
                                    </div>
                                    <span class="text-gray">Veuillez télécharger un selfie ou une photo d'identité. Fichiers autorisés png, jpeg (Taille maximale 2Mo)</span>

                                </div>
                            </div>

                            <div class="my-3 form-group row" id="input-type-piece-gerant">
                                <label for="type_piece_gerant" class="py-2 text-right text-blue col-md-6 text-end">Type
                                    de pièce <i class="mr-3 text-danger champ-obligatoire">*</i> : </label>
                                <div class="input-with-image col-md-6 type_piece_gerant">
                                    <select id="type_piece_gerant" name="type_piece_gerant"
                                        class="select2 input-custom form-control">
                                        <option value=""></option>
                                        <option value="CNI">(CNI) Carte National d'Identité </option>
                                        <option value="passeport">Passeport</option>
                                        <option value="PC">(PC) Permis de conduire </option>
                                        <option value="CC">(CC) Carte consulaire </option>
                                        <option value="CR">(CR) Carte de résident </option>
                                        <option value="ADI">Attestation d'Identité </option>
                                        <option value="PID-CEDEAO">Pièce d’identité d’un pays de la CEDEAO </option>

                                    </select>
                                    <img src="{{ asset('assets/images/icon-select.png') }}" alt="banner"
                                        class="image-icon" alt="Icône">
                                </div>
                            </div>


                            <div class="my-3 form-group picture_front_identity_document_manager row"
                                id="input-front-identity-manager">
                                <label for="picture_front_identity_document_manager"
                                    class="py-2 text-right text-blue col-md-6 text-end">Pièce (recto) <i
                                        class="mr-3 text-danger champ-obligatoire">*</i> :</label>
                                <div class="col-md-6 ">
                                    <div class="input-group">
                                        <input type="text" class="input-custom form-control"
                                            placeholder="Choisir un fichier" readonly>
                                        <input type="file" name="picture_front_identity_document_manager"
                                            id="picture_front_identity_document_manager" class="hidden-file-input"
                                            onchange="updateFilename(this)" data-max-file-size="2M">
                                        <label for="picture_front_identity_document_manager"
                                            class="text-white border-0 input-group-text bg-gray file-input-button"
                                            id="basic-addon2">Parcourir</label>
                                    </div>
                                    <small class="text-gray">Fichiers autorisés png,jpeg (Taille maximale 2Mo)</small>
                                </div>
                            </div>
                            <div class="my-3 form-group picture_back_identity_document_manager row"
                                id="input-back-identity-manager">
                                <label for="picture_back_identity_document_manager"
                                    class="py-2 text-right text-blue col-md-6 text-end">Pièce (verso) <i class="mr-3 text-danger champ-obligatoire" id="manager-verso-required-star">*</i> :</label>
                                <div class="col-md-6 ">
                                    <div class="input-group">
                                        <input type="text" class="input-custom form-control"
                                            placeholder="Choisir un fichier" readonly>
                                        <input type="file" name="picture_back_identity_document_manager"
                                            id="picture_back_identity_document_manager" class="hidden-file-input"
                                            onchange="updateFilename(this)" data-max-file-size="2M"
                                            accept=".pdf, .png, .jepg, .jpg">
                                        <label for="picture_back_identity_document_manager"
                                            class="text-white border-0 input-group-text bg-gray file-input-button"
                                            id="basic-addon2">Parcourir</label>
                                    </div>
                                    <small class="text-gray">Fichiers autorisés png,jpeg (Taille maximale 2Mo)</small>
                                </div>
                            </div>

                        </div>

                        <div class="py-5 text-center col-md-5 offset-md-4">

                            <button id="valider" type="button" class="btn btn-primary btn-block">
                                <span id="loader" class="text-center loader" style="display:none;"></span>
                                <b id="btn-text" class="">Terminer</b>
                            </button>

                        </div>

                </form>
            </div>
        </div>
    </div>

</body>
<script src="{{ asset('js/app.js') }}"></script>

<script src="{{ asset('assets/vendor/select2-4.1.0-rc.0/js/select2.min.js') }}"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery.inputmask/5.0.7/jquery.inputmask.min.js"
    integrity="sha512-jTgBq4+dMYh73dquskmUFEgMY5mptcbqSw2rmhOZZSJjZbD2wMt0H5nhqWtleVkyBEjmzid5nyERPSNBafG4GQ=="
    crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script>

    $(document).ready(() => {


        $('.select2').select2({
            sorter: data => data.sort((a, b) => a.text.localeCompare(b.text)),
        });

        $(".ci-phone").inputmask("99 99 99 99 99", { placeholder: "" });

        // Noms et prénoms (PCA et gérant) : des lettres seulement.
        //
        // À chaque frappe ou collage, on retire tout ce qui n'est ni une lettre
        // (\p{L}), ni un accent séparé (\p{M}, voir SignupStepTwoRequest::REGLE_NOM),
        // ni un espace, un tiret ou une apostrophe. Les chiffres disparaissent
        // dès qu'ils sont tapés. Ce filtre n'est qu'un confort : c'est la règle
        // serveur qui fait foi.
        //
        // ⚠️ new RegExp() dans un try/catch, et PAS un littéral /.../u : un
        // navigateur trop ancien pour comprendre \p{L} refuse un littéral dès le
        // CHARGEMENT, et rejette alors tout ce bloc <script> — envoi du
        // formulaire compris. Ici, il lève une erreur que l'on rattrape : le
        // filtre est simplement absent, et le reste de la page fonctionne.
        let horsNom = null;
        try {
            horsNom = new RegExp("[^\\p{L}\\p{M} '’\\-]", 'gu');
        } catch (e) {
            console.warn('Filtre des noms indisponible sur ce navigateur ; la validation serveur reste active.');
        }

        if (horsNom) {
            $(".lettres-seulement").on('input', function () {
                const avant = this.value;
                const propre = avant.replace(horsNom, '');
                if (propre === avant) {
                    return;
                }

                // Réécrire la valeur renvoie le curseur à la fin du champ. On le
                // remet où il était, reculé du nombre de caractères retirés
                // AVANT lui — sinon, taper un chiffre au milieu d'un nom ferait
                // sauter le curseur en fin de saisie.
                const curseur = this.selectionStart;
                const retiresAvant = curseur - avant.slice(0, curseur).replace(horsNom, '').length;
                this.value = propre;
                this.setSelectionRange(curseur - retiresAvant, curseur - retiresAvant);
            });
        }

        $("#phonecoop").on('input', function () {
            let formatted = $(this).val(); // ex: "01 23 45 67 89"
            let raw = formatted.replace(/\s/g, ''); // supprime les espaces → "0123456789"
            let errorContainer = $("#errorCoopPhoneContainer");

            // Conditions de validation
            const validPrefixes = ['01', '05', '07'];
            const prefix = raw.substring(0, 2);

            if (formatted.length === 0) {
                errorContainer.text('');
            } else if (!validPrefixes.includes(prefix)) {
                errorContainer.text("Le numéro doit commencer par 01, 05 ou 07.");
            } else if (raw.length !== 10 || formatted.length !== 14) {
                errorContainer.text("Le numéro doit contenir exactement 10 chiffres.");
            } else {
                errorContainer.text('');
            }
        });

        // Gestion des événements pour la disparition automatique des erreurs
        $('input, select, textarea').on('input change', function() {
            let fieldName = $(this).attr('name');
            let errorId = '#error' + fieldName.charAt(0).toUpperCase() + fieldName.slice(1);
            let errorClass = '.' + fieldName;
            
            // Supprimer message d'erreur spécifique
            $(errorId).remove();
            
            // Supprimer message d'erreur générique
            //
            // ⚠️ .not('.champ-obligatoire') N'EST PAS DECORATIF. Plusieurs
            // « form-group » portent le nom du champ comme CLASSE (par exemple
            // « picture_back_identity_document_manager »), et cette ligne cherche
            // dedans. Sans l'exclusion, le find() attrapait aussi l'asterisque
            // rouge du libelle et le RETIRAIT DU DOM — definitivement, puisque
            // rien ne le recree. Le champ paraissait alors facultatif alors que
            // le serveur continuait de l'exiger.
            $(errorClass).next('.text-danger').not('.champ-obligatoire').remove();

            // Supprimer message d'erreur générique
            $(errorClass).find('.text-danger').not('.champ-obligatoire').remove();
            
            // Réactiver le bouton de soumission s'il était désactivé
            $("#valider").prop("disabled", false);
        });

        // Spécifique pour les champs de téléphone
        $("#phonecoop, #phone_pca").on('input', function() {
            // Meme piege : le form-group contient l'asterisque du libelle.
            let errorContainer = $(this).closest('.form-group').find('.text-danger').not('.champ-obligatoire');
            if (errorContainer.length > 0) {
                errorContainer.remove();
            }
        });

        // Spécifique pour les champs email
        $("#coopemail, #email_pca").on('input', function() {
            // Meme piege : le form-group contient l'asterisque du libelle.
            let errorContainer = $(this).closest('.form-group').find('.text-danger').not('.champ-obligatoire');
            if (errorContainer.length > 0) {
                errorContainer.remove();
            }
        });

        // Spécifique pour les champs de fichier
        $("input[type='file']").on('change', function() {
            let fieldName = $(this).attr('name');
            let errorSelector = '#error' + fieldName.charAt(0).toUpperCase() + fieldName.slice(1);
            $(errorSelector).remove();
            
            // Vérification du type de fichier
            const file = this.files[0];
            if (file) {
                const fileName = file.name.toLowerCase();
                const allowedExtensions = ['.png', '.jpeg', '.jpg'];
                const hasValidExtension = allowedExtensions.some(ext => fileName.endsWith(ext));
                
                if (!hasValidExtension) {
                    // Afficher un message d'erreur spécifique
                    const errorId = 'error' + fieldName.charAt(0).toUpperCase() + fieldName.slice(1);
                    $(this).closest('.form-group').append('<div class="my-2 text-center text-danger offset-md-6 col-md-6" id="' + errorId + '">Veuillez télécharger un fichier au format PNG ou JPEG</div>');
                    $(this).val(''); // Réinitialiser le champ
                    $("#valider").attr("disabled", "disabled");
                }
            }
        });

        $("#phone_pca").on('input', function () {
            let formatted = $(this).val(); // ex: "01 23 45 67 89"
            let raw = formatted.replace(/\s/g, ''); // supprime les espaces → "0123456789"
            let errorContainer = $("#errorPhonePca");

            // Conditions de validation
            const validPrefixes = ['01', '05', '07'];
            const prefix = raw.substring(0, 2);

            if (formatted.length === 0) {
                errorContainer.text('');
            } else if (!validPrefixes.includes(prefix)) {
                errorContainer.text("Le numéro doit commencer par 01, 05 ou 07.");
            } else if (raw.length !== 10 || formatted.length !== 14) {
                errorContainer.text("Le numéro doit contenir exactement 10 chiffres.");
            } else {
                errorContainer.text('');
            }
        });


        $('#picture_front_identity_document_pca').change(function (event) {

            const file = event.target.files[0];
            const maxSize = 2 * 1024 * 1024;

            if (file.size > maxSize) {
                $('.picture_front_identity_document_pca').after('<div class="my-2 text-center text-danger offset-md-6 col-md-6" id="errorpicture_front_identity_document_pca">La taille maximale du fichier doit être de  2M</div>');
                // Optionally, you can clear the input field after showing the alert
                $('#picture_front_identity_document_pca').val('');
                $("#valider").attr("disabled", "disabled");
            } else {
                // Si la taille est inférieure à la limite, vérifie si le message d'erreur est affiché et le supprime
                if ($('#errorpicture_front_identity_document_pca').length) {
                    $('#errorpicture_front_identity_document_pca').remove();
                    $("#valider").removeAttr("disabled");
                }
            }
        });
        //verification de la taille du fichier des DFE
        $('#picture_back_identity_document_pca').change(function (event) {

            const file = event.target.files[0];
            const maxSize = 2 * 1024 * 1024;

            if (file.size > maxSize) {
                $('.picture_back_identity_document_pca').after('<div class="my-2 text-center text-danger offset-md-6 col-md-6" id="errorpicture_back_identity_document_pca">La taille maximale du fichier doit être de  2M</div>');
                // Optionally, you can clear the input field after showing the alert
                $('#picture_back_identity_document_pca').val('');
                $("#valider").attr("disabled", "disabled");
            } else {
                // Si la taille est inférieure à la limite, vérifie si le message d'erreur est affiché et le supprime
                if ($('#errorpicture_back_identity_document_pca').length) {
                    $('#errorpicture_back_identity_document_pca').remove();
                    $("#valider").removeAttr("disabled");
                }
            }
        });

        $('#portrait_photo_manager').change(function (event) {

            const file = event.target.files[0];
            const maxSize = 2 * 1024 * 1024;

            if (file.size > maxSize) {
                $('.portrait_photo_manager').after('<div class="my-2 text-center text-danger offset-md-6 col-md-6" id="errorportrait_photo_manager">La taille maximale du fichier doit être de  2M</div>');
                // Optionally, you can clear the input field after showing the alert
                $('#portrait_photo_manager').val('');
                $("#valider").attr("disabled", "disabled");
            } else {
                // Si la taille est inférieure à la limite, vérifie si le message d'erreur est affiché et le supprime
                if ($('#errorportrait_photo_manager').length) {
                    $('#errorportrait_photo_manager').remove();
                    $("#valider").removeAttr("disabled");
                }
            }
        });

        $('#picture_front_identity_document_manager').change(function (event) {

            const file = event.target.files[0];
            const maxSize = 2 * 1024 * 1024;

            if (file.size > maxSize) {
                $('.picture_front_identity_document_manager').after('<div class="my-2 text-center text-danger offset-md-6 col-md-6" id="errorpicture_front_identity_document_manager">La taille maximale du fichier doit être de  2M</div>');
                // Optionally, you can clear the input field after showing the alert
                $('#picture_front_identity_document_manager').val('');
                $("#valider").attr("disabled", "disabled");
            } else {
                // Si la taille est inférieure à la limite, vérifie si le message d'erreur est affiché et le supprime
                if ($('#errorpicture_front_identity_document_manager').length) {
                    $('#errorpicture_front_identity_document_manager').remove();
                    $("#valider").removeAttr("disabled");
                }
            }
        });

        // ====================================================================
        //  « JE SUIS À LA FOIS PCA ET GÉRANT »
        // ====================================================================
        //
        // Quand la case est cochée, le gérant EST le PCA : on recopie ce qui a
        // déjà été saisi plus haut au lieu de le redemander.
        //
        // Trois catégories de champs, trois traitements différents — et la
        // différence n'est pas un caprice :
        //
        //   1. Nom, prénoms, téléphone -> recopiés ici, en JavaScript.
        //
        //   2. Pièce d'identité (type + recto + verso) -> IMPOSSIBLE à recopier
        //      en JavaScript : pour des raisons de sécurité, aucun navigateur
        //      n'autorise un script à placer un fichier dans un <input file>.
        //      On masque donc ces champs et c'est le SERVEUR qui réutilise les
        //      fichiers du PCA (voir CooperativeSignupController).
        //
        //   3. L'e-mail n'est PAS recopié. Celui du gérant est l'e-mail de la
        //      COOPÉRATIVE, pas un e-mail personnel, et la validation serveur
        //      exige explicitement qu'il diffère de celui du PCA.
        //
        // La photo d'identité (le selfie) reste à fournir : le PCA n'en a pas.
        $('#sameAsPCA').change(function () {
            if (this.checked) {
                // Initialiser les valeurs
                syncManagerFields();

                // Rendre les champs non modifiables : tant que la case est
                // cochée, la seule source de vérité est la partie PCA.
                $('#managerlastname, #managerfistname, #phonecoop').prop('readonly', true);

                // Masquer les champs pièce du gérant, que le serveur reprendra.
                $('#input-type-piece-gerant, #input-front-identity-manager, #input-back-identity-manager').hide();

                // Activer le suivi des champs PCA : si l'utilisateur corrige son
                // nom plus haut, la reprise doit suivre (critère AC2 de l'US-03).
                $('#name_pca, #firstname_pca, #phone_pca').on('input', syncManagerFields);
                $('#type_piece_pca').on('change', syncManagerFields);
            } else {
                // Réinitialiser les champs
                $('#managerlastname, #managerfistname, #phonecoop').val('').prop('readonly', false);

                // Rendre à nouveau la pièce du gérant saisissable.
                $('#input-type-piece-gerant, #input-front-identity-manager, #input-back-identity-manager').show();
                $('#type_piece_gerant').val('').trigger('change');

                // Supprimer le suivi pour éviter des conflits
                $('#name_pca, #firstname_pca, #phone_pca').off('input', syncManagerFields);
                $('#type_piece_pca').off('change', syncManagerFields);
            }
        });

        function syncManagerFields() {
            $('#managerlastname').val($('#name_pca').val());
            $('#managerfistname').val($('#firstname_pca').val());
            $('#phonecoop').val($('#phone_pca').val());

            // Le type de pièce est un simple <select> : lui, on peut le recopier.
            // Il part avec le formulaire et décrit les fichiers que le serveur
            // va reprendre du PCA.
            $('#type_piece_gerant').val($('#type_piece_pca').val());
        }

        $('#picture_back_identity_document_manager').change(function (event) {

            const file = event.target.files[0];
            const maxSize = 2 * 1024 * 1024;

            if (file.size > maxSize) {
                $('.picture_back_identity_document_manager').after('<div class="my-2 text-center text-danger offset-md-6 col-md-6" id="errorpicture_back_identity_document_manager">La taille maximale du fichier doit être de  2M</div>');
                // Optionally, you can clear the input field after showing the alert
                $('#picture_back_identity_document_manager').val('');
                $("#valider").attr("disabled", "disabled");
            } else {
                // Si la taille est inférieure à la limite, vérifie si le message d'erreur est affiché et le supprime
                if ($('#errorpicture_back_identity_document_manager').length) {
                    $('#errorpicture_back_identity_document_manager').remove();
                    $("#valider").removeAttr("disabled");
                }
            }

        });



        $("#valider").click(function () {

            // Validation verso obligatoire si type de pièce != passeport
            var typePca = $('#type_piece_pca').val();
            var typeGerant = $('#type_piece_gerant').val();

            if (typePca !== 'passeport' && !$('#picture_back_identity_document_pca').val()) {
                Swal.fire('Erreur', 'Le verso de la pièce d\'identité du PCA est obligatoire.', 'error');
                return false;
            }

            // Case « PCA et Gérant » cochée : le gérant ne téléverse rien, le
            // serveur reprend les fichiers du PCA. Exiger un fichier ici
            // bloquerait un formulaire pourtant complet.
            if (!$('#sameAsPCA').is(':checked')
                && typeGerant !== 'passeport'
                && !$('#picture_back_identity_document_manager').val()) {
                Swal.fire('Erreur', 'Le verso de la pièce d\'identité du Gérant est obligatoire.', 'error');
                return false;
            }

            $("#valider").prop("disabled", true);
            $("#btn-text").text("Chargement en cours...");
            $("#btn-text").show();
            $("#loader").show(); // Afficher le loader
            // Vider les messages d'erreur, pas les asterisques : $().text("")
            // remplacait le « * » par du vide, et tous les repères d'obligation
            // disparaissaient des le premier clic sur « Valider ».
            $('.text-danger').not('.champ-obligatoire').text("");

            var formCoop = $('#formCoop');

            var formData = new FormData(formCoop[0]);//creer un objet FormData pour contenir les données du formulaire
            formData._token = "{{ csrf_token() }}";

            //envoie des données du formulaire
            $.ajax({
                url: "{{ route('backend.auth.signup-step-2') }}",// Remplacez ceci par l'URL de votre action Laravel
                type: 'POST',
                data: formData,
                dataType: 'json',
                cache: false,
                contentType: false,
                processData: false,

                success: function (response) {
                    formCoop[0].reset();
                    Swal.fire({
                        icon: 'success',
                        title: 'La demande de coopérative a bien été enrégistrée',
                        showConfirmButton: true,
                    }).then((result) => {
                        // actualiser la page lorsque l'utilisateur clique sur le bouton "OK"
                        if (result.isConfirmed) {
                            window.location = "http://www.conseilcafecacao.ci/";
                        }
                    });
                },

                error: function (xhr, status, error) {
                    $("#valider").prop("disabled", false);
                    $("#btn-text").text("Terminer");
                    $("#loader").hide(); // Afficher le loader
                    
                    try {
                        var err = JSON.parse(xhr.responseText); // Utilisation de JSON.parse au lieu de eval()

                        // Si les données ont expirées


                        // Erreur serveur : la demande n'a PAS été enregistrée.
                        //
                        // Ce cas était auparavant impossible à distinguer d'une
                        // réussite : le serveur répondait 200 même quand l'écriture
                        // avait échoué, et c'est le message de succès qui s'affichait.
                        // On le traite donc explicitement, et on ne redirige PAS :
                        // l'utilisateur doit rester sur sa saisie pour réessayer.
                        if (xhr.status >= 500) {
                            Swal.fire({
                                icon: 'error',
                                title: "Enregistrement impossible",
                                text: err.message || "Votre demande n'a pas pu être enregistrée. Veuillez réessayer dans quelques instants.",
                                confirmButtonText: 'Fermer',
                            });
                            return; // Arrêter ici : surtout ne pas annoncer une réussite.
                        }

                        // Si matricule existe déjà
                        if (xhr.status === 409 && err.status === "exists") {
                            Swal.fire({
                                icon: 'warning',
                                title: 'Demande déjà existante',
                                text: err.message,
                                allowOutsideClick: false,
                                allowEscapeKey: false,
                                confirmButtonText: 'Aller à la page de connexion',

                            }).then((result) => {
                                if (result.isConfirmed) {
                                    window.location.href = err.redirect_url;
                                }
                            });
                            return; // Arrêter ici
                        }

                        // Vider les anciens messages d'erreur
                        $('.text-danger').not('.help-block').not('.champ-obligatoire').text('');
                        $('.text-danger').not('.help-block').not('.champ-obligatoire').each(function() {
                            if($(this).attr('id') && $(this).attr('id').startsWith('error')) {
                                $(this).remove();
                            }
                        });

                        $.each(err.errors, function (index, value) {
                            Swal.fire(
                                'Erreur',
                                'Veuillez renseigner correctement les champs obligatoires du formulaire.',
                                'error'
                            );
                            
                            // Nettoyer le nom du champ pour correspondre aux classes/ID
                            let fieldName = index.charAt(0).toUpperCase() + index.slice(1);
                            let errorDiv = $('#error' + fieldName);
                            
                            if (errorDiv.length > 0) {
                                errorDiv.text(value);
                            } else {
                                // Trouver le champ parent approprié pour ajouter l'erreur
                                let inputField = $('[name="' + index + '"]');
                                if (inputField.length > 0) {
                                    inputField.closest('.form-group').append('<div class="my-2 text-center text-danger offset-md-6 col-md-6" id="error' + fieldName + '">' + value + '</div>');
                                } else {
                                    $('.' + index + '').after('<div class="my-2 text-center text-danger offset-md-6 col-md-6" id="error' + fieldName + '">' + value + '</div>');
                                }
                            }

                            window.scrollTo(0, 0); // Faites défiler la page vers le haut
                        });

                    } catch (error) {
                        Swal.fire('Erreur', 'Une erreur inattendue est survenue.', 'error');
                    }

                }

            });

        });

        /*
         * L'ASTÉRISQUE DU VERSO EST VISIBLE PAR DÉFAUT, ET SE CACHE POUR LE PASSEPORT.
         *
         * Ce n'est pas l'inverse, et la nuance compte. La règle serveur est
         * « required_unless:type_piece_pca,passeport » : tant que le type choisi n'est
         * PAS un passeport, le verso est obligatoire — y compris quand aucun type n'est
         * encore sélectionné, ce qui est l'état à l'ouverture de la page.
         *
         * L'astérisque partait auparavant masqué et n'apparaissait qu'au premier
         * changement de ce menu. À l'arrivée sur le formulaire, l'écran annonçait donc
         * un champ facultatif que le serveur refusait de laisser vide.
         */
        $('#type_piece_pca').change(function () {
            if ($(this).val() === 'passeport') {
                $('#input-back-identity-pca').hide();
                $('#pca-verso-required-star').hide();
                $('#picture_back_identity_document_pca').val('');
            } else {
                $('#input-back-identity-pca').show();
                $('#pca-verso-required-star').show();
            }
        });

        $('#type_piece_gerant').change(function () {
            if ($(this).val() === 'passeport') {
                $('#input-back-identity-manager').hide();
                $('#manager-verso-required-star').hide();
                $('#picture_back_identity_document_manager').val('');
            } else {
                $('#input-back-identity-manager').show();
                $('#manager-verso-required-star').show();
            }
        });
    });

    $('#coopemail').on('input', function () {
        var email = $(this).val();
        var emailRegex = /^[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}$/i;
        var errorCoopEmailContainer = $('#errorCoopEmailContainer');

        if (email === '') {
            errorCoopEmailContainer.text('');
        }
        else if (emailRegex.test(email)) {
            $(this).removeClass('invalid').addClass('valid');
            errorCoopEmailContainer.text('');
        } else {
            $(this).removeClass('valid').addClass('invalid');
            errorCoopEmailContainer.text('Adresse e-mail invalide');
        }
    });

    $('#email_pca').on('input', function () {
        var email = $(this).val();
        var emailRegex = /^[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}$/i;
        var errorEmailPcaContainer = $('#errorEmailPcaContainer');

        if (email === '') {
            errorEmailPcaContainer.text('');
        }
        else if (emailRegex.test(email)) {
            $(this).removeClass('invalid').addClass('valid');
            errorEmailPcaContainer.text('');

        } else {
            $(this).removeClass('valid').addClass('invalid');
            errorEmailPcaContainer.text('Adresse e-mail invalide');
        }
    });



    function updateFilename(input) {
        var filename = input.value.split("\\").pop(); // Récupère uniquement le nom du fichier
        var textInput = input.parentNode.querySelector(".input-custom");
        textInput.value = filename;
    }
</script>
</body>

</html>
