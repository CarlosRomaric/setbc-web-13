    <?php
/**
 * Created by PhpStorm.
 * User: salioudiabate
 * Date: 27/03/2020
 * Time: 08:08
 */
?>
@extends('backend.layouts.app')
@section('title') - Modification du profil @endsection
@section('content')
    <div class="w-full overflow-hidden px-4 py-8 md:p-12">
        <h1 class="mb-8 font-bold text-3xl">
            Modification du profil
        </h1>
        <alert-component
            message="{{ session()->get('message') }}" type="{{ session()->get('status') }}"
            visible="{{ session()->has('message') && session()->get('status') }}"></alert-component>
        <div class="bg-white rounded shadow overflow-hidden max-w-3xl flex justify-center">
            <form method="post" action="{{ route('backend.profile.update', ['user' => $user->id]) }}" class="w-full p-10">
                @csrf
                <div class="flex gray-400 mb-6">
                    <div class="w-full px-3 mb-6 md:mb-0">
                        <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="name">
                            Nom & prénoms
                        </label>
                        <input
                            class="appearance-none block w-full bg-gray-200 text-gray-700 border{{ $errors->has('fullname') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-3 leading-tight focus:outline-none focus:bg-white"
                            name="fullname" id="fullname" type="text" value="{{ old('fullname') ?: $user->fullname }}" placeholder="Nom & prénoms">
                        @if($errors->has('fullname'))
                            <p class="text-red-500 text-sm">{{ $errors->first('fullname') }}</p>
                        @endif
                    </div>
                    <div class="w-full px-3 mb-6 md:mb-0">
                        <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="name">
                            Adresse email
                        </label>
                        <input
                            class="appearance-none block w-full bg-gray-200 text-gray-700 border{{ $errors->has('email') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-3 leading-tight focus:outline-none focus:bg-white"
                            name="email" id="email" type="email" value="{{ old('email') ?: $user->email }}" placeholder="Adresse email">
                        @if($errors->has('email'))
                            <p class="text-red-500 text-sm">{{ $errors->first('email') }}</p>
                        @endif
                    </div>
                </div>
                <div class="flex gray-400 mb-6">
                    <div class="w-full px-3 mb-6 md:mb-0">
                        <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="name">
                            Contact
                        </label>
                        <input
                            class="appearance-none block w-full bg-gray-200 text-gray-700 border{{ $errors->has('phone') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-3 leading-tight focus:outline-none focus:bg-white"
                            name="phone" id="phone" type="text" value="{{ old('phone') ?: $user->phone }}" placeholder="Contact">
                        @if($errors->has('phone'))
                            <p class="text-red-500 text-sm">{{ $errors->first('phone') }}</p>
                        @endif
                    </div>
                    <div class="w-full px-3 mb-6 md:mb-0">
                        <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="name">
                            Fonction ou poste
                        </label>
                        <input
                            class="appearance-none block w-full bg-gray-200 text-gray-700 border{{ $errors->has('job') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-3 leading-tight focus:outline-none focus:bg-white"
                            name="job" id="job" type="text" value="{{ old('job') ?: $user->job }}" placeholder="Fonction ou poste ">
                        @if($errors->has('job'))
                            <p class="text-red-500 text-sm">{{ $errors->first('job') }}</p>
                        @endif
                    </div>
                </div>
                <div class="flex gray-400 mb-6 mt-3 pt-6 border-t-2">
                    <div class="w-full px-3 mb-6 md:mb-0">
                        <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="current_password">
                            Entrez votre mot de passe actuel
                        </label>
                        <input
                            class="appearance-none block w-full bg-gray-200 text-gray-700 border{{ $errors->has('current_password') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-3 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                            name="current_password" id="current_password" type="password" placeholder="*****************">
                        @if($errors->has('current_password'))
                            <p class="text-red-500 text-sm">{{ $errors->first('current_password') }}</p>
                        @endif
                    </div>
                </div>
                <div class="flex gray-400 mb-6">
                    <div class="w-full px-3 mb-6 md:mb-0">
                        <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="password">
                            Nouveau mot de passe
                        </label>
                        <input
                            class="appearance-none block w-full bg-gray-200 text-gray-700 border{{ $errors->has('password') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-3 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                            name="password" id="password" type="password" placeholder="*****************">
                        @if($errors->has('password'))
                            <p class="text-red-500 text-sm">{{ $errors->first('password') }}</p>
                        @endif
                    </div>
                    <div class="w-full px-3 mb-6 md:mb-0">
                        <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="password_confirmation">
                            Confirmation du nouveau mot de passe
                        </label>
                        <input
                            class="appearance-none block w-full bg-gray-200 text-gray-700 border{{ $errors->has('password_confirmation') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-3 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                            name="password_confirmation" id="password_confirmation" type="password" placeholder="*****************">
                        @if($errors->has('password_confirmation'))
                            <p class="text-red-500 text-sm">{{ $errors->first('password_confirmation') }}</p>
                        @endif
                    </div>
                </div>
                <div class="px-8 mt-8 flex justify-end items-center">
                    <button class="focus:outline-none flex items-center btn-green" type="submit">Valider</button>
                </div>
            </form>
        </div>
    </div>
@endsection
