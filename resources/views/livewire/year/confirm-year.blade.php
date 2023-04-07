<input
class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('year') ? ' border-red-500' : '' }} rounded
        py-3 px-4 mb-1 leading-tight focus:outline-none focus:bg-white" autocomplete="off"
wire:model.lazy="year"
name="name" id="name" type="text" placeholder="Libellé">