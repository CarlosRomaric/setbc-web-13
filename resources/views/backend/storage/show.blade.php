@extends('backend.layouts.app')
@section('section-title') 
   <b class="uppercase">Détails du magasin {{$storage->name}} </b> 
@endsection 
@section('content')
    <select id="speculation" style="width:250px;margin-top:10px" class="appearance-none block w-full bg-gray-100 text-gray-700 border rounded py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white">
        @foreach(App\Models\Speculation::All() as $speculation)
            <option value="{{ $speculation->id }}" {{session()->get('speculation_id')==$speculation->id ? 'selected' : ''}} >{{ $speculation->speculation_name }}</option>
            @endforeach
    </select>
    <div style="margin:9px">
        <h4><strong>Poids Total: {{$weight}} <small>KG</small></strong></h4>
        <h4><strong>Nombre de sacs: {{$total}} <small>Sacs</small></strong></h4>
    </div>
    @livewire('storage.verified-purchase-item-table')
@endsection
