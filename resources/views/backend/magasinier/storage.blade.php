@extends('backend.layouts.app')
@section('section-title')
    <a href="{{ route('backend.magasiniers.index') }}" class="text-customPrimary-normal hover:text-customPrimary-light">Magasinier /</a>
    Affectations de magasin
@endsection
@section('content')
    <div class="bg-white rounded shadow overflow-hidden max-w-7xl my-4 flex justify-center">
        <form method="post"
              action="{{ route('backend.magasiniers.storage.store', ['user' => $user->id]) }}"
              class="w-full p-10">
            @csrf
            <div class="flex gray-400">
                <div class="w-full px-3 mb-6 md:mb-0">
                    @foreach($storages as $storage)
                        <label class="custom-checkbox-label flex my-4">
                            <div class="bg-gray-300 shadow border-blue-700 w-6 h-6 p-1 flex justify-center items-center mr-2">
                                <input type="checkbox"  @if($user->hasStorage($storage->name)) checked @endif name="storage_id[]" value="{{ $storage->id }}" class="hidden">
                                <svg class="hidden w-4 h-4 text-blue-800 pointer-events-none" viewBox="0 0 172 172">
                                    <g fill="none"
                                       stroke-width="none"
                                       stroke-miterlimit="10"
                                       font-family="none"
                                       font-weight="none"
                                       font-size="none"
                                       text-anchor="none"
                                       style="mix-blend-mode:normal">
                                        <path d="M0 172V0h172v172z"/>
                                        <path d="M145.433 37.933L64.5 118.8658 33.7337 88.0996l-10.134 10.1341L64.5 139.1341l91.067-91.067z" fill="currentColor" stroke-width="2"/>
                                    </g>
                                </svg>
                            </div>
                            <span class="select-none">{{ $storage->name }} {{ $storage->description }}</span><br>
                        </label>
                    @endforeach
                </div>
            </div>
            @error('storage_id')
                <br>
                <p class="text-red-500 text-sm">{{ $message }}</p>
                <br>
            @enderror
                <br>
            @canany(['MAGASINIER LISTE'])
                <div class="px-8 mt-8 flex justify-end items-center">
                    <button class="focus:outline-none flex items-center btn-primary" type="submit">Enregistrer</button>
                </div>
            @endcanany
        </form>
    </div>
@endsection
