<div class="flex flex-row text-center">
  <div class="flex flex-col px-2">
     <div class="text-md font-bold">{{ $row->agribusiness ? $row->agribusiness->departement : '' }}</div>
     <div class="text-sm font-bold">{{ $row->agribusiness && $row->agribusiness->delegation ? $row->agribusiness->delegation->delegation_name : '' }}</b></div>
  </div>
</div>
