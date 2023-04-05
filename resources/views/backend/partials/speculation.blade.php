@inject('speculation', 'App\Services\Speculation')
<select id="speculation" class="appearance-none block w-3/12 bg-gray-100 text-gray-700 border rounded py-3 px-4 mb-1 mt-10 leading-tight focus:outline-none focus:bg-white">
	@foreach(speculation->all() as $item)
    	<option value="{{ $item->id }}" {{session()->get('speculation_id') == $item->id ? 'selected' : ''}}>{{ $item->speculation_name }}</option>
   	@endforeach
</select>