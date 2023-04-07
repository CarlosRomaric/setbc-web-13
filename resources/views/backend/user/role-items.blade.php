@foreach($value as $item)
    <span class="inline-block bg-green-500 text-white text-xs font-semibold px-4 py-2 mx-1 rounded-full">
        {{ $item->name }}
    </span>
@endforeach
