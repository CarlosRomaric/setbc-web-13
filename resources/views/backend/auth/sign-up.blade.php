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
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/Dropify/0.2.2/css/dropify.css"
        integrity="sha512-In/+MILhf6UMDJU4ZhDL0R0fEpsp4D3Le23m6+ujDWXwl3whwpucJG1PEmI3B07nyJx+875ccs+yX2CqQJUxUw=="
        crossorigin="anonymous" referrerpolicy="no-referrer" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.3.0/css/all.min.css"
        integrity="sha512-SzlrxWUlpfuzQ+pcUCosxcglQRNAq/DZjVsC0lE40xsADsfeQoEypE+enwcOiGjk/bSuGGKHEyjSoQ1zVisanQ=="
        crossorigin="anonymous" referrerpolicy="no-referrer" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css"
        integrity="sha384-1BmE4kWBq78iYhFldvKuhfTAU6auU8tT94WrHftjDbrCEXSU1oBoqyl2QvZ6jIW3" crossorigin="anonymous">

    <link rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/selectize.js/0.15.2/css/selectize.default.min.css"
        integrity="sha512-pTaEn+6gF1IeWv3W1+7X7eM60TFu/agjgoHmYhAfLEU8Phuf6JKiiE8YmsNC0aCgQv4192s4Vai8YZ6VNM6vyQ=="
        crossorigin="anonymous" referrerpolicy="no-referrer" />



    <script src="https://code.jquery.com/jquery-3.6.3.js"
        integrity="sha256-nQLuAZGRRcILA+6dMBOvcRh5Pe310sBpanc6+QBmyVM=" crossorigin="anonymous"></script>
    <script src="https://www.google.com/recaptcha/api.js" async defer></script>
    <!-- <link href="{{ asset('assets/select-multiple/css/mobiscroll.jquery.min.css') }}" rel="stylesheet" />
    <script src="{{ asset('assets/select-multiple/js/mobiscroll.jquery.min.js') }}"></script> -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/selectize.js/0.15.2/js/selectize.min.js"
        integrity="sha512-IOebNkvA/HZjMM7MxL0NYeLYEalloZ8ckak+NDtOViP7oiYzG5vn6WVXyrJDiJPhl4yRdmNAG49iuLmhkUdVsQ=="
        crossorigin="anonymous" referrerpolicy="no-referrer"></script>

    <script src="
    https://cdn.jsdelivr.net/npm/sweetalert2@11.7.3/dist/sweetalert2.all.min.js
    "></script>
    <link href="
    https://cdn.jsdelivr.net/npm/sweetalert2@11.7.3/dist/sweetalert2.min.css
    " rel="stylesheet">

