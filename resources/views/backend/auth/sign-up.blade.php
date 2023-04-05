<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name') }} - Enregistrement Coopérative</title>
    <link rel="shortcut icon" type="image/png" href="{{ asset('assets/images/favicon.png') }}" />
    <!-- Fonts -->
    <link href="https://fonts.googleapis.com/css?family=Nunito:200,600" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/Dropify/0.2.2/css/dropify.css" integrity="sha512-In/+MILhf6UMDJU4ZhDL0R0fEpsp4D3Le23m6+ujDWXwl3whwpucJG1PEmI3B07nyJx+875ccs+yX2CqQJUxUw==" crossorigin="anonymous" referrerpolicy="no-referrer" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.3.0/css/all.min.css" integrity="sha512-SzlrxWUlpfuzQ+pcUCosxcglQRNAq/DZjVsC0lE40xsADsfeQoEypE+enwcOiGjk/bSuGGKHEyjSoQ1zVisanQ==" crossorigin="anonymous" referrerpolicy="no-referrer" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" integrity="sha384-1BmE4kWBq78iYhFldvKuhfTAU6auU8tT94WrHftjDbrCEXSU1oBoqyl2QvZ6jIW3" crossorigin="anonymous">

    <link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/selectize.js/0.15.2/css/selectize.default.min.css"
    integrity="sha512-pTaEn+6gF1IeWv3W1+7X7eM60TFu/agjgoHmYhAfLEU8Phuf6JKiiE8YmsNC0aCgQv4192s4Vai8YZ6VNM6vyQ=="
    crossorigin="anonymous"
    referrerpolicy="no-referrer"
    />

   

    <script src="https://code.jquery.com/jquery-3.6.3.js" integrity="sha256-nQLuAZGRRcILA+6dMBOvcRh5Pe310sBpanc6+QBmyVM=" crossorigin="anonymous"></script>
    <script src="https://www.google.com/recaptcha/api.js" async defer></script>
    <!-- <link href="{{ asset('assets/select-multiple/css/mobiscroll.jquery.min.css') }}" rel="stylesheet" />
    <script src="{{ asset('assets/select-multiple/js/mobiscroll.jquery.min.js') }}"></script> -->
    <script
    src="https://cdnjs.cloudflare.com/ajax/libs/selectize.js/0.15.2/js/selectize.min.js"
    integrity="sha512-IOebNkvA/HZjMM7MxL0NYeLYEalloZ8ckak+NDtOViP7oiYzG5vn6WVXyrJDiJPhl4yRdmNAG49iuLmhkUdVsQ=="
    crossorigin="anonymous"
    referrerpolicy="no-referrer"
    ></script>

    
