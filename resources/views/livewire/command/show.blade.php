<div>
    <div wire:loading.delay class="col-12 alert alert-info">
        Loading...
    </div>
    <div class="flex flex-row bg-white p-2 my-2.5">
        <div class="w-7/12">
            <div class="grid grid-cols-3 gap-1">
                @foreach($commands as $key => $command)
                    <div wire:click="executeCommand('{{ $command->getName() }}')" class="flex flex-col px-3 py-1 shadow-md cursor-pointer{{ $runCommand === $key ? ' bg-gray-300 bg-opacity-50' : ' bg-white' }}">
                        <div class="text-sm font-bold">{{ "php artisan $key" }}</div>
                        <hr>
                        <div class="text-sm py-2">{{ $command->getDescription() }}</div>
                    </div>
                @endforeach
            </div>
        </div>
        <div class="w-5/12 pl-3">
            @if(!empty($commandOutput))
            <pre class="bg-black text-white p-2 text-sm overflow-x-auto">{{ $commandOutput }}</pre>
            @endif
        </div>
    </div>
</div>
