
<div class="flex flex-row">
    <div class="flex flex-col px-4">
        <?php 
        
        $date_jour = now()->format('d-m-Y');
        ?>
        @if(strtotime($date_jour) >= strtotime($row->due_date))
        <div class="text-md font-bold bg-red-600 text-gray-50 p-2 rounded-lg blink">{{ date('d/m/Y',strtotime($row->due_date)) }}</div>
            <hr>
        </div>
        @else
        <div class="text-md font-bold">{{ date('d/m/Y',strtotime($row->due_date)) }}</div>
            <hr>
        </div>
        @endif
    </div>
</div>