</head>
<style>
	.green{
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
	.form-control{
        margin-bottom: 24px;
    	box-shadow: 0px 0px 6px #00000029;
    	height: 57px;
    	border-bottom: 3px solid #778801;
        font-size:20px;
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
        margin-top:0px;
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

	.btn-primary{
    	background: #768801;
    	width: 100%;
    	font-size: 20px;
    	height: 54px;
	    margin: auto;
        border: none;
	}

	.btn-primary:hover{
    	background: #454f07;
    	width: 100%;
    	font-size: 20px;
    	height: 54px;
	    margin: auto;
	}
    .btn-primary:disabled{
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
    .text-red-500{
        color:red;
    }



    .selectize-input, .selectize-input input {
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
        text-shadow: 0 1px 0 rgba(0,51,83,.3);
        border-radius: 3px;
        background-color: #778801;
        border: 1px solid #778801;
        background-image: linear-gradient(to bottom,#778801,#97a533);
        background-repeat: repeat-x;
        box-shadow: 0 1px 0 rgba(0,0,0,.2),inset 0 1px rgba(255,255,255,.03)
    }

    .selectize-control.multi .selectize-input [data-value].active {
        background-color: #778801;
        border: 1px solid #778801;
        background-image: linear-gradient(to bottom,#778801,#97a533);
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
        <div class="col-md-6 offset-md-3" >
			<img src="{{ asset('assets/images/banner-hm-2.png') }}" style="width:100%" >
        </div>
    </div>
    
    <form action="{{ route('backend.auth.sign-up') }}" id="form-coop" method="post" enctype="multipart/form-data">
        @csrf
        <div class="container" >
            <h1 class="text-center py-2"><u>Formulaire d'enregistrement de coopérative</u></h1>
            @if(session()->has('message') && session()->get('status'))
                <div class="{{ session()->get('status') === 'error' ? 'alert-danger' : 'alert-success' }} alert" role="alert" >
                    <span class="block sm:inline">{!! session()->get('message') !!}</span>
                </div>
            @endif
            <h2 class="py-2">Coopérative</h2>
           
            <div class="row py-4">
                <div class="col-md-4" >
                    <input required name="matricule" class="form-control" name="Matricule" value="{{ old('matricule') }}" placeholder="Matricule de la coopérative">
                    @if($errors->has('matricule'))
                        <p class="text-red-500 text-sm">Matricule obligatoire</p>
                    @endif
                </div>
                <div class="col-md-4" >
                    <input required class="form-control" name="name" value="{{ old('name') }}" placeholder="Nom commercial de la coopérative">
                    @if($errors->has('name'))
                        <p class="text-red-500 text-sm">Nom commerciale de la coopérative  obligatoire</p>
                    @endif
                </div>
                <div class="col-md-4" >
                    <input required class="form-control" name="sigle" value="{{ old('sigle') }}" placeholder="Sigle">
                    @if($errors->has('sigle'))
                        <p class="text-red-500 text-sm">Sigle obligatoire</p>
                    @endif
                </div>
                <div class="col-md-4" >
                    <select required name="delegation_id" class="select2 form-control" id="delegation_id"   data-placeholder="Délegation">
                        <option value=""></option>
                        @foreach($delegations as $data)
                            <option value="{{$data->identifier}}" {{ old('delegation_id')==$data->id ? 'selected' : '' }}>{{$data->delegation_name}}</option>
                        @endforeach
                    </select>
                    @if($errors->has('delegation_id'))
                        <p class="text-red-500 text-sm">Délegation obligatoire</p>
                    @endif
                </div>
                <div class="col-md-4" >
                    <select required name="departement" class="select2 form-control" id="departement_id" data-placeholder="Département">
                        <option value=""></option>
                        <!-- @foreach($departements as $data)
                            <option {{ old('departement')==$data->name ? 'selected' : '' }} >{{$data->name}}</option>
                        @endforeach -->
                    </select>
                    @if($errors->has('departement'))
                    <p class="text-red-500 text-sm">Departement obligatoire</p>
                    @endif
                </div>
                <div class="col-md-4" >
                    <input required class="form-control" name="address" placeholder="Adresse Postale" value="{{ old('address') }}">
                    @if($errors->has('address'))
                    <p class="text-red-500 text-sm">Adresse Postale obligatoire</p>
                    @endif
                </div>
               
                <div class="col-md-4" >
                    <input  value="{{ old('managerfistname') }}"  required class="form-control" name="managerfistname" value="{{ old('matricule') }}" placeholder="Nom du manager">
                    @if($errors->has('managerfistname'))
                    <p class="text-red-500 text-sm">Nom du manager obligatoire</p>
                    @endif
                </div>
                <div class="col-md-4" >
                    <input required class="form-control" value="{{ old('managerlastname') }}" name="managerlastname"  placeholder="Prénoms du manager">
                    @if($errors->has('managerlastname'))
                    <p class="text-red-500 text-sm">Prénoms du manager obligatoire</p>
                    @endif
                </div>
                <div class="col-md-4" >
                    <input required name="email" class="form-control" type="email" placeholder="Adresse email" value="{{ old('email') }}">
                    @if($errors->has('email'))
                    <p class="text-red-500 text-sm">Adresse email obligatoire</p>
                    @endif
                </div>
                <div class="col-md-4" >
                    <input required class="form-control ci-phone" name="phone" value="{{ old('phone') }}"  placeholder="Contact de la coopérative">
                    @if($errors->has('phone'))
                    <p class="text-red-500 text-sm">Contact de la coopérative obligatoire</p>
                    @endif
                </div>
                
                <div class="col-md-4" >
                    <select required name="area" class="select2 form-control" data-placeholder="Zone géographique" >
                        <option value=""></option>
                        @foreach($area as $data)
                            <option {{ old('area')==$data ? 'selected' : '' }} value="{{$data}}">{{str_replace('_',' ',$data)}}</option>
                        @endforeach
                    </select>
                    @if($errors->has('area'))
                    <p class="text-red-500 text-sm">Zone géographique obligatoire</p>
                    @endif
                </div>
                <div class="col-md-4" >
                    <select required name="city" class="select form-control select2" data-placeholder="Ville">
                        <option value=""></option>
                        @foreach($cities as $data)
                            <option {{ old('city')==$data->city ? 'selected' : '' }}  value="{{$data->city}}">{{$data->city}}</option>
                        @endforeach
                    </select>
                    @if($errors->has('city'))
                    <p class="text-red-500 text-sm">Ville obligatoire</p>
                    @endif
                </div>
                
                
                
                <div class="col-md-4" >
                    <input required name="sections_number" class="form-control" placeholder="Nombre de section(s) " value="{{ old('sections_number') }}">
                    @if($errors->has('sections_number'))
                    <p class="text-red-500 text-sm">Nombre de section obligatoire</p>
                    @endif
                </div>
                <div class="col-md-4" >
                    <input required name="producers_number" class="form-control" placeholder="Nombre de producteurs " value="{{ old('producers_number') }}">
                    @if($errors->has('producers_number'))
                    <p class="text-red-500 text-sm">Nombre de producteurs obligatoire</p>
                    @endif
                </div>
                <div class="col-md-4" >
                    <input required name="delegue_number" class="form-control" placeholder="Nombre de Délégués " value="{{ old('delegue_number') }}">
                    @if($errors->has('delegue_number'))
                    <p class="text-red-500 text-sm">Nombre de Délégués  obligatoire</p>
                    @endif
                </div>
                
                <div class="col-md-4">
                    <div class="control-group">
                    
                        <select id="select-bank" multiple name="choice_bank[]" class="demo-default">
                            <option value="">Liste des Banques (3 choix maximum)</option>
                            <option   value="SGCI">SGCI</option>
                            <option   value="BACI">	BACI</option>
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
                    </div>
                    @if($errors->has('choice_bank'))
                    <p class="text-red-500 text-sm">Choix de la banque obligatoire</p>
                    @endif
                </div>

                
                <div class="col-md-12 py-3" ></div>
                <div class="col-md-4" >
                    <label>Fichier des producteurs (Format xlsx, xlsl csv autorisé)</label>
                    <input required class="dropify" name="producers_file" data-max-file-size="2M" type="file">
                    @if($errors->has('producers_file'))
                    <p class="text-red-500 text-sm">Fichier de producteurs obligatoire</p>
                    @endif
                </div>
                <div class="col-md-4" >
                    <label>Registre de cormmerce</label>
                    <input required class="dropify" name="photo_commercial_register" data-max-file-size="2M" type="file">
                    @if($errors->has('photo_commercial_register'))
                    <p class="text-red-500 text-sm">Registre de cormmerce obligatoire</p>
                    @endif
                </div>
                <div class="col-md-4" >
                    <label> DFE</label>
                    <input required class="dropify" name="photo_dfe" type="file" data-max-file-size="2M" >
                    @if($errors->has('photo_dfe'))
                    <p class="text-red-500 text-sm">DFE obligatoire</p>
                    @endif
                </div>
                <div class="col-md-12 py-2"></div>
                <div class="col-md-4" >
                    <label>Photo portrait du manager</label>
                    <input  class="dropify" name="portrait_photo_manager" type="file" data-max-file-size="2M" >
                    @if($errors->has('portrait_photo_manager'))
                    <p class="text-red-500 text-sm">Photo portrait du manager obligatoire</p>
                    @endif
                </div>
                
                <div class="col-md-4" >
                    <label> Pièce d'identité du manager (Recto)</label>
                    <input required class="dropify" name="picture_front_identity_document_manager" type="file" data-max-file-size="2M" >
                    @if($errors->has('picture_front_identity_document_manager'))
                    <p class="text-red-500 text-sm">Pièce d'identité du manager (Recto) obligatoire</p>
                    @endif
                </div>
                <div class="col-md-4" >
                    <label>Pièce d'identité du manager (Verso)</label>
                    <input required class="dropify" name="picture_back_identity_document_manager" type="file" data-max-file-size="2M" >
                    @if($errors->has('picture_back_identity_document_manager'))
                    <p class="text-red-500 text-sm">Pièce d'identité du manager (Verso) obligatoire</p>
                    @endif
                </div>
            </div>
            <h2 class="py-2">Point Focal</h2>

            <div class="row py-4">
                <div class="col-md-4" >
                    <input required class="form-control" name="deleguelastname" value="{{ old('deleguelastname') }}"  placeholder="Nom">
                    @if($errors->has('deleguelastname'))
                    <p class="text-red-500 text-sm">Nom obligatoire</p>
                    @endif
                </div>
                <div class="col-md-4" >
                    <input required class="form-control" name="deleguefirstname" value="{{ old('deleguefirstname') }}"  placeholder="Prénoms">
                    @if($errors->has('deleguefirstname'))
                    <p class="text-red-500 text-sm">Prénoms  obligatoire</p>
                    @endif
                </div>
                <div class="col-md-4" >
                    <input required class="form-control ci-phone" name="deleguecontact" value="{{ old('deleguecontact') }}"  placeholder="Contact">
                    @if($errors->has('deleguecontact'))
                    <p class="text-red-500 text-sm">Contact obligatoire</p>
                    @endif
                </div>
                <div class="col-md-4" >
                    <input required class="form-control" name="delegueemail"  type="email" value="{{ old('delegueemail') }}"  placeholder="Adresse email">
                    @if($errors->has('delegueemail'))
                    <p class="text-red-500 text-sm">Adresse email  obligatoire</p>
                    @endif
                </div>
                <div class="col-md-4" >
                    <select required  name="deleguecity"  class="select form-control select2" data-placeholder="Ville">
                        <option value=""></option>
                        @foreach($cities as $data)
                            <option {{ old('deleguecity')==$data->city ? 'selected' : '' }}  value="{{$data->city}}">{{$data->city}}</option>
                        @endforeach
                    </select>
                    @if($errors->has('deleguecity'))
                    <p class="text-red-500 text-sm">Ville  obligatoire</p>
                    @endif
                </div>

                <div class="col-md-12" ></div>
                <div class="col-md-4" >
                    <label>Pièce d'identité du point focal (Recto) </label>
                    <input required class="dropify"  name="picture_front_identity_document_focal_point" type="file" data-max-file-size="2M" >
                    @if($errors->has('picture_front_identity_document_focal_point'))
                    <p class="text-red-500 text-sm">Pièce d'identité recto du point focal  obligatoire</p>
                    @endif
                </div>

                <div class="col-md-4" >
                    <label>Pièce d'identité du point focal (Verso)</label>
                    <input required class="dropify"  name="picture_back_identity_document_focal_point" type="file" data-max-file-size="2M" >
                    @if($errors->has('picture_back_identity_document_focal_point'))
                    <p class="text-red-500 text-sm">Pièce d'identité verso du point focal  obligatoire</p>
                    @endif
                </div>
                <div class="col-md-12"></div>
                <div class="col-md-6 my-3" >
               
                        <label class="mb-3">ReCaptcha</label>
                        <div class="g-recaptcha mb-2" data-sitekey="6LciKSolAAAAAFQSXxkD2aYgqIPtSyxDWAv6yW5W"></div>
                        <!-- <div class="g-recaptcha mb-2" data-sitekey="6LfbLTclAAAAAB3moj_rMzHWwnsItXS3IgERmSWN"></div> -->
                        @if(Session::has('g-recaptcha-response'))
                            <p class="text-red-500 text-sm help-block">Vous n'avez pas cochez le captcha</p>
                        @endif

                </div>
                


                <div class="col-md-6 text-center offset-md-3 py-5" >
                    
                    <button id="valider" type="submit" class="btn btn-primary btn-block">
                        <span  id="loader" class="loader  text-center" style="display:none;"></span>
                        <b id="btn-text" class="">Valider l'enregistrement</b> 
                        
                    </button>
                    
                </div>
                
            </div>
        </div>
    </form>
    
</div>
<script src="{{ asset('js/app.js') }}"></script>

<script src="https://cdnjs.cloudflare.com/ajax/libs/Dropify/0.2.2/js/dropify.js" integrity="sha512-hJsxoiLoVRkwHNvA5alz/GVA+eWtVxdQ48iy4sFRQLpDrBPn6BFZeUcW4R4kU+Rj2ljM9wHwekwVtsb0RY/46Q==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery.inputmask/5.0.7/jquery.inputmask.min.js" integrity="sha512-jTgBq4+dMYh73dquskmUFEgMY5mptcbqSw2rmhOZZSJjZbD2wMt0H5nhqWtleVkyBEjmzid5nyERPSNBafG4GQ==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script src="https://www.google.com/recaptcha/api.js"></script>
<script>
   function onSubmit(token) {
     document.getElementById("demo-form").submit();
   }
 </script>
<script>
    $(document).ready(()=>{

       
        $('.select2').select2({
            sorter: data => data.sort((a, b) => a.text.localeCompare(b.text)),
        });
        $('.bank-multiple').select2({
            maximumSelectionLength: 3
        });

        $(".ci-phone").inputmask("99 999 999 99",{placeholder:""});
        Inputmask().mask(".birth");

        $('.dropify').dropify({
            messages: {
                default: 'Glissez-déposez un fichier ici ou cliquez',
                replace: 'Glissez-déposez un fichier ou cliquez pour remplacer',
                remove:  'Supprimer',
                error:   'Désolé, le fichier trop volumineux'
            }
        });


        $('#delegation_id').on('change', function(e) {
            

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
               success: function(data) {
                   
                   $('#departement_id').empty();
                   $('#departement_id').append('<option value="">Choississez un departement</option>');
                   $.each(data, function(index, departement) {
                       $('#departement_id').append('<option value="' + departement.id + '">' + departement.name + '</option>');
                   })
                   
               }
           })
       });

       $("#valider").click(function(){
            $(this).prop("disabled", true); // Désactiver le bouton
            $("#btn-text").text("Chargement en cours...");
            $("#btn-text").show();
            
            $("#loader").show(); // Afficher le loader
            // $.ajaxSetup({
            //     headers: {
            //         'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
            //     }
            // });
            // var form_data = $("#form-coop").serialize();
            //     $.ajax({
            //     type: 'POST',
            //     url: $("#form-coop").attr('action'),
            //     data: form_data,
            //     success: function(response) {
            //         // Succès de la requête Ajax
            //         console.log(response)
            //         // Ajoutez ici votre code à exécuter après la soumission réussie du formulaire
            //     },
            //     error: function(response) {
            //         console.log(response)
            //         // Ajoutez ici votre code à exécuter après une erreur lors de la soumission du formulaire
            //     }
            // });
          
            setTimeout(function(){
                $("#valider").prop("disabled", false); // Réactiver le bouton
                $("#btn-text").text("Valider l'enregistrement");
                $("#loader").hide(); // Cacher le loader
                $("#form-coop").submit();
            
            }, 500); // Temps en millisecondes (10 secondes)
        });

    });
</script>
<script>

        var eventHandler = function(name) {
            return function() {
                console.log(name, arguments);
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

        $('#select-bank').selectize({ maxItems: 3 })
    </script>
</body>
</html>