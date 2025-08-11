@extends('backend.layouts.app')
@section('section-title') 
    <b class="uppercase">Importation des producteurs </b>
@endsection
@section('content')
    <div class="w-full flex flex-col sm:flex-row py-8">
        <div class="w-5/12 px-0">
            @if(session()->has('message') && session()->get('status'))
                <div class="{{ session()->get('status') === 'error' ? 'bg-red-400 border border-red-400 text-white px-4 py-3 my-2 rounded relative max-w-3xl' : 'bg-green-400 border border-green-400 text-white px-4 py-3 my-2 rounded relative max-w-3xl' }}" role="alert" >
                    <span class="block sm:inline">{{ session()->get('message') }}</span>
                </div>
            @endif
            <form class="w-full" method="POST" enctype="multipart/form-data"
                  action="{{ route('backend.farmers-import.create') }}">
                @csrf
                <div class="w-full pr-3 mb-6">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="description">
                        Description
                    </label>
                    <input
                        class="del_mask appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('description') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        name="description" id="description" type="text" placeholder="Description">
                    @error('description')
                    <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <div class="w-full pr-3 mb-6">
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2" for="csv">
                        Joindre le fichier CSV ou ZIP à importer (max 50 MB)
                    </label>
                    <input
                        class="del_mask appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('csv') ? ' border-red-500' : '' }} rounded
                             py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
                        name="csv" id="csv" type="file" accept=".csv,.txt,.zip" placeholder="Joindre le fichier CSV ou ZIP à importer">
                    <p class="text-gray-600 text-xs italic mt-1">Formats acceptés: CSV avec séparateur point-virgule (;) ou ZIP contenant un fichier CSV</p>
                    @error('csv')
                        <p class="text-red-500 text-sm">{{ $message }}</p>
                    @enderror
                </div>
                <input type="submit" class="btn-primary" value="{{ __('Valider') }}" />
            </form>
        </div>
        <div class="w-7/12">
            @php $i = 1; @endphp
            @foreach($farmers as $farmer)
                <div class="flex justify-between py-2 px-2 {{ $i % 2 == 0 ? 'bg-gray-100' : 'bg-white' }}">
                    <div>{{ $farmer->delegation }}</div>
                    <div>{{ format_amount($farmer->total) }}</div>
                </div>
                @php $i += 1; @endphp
            @endforeach
        </div>
    </div>
@endsection
