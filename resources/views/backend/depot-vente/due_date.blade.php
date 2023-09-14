
<div class="flex flex-row">
    <div class="flex flex-col px-4">
        <?php 
        
        //$date_jour = now()->format('d-m-Y');
        $date_jour = date('Y-m-d', strtotime('2023-09-17'));
        $nbreJ7= 7;
        $nbreJ15= 15;
        $dateAlertJ15 = date('Y-m-d', strtotime($row->due_date.'-'.$nbreJ15.'days'));
        $dateAlertJ7 = date('Y-m-d', strtotime($row->due_date.'-'.$nbreJ7.'days')); 
        ?>

        @if(strtotime($date_jour) < strtotime($dateAlertJ15))
        <div class="text-md font-bold  bg-customPrimary-light text-gray-50 p-2 rounded-lg">{{ date('d/m/Y',strtotime($row->due_date)) }}</div>
            <hr>
        </div>
        @elseif(strtotime($date_jour) < strtotime($dateAlertJ7))
        <div class="text-md font-bold bg-yellow-500 text-gray-50 p-2 rounded-lg">{{ date('d/m/Y',strtotime($row->due_date)) }}</div>
            <hr>
        </div>
        @else
        <div class="text-md font-bold bg-red-600 text-gray-50 p-2 rounded-lg blink">{{ date('d/m/Y',strtotime($row->due_date)) }}</div>
            <hr>
        </div>
        @endif
       
        
       
       
       
       
    </div>
</div>
