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
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/Dropify/0.2.2/css/dropify.css" integrity="sha512-In/+MILhf6UMDJU4ZhDL0R0fEpsp4D3Le23m6+ujDWXwl3whwpucJG1PEmI3B07nyJx+875ccs+yX2CqQJUxUw==" crossorigin="anonymous" referrerpolicy="no-referrer" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.3.0/css/all.min.css" integrity="sha512-SzlrxWUlpfuzQ+pcUCosxcglQRNAq/DZjVsC0lE40xsADsfeQoEypE+enwcOiGjk/bSuGGKHEyjSoQ1zVisanQ==" crossorigin="anonymous" referrerpolicy="no-referrer" />
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap-5.1.3/css/bootstrap.min.css') }}">

    <link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/selectize.js/0.15.2/css/selectize.default.min.css"
    integrity="sha512-pTaEn+6gF1IeWv3W1+7X7eM60TFu/agjgoHmYhAfLEU8Phuf6JKiiE8YmsNC0aCgQv4192s4Vai8YZ6VNM6vyQ=="
    crossorigin="anonymous"
    referrerpolicy="no-referrer"
    />



    <script src="https://code.jquery.com/jquery-3.6.3.js" integrity="sha256-nQLuAZGRRcILA+6dMBOvcRh5Pe310sBpanc6+QBmyVM=" crossorigin="anonymous"></script>
    {{-- reCAPTCHA retiré : le script était chargé DEUX fois, sans aucune case
         « je ne suis pas un robot » dans la page ni vérification côté serveur.
         Il ne protégeait rien. Une vraie protection anti-robot reste à décider. --}}
    <!-- <link href="{{ asset('assets/select-multiple/css/mobiscroll.jquery.min.css') }}" rel="stylesheet" />
    <script src="{{ asset('assets/select-multiple/js/mobiscroll.jquery.min.js') }}"></script> -->
    <script
    src="https://cdnjs.cloudflare.com/ajax/libs/selectize.js/0.15.2/js/selectize.min.js"
    integrity="sha512-IOebNkvA/HZjMM7MxL0NYeLYEalloZ8ckak+NDtOViP7oiYzG5vn6WVXyrJDiJPhl4yRdmNAG49iuLmhkUdVsQ=="
    crossorigin="anonymous"
    referrerpolicy="no-referrer"
    ></script>

    <script src="{{ asset('assets/vendor/sweetalert2-11.7.3/sweetalert2.all.min.js') }}"></script>
    <link href="{{ asset('assets/vendor/sweetalert2-11.7.3/sweetalert2.min.css') }}" rel="stylesheet">
    <link href="{{ asset('assets/css/formCoop.css') }}" rel="stylesheet">

