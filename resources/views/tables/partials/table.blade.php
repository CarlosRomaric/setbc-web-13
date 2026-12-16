@php($checkbox = 'rounded border-gray-300 text-indigo-600 shadow-sm transition duration-150 ease-in-out focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50 dark:bg-gray-900 dark:text-white dark:border-gray-600 dark:hover:bg-gray-600 dark:focus:bg-gray-600')

<x-datatable.table>
    <x-slot name="head">
        @if (count($bulkActions))
            <x-datatable.heading>
                <div class="inline-flex rounded-md shadow-sm">
                    <input wire:model="selectPage" type="checkbox" class="{{ $checkbox }}" />
                </div>
            </x-datatable.heading>
        @endif

        @foreach ($columns as $column)
            <x-datatable.heading
                :sortKey="$column->isSortable() ? $column->key() : null"
                :direction="$sortColumn && $sortColumn->key() === $column->key() ? $sortDirection : null"
                :text="$column->label()"
                :class="$column->class()"
            />
        @endforeach
    </x-slot>

    <x-slot name="body">
        @if (count($bulkActions) && count($selected))
            <x-datatable.row wire:key="row-message" class="bg-indigo-50 dark:bg-gray-900 dark:text-white">
                <x-datatable.cell :colspan="$colspan">
                    <div>
                        <span>
                            @lang('You have selected')
                            <strong>{{ count($selected) }}</strong>
                            @lang(count($selected) === 1 ? 'row' : 'rows').
                        </span>

                        <button
                            wire:click="resetBulk"
                            wire:loading.attr="disabled"
                            type="button"
                            class="ml-1 text-blue-600 underline text-gray-700 text-sm leading-5 font-medium focus:outline-none focus:text-gray-800 focus:underline transition duration-150 ease-in-out dark:text-white dark:hover:text-gray-400"
                        >
                            @lang('Unselect All')
                        </button>
                    </div>
                </x-datatable.cell>
            </x-datatable.row>
        @endif

        @forelse ($rows as $index => $row)
            <x-datatable.row
                wire:loading.class.delay="opacity-50 dark:bg-gray-900 dark:opacity-60"
                wire:key="table-row-{{ $row->getKey() }}"
                :class="$index % 2 === 0 ? 'bg-white dark:bg-gray-700 dark:text-white' : 'bg-gray-50 dark:bg-gray-800 dark:text-white'"
            >
                @if (count($bulkActions))
                    <x-datatable.cell>
                        <div class="inline-flex rounded-md shadow-sm">
                            <input
                                wire:model="selected"
                                wire:loading.attr.delay="disabled"
                                value="{{ $row->getKey() }}"
                                onclick="event.stopPropagation();return true;"
                                type="checkbox"
                                class="{{ $checkbox }}"
                            />
                        </div>
                    </x-datatable.cell>
                @endif

                @foreach ($columns as $column)
                    <x-datatable.cell>{{ $column->value($row) }}</x-datatable.cell>
                @endforeach
            </x-datatable.row>
        @empty
            <x-datatable.row>
                <x-datatable.cell :colspan="$colspan" class="dark:bg-gray-800">
                    <div class="flex justify-center items-center space-x-2 dark:bg-gray-800">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4" />
                        </svg>

                        <span class="font-medium py-8 text-gray-400 text-xl dark:text-white">@lang($emptyMessage)</span>
                    </div>
                </x-datatable.cell>
            </x-datatable.row>
        @endforelse
    </x-slot>
</x-datatable.table>
