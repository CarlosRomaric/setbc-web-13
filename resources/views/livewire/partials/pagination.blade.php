@php
    // Window of page links to display around the current page
    $current = $paginator->currentPage();
    $last = $paginator->lastPage();
    $window = 1; // pages to show on each side of the current page
@endphp

@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Navigation de la pagination"
         class="flex items-center justify-between flex-col gap-4 sm:flex-row">
        {{-- Results summary --}}
        <div class="text-sm text-gray-600">
            @if ($paginator->firstItem())
                Affichage de
                <span class="font-semibold text-gray-900">{{ $paginator->firstItem() }}</span>
                à
                <span class="font-semibold text-gray-900">{{ $paginator->lastItem() }}</span>
                sur
                <span class="font-semibold text-gray-900">{{ $paginator->total() }}</span>
                résultat{{ $paginator->total() > 1 ? 's' : '' }}
            @else
                <span class="font-semibold text-gray-900">{{ $paginator->total() }}</span>
                résultat{{ $paginator->total() > 1 ? 's' : '' }}
            @endif
        </div>

        {{-- Page links --}}
        <div class="inline-flex items-center -space-x-px rounded-md shadow-sm">
            {{-- Previous --}}
            @if ($paginator->onFirstPage())
                <span aria-disabled="true"
                      class="inline-flex items-center px-2.5 py-2 rounded-l-md border border-gray-300 bg-gray-50 text-gray-300 cursor-default">
                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M12.707 5.293a1 1 0 010 1.414L9.414 10l3.293 3.293a1 1 0 01-1.414 1.414l-4-4a1 1 0 010-1.414l4-4a1 1 0 011.414 0z" clip-rule="evenodd"/>
                    </svg>
                </span>
            @else
                <button type="button" wire:click="previousPage('{{ $paginator->getPageName() }}')" rel="prev"
                        class="inline-flex items-center px-2.5 py-2 rounded-l-md border border-gray-300 bg-white text-gray-500 hover:bg-gray-50 hover:text-gray-700 focus:z-10 focus:outline-none focus:ring-2 focus:ring-indigo-500 transition">
                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M12.707 5.293a1 1 0 010 1.414L9.414 10l3.293 3.293a1 1 0 01-1.414 1.414l-4-4a1 1 0 010-1.414l4-4a1 1 0 011.414 0z" clip-rule="evenodd"/>
                    </svg>
                </button>
            @endif

            {{-- First page + leading ellipsis --}}
            @if ($current > $window + 2)
                <button type="button" wire:click="gotoPage(1, '{{ $paginator->getPageName() }}')"
                        class="inline-flex items-center px-4 py-2 border border-gray-300 bg-white text-sm font-medium text-gray-700 hover:bg-gray-50 focus:z-10 focus:outline-none focus:ring-2 focus:ring-indigo-500 transition">
                    1
                </button>
                <span class="inline-flex items-center px-4 py-2 border border-gray-300 bg-white text-sm font-medium text-gray-400 cursor-default">…</span>
            @endif

            {{-- Page window --}}
            @for ($page = max(1, $current - $window); $page <= min($last, $current + $window); $page++)
                @if ($page == $current)
                    <span aria-current="page"
                          class="inline-flex items-center px-4 py-2 border border-indigo-500 bg-indigo-600 text-sm font-semibold text-white cursor-default z-10">
                        {{ $page }}
                    </span>
                @else
                    <button type="button" wire:click="gotoPage({{ $page }}, '{{ $paginator->getPageName() }}')"
                            class="inline-flex items-center px-4 py-2 border border-gray-300 bg-white text-sm font-medium text-gray-700 hover:bg-gray-50 focus:z-10 focus:outline-none focus:ring-2 focus:ring-indigo-500 transition">
                        {{ $page }}
                    </button>
                @endif
            @endfor

            {{-- Trailing ellipsis + last page --}}
            @if ($current < $last - $window - 1)
                <span class="inline-flex items-center px-4 py-2 border border-gray-300 bg-white text-sm font-medium text-gray-400 cursor-default">…</span>
                <button type="button" wire:click="gotoPage({{ $last }}, '{{ $paginator->getPageName() }}')"
                        class="inline-flex items-center px-4 py-2 border border-gray-300 bg-white text-sm font-medium text-gray-700 hover:bg-gray-50 focus:z-10 focus:outline-none focus:ring-2 focus:ring-indigo-500 transition">
                    {{ $last }}
                </button>
            @endif

            {{-- Next --}}
            @if ($paginator->hasMorePages())
                <button type="button" wire:click="nextPage('{{ $paginator->getPageName() }}')" rel="next"
                        class="inline-flex items-center px-2.5 py-2 rounded-r-md border border-gray-300 bg-white text-gray-500 hover:bg-gray-50 hover:text-gray-700 focus:z-10 focus:outline-none focus:ring-2 focus:ring-indigo-500 transition">
                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M7.293 14.707a1 1 0 010-1.414L10.586 10 7.293 6.707a1 1 0 011.414-1.414l4 4a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0z" clip-rule="evenodd"/>
                    </svg>
                </button>
            @else
                <span aria-disabled="true"
                      class="inline-flex items-center px-2.5 py-2 rounded-r-md border border-gray-300 bg-gray-50 text-gray-300 cursor-default">
                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M7.293 14.707a1 1 0 010-1.414L10.586 10 7.293 6.707a1 1 0 011.414-1.414l4 4a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0z" clip-rule="evenodd"/>
                    </svg>
                </span>
            @endif
        </div>
    </nav>
@endif
