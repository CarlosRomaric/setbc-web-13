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
    <link href="{{ asset('assets/css/formCoop.css') }}" rel="stylesheet">

</head>

<body>
    <div class="container">
        <img src="{{ asset('assets/images/banner-hm-3.png') }}" alt="banner"" style=" transform: scaleX(1.5);
            width:20%;">
        <div class="mt-3">
            <h4 class="text-blue">Formulaire d'enregistrement au Système National de Traçabilité Bord-Champ :
                {{$myRequest['matricule']}}</h4>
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
                                        class="mr-3 text-danger">*</i> :</label>
                                <div class="input-with-image col-md-6 name_pca">
                                    <input type="text" name="name_pca" id="name_pca" value="{{ old('name_pca') }}"
                                        class="input-custom form-control">
                                    <img src="{{ asset('assets/images/pencil.png') }}" alt="banner" class="image-icon"
                                        alt="Icône">
                                </div>
                            </div>

                            <div class="my-3 form-group row">
                                <label for="firstname_pca" class="py-2 text-right text-blue col-md-6 text-end">Prénoms
                                    <i class="mr-3 text-danger">*</i> :</label>
                                <div class="input-with-image col-md-6 firstname_pca">
                                    <input type="text" name="firstname_pca" id="firstname_pca"
                                        value="{{ old('firstname_pca') }}" class="input-custom form-control">
                                    <img src="{{ asset('assets/images/pencil.png') }}" alt="banner" class="image-icon"
                                        alt="Icône">

                                </div>
                            </div>

                            <div class="my-3 form-group row">
                                <label for="email_pca" class="pt-2 text-right text-blue col-md-6 text-end ">Email Personnelle <i
                                        class="mr-3 text-danger">*</i> :</label>
                                <div class="input-with-image col-md-6 email_pca">
                                    <input type="text" name="email_pca" id="email_pca" value="{{ old('email_pca') }}"
                                        class="input-custom form-control">
                                    <img src="{{ asset('assets/images/pencil.png') }}" alt="banner" class="image-icon"
                                        alt="Icône">
                                </div>

                            </div>

                            <div class="my-3 form-group row">
                                <label for="phone_pca" class="py-2 text-right text-blue col-md-6 text-end">Contact <i
                                        class="mr-3 text-danger">*</i> : </label>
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
                                    pièce <i class="mr-3 text-danger">*</i> : </label>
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
                                        class="mr-3 text-danger">*</i> : </label>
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
                                    class="py-2 text-right text-blue col-md-6 text-end">Pièce (verso) <i class="mr-3 text-danger" id="pca-verso-required-star">*</i> : </label>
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
                                        class="mr-3 text-danger">*</i> :</label>
                                <div class="input-with-image col-md-6 managerlastname">
                                    <input type="text" name="managerlastname" value="{{ old('managerlastname') }}"
                                        id="managerlastname" class="input-custom form-control" maxlength="70">
                                    <img src="{{ asset('assets/images/pencil.png') }}" alt="banner" class="image-icon"
                                        alt="Icône">
                                </div>
                            </div>

                            <div class="my-3 form-group row">
                                <label for="" class="py-2 text-right text-blue col-md-6 text-end">Prénoms <i
                                        class="mr-3 text-danger">*</i> :</label>
                                <div class="input-with-image col-md-6 managerfistname">
                                    <input type="text" name="managerfistname" id="managerfistname"
                                        value="{{ old('managerfistname') }}" class="input-custom form-control"
                                        maxlength="30">
                                    <img src="{{ asset('assets/images/pencil.png') }}" alt="banner" class="image-icon"
                                        alt="Icône">
                                </div>
                            </div>

                            <div class="my-3 form-group row">
                                <label for="coopemail" class="py-2 text-right text-blue col-md-6 text-end">Email Cooéprative<i
                                        class="mr-3 text-danger">*</i> :</label>
                                <div class="input-with-image col-md-6 email">
                                    <input type="text" name="email" id="coopemail" class="input-custom form-control">
                                    <img src="{{ asset('assets/images/pencil.png') }}" alt="banner" class="image-icon"
                                        alt="Icône">

                                </div>
                                <p class="text-danger pl-54" id="errorCoopEmailContainer"></p>
                            </div>

                            <div class="my-3 form-group row">
                                <label for="phonecoop" class="py-2 text-right text-blue col-md-6 text-end">Contact <i
                                        class="mr-3 text-danger">*</i> :</label>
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
                                        class="mr-3 text-danger">*</i> :</label>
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
                                    de pièce <i class="mr-3 text-danger">*</i> : </label>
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
                                        class="mr-3 text-danger">*</i> :</label>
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
                                    class="py-2 text-right text-blue col-md-6 text-end">Pièce (verso) <i class="mr-3 text-danger" id="manager-verso-required-star">*</i> :</label>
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
                        {{--
                        <div class="my-5 row">
                            <div class="col col-md-2">
                                <label class="inline-block ">Point focal</label>
                            </div>
                            <div class="col-md-10">
                                <hr class="text-green">
                            </div>
                        </div>

                        <div class="py-3 col-md-12">
                            <input type="checkbox" id="manager_focal_point" name="managerAndFocalPoint">
                            <label for="manager_focal_point" class="text-gray">En tant que gérant, êtes-vous également
                                le point focal de la coopérative?</label>
                        </div>

                        <div id="focal_point" class="row">

                            <div class="col col-md-6">

                                <div class="my-3 form-group row deleguelastname">
                                    <label for="deleguelastname" class="py-2 text-right text-blue col-md-6 text-end">Nom
                                        <i class="mr-3 text-danger">*</i> :</label>
                                    <div class="input-with-image col-md-6">
                                        <input type="text" name="deleguelastname" id="deleguelastname"
                                            value="{{ old('deleguelastname') }}" class="input-custom form-control"
                                            maxlength="50">
                                        <img src="{{ asset('assets/images/pencil.png') }}" alt="banner"
                                            class="image-icon" alt="Icône">
                                    </div>
                                </div>

                                <div class="my-3 form-group row deleguefirstname">
                                    <label for="deleguefirstname"
                                        class="py-2 text-right text-blue col-md-6 text-end">Prénoms <i
                                            class="mr-3 text-danger">*</i> :</label>
                                    <div class="input-with-image col-md-6">
                                        <input type="text" name="deleguefirstname" value="{{ old('deleguefirstname') }}"
                                            class="input-custom form-control">
                                        <img src="{{ asset('assets/images/pencil.png') }}" alt="banner"
                                            class="image-icon" alt="Icône">
                                    </div>
                                </div>

                                <div class="my-3 form-group row delegueemail">
                                    <label for="delegueemail" class="py-2 text-right text-blue col-md-6 text-end">Email
                                        <i class="mr-3 text-danger">*</i> :</label>
                                    <div class="input-with-image col-md-6">
                                        <input type="text" name="delegueemail" id="delegueemail"
                                            value="{{ old('delegueemail') }}" class="input-custom form-control">
                                        <img src="{{ asset('assets/images/pencil.png') }}" alt="banner"
                                            class="image-icon" alt="Icône">
                                    </div>
                                    <p class="text-danger pl-54" id="errorDelegueContainer"></p>
                                </div>

                                <div class="my-3 form-group row deleguecontact">
                                    <label for="deleguecontact"
                                        class="py-2 text-right text-blue col-md-6 text-end">Contact <i
                                            class="mr-3 text-danger">*</i> :</label>
                                    <div class="input-with-image col-md-6">
                                        <input type="text" name="deleguecontact" value="{{ old('deleguecontact') }}"
                                            class="ci-phone input-custom form-control">
                                        <img src="{{ asset('assets/images/pencil.png') }}" alt="banner"
                                            class="image-icon-phone" alt="Icône">
                                        <small class="text-gray">Si vous détenez une carte de producteur, veuillez
                                            renseigner un contact différent de celui fourni au retrait de la
                                            carte</small>
                                    </div>
                                </div>

                            </div>

                            <div class="col col-md-6">

                                <div class="my-3 form-group row">
                                    <label for="type_piece_delegue"
                                        class="py-2 text-right text-blue col-md-6 text-end">Type de pièce <i
                                            class="mr-3 text-danger">*</i> : </label>
                                    <div class="input-with-image col-md-6 type_piece_gerant">
                                        <select id="type_piece_delegue" name="type_piece_delegue"
                                            class="select2 input-custom form-control">
                                            <option value=""></option>
                                            <option value="CNI">(CNI) Carte National d'Identité </option>
                                            <option value="passeport">Passeport</option>
                                            <option value="PCI">(PCI) Permis de conduire B</option>
                                            <option value="CCC">(CCC) Carte consulaire </option>
                                            <option value="CR">(CR) Carte de résident </option>
                                            <option value="ADI">Attestation d'Identité </option>
                                            <option value="PID-CEDEAO">Pièce d’identité d’un pays de la CEDEAO </option>
                                        </select>
                                        <img src="{{ asset('assets/images/icon-select.png') }}" alt="banner"
                                            class="image-icon" alt="Icône">
                                    </div>
                                </div>

                                <div class="my-3 form-group picture_front_identity_document_focal_point row"
                                    id="input-front-identity-delegue">
                                    <label for="" class="py-2 text-right text-blue col-md-6 text-end">Pièce d'identité
                                        (recto) <i class="mr-3 text-danger">*</i> : </label>
                                    <div class="col-md-6 ">
                                        <div class="input-group">
                                            <input type="text" class="input-custom form-control"
                                                placeholder="Choisir un fichier" readonly>
                                            <input type="file" name="picture_front_identity_document_focal_point"
                                                id="picture_front_identity_document_focal_point"
                                                class="hidden-file-input" onchange="updateFilename(this)"
                                                data-max-file-size="2M">
                                            <label for="picture_front_identity_document_focal_point"
                                                class="text-white border-0 input-group-text bg-gray file-input-button"
                                                id="basic-addon2">Parcourir</label>
                                        </div>
                                        <small class="text-gray">Fichiers autorisés png,jpeg (Taille maximale
                                            2Mo)</small>
                                    </div>
                                </div>

                                <div class="my-3 form-group picture_back_identity_document_focal_point row"
                                    id="input-back-identity-delegue">
                                    <label for="" class="py-2 text-right text-blue col-md-6 text-end">Pièce d'identité
                                        (verso) : </label>
                                    <div class="col-md-6 ">
                                        <div class="input-group">
                                            <input type="text" class="input-custom form-control"
                                                placeholder="Choisir un fichier" readonly>
                                            <input type="file" name="picture_back_identity_document_focal_point"
                                                id="picture_back_identity_document_focal_point"
                                                class="hidden-file-input" onchange="updateFilename(this)"
                                                data-max-file-size="2M">
                                            <label for="picture_back_identity_document_focal_point"
                                                class="text-white border-0 input-group-text bg-gray file-input-button"
                                                id="basic-addon2">Parcourir</label>
                                        </div>
                                        <small class="text-gray">Fichiers autorisés png,jpeg (Taille maximale
                                            2Mo)</small>
                                    </div>
                                </div>

                            </div>

                        </div>



                        <div class="my-3 col-md-6 row">
                            <div class="col-md-6"></div>
                            <div class="col-md-6">
                                <small class="my-3 text-gray fs">Veuillez cocher la case ci-dessous pour
                                    continuer.</small>
                                <div class="mb-2 g-recaptcha" data-sitekey="6LciKSolAAAAAFQSXxkD2aYgqIPtSyxDWAv6yW5W">
                                </div>
                                @if(Session::has('g-recaptcha-response'))
                                <p class="text-sm text-red-500 help-block">Vous n'avez pas cochez le captcha</p>
                                @endif
                            </div>
                        </div>
                        --}}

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
            $(errorClass).next('.text-danger').remove();
            
            // Supprimer message d'erreur générique
            $(errorClass).find('.text-danger').remove();
            
            // Réactiver le bouton de soumission s'il était désactivé
            $("#valider").prop("disabled", false);
        });

        // Spécifique pour les champs de téléphone
        $("#phonecoop, #phone_pca").on('input', function() {
            let errorContainer = $(this).closest('.form-group').find('.text-danger');
            if (errorContainer.length > 0) {
                errorContainer.remove();
            }
        });

        // Spécifique pour les champs email
        $("#coopemail, #email_pca, #delegueemail").on('input', function() {
            let errorContainer = $(this).closest('.form-group').find('.text-danger');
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

        // $('#input-front-identity-manager').on('change', function(){
        //     fileFrontManager = $(this).dropify('getFile');

        // });

        // $('#input-back-identity-manager').on('change', function(){
        //     fileBackManager = $(this).dropify('getFile');
        // });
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


        //$("#manager_focal_point").click(function(){


        if ($("#manager_focal_point").prop('checked')) {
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

        if (!$("#manager_focal_point").prop('checked')) {
            // $('#deleguefirstname').val('').prop('disabled', false);
            // $('#deleguelastname').val('').prop('disabled', false);
            // $('#deleguecontact').val('').prop('disabled', false);
            // $('#delegueemail').val('').prop('disabled', false);
            // $('#deleguecity').val('').prop('disabled', false);

            // $('#input-front-identity-delegue').parent().show();
            // $('#input-back-identity-delegue').parent().show();
            $('#focal_point').show();
        }
        //});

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
        // function resetRecaptcha() {
        //         grecaptcha.reset();
        // }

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
            $('.text-danger').text("");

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
                            //window.location.reload();
                            //window.location = "{{ route('backend.auth.showLoginForm') }}"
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

                        /*
                        if (xhr.status === 400 && err.status === "error") {
                            Swal.fire({
                                icon: 'warning',
                                title: 'Les données ont expirés',
                                text: err.message,
                                allowOutsideClick: false,
                                allowEscapeKey: false,
                                confirmButtonText: 'Reprendre la procédure',

                            }).then((result) => {
                                if (result.isConfirmed) {
                                    window.location.href = err.redirect_url;
                                }
                            });
                            return; // Arrêter ici
                        }
                        */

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
                        $('.text-danger').not('.help-block').text('');
                        $('.text-danger').not('.help-block').each(function() {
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

            resetRecaptcha();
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

        $('#type_piece_delegue').change(function () {
            if ($(this).val() === 'passeport') {
                $('#input-back-identity-delegue-label').hide();
                $('#input-back-identity-delegue').hide();
            } else {
                $('#input-back-identity-delegue-label').show();
                $('#input-back-identity-delegue').show();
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

    function updateFilename(input) {
        var filename = input.value.split("\\").pop(); // Récupère uniquement le nom du fichier
        var textInput = input.parentNode.querySelector(".input-custom");
        textInput.value = filename;
    }
</script>
</body>

</html>