</head>
<style>
    .green {
        color: #768801 !important
    }

    .select2-container--default .select2-selection--single {
        background-color: #fff;
        border: 1px solid #aaa;
        border-radius: 4px;
        margin-bottom: 24px;
        box-shadow: 0px 0px 6px #00000029;
        height: 57px;
        border-bottom: 3px solid #778801;
        font-size: 20px;
        padding: 15px;
    }

    .select2-container--default .select2-selection--single .select2-selection__arrow {
        height: 26px;
        position: absolute;
        top: 1px;
        right: 1px;
        width: 20px;
        padding: 30px;
    }

    .select2-container--default .select2-selection--single .select2-selection__rendered {
        color: #778801;
        line-height: 28px;
    }

    .form-control {
        margin-bottom: 24px;
        box-shadow: 0px 0px 6px #00000029;
        height: 57px;
        border-bottom: 3px solid #778801;
        font-size: 20px;
    }

    .select2-container--default .select2-selection--multiple {
        background-color: #fff;
        border: 1px solid #aaa;
        border-radius: 4px;
        margin-bottom: 24px;
        box-shadow: 0px 0px 6px #00000029;
        height: 57px;
        border-bottom: 3px solid #778801;
        font-size: 20px;
        padding: 15px;
    }

    .select2-container .select2-search--inline .select2-search__field {
        height: 25px !important;
    }

    .select2-container--default .select2-selection--multiple .select2-selection__choice {
        margin-top: 0px;
    }

    .select2-container--default .select2-selection--multiple .select2-selection__arrow {
        height: 26px;
        position: absolute;
        top: 1px;
        right: 1px;
        width: 20px;
        padding: 30px;
    }

    .select2-container--default .select2-selection--multiple .select2-selection__rendered {
        color: #778801;
        line-height: 28px;
    }



    ::placeholder {
        color: #768801 !important;
    }

    .btn-primary {
        background: #768801;
        width: 100%;
        font-size: 20px;
        height: 54px;
        margin: auto;
        border: none;
    }

    .btn-primary:hover {
        background: #454f07;
        width: 100%;
        font-size: 20px;
        height: 54px;
        margin: auto;
    }

    .btn-primary:disabled {
        background: #454f07;
        width: 100%;
        font-size: 20px;
        height: 54px;
        margin: auto;
    }

    .select2-container--default .select2-selection--single .select2-selection__placeholder {
        color: #768801;
    }

    .dropify-wrapper .dropify-message p {
        margin: 5px 0 0 0;
        font-size: 15px;
    }

    .text-red-500 {
        color: red;
    }



    .selectize-input,
    .selectize-input input {
        color: #303030;
        font-family: inherit;
        font-size: 19px;
        line-height: 44px;
        font-smoothing: inherit;
        border: 1px solid #aaa;
        border-radius: 4px;
        border-bottom: 3px solid #778801;
    }

    .selectize-control.multi .selectize-input [data-value] {
        text-shadow: 0 1px 0 rgba(0, 51, 83, .3);
        border-radius: 3px;
        background-color: #778801;
        border: 1px solid #778801;
        background-image: linear-gradient(to bottom, #778801, #97a533);
        background-repeat: repeat-x;
        box-shadow: 0 1px 0 rgba(0, 0, 0, .2), inset 0 1px rgba(255, 255, 255, .03)
    }

    .selectize-control.multi .selectize-input [data-value].active {
        background-color: #778801;
        border: 1px solid #778801;
        background-image: linear-gradient(to bottom, #778801, #97a533);
        background-repeat: repeat-x;
    }

    .selectize-control.multi .selectize-input>div.active {
        background: #92c836;
        color: #fff;
        border: 1px solid #778801;
    }

    /* 
        .loader {
            width: 28px;
            height: 28px;
            border: 3px solid #FFF;
            border-radius: 50%;
            display: inline-block;
            position: relative;
            box-sizing: border-box;
            animation: rotation 1s linear infinite;
        } 
        .loader::after {
            content: '';  
            box-sizing: border-box;
            position: absolute;
            left: 50%;
            top: 50%;
            transform: translate(-50%, -50%);
            width: 26px;
            height: 26px;
            border-radius: 50%;
            border: 3px solid transparent;
            border-bottom-color: #FF3D00;
        }

        @keyframes rotation {
            0% {
                transform: rotate(0deg);
            }
            100% {
                transform: rotate(360deg);
            }
        }  */

    .loader {
        width: 18px;
        height: 18px;
        border-radius: 50%;
        display: inline-block;
        border-top: 4px solid #FFF;
        border-right: 4px solid transparent;
        box-sizing: border-box;
        animation: rotation 1s linear infinite;
    }

    .loader::after {
        content: '';
        box-sizing: border-box;
        position: absolute;
        left: 0;
        top: 0;
        width: 18px;
        height: 18px;
        border-radius: 50%;
        border-bottom: 4px solid #FF3D00;
        border-left: 4px solid transparent;
    }

    @keyframes rotation {
        0% {
            transform: rotate(0deg);
        }

        100% {
            transform: rotate(360deg);
        }
    }
</style>

<body>
    <div id="app" class="">
        <div class="row">
            <div class="col-md-6 offset-md-3">
                <img src="{{ asset('assets/images/banner-hm-2.png') }}" alt="banner"" style=" width:100%">
            </div>
        </div>

        <!-- <div>
        <pre>
            
        </pre>
    </div> -->

        <form id="formCoop" method="post" enctype="multipart/form-data">
            @csrf
            <div class="container">
                <h1 class="text-center py-2"><u>Formulaire d'enregistrement des sociétés coopératives</u></h1>
                @if(session()->has('message') && session()->get('status'))
                    <div class="{{ session()->get('status') === 'error' ? 'alert-danger' : 'alert-success' }} alert"
                        role="alert">
                        <span class="block sm:inline">{!! session()->get('message') !!}</span>
                    </div>
                @endif
                <h2 class="py-2">Coopérative</h2>

                <div class="row py-4">
                    <div class="col-md-4 ">
                        <label for="matricule" class="my-2">
                            <h5>Code de la société coopérative</h5>
                        </label>
                        <input name="matricule" class="form-control matricule" id="matriculeInput"
                            value="{{ old('matricule') }}" placeholder="Code de la société  coopérative">
                        <!-- <div class="invalid-feedback"></div> -->
                        @if($errors->has('matricule'))
                            <p class="text-red-500 text-sm">code de la société coopérative obligatoire</p>
                        @endif
                    </div>
                    <div class="col-md-4 ">
                        <label for="name" class="my-2">
                            <h5>Dénomination</h5>
                        </label>
                        <input class="form-control name" name="name" id="denominationInput" value="{{ old('name') }}"
                            placeholder="Dénomination ">
                        <!-- <div class="invalid-feedback"></div> -->
                        @if($errors->has('name'))
                            <p class="text-red-500 text-sm">Dénomination obligatoire</p>
                        @endif
                    </div>
                    <div class="col-md-4 ">
                        <label for="sigle" class="my-2">
                            <h5>Sigle</h5>
                        </label>
                        <input class="form-control sigle" name="sigle" id="sigleInput" value="{{ old('sigle') }}"
                            placeholder="Sigle">
                        <!-- <div class="invalid-feedback"></div> -->
                        @if($errors->has('sigle'))
                            <p class="text-red-500 text-sm">Sigle obligatoire</p>
                        @endif
                    </div>
                    <div class="col-md-4">
                        <div class="control-group delegation_id">
                            <label for="delegation_id" class="my-2">
                                <h5>Délégation regionale</h5>
                            </label>
                            <select name="delegation_id" class="select2  form-control" id="delegation_id"
                                data-placeholder="Délégation regionale">
                                <option value=""></option>
                                @foreach($delegations as $data)
                                    <option value="{{$data->identifier}}" {{ old('delegation_id') == $data->id ? 'selected' : '' }}>{{$data->delegation_name}}</option>
                                @endforeach
                            </select>
                            <!-- <div class="invalid-feedback"></div> -->
                            @if($errors->has('delegation_id'))
                                <p class="text-red-500 text-sm">Délégation obligatoire</p>
                            @endif
                        </div>

                    </div>
                    <div class="col-md-4">
                        <div class="control-group departement">
                            <label for="departement" class="my-2">
                                <h5>Département du siège</h5>
                            </label>
                            <select name="departement" class="select2 form-control" id="departement_id"
                                data-placeholder="Département du siège">

                            </select>
                            <!-- <div class="invalid-feedback"></div> -->
                            @if($errors->has('departement'))
                                <p class="text-red-500 text-sm">Departement obligatoire</p>
                            @endif
                        </div>
                    </div>

                    <div class="col-md-4">
                        <!-- <select  name="sub_prefecture" class="select2 form-control" id="sub_prefecture_id" data-placeholder="Sous-préfecture du siège ">
                        
                    </select> -->
                        <label for="sous_prefecture" class="my-2">
                            <h5>Sous-préfecture du siège</h5>
                        </label>
                        <input type="text" name="sous_prefecture" class="form-control sous_prefecture"
                            placeholder="Sous-préfecture du siège ">
                        <!-- <div class="invalid-feedback"></div> -->
                        @if($errors->has('sous_prefecture'))
                            <p class="text-red-500 text-sm">Sous-préfecture du siège obligatoire</p>
                        @endif
                    </div>
                    <div class="col-md-4">
                        <label for="area" class="my-2">
                            <h5>Adresse physique</h5>
                        </label>
                        <input type="text" name="area" class="form-control area" placeholder="Adresse physique">
                        <!-- <div class="invalid-feedback"></div> -->
                        @if($errors->has('area'))
                            <p class="text-red-500 text-sm">Adrese physique obligatoire</p>
                        @endif
                    </div>

                    <div class="col-md-4">
                        <label for="address" class="my-2">
                            <h5>Adresse postale</h5>
                        </label>
                        <input class="form-control area" name="address" placeholder="Adresse postale"
                            value="{{ old('address') }}">
                        <!-- <div class="invalid-feedback"></div> -->
                        @if($errors->has('address'))
                            <p class="text-red-500 text-sm">Adresse postale obligatoire</p>
                        @endif
                    </div>
                    <div class="col-md-12"></div>

                    <div class="col-md-4">
                        <label for="sections_number" class="my-2">
                            <h5>Nombre de sections </h5>
                        </label>
                        <input name="sections_number" type="text" maxlength="3" class="form-control sections_number"
                            id="sections_number" placeholder="Nombre de sections " value="{{ old('sections_number') }}">
                        <!-- <div class="invalid-feedback"></div> -->
                        @if($errors->has('sections_number'))
                            <p class="text-red-500 text-sm">Nombre de sections obligatoire</p>
                        @endif
                    </div>

                    <div class="col-md-4">
                        <label for="delegue_number" class="my-2">
                            <h5>Nombre de délégués</h5>
                        </label>
                        <input name="delegue_number" id="delegue_number" class="form-control delegue_number" type="text"
                            maxlength="5" placeholder="Nombre de délégués " value="{{ old('delegue_number') }}">
                        <!-- <div class="invalid-feedback"></div> -->
                        @if($errors->has('delegue_number'))
                            <p class="text-red-500 text-sm">Nombre de délégués obligatoire</p>
                        @endif
                    </div>
                    <div class="col-md-4">
                        <label for="producers_number" class="my-2">
                            <h5>Nombre de producteurs</h5>
                        </label>
                        <input name="producers_number" id="producers_number" type="text" maxlength="7"
                            class="form-control producers_number" placeholder="Nombre de producteurs "
                            value="{{ old('producers_number') }}">
                        <!-- <div class="invalid-feedback"></div> -->
                        @if($errors->has('producers_number'))
                            <p class="text-red-500 text-sm">Nombre de producteurs obligatoires</p>
                        @endif
                    </div>

                    <div class="col-md-4">
                        <div class="control-group choice_bank">
                            <label for="choice_bank" class="my-2">
                                <h5>Liste des Banques (3 choix maximum)</h5>
                            </label>
                            <select id="select-bank" multiple name="choice_bank[]" class="demo-default ">
                                <option value="">Liste des Banques (3 choix maximum)</option>
                                <option value="SGCI">SGCI</option>
                                <option value="BACI"> BACI</option>
                                <option value="BBG-CI">BBG-CI</option>
                                <option value="ECOBANK CI">ECOBANK CI</option>
                                <option value="NSIA BANQUE">NSIA BANQUE</option>
                                <option value="SIB">SIB</option>
                                <option value="BNI">BNI</option>
                                <option value="BICICI">BICICI</option>
                                <option value="CORIS BANK">CORIS BANK</option>
                                <option value="BOA-CI">BOA-CI</option>
                                <option value="ORABANK">ORABANK</option>
                                <option value="BRIDGE BANK">BRIDGE BANK</option>
                                <option value="BGFI BANK">BGFI BANK</option>
                                <option value="UBA CI">UBA CI</option>
                                <option value="STANDARD CHARTERDED">STANDARD CHARTERDED</option>
                                <option value="BDA">BDA</option>
                                <option value="CITIBANK">CITIBANK</option>
                                <option value="BSIC">BSIC</option>
                                <option value="STANBIC">STANBIC</option>
                                <option value="VERSUS BANK">VERSUS BANK</option>
                                <option value="BHCI">BHCI</option>
                                <option value="AFRILAND FIRST BANK CI">AFRILAND FIRST BANK CI</option>
                                <option value="BMS CI">BMS CI</option>
                                <option value="BANQUE POPULAIRE CI">BANQUE POPULAIRE CI</option>
                                <option value="ALIOS FINANCE">ALIOS FINANCE</option>
                                <option value="FIDELIS FINANCE">FIDELIS FINANCE</option>
                                <option value="MANSA BANK">MANSA BANK</option>
                                <option value="ORANGE BANK">ORANGE BANK</option>
                            </select>
                        </div>
                        <!-- <div class="invalid-feedback"></div> -->
                        @if($errors->has('choice_bank'))
                            <p class="text-red-500 text-sm">Choix de la banque obligatoire</p>
                        @endif
                    </div>

                    <div class="col-md-4">
                        <div class="control-group certification_id">
                            <label for="select-certification" class="my-2">
                                <h5>Liste des certifications</h5>
                            </label>
                            <select id="select-certification" multiple name="certification_id[]" class="demo-default">
                                <option value="">Liste des certifications </option>
                                @foreach ($certifications as $certification)
                                    <option value="{{ $certification->id  }}">{{ $certification->name }} </option>
                                @endforeach


                            </select>
                        </div>
                        <!-- <div class="invalid-feedback"></div> -->
                        @if($errors->has('choice_bank'))
                            <p class="text-red-500 text-sm">Choix de la certification obligatoire</p>
                        @endif
                    </div>



                    <div class="col-md-12 py-3"></div>

                    <div class="col-md-4">
                        <div class="control-group photo_commercial_register">
                            <label>
                                <h5>Registre de commerce</h5>
                            </label>
                            <input class="dropify" name="photo_commercial_register" class="photo_commercial_register"
                                data-max-file-size="2M" type="file" accept=".pdf, .png, .jpeg, .jpg">
                            <small>( Formats autorisés: 'PDF, PNG, JPEG') Taille Maximale : 2M</small>
                            <!-- <div class="invalid-feedback"></div> -->
                            @if($errors->has('photo_commercial_register'))
                                <p class="text-red-500 text-sm">Registre de cormmerce obligatoire</p>
                            @endif
                        </div>

                    </div>
                    <div class="col-md-4">
                        <div class="control-group photo_dfe">
                            <label>
                                <h5>DFE</h5>
                            </label>
                            <input class="dropify" name="photo_dfe" type="file" data-max-file-size="2M"
                                accept=".pdf, .png, .jpeg, .jpg">
                            <!-- <div class="invalid-feedback"></div> -->
                            <small>( Formats autorisés: 'PDF, PNG, JPEG') Taille Maximale : 2M</small>
                            @if($errors->has('photo_dfe'))
                                <p class="text-red-500 text-sm">DFE obligatoire</p>
                            @endif
                        </div>
                    </div>

                    <div class="col-md-4">
                        <label>
                            <h5> Fichier des producteurs</h5>
                        </label>
                        <input class="dropify" name="producers_file" class="producers_file" data-max-file-size="20M"
                            type="file" accept=".pdf, .xlsx, .xls, .csv, .xlsl">
                        <small>(Formats autorisés : xlsx, xlsl, xls, csv ) Taille maximale: 20M</small>
                        @if($errors->has('producers_file'))
                            <p class="text-red-500 text-sm">Fichier de producteurs obligatoire</p>
                        @endif
                    </div>


                    <div class="col col-md-12 my-4"></div>
                    <h2 class="mb-4">Président du conseil d'administration</h2>

                    <div class="col-md-4">
                        <label for="name_pca">
                            <h5>Nom</h5>
                        </label>
                        <input class="form-control name_pca" name="name_pca" placeholder="Nom "
                            value="{{ old('name_pca') }}">
                        <!-- <div class="invalid-feedback"></div> -->
                        @if($errors->has('name_pca'))
                            <p class="text-red-500 text-sm">Nom obligatoire</p>
                        @endif
                    </div>

                    <div class="col-md-4">
                        <label for="firstname_pca">
                            <h5>Prénoms</h5>
                        </label>
                        <input class="form-control firstname_pca" name="firstname_pca" placeholder="Prénoms "
                            value="{{ old('firstname_pca') }}">
                        <!-- <div class="invalid-feedback"></div> -->
                        @if($errors->has('firstname_pca'))
                            <p class="text-red-500 text-sm">Prénoms du PCA obligatoire</p>
                        @endif
                    </div>


                    <div class="col-md-4">
                        <label for="email_pca">
                            <h5>Adresse email</h5>
                        </label>
                        <input class="form-control email_pca" name="email_pca" id="email_pca"
                            placeholder="Adresse email " value="{{ old('email_pca') }}">
                        <!-- <div class="invalid-feedback"></div> -->
                        <p class="text-danger" id="errorEmailPcaContainer"></p>
                        @if($errors->has('email_pca'))
                            <p class="text-red-500 text-sm">Adresse email du PCA obligatoire</p>
                        @endif
                    </div>
                    <div class="col-md-4">
                        <label for="phone_pca">
                            <h5>Contact</h5>
                        </label>
                        <input class="form-control ci-phone phone_pca" name="phone_pca" placeholder="Contact"
                            value="{{ old('phone_pca') }}">
                        <!-- <div class="invalid-feedback"></div> -->
                        @if($errors->has('phone_pca'))
                            <p class="text-red-500 text-sm">Contact du PCA obligatoire</p>
                        @endif
                    </div>
                    <div class="col-md-4">
                        <label for="type_piece_pca">
                            <h5>Type de pièce</h5>
                        </label>
                        <select name="type_piece_pca" id="type_piece_pca"
                            class="select form-control type_piece_pca select2" data-placeholder="Type de pièce">
                            <option value=""></option>
                            <option value="CNI">CNI</option>
                            <option value="Autres">Autres</option>
                        </select>
                        <!-- <div class="invalid-feedback"></div> -->
                        @if($errors->has('type_piece_pca'))
                            <p class="text-red-500 text-sm">Type de pièce obligatoire</p>
                        @endif
                    </div>

                    <div class="col-md-12 py-2"></div>
                    <div class="col-md-4">
                        <div class="control-group picture_front_identity_document_pca">
                            <label id="input-front-identity-pca-label">
                                <h5>Pièce d'identité du PCA (Recto)</h5>
                            </label>
                            <input class="dropify" id="input-front-identity-pca"
                                name="picture_front_identity_document_pca" type="file" data-max-file-size="2M"
                                accept=".pdf, .png, .jpg, .jpeg">
                            <small>( Formats autorisés: 'PNG, JPEG') Taille Maximale : 2M</small>
                            <!-- <div class="invalid-feedback"></div> -->

                            @if($errors->has('picture_front_identity_document_pca'))
                                <p class="text-red-500 text-sm ">Pièce d'identité du manager (Recto) obligatoire</p>
                            @endif
                        </div>
                    </div>

                    <div class="col-md-4" class="pi-verso-pca">
                        <div class="control-group picture_back_identity_document_pca">
                            <label id="input-back-identity-pca-label">
                                <h5>Pièce d'identité du PCA (Verso)</h5>
                            </label>
                            <input class="dropify " id="input-back-identity-pca"
                                name="picture_back_identity_document_pca" type="file" data-max-file-size="2M"
                                accept=".pdf, .png, .jpg, .jpeg">
                            <small class="input-back-identity-pca-label">( Formats autorisés: 'PNG, JPEG') Taille
                                Maximale : 2M</small>
                            <!-- <div class="invalid-feedback"></div> -->
                            @if($errors->has('picture_back_identity_document_pca'))
                                <p class="text-red-500 text-sm">Pièce d'identité du gérant (Verso) obligatoire</p>
                            @endif
                        </div>
                    </div>


                    <div class="col col-md-12"></div>
                    <h2 class="py-4">Gérant</h2>
                    <div class="col-md-4">
                        <label for="managerfistname">
                            <h5>Nom</h5>
                        </label>
                        <input class="form-control managerfistname" value="{{ old('managerfistname') }}"
                            id="managername" name="managerfistname" placeholder="Nom">
                        <!-- <div class="invalid-feedback"></div> -->
                        @if($errors->has('managerfistname'))
                            <p class="text-red-500 text-sm">Nom du gérant obligatoire</p>
                        @endif
                    </div>
                    <div class="col-md-4">
                        <label for="managerlastname">
                            <h5>Prénoms</h5>
                        </label>
                        <input class="form-control managerlastname" value="{{ old('managerlastname') }}"
                            id="managerlastname" name="managerlastname" placeholder="Prénoms">
                        <!-- <div class="invalid-feedback"></div> -->
                        @if($errors->has('managerlastname'))
                            <p class="text-red-500 text-sm">Prénoms du gérant obligatoire</p>
                        @endif
                    </div>
                    <div class="col-md-4">
                        <label for="coopemail">
                            <h5>Adresse email</h5>
                        </label>
                        <input class="form-control email" value="{{ old('email') }}" id="coopemail" type="email"
                            placeholder="Adresse email" name="email">
                        <!-- <div class="invalid-feedback"></div> -->
                        <p class="text-danger" id="errorCoopEmailContainer"></p>
                        @if($errors->has('email'))

                            <p class="text-red-500 text-sm">Adresse email du Gérant obligatoire</p>
                        @endif
                    </div>
                    <div class="col-md-4">
                        <label for="phonecoop">
                            <h5>Contact</h5>
                        </label>
                        <input class="form-control ci-phone phone" name="phone" id="phonecoop"
                            value="{{ old('phone') }}" placeholder="Contact">
                        <!-- <div class="invalid-feedback"></div> -->
                        @if($errors->has('phone'))
                            <p class="text-red-500 text-sm">Contact de du Gérant obligatoire</p>
                        @endif
                    </div>
                    <div class="col-md-4">
                        <label for="type_piece_gerant">
                            <h5>Type de pièce</h5>
                        </label>
                        <select name="type_piece_gerant" id="type_piece_gerant"
                            class="select form-control type_piece_gerant select2" data-placeholder="Type de pièce">
                            <option value=""></option>
                            <option value="CNI">CNI</option>
                            <option value="Autres">Autres</option>
                        </select>
                        <!-- <div class="invalid-feedback"></div> -->
                        @if($errors->has('type_piece_gerant'))
                            <p class="text-red-500 text-sm">Type de pièce obligatoire</p>
                        @endif
                    </div>


                    <div class="col-md-12 py-2"></div>
                    <div class="col-md-4">
                        <div class="control-group portrait_photo_manager">
                            <label for="portrait_photo_manager">
                                <h5>Photo d'identité du gérant</h5>
                            </label>
                            <input class="dropify portrait_photo_manager" name="portrait_photo_manager" type="file"
                                data-max-file-size="2M" accept=".pdf, .png, .jpg, .jpeg">
                            <!-- <div class="invalid-feedback"></div> -->
                            <small>( Formats autorisés: 'PNG, JPEG') Taille Maximale : 2M</small>
                            @if($errors->has('portrait_photo_manager'))
                                <p class="text-red-500 text-sm">Photo d'identité du gérant obligatoire</p>
                            @endif
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="control-group picture_front_identity_document_manager">
                            <label id="input-front-identity-manager-label">
                                <h5>Pièce d'identité du gérant (Recto)</h5>
                            </label>
                            <input class="dropify" id="input-front-identity-manager"
                                name="picture_front_identity_document_manager" type="file" data-max-file-size="2M"
                                accept=".pdf, .png, .jpg, .jpeg">
                            <small>( Formats autorisés: 'PNG, JPEG') Taille Maximale : 2M</small>
                            <!-- <div class="invalid-feedback"></div> -->

                            @if($errors->has('picture_front_identity_document_manager'))
                                <p class="text-red-500 text-sm ">Pièce d'identité du manager (Recto) obligatoire</p>
                            @endif
                        </div>
                    </div>
                    <div class="col-md-4" class="pi-verso-manager">
                        <div class="control-group picture_back_identity_document_manager">
                            <label id="input-back-identity-manager-label">
                                <h5>Pièce d'identité du gérant (Verso)</h5>
                            </label>
                            <input class="dropify " id="input-back-identity-manager"
                                name="picture_back_identity_document_manager" type="file" data-max-file-size="2M"
                                accept=".pdf, .png, .jpg, .jpeg">
                            <small class="input-back-identity-manager-label">( Formats autorisés: 'PNG, JPEG') Taille
                                Maximale : 2M</small>
                            <!-- <div class="invalid-feedback"></div> -->
                            @if($errors->has('picture_back_identity_document_manager'))
                                <p class="text-red-500 text-sm">Pièce d'identité du gérant (Verso) obligatoire</p>
                            @endif
                        </div>
                    </div>
                </div>
                <h2 class="py-2">Point Focal</h2>
                <div class="col-md-12 py-3">
                    <input type="checkbox" id="manager_focal_point" name="managerAndFocalPoint">
                    <label for="manager_focal_point">En tant que gérant, êtes-vous également le point focal de la
                        coopérative?</label>
                </div>
                <div class="col-md-12"></div>
                <div class="row py-2" id="focal_point">

                    <div class="col-md-4">
                        <label for="deleguelastname">
                            <h5>Nom</h5>
                        </label>
                        <input class="form-control deleguelastname" name="deleguelastname" id="deleguelastname"
                            value="{{ old('deleguelastname') }}" placeholder="Nom">
                        <!-- <div class="invalid-feedback"></div> -->
                        @if($errors->has('deleguelastname'))
                            <p class="text-red-500 text-sm">Nom obligatoire</p>
                        @endif
                    </div>

                    <div class="col-md-4">
                        <label for="deleguefirstname">
                            <h5>Prénoms</h5>
                        </label>
                        <input class="form-control deleguefirstname" name="deleguefirstname" id="deleguefirstname"
                            value="{{ old('deleguefirstname') }}" placeholder="Prénoms">
                        <!-- <div class="invalid-feedback"></div> -->
                        @if($errors->has('deleguefirstname'))
                            <p class="text-red-500 text-sm">Prénoms obligatoire</p>
                        @endif
                    </div>

                    <div class="col-md-4">
                        <label for="delegueemail">
                            <h5>Adresse email</h5>
                        </label>
                        <input class="form-control delegueemail" name="delegueemail" id="delegueemail" type="email"
                            value="{{ old('delegueemail') }}" placeholder="Adresse email">
                        <!-- <div class="invalid-feedback"></div> -->
                        <p class="text-danger" id="errorDelegueContainer"></p>
                        @if($errors->has('delegueemail'))
                            <p class="text-red-500 text-sm">Adresse email obligatoire</p>
                        @endif
                    </div>

                    <div class="col-md-4">
                        <label for="deleguecontact">
                            <h5>Contact</h5>
                        </label>
                        <input class="form-control ci-phone deleguecontact" name="deleguecontact" id="deleguecontact"
                            value="{{ old('deleguecontact') }}" placeholder="Contact">
                        <!-- <div class="invalid-feedback"></div> -->
                        @if($errors->has('deleguecontact'))
                            <p class="text-red-500 text-sm">Contact obligatoire</p>
                        @endif
                    </div>

                    <div class="col-md-4">
                        <label for="type_piece">
                            <h5>Type de pièce</h5>
                        </label>
                        <select name="type_piece" id="type_piece_delegue" class="select form-control type_piece select2"
                            data-placeholder="Type de pièce">
                            <option value=""></option>
                            <option value="CNI">CNI</option>
                            <option value="Autres">Autres</option>

                        </select>
                        <!-- <div class="invalid-feedback"></div> -->
                        @if($errors->has('type_piece_delegue'))
                            <p class="text-red-500 text-sm">type de piece obligatoire</p>
                        @endif
                    </div>

                    <div class="col-md-12"></div>

                    <div class="col-md-4">
                        <label for="input-front-identity-delegue" id="input-front-identity-delegue-label">
                            <h5>Pièce d'identité du point focal (Recto)</h5>
                        </label>
                        <input class="dropify picture_front_identity_document_focal_point"
                            id="input-front-identity-delegue" name="picture_front_identity_document_focal_point"
                            type="file" data-max-file-size="2M">
                        <!-- <div class="invalid-feedback"></div>     -->
                        @if($errors->has('picture_front_identity_document_focal_point'))
                            <p class="text-red-500 text-sm">Pièce d'identité recto du point focal obligatoire</p>
                        @endif
                        <small class="input-front-identity-delegue-label">( Formats autorisés: 'PNG, JPEG') Taille
                            Maximale : 2M</small>
                    </div>

                    <div class="col-md-4">
                        <label for="input-back-identity-delegue" id="input-back-identity-delegue-label">
                            <h5>Pièce d'identité du point focal (Verso)</h5>
                        </label>
                        <input class="dropify picture_back_identity_document_focal_point"
                            id="input-back-identity-delegue" name="picture_back_identity_document_focal_point"
                            type="file" data-max-file-size="2M">
                        <!-- <div class="invalid-feedback"></div> -->
                        @if($errors->has('picture_back_identity_document_focal_point'))
                            <p class="text-red-500 text-sm">Pièce d'identité verso du point focal obligatoire</p>
                        @endif
                        <small class="input-back-identity-delegue-label">( Formats autorisés: 'PNG, JPEG') Taille
                            Maximale : 2M</small>
                    </div>
                    <div class="col-md-12"></div>



                </div>
                <div class="col-md-6 my-3">

                    <label class="mb-3">ReCaptcha</label>
                    <div class="g-recaptcha mb-2" data-sitekey="6LciKSolAAAAAFQSXxkD2aYgqIPtSyxDWAv6yW5W"></div>
                    <!-- <div class="g-recaptcha mb-2" data-sitekey="{{ env('RECAPTCHAV3_SITEKEY') }}"></div> -->
                    @if(Session::has('g-recaptcha-response'))
                        <p class="text-red-500 text-sm help-block">Vous n'avez pas cochez le captcha</p>
                    @endif

                </div>
                <div class="col-md-6 text-center offset-md-3 py-5">

                    <button id="valider" type="button" class="btn btn-primary btn-block">
                        <span id="loader" class="loader  text-center" style="display:none;"></span>
                        <b id="btn-text" class="">Valider l'enregistrement</b>
                    </button>

                </div>
            </div>
        </form>

    </div>
    <script src="{{ asset('js/app.js') }}"></script>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/Dropify/0.2.2/js/dropify.js"
        integrity="sha512-hJsxoiLoVRkwHNvA5alz/GVA+eWtVxdQ48iy4sFRQLpDrBPn6BFZeUcW4R4kU+Rj2ljM9wHwekwVtsb0RY/46Q=="
        crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery.inputmask/5.0.7/jquery.inputmask.min.js"
        integrity="sha512-jTgBq4+dMYh73dquskmUFEgMY5mptcbqSw2rmhOZZSJjZbD2wMt0H5nhqWtleVkyBEjmzid5nyERPSNBafG4GQ=="
        crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <script src="https://www.google.com/recaptcha/api.js"></script>

    <script>
        function onSubmit(token) {
            document.getElementById("demo-form").submit();
        }
    </script>
    <script>
        $(document).ready(() => {


            $('.select2').select2({
                sorter: data => data.sort((a, b) => a.text.localeCompare(b.text)),
            });
            $('.bank-multiple').select2({
                maximumSelectionLength: 3
            });

            $(".ci-phone").inputmask("99 99 99 99 99", { placeholder: "" });
            Inputmask().mask(".birth");

            $(".ci-number").inputmask("99", { placeholder: "" });
            Inputmask().mask(".birth");

            $('.dropify').dropify({
                messages: {
                    default: 'Glissez-déposez un fichier ici ou cliquez',
                    replace: 'Glissez-déposez un fichier ou cliquez pour remplacer',
                    remove: 'Supprimer',
                    error: 'Désolé, le fichier trop volumineux'
                }
            });

            var fileFrontManager = '';
            var fileBackManager = '';

            $('#input-front-identity-manager').on('change', function () {
                fileFrontManager = $(this).dropify('getFile');

            });

            $('#input-back-identity-manager').on('change', function () {
                fileBackManager = $(this).dropify('getFile');
            });



            $("#manager_focal_point").click(function () {


                if ($(this).prop('checked')) {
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

                $(this, '#coopcity').on('change', function () {


                    if ($('#manager_focal_point').prop('checked') && $('#coopcity').val() != null) {
                        var valeur = $('#coopcity').val();
                        if ($('select option[value="' + valeur + '"]').length > 0) {
                            $('select').val(valeur).trigger('change');
                        }
                    }

                });

                if (!$(this).prop('checked')) {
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

            $('#delegation_id').on('change', function (e) {

                $.ajaxSetup({
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    }
                });

                var delegation_id = $(this).val();
                var _url = "{{ route('backend.auth.ajax_departement') }}";

                $.ajax({
                    url: _url,
                    type: "POST",
                    data: {
                        "_token": "{{ csrf_token() }}",
                        "delegation_id": delegation_id
                    },
                    success: function (data) {
                        $('#departement_id').empty();
                        $('#departement_id').append('<option value="">Choisissez un departement</option>');
                        $.each(data, function (index, departement) {
                            $('#departement_id').append('<option value="' + departement.id + '">' + departement.name + '</option>');
                        })
                    }
                })
            });

            $("#valider").click(function () {

                $("#valider").prop("disabled", true);
                $("#btn-text").text("Chargement en cours...");
                $("#btn-text").show();
                $("#loader").show(); // Afficher le loader

                var formCoop = $('#formCoop');

                var formData = new FormData(formCoop[0]);//creer un objet FormData pour contenir les données du formulaire
                formData._token = "{{ csrf_token() }}";

                //envoie des données du formulaire
                $.ajax({
                    url: "{{ route('backend.auth.sign-up') }}",// Remplacez ceci par l'URL de votre action Laravel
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
                                window.location.reload();
                            }
                        });
                    },

                    error: function (xhr, status, error) {
                        $("#valider").prop("disabled", false);
                        $("#btn-text").text("Valider votre enregistrement");
                        $("#loader").hide(); // Afficher le loader
                        var err = JSON.parse(xhr.responseText);
                        var errorMessage = err.message;
                        var errors = err.errors;

                        var message = "";
                        $.each(errors, function (index, value) {
                            message += value[0] + "<br>";
                            var errorDiv = $('#error' + index);
                            if (errorDiv.length > 0) {
                                errorDiv.text(value[0]);
                            } else {
                                $('[name="' + index + '"]').addClass('is-invalid');
                                $('[name="' + index + '"]').after('<div class="text-danger my-4" id="error' + index + '">' + value[0] + '</div>');
                            }
                            window.scrollTo(0, 0); // Faites défiler la page vers le haut
                        });

                        Swal.fire(
                            'Erreur',
                            message,
                            'error'
                        );


                    }


                });
            });

            $('#type_piece_pca').change(function () {
                if ($(this).val() === 'Autres') {
                    $('#input-back-identity-pca-label').parent().hide();
                    $('#input-back-identity-pca').parent().hide();
                } else {
                    $('#input-back-identity-pca-label').parent().show()
                    $('#input-back-identity-pca').parent().show()
                }
            });

            $('#type_piece_gerant').change(function () {
                if ($(this).val() === 'Autres') {
                    $('#input-back-identity-manager-label').parent().hide();
                    $('#input-back-identity-manager').parent().hide();
                } else {
                    $('#input-back-identity-manager-label').parent().show()
                    $('#input-back-identity-manager').parent().show()
                }
            });

            $('#type_piece_delegue').change(function () {
                if ($(this).val() === 'Autres') {
                    $('#input-back-identity-delegue-label').parent().hide();
                    $('#input-back-identity-delegue').parent().hide();
                } else {
                    $('#input-back-identity-delegue-label').parent().show();
                    $('#input-back-identity-delegue').parent().show();
                }
            });
        });

        var inputSectionNumber = $('#sections_number');

        // Ajoutez un gestionnaire d'événements pour l'événement "keypress"
        inputSectionNumber.on('keypress', function (event) {
            var charCode = (event.which) ? event.which : event.keyCode;
            // Vérifiez si le caractère saisi est un chiffre (0-9)
            if (charCode < 48 || charCode > 57) {
                event.preventDefault(); // Empêche la saisie du caractère
            }
        });



        // Fonction pour ajouter des séparateurs de milliers
        function numberWithCommas(value) {
            return value.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
        }

        var inputProducersNumber = $('#producers_number');

        // // Ajoutez un gestionnaire d'événements pour l'événement "keypress"
        // inputProducersNumber.on('keypress', function(event) {
        //     var charCode = (event.which) ? event.which : event.keyCode;
        //     // Vérifiez si le caractère saisi est un chiffre (0-9)
        //     if (charCode < 48 || charCode > 57) {
        //     event.preventDefault(); // Empêche la saisie du caractère
        //     }
        // });

        inputProducersNumber.on('input', function () {
            // Supprimez tous les caractères non numériques
            var numericValue = $(this).val().replace(/\D/g, '');

            // Formatez avec le séparateur de milliers
            var formattedValue = numberWithCommas(numericValue);

            // Mettez à jour la valeur du champ
            $(this).val(formattedValue);
        });

        var inputDelegueNumber = $('#delegue_number');

        // // Ajoutez un gestionnaire d'événements pour l'événement "keypress"
        // inputDelegueNumber.on('keypress', function(event) {
        //     var charCode = (event.which) ? event.which : event.keyCode;
        //     // Vérifiez si le caractère saisi est un chiffre (0-9)
        //     if (charCode < 48 || charCode > 57) {
        //     event.preventDefault(); // Empêche la saisie du caractère
        //     }
        // });

        inputDelegueNumber.on('input', function () {
            // Supprimez tous les caractères non numériques
            var numericValue = $(this).val().replace(/\D/g, '');

            // Formatez avec le séparateur de milliers
            var formattedValue = numberWithCommas(numericValue);

            // Mettez à jour la valeur du champ
            $(this).val(formattedValue);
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


        $('#delegueemail').on('input', function () {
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

        var eventHandler = function (name) {
            return function () {
                $('#log').append('<div><span class="name">' + name + '</span></div>');
            };
        };
        var $select = $('#select-state').selectize({
            create: true,
            onChange: eventHandler('onChange'),
            onItemAdd: eventHandler('onItemAdd'),
            onItemRemove: eventHandler('onItemRemove'),
            onOptionAdd: eventHandler('onOptionAdd'),
            onOptionRemove: eventHandler('onOptionRemove'),
            onDropdownOpen: eventHandler('onDropdownOpen'),
            onDropdownClose: eventHandler('onDropdownClose'),
            onFocus: eventHandler('onFocus'),
            onBlur: eventHandler('onBlur'),
            onInitialize: eventHandler('onInitialize'),
        });

        $('#select-bank').selectize({ maxItems: 3 });
        $('#select-certification').selectize();

        const dataSearch = @json(session()->get('csvData'), JSON_PRETTY_PRINT);
        console.log(dataSearch);

        $("#matriculeInput").on("input", function () {
            const matriculeValue = $(this).val();
            const matchingObject = dataSearch.find(obj => obj.matricule === matriculeValue);

            if (matchingObject) {
                $("#sigleInput").val(matchingObject.sigle);
                $("#denominationInput").val(matchingObject.denomination);


            } else {
                $("#sigleInput").val("");
                $("#denominationInput").val("");


            }
        });
    </script>
</body>

</html>
-