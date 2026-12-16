<?php

namespace Tests\Feature\Tables;

use App\Models\Certification;
use App\Tables\BaseTable;
use App\Tables\Column;
use Illuminate\Database\Eloquent\Builder;

/** Table de test : une propriété de périmètre que le navigateur ne doit pas pouvoir changer. */
class LockedTableStub extends BaseTable
{
    public $speculationId = null;

    protected array $locked = ['speculationId'];

    public function mount($speculationId = null): void
    {
        $this->speculationId = $speculationId;
    }

    protected function query(): Builder
    {
        return Certification::query()->where('speculation_id', $this->speculationId);
    }

    protected function columns(): array
    {
        return [Column::make('Nom', 'name')];
    }
}
