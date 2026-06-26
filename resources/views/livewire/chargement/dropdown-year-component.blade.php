<div>
    <label class="block text-xs font-semibold uppercase tracking-widest text-gray-400 mb-2">
        <i class="fa fa-calendar mr-1" style="color: #678635;"></i> Campagne
    </label>
    <div class="relative">
        <select wire:model="selectedYear"
            class="appearance-none w-56 bg-white border border-gray-200 text-gray-700 text-sm rounded-lg pl-4 pr-10 py-2.5 shadow-sm focus:outline-none focus:ring-2 focus:border-transparent transition duration-150 cursor-pointer">
            <option value="tout">Toutes les campagnes</option>
            @foreach($years as $year)
                <option value="{{ $year->id }}">{{ $year->name }}</option>
            @endforeach
        </select>
        <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-3 text-gray-400">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
            </svg>
        </div>
    </div>
</div>
