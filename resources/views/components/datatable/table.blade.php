{{-- Copie de livewire-tables::tailwind.components.table.table (rappasoft v1) --}}
<div class="align-middle min-w-full overflow-x-auto shadow overflow-hidden rounded-none md:rounded-lg">
    <table class="min-w-full divide-y divide-gray-200 dark:divide-none">
        <thead>
            <tr>
                {{ $head }}
            </tr>
        </thead>

        <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-none">
            {{ $body }}
        </tbody>
    </table>
</div>
