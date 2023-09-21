@extends('backend.layouts.app')
@section('section-title') <b class="uppercase">Modification de mot de passe</b>  @endsection
@section('content')
    
    @if(session()->has('message'))
        <div class="alert alert-success">
            {{ session()->get('message') }}
        </div>
    @elseif(session()->has('error'))
        <div class="alert alert-danger">
            {{ session()->get('error') }}
        </div>
    @endif
	
    @php
	    $char = auth()->user()->type=="CONSEIL" || auth()->user()->type=="DELEGATION" ? 14 : 8    
    @endphp
        
    <div class="alert alert-info" style="background: #063844;color: #fff;">
       Le mot de passe doit comporter : <br> - Au moins <b>{{ $char }} caractères</b> <br> - Inclure au moins <b>une lettre majuscule</b> <br> - <b>Un chiffre</b>.
    </div>
        
    <form method="post">
        @csrf
        <div style="padding-top:30px" class="grid gap-4 sm:grid-cols-2 sm:gap-6">
           
            <div class="w-full px-3 mb-6 md:mb-0">
                <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="older_password">
                    Ancien mot de passe
                </label>
                <input required
                    class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('older_password') ? ' border-red-500' : '' }} rounded
                            py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                    wire:model.lazy="older_password"
                    name="older_password" id="older_password" type="password" placeholder="Mot de passe">
                @error('password')
                <p class="text-red-500 text-sm">{{ $message }}</p>
                @enderror
            </div>
            <div class="w-full px-3 mb-6 md:mb-0">
                <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="password">
                    Nouveau mot de passe
                </label>
                <input required
                    class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('password') ? ' border-red-500' : '' }} rounded
                            py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                    wire:model.lazy="password"
                    name="password" id="password" type="password" placeholder="Mot de passe">
                @error('password')
                <p class="text-red-500 text-sm">{{ $message }}</p>
                @enderror
            </div>
            <div class="w-full px-3 mb-6 md:mb-0">
                <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="password_confirmation">
                    Confirmation du nouveau mot de passe
                </label>
                <input required
                    class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('password_confirmation') ? ' border-red-500' : '' }} rounded
                            py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                    wire:model.lazy="password_confirmation"
                    name="password_confirmation" id="password_confirmation" type="password" placeholder="Confirmation du mot de passe">
                @error('password_confirmation')
                <p class="text-red-500 text-sm">{{ $message }}</p>
                @enderror
            </div> <br>
            <input name="char" type="hidden" value="{{$char}}" ?>
            <div class="w-full px-3 mb-6 md:mb-0">  
                <button class="btn-primary btn btn-block" style="width:100%"  type="submit">
                    {{ __('Enregistrer') }}
                </button>
            </div>   
        </div>
    </form>
   
@endsection
