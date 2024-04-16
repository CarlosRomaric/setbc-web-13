<div class="flex flex-col items-center">
	  <div class="uppercase text-green-600 font-bold" style="display: flex;">
		  <img width="30px" style="margin: 5px;color:#678635" src="{{asset('assets/images/carte.png')}}" alt="carte"><span style="padding: 10px;">{{ format_amount($row->amount_push) }}</span>
    </div>
    <div class="uppercase  text-blue-600 font-bold" style="display: flex;">
		  <img width="30px" style="margin: 5px" src="{{asset('assets/images/cash.png')}}" alt="cash">  <span style="padding: 10px;;color:#678635">
    @if(!empty($row->depotventes->toArray()))
       
         0
       
    @else
    {{ (($totalAmount = format_amount($row->purchaseItems->reduce(function ($total, $item) { return $total + $item->amount; }, 0) - $row->amount_push)) < 0) ? "En Attente de Synchronisation" : $totalAmount }}



    @endif
    </span>
    </div>
</div>
