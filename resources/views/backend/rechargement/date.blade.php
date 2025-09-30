<div>
    {{ date('d-m-Y',strtotime($row->created_at))}}<br>
    {{ date('H:i:s',strtotime($row->created_at))}}
</div>
