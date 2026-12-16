{{--
    Table maison (App\Tables\BaseTable) — même gabarit que
    livewire-tables::tailwind.datatable (rappasoft v1, thème Tailwind).

    ⚠️ Tout s'affiche avec {{ }} (échappé). Une cellule qui doit contenir du HTML
    renvoie une vue Blade depuis Column::format().
--}}
<div>
    <div>
        @include('tables.partials.offline')

        <div class="flex-col">
            @include('tables.partials.sorting-pills')
            @include('tables.partials.filter-pills')

            <div class="space-y-4">
                <div class="md:flex md:justify-between px-6 py-2 md:p-0">
                    <div class="w-full mb-4 md:mb-0 md:w-2/4 md:flex space-y-4 md:space-y-0 md:space-x-2">
                        @include('tables.partials.search')
                        @include('tables.partials.filters')
                    </div>

                    <div class="md:flex md:items-center">
                        <div>@include('tables.partials.bulk-actions')</div>
                        <div>@include('tables.partials.per-page')</div>
                    </div>
                </div>

                @include('tables.partials.table')
                @include('tables.partials.pagination')
            </div>
        </div>
    </div>
</div>
