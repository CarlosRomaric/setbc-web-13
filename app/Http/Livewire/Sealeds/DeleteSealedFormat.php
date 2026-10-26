<?php

namespace App\Http\Livewire\Sealeds;

use App\Models\SealedFormat;
use App\Models\SealedFormatAuthorization;
use App\Services\Sealed\SealedFormatRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use LivewireUI\Modal\ModalComponent;

class DeleteSealedFormat extends ModalComponent
{
    public $code;

    public static function modalMaxWidth(): string
    {
        return 'lg';
    }

    public function mount(string $code): void
    {
        Gate::authorize('manageSealedFormats');
        $this->code = SealedFormat::where('code', $code)->where('is_active', true)->firstOrFail()->code;
    }

    public function delete(): void
    {
        Gate::authorize('manageSealedFormats');
        DB::transaction(function () {
            $format = SealedFormat::where('code', $this->code)->where('is_active', true)->lockForUpdate()->firstOrFail();
            SealedFormatAuthorization::where('format', $format->code)->delete();
            $format->update(['is_active' => false]);
        });
        app(SealedFormatRegistry::class)->forget();
        $this->emit('sealedFormatsUpdated');
        $this->closeModal();
        $this->skipRender();
    }

    public function render()
    {
        Gate::authorize('manageSealedFormats');
        $format = SealedFormat::where('code', $this->code)->where('is_active', true)->withCount('authorizations')->firstOrFail();

        return view('livewire.sealeds.delete-sealed-format', compact('format'));
    }
}
