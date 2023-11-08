@extends('backend.layouts.app')
@section('section-title') <b class="uppercase"> Mes paramètres</b> @endsection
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

    <form method="post">
        @csrf
        <div style="padding-top:30px" class="grid gap-4 sm:grid-cols-2 sm:gap-6">
            <div class="w-full px-3 mb-6 md:mb-0">
                <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="lastname">
                    Nom
                </label>
                <input required
                    class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('user.lastname') ? ' border-red-500' : '' }} rounded
                            py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                    wire:model.lazy="user.lastname"
                    name="lastname" id="lastname" type="text" placeholder="Nom" value="{{$user->lastname}}">
                @error('user.lastname')
                <p class="text-red-500 text-sm">{{ $message }}</p>
                @enderror
            </div>
            <div class="w-full px-3 mb-6 md:mb-0">
                <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="firstname">
                    Prénoms
                </label>
                <input required
                    class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('user.firstname') ? ' border-red-500' : '' }} rounded
                            py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                    wire:model.lazy="user.firstname"  value="{{$user->firstname}}"
                    name="firstname" id="firstname" type="text" placeholder="Prénoms">
                @error('user.firstname')
                <p class="text-red-500 text-sm">{{ $message }}</p>
                @enderror
            </div>
            <div class="w-full px-3 mb-6 md:mb-0">
                <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="username">
                    Nom d'utilisateur
                </label>
                <input value="{{$user->username}}" required
                    class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('user.username') ? ' border-red-500' : '' }} rounded
                            py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                    wire:model.lazy="user.username" readonly
                    name="username" id="username" type="text" placeholder="Nom d'utilisateur">
                @error('user.username')
                <p class="text-red-500 text-sm">{{ $message }}</p>
                @enderror
            </div>
            <div class="w-full px-3 mb-6 md:mb-0">
                <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="phone">
                    Numéro de téléphone
                </label>
                <input required
                    class="appearance-none ci_mask block w-full bg-gray-100 text-gray-700 border{{ $errors->has('user.phone') ? ' border-red-500' : '' }} rounded
                            py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                    wire:model.lazy="user.phone" readonly value="{{ $user->phone }}"
                    name="phone" id="phone" type="text" placeholder="Numéro de téléphone">
                @error('user.phone')
                <p class="text-red-500 text-sm">{{ $message }}</p>
                @enderror
            </div>
            <div class="w-full px-3 mb-6 md:mb-0">  
                <button class="btn-primary btn btn-block" style="width:100%"  type="submit">
                    {{ __('Enregistrer') }}
                </button>
            </div> 
            <div class="w-full px-3 mb-6 md:mb-0">  
                <a href="{{ route('backend.users.password') }}" class="btn-primary btn btn-block text-center" style="width:100%;background:#678635"  type="submit">
                    {{ __('Modification du mot de passe') }} <i class="fa fa-key"></i>
                </a>
            </div>  
        </div>
    </form>
   
@endsection
