<?php

namespace App\Http\Livewire\Sealeds;

use App\Models\SealedFormat;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class FormatManager extends Component
{
    use WithPagination;

    public $search = '';
    protected $listeners = ['sealedFormatsUpdated' => 'refreshFormats'];

    public function mount(): void
    {
        Gate::authorize('manageSealedFormats');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function refreshFormats(): void
    {
        Gate::authorize('manageSealedFormats');
        $this->resetPage();
        session()->flash('formatSaved', 'La liste des règles a été mise à jour.');
    }

    public function render()
    {
        Gate::authorize('manageSealedFormats');
        $search = is_string($this->search) ? substr(trim($this->search), 0, 100) : '';
        // Les crochets d'une regex sont des jokers LIKE sur SQL Server : rechercher leur valeur littérale.
        $pattern = '%' . str_replace(['!', '%', '_', '['], ['!!', '!%', '!_', '!['], $search) . '%';
        $formats = SealedFormat::where('is_active', true)->withCount('authorizations')
            ->when($search !== '', function ($query) use ($pattern) {
                $query->where(function ($query) use ($pattern) {
                    $query->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("regex LIKE ? ESCAPE '!'", [$pattern]);
                });
            })->orderBy('name')->orderBy('id')->paginate(15);

        return view('livewire.sealeds.format-manager', compact('formats'));
    }
}