</head>
<body>
    <div class="container">
         <img src="{{ asset('assets/images/banner-hm-3.png') }}" alt="banner"" class="" style="transform: scaleX(1.5); width:20%;">
         <div class="mt-3">
            <h4 class="text-blue">Formulaire d'enregistrement  au Système National de Traçabilité Bord-Champ</h4>
            <div class="text-green row">

                <form id="formCoop" method="post" enctype="multipart/form-data" >
                @csrf
                    <div class="row">

                        <div class="my-4 row">
                            <div class="col col-md-1">
                                <label class="inline-block " >Coopérative/Acheteur</label>
                            </div>
                            <div class="col-md-11">
                                <hr class="text-green">
                            </div>
                        </div>


                        <div class="col col-md-6">

                            <div class="my-3 form-group row">
                                <label for="matricule" class="py-2 text-right text-blue col-md-6 text-end">Matricule <i class="mr-3 text-danger">*</i> :</label>
                                <div class="input-with-image col-md-6 matricule">
                                    <input type="text" id="matriculeInput" name="matricule" value="{{ old('matricule') }}" class="input-custom form-control">
                                    <img src="{{ asset('assets/images/pencil.png') }}" alt="banner" class="image-icon" alt="Icône">
                                </div>
                                <div id="matriculeError" class="col-md-6 offset-md-6 text-danger"></div>
                            </div>

                            <div class="my-3 form-group row">
                                <label for="name" class="py-2 text-right text-blue col-md-6 text-end">Nom Complet SCOOP <i class="mr-3 text-danger">*</i> :</label>
                                <div class="input-with-image col-md-6 name" >
                                    <input type="text" name="name"  value="{{ old('name') }}" class="input-custom form-control" maxlength="100 ">
                                    <img src="{{ asset('assets/images/pencil.png') }}" alt="banner" class="image-icon" alt="Icône">
                                </div>
                            </div>

                            <div class="my-3 form-group row">
                                <label for="sigle" class="py-2 text-right text-blue col-md-6 text-end">Sigle  <i class="mr-3 text-danger">*</i> :</label>
                                <div class="col-md-6 sigle">
                                    <div class="input-group input-with-image col-md-6 ">
                                        <input type="text" name="sigle" value="{{ old('sigle') }}" class="input-custom form-control" maxlength="15" pattern="[A-Za-zÀ-ÿ0-9 \-]*">
                                        <img src="{{ asset('assets/images/pencil.png') }}" alt="banner" class="image-icon-sigle" alt="Icône">
                                    </div>
                                    <small class="text-gray">Exemple SOCIETE COOPERATIVE TIEN- OULA (SCTO)</small>
                                </div>

                            </div>



                            <div class="my-3 form-group row">
                                <label for="delegation_id" class="py-2 text-right text-blue col-md-6 text-end">Délégation régionale <i class="mr-3 text-danger">*</i> :</label>
                                <div class="input-with-image col-md-6 delegation_id">
                                    <select id="delegation_id" name="delegation_id" class="select2 input-custom form-control">
                                        <option value=""></option>
                                        @foreach($delegations as $data)
                                            <option value="{{$data->identifier}}" {{-- On compare à identifier, la valeur de l'option : la comparaison à id ne
                                                 sélectionnait jamais rien, ni après une erreur ni au retour de l'étape 2. --}}{{ old('delegation_id')==$data->identifier ? 'selected' : '' }}>{{$data->delegation_name}}</option>
                                        @endforeach
                                    </select>
                                    <img src="{{ asset('assets/images/icon-select.png') }}" alt="banner" class="image-icon" alt="Icône">
                                </div>
                            </div>

                            <div class="my-3 form-group row">
                                <label for="departement_id" class="py-2 text-right text-blue col-md-6 text-end">Département du siège <i class="mr-3 text-danger">*</i> :</label>
                                <div class="input-with-image col-md-6 departement">
                                    <select  name="departement" id="departement_id" class="select2 input-custom form-control">
                                        <option value=""></option>
                                    </select>
                                    <img src="{{ asset('assets/images/icon-select.png') }}" alt="banner" class="image-icon" alt="Icône">
                                </div>
                            </div>

                            <div class="my-3 form-group row">
                                <label for="sous_prefecture" class="py-2 text-right text-blue col-md-6 text-end">Sous-préfecture du siège <i class="mr-3 text-danger">*</i> : </label>
                                <div class="input-with-image col-md-6 sous_prefecture">
                                    <input type="text" name="sous_prefecture" id="sous_prefecture" value="{{ old('sous_prefecture') }}" class="input-custom form-control" maxlength="100">
                                    <img src="{{ asset('assets/images/pencil.png') }}" alt="banner" class="image-icon" alt="Icône">
                                </div>
                            </div>

                            <div class="my-3 form-group row">
                                <label for="area" class="py-2 text-right text-blue col-md-6 text-end">Adresse physique <i class="mr-3 text-danger">*</i> : </label>
                                <div class="input-with-image col-md-6 area">
                                    <input type="text" name="area" id="area" value="{{ old('area') }}" class="input-custom form-control" maxlength="50">
                                    <img src="{{ asset('assets/images/pencil.png') }}" alt="banner" class="image-icon" alt="Icône">
                                </div>
                            </div>

                            <div class="my-3 form-group row">
                                <label for="address" class="py-2 text-right text-blue col-md-6 text-end">Adresse postale <i class="mr-3 text-danger">*</i> : </label>
                                <div class="input-with-image col-md-6 address">
                                    <input type="text" name="address" id="address" value="{{ old('address') }}" class="input-custom form-control" maxlength="50">
                                    <img src="{{ asset('assets/images/pencil.png') }}" alt="banner" class="image-icon" alt="Icône">
                                </div>
                            </div>




                        </div>

                        <div class="col col-md-6">



                            <div class="my-3 form-group row">
                                <label for="" class="py-2 text-right text-blue col-md-6 text-end">Liste des certifications <i class="mr-3 text-danger">*</i> : </label>
                                <div class="input-with-image col-md-6 certification_id" >
                                    <select  id="select-certification" multiple name="certification_id[]" class="input-custom demo-default">

                                        @foreach ($certifications as $certification )
                                            <option   value="{{ $certification->id  }}">{{ $certification->name }} </option>
                                        @endforeach
                                    </select>
                                    <img src="{{ asset('assets/images/icon-select.png') }}" alt="banner" class="image-icon-selectize-certification" alt="Icône">
                                </div>
                            </div>



                            <div class="my-3 form-group row">
                                <label for="choice_bank" class="py-2 text-right text-blue col-md-6 text-end">Liste des banques <i class="mr-3 text-danger">*</i> : </label>
                                <div class="input-with-image col-md-6 choice_bank" >

                                    <select id="select-bank"  multiple name="choice_bank[]"class="input-custom demo-default">

                                        <option   value="AUTRES">AUTRES</option>
                                        <option   value="SGCI">SGCI</option>
                                        <option   value="BACI"> BACI</option>
                                        <option   value="BBG-CI">BBG-CI</option>
                                        <option   value="ECOBANK CI">ECOBANK CI</option>
                                        <option   value="NSIA BANQUE">NSIA BANQUE</option>
                                        <option   value="SIB">SIB</option>
                                        <option   value="BNI">BNI</option>
                                        <option   value="BICICI">BICICI</option>
                                        <option   value="CORIS BANK">CORIS BANK</option>
                                        <option   value="BOA-CI">BOA-CI</option>
                                        <option   value="ORABANK">ORABANK</option>
                                        <option   value="BRIDGE BANK">BRIDGE BANK</option>
                                        <option   value="BGFI BANK">BGFI BANK</option>
                                        <option   value="UBA CI">UBA CI</option>
                                        <option   value="STANDARD CHARTERDED">STANDARD CHARTERDED</option>
                                        <option   value="BDA">BDA</option>
                                        <option   value="CITIBANK">CITIBANK</option>
                                        <option   value="BSIC">BSIC</option>
                                        <option   value="STANBIC">STANBIC</option>
                                        <option   value="VERSUS BANK">VERSUS BANK</option>
                                        <option   value="BHCI">BHCI</option>
                                        <option   value="AFRILAND FIRST BANK CI">AFRILAND FIRST BANK CI</option>
                                        <option   value="BMS CI">BMS CI</option>
                                        <option   value="BANQUE POPULAIRE CI">BANQUE POPULAIRE CI</option>
                                        <option   value="ALIOS FINANCE">ALIOS FINANCE</option>
                                        <option   value="FIDELIS FINANCE">FIDELIS FINANCE</option>
                                        <option   value="MANSA BANK">MANSA BANK</option>
                                        <option   value="ORANGE BANK">ORANGE BANK</option>
                                    </select>
                                    <img src="{{ asset('assets/images/icon-select.png') }}" alt="banner" class="image-icon-selectize" style="display: block !important;" alt="Icône">
                                    <small class="text-gray">(3 choix maximum) </small>
                                </div>
                            </div>



                            <div class="my-3 form-group row">
                                <label for="photo_commercial_register" class="py-2 text-right text-blue col-md-6 text-end">Registre de commerce <i class="mr-3 text-danger">*</i> : </label>
                                <div class="col-md-6 photo_commercial_register">
                                    <div class="input-group ">
                                        <input type="text" class="input-custom form-control" placeholder="Choisir un fichier" readonly>
                                        <input type="file" name="photo_commercial_register"  id="photo_commercial_register" class="hidden-file-input" onchange="updateFilename(this)" data-max-file-size="2M" accept=".pdf, .png, .jpeg, .jpg" >
                                        <label for="photo_commercial_register" class="text-white border-0 input-group-text bg-gray file-input-button"  id="basic-addon2">Parcourir</label>
                                    </div>
                                    <small class="text-gray">Fichiers autorisés png, jpg, jpeg, pdf  (Taille maximale 2 Mo)</small>
                                </div>
                            </div>

                            <div class="my-3 form-group row">
                                <label for="photo_dfe" class="py-2 text-right text-blue col-md-6 text-end">DFE <i class="mr-3 text-danger">*</i> : </label>
                                <div class="col-md-6 photo_dfe">
                                    <div class="input-group ">
                                        <input type="text" class="input-custom form-control" placeholder="Choisir un fichier" readonly>
                                        <input type="file" name="photo_dfe"  id="photo_dfe" class="hidden-file-input" onchange="updateFilename(this)" data-max-file-size="2M" accept=".pdf, .png, .jpeg, .jpg" >
                                        <label for="photo_dfe" class="text-white border-0 input-group-text bg-gray file-input-button"  id="basic-addon2">Parcourir</label>
                                    </div>
                                    <small class="text-gray">Fichiers autorisés png, jpg, jpeg, pdf  (Taille maximale 2 Mo)</small>
                                </div>
                            </div>

                            <div class="my-3 form-group row">
                                <label for="sections_number" class="py-2 text-right text-blue col-md-6 text-end">Nombre de sections <i class="mr-3 text-danger">*</i> : </label>
                                <div class="input-with-image col-md-6 sections_number">
                                    <input type="text" name="sections_number" value="{{ old('sections_number') }}"  maxlength="3" id="sections_number" class="input-custom form-control">
                                    <img src="{{ asset('assets/images/pencil.png') }}" alt="banner" class="image-icon" alt="Icône">
                                </div>
                            </div>

                            <div class="my-3 form-group row">
                                <label for="delegue_number" class="py-2 text-right text-blue col-md-6 text-end">Nombre  de délégués  <i class="mr-3 text-danger">*</i> :</label>
                                <div class="input-with-image col-md-6 delegue_number">
                                    <input type="text" name="delegue_number" id="delegue_number"  maxlength="5" value="{{ old('delegue_number') }}" class="input-custom form-control">
                                    <img src="{{ asset('assets/images/pencil.png') }}" alt="banner" class="image-icon" alt="Icône">
                                </div>
                            </div>

                            <div class="my-3 form-group row">
                                <label for="producers_number" class="py-2 text-right text-blue col-md-6 text-end">Nombre de producteurs <i class="mr-3 text-danger">*</i> : </label>
                                <div class="input-with-image col-md-6 producers_number">
                                    <input type="text" name="producers_number" id="producers_number"   maxlength="7" value="{{ old('producers_number') }}" class="input-custom form-control">
                                    <img src="{{ asset('assets/images/pencil.png') }}" alt="banner" class="image-icon" alt="Icône">
                                </div>
                            </div>


                            <div class="my-3 form-group row">
                                <label for="producers_file" class="py-2 text-right text-blue col-md-6 text-end">Fichier des producteurs : </label>
                                <div class="col-md-6 producers_file">
                                    <div class="input-group ">
                                        <input type="text" class="input-custom form-control" placeholder="Choisir un fichier" readonly>
                                        <input type="file" name="producers_file"  id="producers_file" class="hidden-file-input" onchange="updateFilename(this)" data-max-file-size="2M" accept=".xlsx, .xls, .csv">
                                        <label for="producers_file" class="text-white border-0 input-group-text bg-gray file-input-button"  id="basic-addon2">Parcourir</label>
                                    </div>
                                    <small class="text-gray">Fichiers autorisés xls, csv, xlsx (Taille Maximale 2 Mo)</small>
                                </div>
                            </div>


                        </div>

                        <div class="py-5 text-center col-md-5 offset-md-4" >

                                <button id="valider" type="button" class="btn btn-primary btn-block">
                                    <span  id="loader" class="text-center loader" style="display:none;"></span>
                                    <b id="btn-text" class="">Continuer</b>
                                </button>

                        </div>

                </form>
            </div>
         </div>
    </div>

</body>
<script src="{{ asset('js/app.js') }}"></script>

<script src="https://cdnjs.cloudflare.com/ajax/libs/Dropify/0.2.2/js/dropify.js" integrity="sha512-hJsxoiLoVRkwHNvA5alz/GVA+eWtVxdQ48iy4sFRQLpDrBPn6BFZeUcW4R4kU+Rj2ljM9wHwekwVtsb0RY/46Q==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script src="{{ asset('assets/vendor/select2-4.1.0-rc.0/js/select2.min.js') }}"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery.inputmask/5.0.7/jquery.inputmask.min.js" integrity="sha512-jTgBq4+dMYh73dquskmUFEgMY5mptcbqSw2rmhOZZSJjZbD2wMt0H5nhqWtleVkyBEjmzid5nyERPSNBafG4GQ==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>

<script>
   function onSubmit(token) {
     document.getElementById("demo-form").submit();
   }
</script>
<script>
    $(document).ready(()=>{

    // Debounce function
    function debounce(func, delay) {
        let debounceTimer;
        return function() {
            const context = this;
            const args = arguments;
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(() => func.apply(context, args), delay);
        };
    }

        // Fonction pour ajouter un message d'erreur
        function addError(fieldName, errorMessage) {
            const errorId = 'error' + fieldName;
            if ($('#' + errorId).length === 0) {
                $('.' + fieldName).after('<div class="my-2 text-center text-danger offset-md-6 col-md-6" id="' + errorId + '">' + errorMessage + '</div>');
            } else {
                $('#' + errorId).text(errorMessage);
            }
        }

        // Fonction pour supprimer un message d'erreur
        function removeError(fieldName) {
            const errorId = 'error' + fieldName;
            $('#' + errorId).remove();
        }

        // Fonction pour vérifier et mettre à jour l'état du bouton de validation
        function checkAndToggleSubmitButton() {
            const hasErrors = $('[id^=error]').length > 0;
            if (!hasErrors) {
                $("#valider").removeAttr("disabled");
            } else {
                $("#valider").attr("disabled", "disabled");
            }
        }

        // Fonction de validation des fichiers (taille et extension)
        function validateFileInput(inputId, maxSize, allowedExtensions, errorDivClass, fieldName) {
            $(inputId).change(function(event){
                const file = event.target.files[0];

                // Toujours vérifier s'il y a une erreur existante et la supprimer avant de valider
                removeError(fieldName);

                if (file) {
                    // Validation de l'extension
                    const fileName = file.name.toLowerCase();
                    const fileExtension = fileName.split('.').pop();
                    const isExtensionValid = allowedExtensions.includes(fileExtension);

                    // Message d'erreur spécifique pour l'extension
                    const extensionErrorMsg = 'Les extensions autorisées sont : ' + allowedExtensions.join(', ');
                    const sizeErrorMsg = 'La taille maximale du fichier doit être de  2M';

                    // Si l'extension n'est pas valide
                    if (!isExtensionValid) {
                        addError(fieldName, extensionErrorMsg);
                        $(inputId).val(''); // Effacer le fichier invalide
                        checkAndToggleSubmitButton(); // Mettre à jour l'état du bouton
                        return; // Sortir immédiatement après affichage de l'erreur
                    }
                    // Si l'extension est valide mais la taille dépasse la limite
                    else if (file.size > maxSize) {
                        addError(fieldName, sizeErrorMsg);
                        $(inputId).val(''); // Effacer le fichier invalide
                        checkAndToggleSubmitButton(); // Mettre à jour l'état du bouton
                        return; // Sortir immédiatement après affichage de l'erreur
                    }
                    // Si le fichier est valide
                    else {
                        removeError(fieldName); // S'assurer que l'erreur est supprimée si tout est correct
                        checkAndToggleSubmitButton(); // Mettre à jour l'état du bouton
                    }
                } else {
                    // L'utilisateur a effacé le fichier, supprimer l'erreur
                    removeError(fieldName);
                    checkAndToggleSubmitButton(); // Mettre à jour l'état du bouton
                }
            });
        }

        // Validation pour les fichiers avec extensions images et PDF
        validateFileInput('#photo_dfe', 2 * 1024 * 1024, ['pdf', 'png', 'jpeg', 'jpg'], '.photo_dfe', 'photo_dfe');
        validateFileInput('#photo_commercial_register', 2 * 1024 * 1024, ['pdf', 'png', 'jpeg', 'jpg'], '.photo_commercial_register', 'photo_commercial_register');

        // Validation pour le fichier des producteurs avec extensions spécifiques
        validateFileInput('#producers_file', 2 * 1024 * 1024, ['pdf', 'xlsx', 'xls', 'csv'], '.producers_file', 'producers_file');

    // Event handler
    function handleDataInput() {
        const matriculeInput = $('#matriculeInput');
        const matriculeValue = matriculeInput.val().trim();
        const matriculeError = $('#matriculeError');
        const validerButton = $("#valider");

    //  Adapter maxlength automatiquement
    if (matriculeValue.startsWith('SC')) {
        matriculeInput.attr('maxlength', 8);
    } else if (matriculeValue.startsWith('A')) {
        matriculeInput.attr('maxlength', 9);
    } else {
        matriculeInput.attr('maxlength', 10);
    }

    // Expression régulière pour SC + 6 chiffres OU A + 8 chiffres
    const regex = /^(SC\d{6}|A\d{8})$/;

        // Réinitialiser les messages d'erreur
        matriculeError.text('').removeClass('error-message');

        if (matriculeValue !== '') {
            if (regex.test(matriculeValue)) {
                validerButton.prop("disabled", false);

                // Vérification côté serveur via AJAX
                $.ajax({
                    url: '/api/checkSession/' + matriculeValue,
                    type: 'GET',
                    data: {
                        matricule: matriculeValue,
                        _token: $('meta[name="csrf-token"]').attr('content')  // Inclusion explicite du jeton CSRF
                    },
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')  // En-tête CSRF supplémentaire pour plus de sécurité
                    },
                    success: function(response) {
                        if (response === true) {
                            // Matricule nu : le préfixe de clé Redis est un détail interne
                            // au serveur (SignupDraftRepository), il n'a rien à faire ici.
                            window.location = "/inscription_?matricule=" + encodeURIComponent(matriculeValue);
                        }

                        // Tu peux activer cette partie si tu veux gérer le cas "checkRequest == ok"
                        // if (response.checkRequest === "ok") {
                        //     Swal.fire({
                        //         icon: 'warning',
                        //         title: 'La demande de coopérative a déjà été enrégistrée et est en cours de traitement',
                        //         showConfirmButton: true,
                        //         allowOutsideClick: false,
                        //     }).then((result) => {
                        //         if (result.isConfirmed) {
                        //             window.location = "http://www.conseilcafecacao.ci/";
                        //         }
                        //     });
                        // }
                    },
                    error: function(xhr, status, error) {
                        console.error('Erreur lors de la vérification du matricule:', error);
                        // Gérer l'erreur CSRF si nécessaire
                        if (xhr.status === 419) {
                            Swal.fire({
                                icon: 'error',
                                title: 'Session expirée',
                                text: 'Votre session a expiré. Veuillez recharger la page.',
                            }).then(() => {
                                location.reload();
                            });
                        }
                    }
                });
            } else {
                validerButton.prop("disabled", true);
                matriculeError
                    .text('Le matricule doit être au format "SC suivi de 6 chiffres" ou "A suivi de 8 chiffres".')
                    .addClass('error-message');
            }
        } else {
            validerButton.prop("disabled", false);
        }
    }


    // Attach events with debounce
    $('#matriculeInput').on('keyup', debounce(handleDataInput, 500));
    $('#matriculeInput').on('blur', handleDataInput);


        $('.select2').select2({
            sorter: data => data.sort((a, b) => a.text.localeCompare(b.text)),
        });

        $(".ci-phone").inputmask("99 99 99 99 99",{placeholder:""});
        Inputmask().mask(".birth");

        $(".ci-number").inputmask("99",{placeholder:""});
        Inputmask().mask(".birth");

        $('.dropify').dropify({
            messages: {
                default: 'Glissez-déposez un fichier ici ou cliquez',
                replace: 'Glissez-déposez un fichier ou cliquez pour remplacer',
                remove:  'Supprimer',
                error:   'Désolé, le fichier trop volumineux'
            }
        });

        var fileFrontManager = '';
        var fileBackManager = '';

        $('#input-front-identity-manager').on('change', function(){
            fileFrontManager = $(this).dropify('getFile');

        });

        $('#input-back-identity-manager').on('change', function(){
            fileBackManager = $(this).dropify('getFile');
        });



        $("#manager_focal_point").click(function(){


                if($(this).prop('checked')){
                    $('#focal_point').hide();
                    // var managername = $("#managerlastname").val();
                    // var managerlastname =  $("#managername").val();
                    // var phonecoop = $("#phonecoop").val();
                    // var coopemail = $("#coopemail").val();
                    // var coopcity = $("#coopcity").val();

                    // $('#deleguefirstname').val(managername).prop('disabled', true);
                    // $('#deleguelastname').val(managerlastname).prop('disabled', true);
                    // $('#deleguecontact').val(phonecoop).prop('disabled', true);
                    // $('#delegueemail').val(coopemail).prop('disabled', true);

                    // $('#input-front-identity-delegue').parent().hide();
                    // $('#input-back-identity-delegue').parent().hide();
                }

                $(this,'#coopcity').on('change', function() {


                    if($('#manager_focal_point').prop('checked') && $('#coopcity').val() !=null){
                        var valeur = $('#coopcity').val();
                        if($('select option[value="'+ valeur+'"]').length > 0){
                            $('select').val(valeur).trigger('change');
                        }
                    }

                });

                if(!$(this).prop('checked')){
                    // $('#deleguefirstname').val('').prop('disabled', false);
                    // $('#deleguelastname').val('').prop('disabled', false);
                    // $('#deleguecontact').val('').prop('disabled', false);
                    // $('#delegueemail').val('').prop('disabled', false);
                    // $('#deleguecity').val('').prop('disabled', false);

                    // $('#input-front-identity-delegue').parent().show();
                    // $('#input-back-identity-delegue').parent().show();
                    $('#focal_point').show();
                }
        });

        // Variables pour gérer les requêtes AJAX
        let xhr;
        let departementPrecedent = @json(old('departement'));

        $('#delegation_id').on('change', function(e) {
            $.ajaxSetup({
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                }
            });

            var delegation_id = $(this).val();
            var _url = "{{ route('backend.auth.ajax_departement') }}";

            // Annuler la requête précédente si elle existe
            if (xhr && xhr.readyState !== 4) {
                xhr.abort();
            }

            // Afficher un indicateur de chargement dans le select des départements
            $('#departement_id').empty().append('<option value="">Chargement en cours...</option>').prop('disabled', true);

            xhr = $.ajax({
                url: _url,
                type: "POST",
                data: {
                    "_token": "{{ csrf_token() }}",
                    "delegation_id": delegation_id
                },
                success: function(data) {
                    $('#departement_id').empty().prop('disabled', false);
                    $('#departement_id').append('<option value="">Choisissez un département</option>');
                    $.each(data, function(index, departement) {
                        $('#departement_id').append('<option value="' + departement.id + '">' + departement.name + '</option>');
                    })
                    // Département déjà choisi (retour de l'étape 2) : on le resélectionne
                    // une fois la liste chargée, pas avant — l'option n'existe pas encore.
                    if (departementPrecedent) {
                        $('#departement_id').val(departementPrecedent).trigger('change');
                        departementPrecedent = null;
                    }
                },
                error: function(xhr, status, error) {
                    // Gestion de l'erreur
                    if (xhr.statusText !== 'abort') { // Ne pas afficher l'erreur si la requête a été volontairement annulée
                        $('#departement_id').empty().prop('disabled', false);
                        $('#departement_id').append('<option value="">Erreur de chargement</option>');
                        console.error('Erreur lors du chargement des départements:', error);
                    }
                }
            });
        });

        // Délégation déjà sélectionnée au chargement (retour de l'étape 2, ou
        // réaffichage après erreur) : on charge ses départements tout de suite,
        // sinon la liste resterait vide tant que l'utilisateur ne la change pas.
        if ($('#delegation_id').val()) {
            $('#delegation_id').trigger('change');
        }

                $("#valider").click(function(){

                    $("#valider").prop("disabled", true);
                    $("#btn-text").text("Chargement en cours...");
                    $("#btn-text").show();
                    $("#loader").show(); // Afficher le loader

                    var formCoop = $('#formCoop');

                    var formData = new FormData(formCoop[0]);//creer un objet FormData pour contenir les données du formulaire
                    //formData._token = "{{ csrf_token() }}";





                    //envoie des données du formulaire
                    $.ajax({
                        beforeSend: function(xhr) {
                            xhr.setRequestHeader('X-CSRF-TOKEN', '{{ csrf_token() }}');
                        },
                        url: "{{ route('backend.auth.signup-step-1') }}" ,// Remplacez ceci par l'URL de votre action Laravel
                        type: 'POST',
                        data: formData,
                        dataType: 'json',
                        cache: false,
                        contentType: false,
                        processData: false,

                        success: function(response){
                            formCoop[0].reset();
                            window.location = "{{ route('backend.auth.showSignUpFormCoop-2') }}";
                            // Swal.fire({
                            //     icon: 'success',
                            //     title: 'Cliquez sur ok pour passer a l\'étape suivante',
                            //     showConfirmButton: true,
                            // }).then((result) => {

                            //     if (result.isConfirmed) {
                            //         window.location.reload();
                            //         window.location = "{{ route('backend.auth.signup-step-2') }}";
                            //     }
                            // });
                        },

                        error: function(xhr, status, error) {
                                $("#valider").prop("disabled", false);
                                $("#btn-text").text("Continuer");
                                $("#loader").hide(); // Afficher le loader

                                // Supprimer tous les messages d'erreur existants
                                $('[id^=error]').remove();

                                var err = eval("(" + xhr.responseText + ")");

                                // Erreur serveur : les informations n'ont PAS été rangées.
                                //
                                // Sans ce cas, la page partait vers l'etape 2, qui ne
                                // trouvait aucun brouillon et renvoyait aussitôt ici :
                                // un aller-retour muet, la saisie perdue en chemin.
                                if (xhr.status >= 500) {
                                    Swal.fire({
                                        icon: 'error',
                                        title: "Enregistrement impossible",
                                        text: (err && err.message) || "Vos informations n'ont pas pu être enregistrées. Veuillez réessayer dans quelques instants.",
                                        confirmButtonText: 'Fermer',
                                    });
                                    return; // Rester sur la saisie : surtout ne pas passer à l'étape 2.
                                }

                                // Vérifier si la session a expiré (statut 419)
                                if (xhr.status == 419) {
                                    // Afficher un popup SweetAlert pour informer l'utilisateur
                                    Swal.fire({
                                        icon: 'error',
                                        title: 'Session expirée',
                                        text: 'Votre session a expiré. Veuillez recharger la page pour continuer.',
                                        confirmButtonText: 'rafraichir'
                                    }).then((result) => {
                                        if (result.isConfirmed) {
                                            // Recharger la page
                                            location.reload();
                                        }
                                    });
                                } else {
                                    // Afficher le message d'erreur général
                                    Swal.fire(
                                        'Erreur',
                                        'Veuillez renseigner correctement les champs obligatoires du formulaire.',
                                        'error'
                                    );

                                    // Afficher les erreurs spécifiques aux champs
                                    $.each(err.errors, function(index, value){
                                        var errorDiv = $('#error' + index);
                                        if (errorDiv.length > 0) {
                                            errorDiv.text(value);
                                        } else {
                                            $('.'+index+'').after('<div class="my-2 text-center text-danger offset-md-6 col-md-6" id="error'+index+'">' + value + '</div>');
                                        }
                                    });

                                    window.scrollTo(0, 0); // Faites défiler la page vers le haut
                                }
                            }

                    });
                });

        $('#type_piece_pca').change(function(){
            if($(this).val() === 'Autres'){
                // $('#input-back-identity-manager-label').parent().hide();
                // $('#input-back-identity-manager').parent().hide();
                $('#input-back-identity-pca-label').hide();
                $('#input-back-identity-pca').hide();
            }else{
                $('#input-back-identity-pca-label').show()
                $('#input-back-identity-pca').show()
            }
        });

        $('#type_piece_gerant').change(function(){
            if($(this).val() === 'Autres'){
                // $('#input-back-identity-manager-label').parent().hide();
                // $('#input-back-identity-manager').parent().hide();
                $('#input-back-identity-manager-label').hide();
                $('#input-back-identity-manager').hide();
            }else{
                $('#input-back-identity-manager-label').show()
                $('#input-back-identity-manager').show()
            }
        });

        $('#type_piece_delegue').change(function(){
            if($(this).val() === 'Autres'){
                $('#input-back-identity-delegue-label').hide();
                $('#input-back-identity-delegue').hide();
            }else{
                $('#input-back-identity-delegue-label').show();
                $('#input-back-identity-delegue').show();
            }
        });

        // Fonction pour effacer les erreurs spécifiques d'un champ
        function clearFieldError(fieldName) {
            // Enlever les crochets du nom de champ pour la correspondance avec l'erreur AJAX
            const cleanFieldName = fieldName.replace(/\[\]/g, '');
            const errorId = 'error' + cleanFieldName;
            if ($('#' + errorId).length > 0) {
                $('#' + errorId).remove();
                setTimeout(function() {
                    checkAndToggleSubmitButton(); // Vérifier si le bouton doit être réactivé avec un léger délai pour s'assurer que DOM est mis à jour
                }, 10);
            }
        }

        // Gestion des erreurs pour les champs texte - effacer l'erreur lors de la saisie
        $('#matriculeInput, input[name="name"], input[name="sigle"], input[name="sous_prefecture"], input[name="area"], input[name="address"], input[name="sections_number"], input[name="delegue_number"], input[name="producers_number"]').on('input', function() {
            const fieldName = $(this).attr('name') || $(this).attr('id');
            clearFieldError(fieldName);
        });

        // Gestion des erreurs pour les champs select classiques - effacer l'erreur lors de la modification
        $('#delegation_id, #departement_id').on('change', function() {
            const fieldName = $(this).attr('name') || $(this).attr('id');
            clearFieldError(fieldName);
        });
    });





    // Fonction pour ajouter des séparateurs de milliers
    function numberWithCommas(value) {
        return value.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
    }

    // Fonction commune pour gérer les champs numériques
    // Assure une validation cohérente pour tous les champs numériques
    function setupNumericField(fieldId, maxLength = null) {
        var inputField = $(fieldId);

        // Empêche la saisie de caractères non numériques
        inputField.on('keypress', function(event) {
            var charCode = (event.which) ? event.which : event.keyCode;
            if (charCode < 48 || charCode > 57) {
                event.preventDefault();
                return false;
            }

            // Vérifie la longueur maximale avant d'ajouter
            if (maxLength && inputField.val().length >= maxLength) {
                event.preventDefault();
                return false;
            }
        });

        // Gestion du formatage avec séparateurs de milliers
        inputField.on('input', function() {
            // Supprime tous les caractères non numériques
            var numericValue = $(this).val().replace(/\D/g, '');

            // Limite la longueur si maxLength est spécifié
            if (maxLength) {
                numericValue = numericValue.substring(0, maxLength);
            }

            // Formatage avec séparateur de milliers
            var formattedValue = numberWithCommas(numericValue);

            // Met à jour la valeur du champ
            $(this).val(formattedValue);
        });

        // Permettre les touches de navigation
        inputField.on('keydown', function(event) {
            // Autoriser: backspace, delete, tab, escape, enter, flèches, ctrl+A, ctrl+C, ctrl+V, ctrl+X
            if (event.keyCode == 46 || event.keyCode == 8 || event.keyCode == 9 ||
                event.keyCode == 27 || event.keyCode == 13 ||
                (event.keyCode == 65 && event.ctrlKey === true) ||
                (event.keyCode == 67 && event.ctrlKey === true) ||
                (event.keyCode == 86 && event.ctrlKey === true) ||
                (event.keyCode == 88 && event.ctrlKey === true) ||
                (event.keyCode >= 35 && event.keyCode <= 39)) {
                return;
            }
        });
    }

    setupNumericField('#sections_number', 3);
    setupNumericField('#delegue_number', 5);
    setupNumericField('#producers_number', 7);

    $('#coopemail').on('input', function() {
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

    $('#email_pca').on('input', function() {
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

    // $('input[name="sigle"]').on('keypress', function(e) {
    //     // Autoriser : lettres (maj/min), accents, espaces (32), tiret (45)
    //     var keyCode = e.which;
    //     if (!((keyCode >= 65 && keyCode <= 90) ||  // A-Z
    //           (keyCode >= 97 && keyCode <= 122) || // a-z
    //           (keyCode == 32) ||                   // Espace
    //           (keyCode == 45) ||                   // Tiret (-)
    //           (keyCode == 0) ||                    // Touches spéciales (backspace, etc.)
    //           (keyCode == 8))) {                   // Backspace
    //         e.preventDefault();
    //     }
    // });

    $('input[name="sigle"]').on('keypress', function(e) {
        // Autoriser :
        // - Chiffres (0-9)
        // - Lettres (maj/min), accents
        // - Espace (32), tiret (45)
        var keyCode = e.which;
        if (!((keyCode >= 48 && keyCode <= 57) ||     // 0-9
            (keyCode >= 65 && keyCode <= 90) ||     // A-Z
            (keyCode >= 97 && keyCode <= 122) ||    // a-z
            (keyCode == 32) ||                      // Espace
            (keyCode == 45) ||                      // Tiret (-)
            (keyCode == 0) ||                       // Touches spéciales
            (keyCode == 8))) {                      // Backspace
            e.preventDefault();
        }
    });

    // Gestion du copier-coller
    $('input[name="sigle"]').on('input', function() {
        this.value = this.value.replace(/[^A-Za-zÀ-ÿ \-]/g, '');
    });


    $('#delegueemail').on('input', function() {
        var email = $(this).val();
        var emailRegex = /^[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}$/i;
        var errorContainerDelegue = $('#errorDelegueContainer');

        if (email === '') {
            errorContainerDelegue.text('');
        }
        else if (emailRegex.test(email)) {
          $(this).removeClass('invalid').addClass('valid');
          errorContainerDelegue.text('');
        } else {
          $(this).removeClass('valid').addClass('invalid');
          errorContainerDelegue.text('Adresse e-mail invalide');
        }
    });

        var eventHandler = function(name) {
                return function() {
                    $('#log').append('<div><span class="name">' + name + '</span></div>');
                };
            };
            var $select = $('#select-state').selectize({
            create          : true,
            onChange        : eventHandler('onChange'),
            onItemAdd       : eventHandler('onItemAdd'),
            onItemRemove    : eventHandler('onItemRemove'),
            onOptionAdd     : eventHandler('onOptionAdd'),
            onOptionRemove  : eventHandler('onOptionRemove'),
            onDropdownOpen  : eventHandler('onDropdownOpen'),
            onDropdownClose : eventHandler('onDropdownClose'),
            onFocus         : eventHandler('onFocus'),
            onBlur          : eventHandler('onBlur'),
            onInitialize    : eventHandler('onInitialize'),
        });

        // CORRECTION POINT 3.2 - Initialisation des composants
        // Initialisation des champs multiples avec limites de sélection
        // Suppression de l'initialisation inutile de '.bank-multiple' qui n'est pas utilisé dans le HTML
        var bankSelectize = $('#select-bank').selectize({
            maxItems: 3, // Limite à 3 banques
            placeholder: 'Sélectionnez jusqu\'à 3 banques'
        });

        var certificationSelectize = $('#select-certification').selectize({
            maxItems: 3, // Limite à 3 certifications
            placeholder: 'Sélectionnez jusqu\'à 3 certifications'
        });

        // Récupérer les instances Selectize pour attacher les événements de gestion des erreurs
        var bankControl = bankSelectize[0].selectize;
        var certificationControl = certificationSelectize[0].selectize;

        // Fonction spéciale pour effacer les erreurs des champs Selectize
        // Le nom de l'erreur côté client est "error" + nom du champ (ex: "errorchoice_bank")
        function clearSelectizeError(fieldName) {
            const errorId = 'error' + fieldName;
            if ($('#' + errorId).length > 0) {
                $('#' + errorId).remove();
                checkAndToggleSubmitButton(); // Vérifier si le bouton doit être réactivé
            }
        }

        // Gestion des erreurs pour les champs Selectize
        bankControl.on('change', function() {
            // Vérifier s'il y a des éléments sélectionnés
            if (bankControl.items.length > 0) {
                clearSelectizeError('choice_bank');  // Le nom exact comme utilisé dans l'erreur AJAX
            }
        });

        certificationControl.on('change', function() {
            // Vérifier s'il y a des éléments sélectionnés
            if (certificationControl.items.length > 0) {
                clearSelectizeError('certification_id');  // Le nom exact comme utilisé dans l'erreur AJAX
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
