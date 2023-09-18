<div class="flex flex-row">
    @if(isset($row->pj))
        <a href="{{asset('storage/'.$row->pj)}}" target="_blank" class="flex items-center text-center my-2 mx-1">
            <span class="inline-block bg-white btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 outline-none focus:shadow-outline rounded shadow mx-1">Visualiser  <i class="fa fa-eye" ></i></span>
        </a>
    @endif
</div>
