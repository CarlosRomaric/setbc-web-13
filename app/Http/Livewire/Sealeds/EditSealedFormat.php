<?php

namespace App\Http\Livewire\Sealeds;

use App\Models\Agribusiness;
use App\Models\SealedFormat;
use App\Models\SealedFormatAuthorization;
use App\Services\Sealed\SealedFormatPolicy;
use App\Services\Sealed\SealedFormatRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LivewireUI\Modal\ModalComponent;

class EditSealedFormat extends ModalComponent
{
    public $editingCode;
    public $name = '';
    public $regex = '';
    public $length = 11;
    public $prefixLength = 4;
    public $ranges = [['from' => '', 'to' => '']];
    public $cooperativeIds = [];
    public $cooperativeSearch = '';
    public $tab = 'format';

    public static function modalMaxWidth(): string
    {
        return '6xl';
    }

    public function mount(?string $code = null): void
    {
        Gate::authorize('manageSealedFormats');
        if ($code) {
            $format = SealedFormat::where('code', $code)->where('is_active', true)->firstOrFail();
            $this->editingCode = $format->code;
            $this->name = $format->name;
            $this->regex = $format->regex;
            $this->length = $format->length;
            $this->prefixLength = $format->prefix_length;
            $this->ranges = $format->ranges;
            $this->cooperativeIds = SealedFormatAuthorization::where('format', $code)->pluck('agribusiness_id')->all();
        }
    }

    public function removeCooperative(string $id): void
    {
        Gate::authorize('manageSealedFormats');
        $this->cooperativeIds = array_values(array_diff($this->cooperativeIds, [$id]));
    }

    public function addRange(): void
    {
        Gate::authorize('manageSealedFormats');
        if (count($this->ranges) < 50) {
            $this->ranges[] = ['from' => '', 'to' => ''];
        }
    }

    public function removeRange(int $index): void
    {
        Gate::authorize('manageSealedFormats');
        if (count($this->ranges) > 1) {
            unset($this->ranges[$index]);
            $this->ranges = array_values($this->ranges);
        }
    }

    public function save(): void
    {
        Gate::authorize('manageSealedFormats');
        try {
            $this->validate([
                'name' => 'required|string|max:100',
                'regex' => 'required|string|max:1000',
                'length' => 'required|integer|min:1|max:18|not_in:14',
                'prefixLength' => 'required|integer|min:0|lt:length',
                'ranges' => 'required|array|min:1|max:50',
                'ranges.*.from' => ['required', 'string', 'regex:/\A[0-9]{1,18}\z/'],
                'ranges.*.to' => ['required', 'string', 'regex:/\A[0-9]{1,18}\z/'],
                'cooperativeIds' => 'array',
                'cooperativeIds.*' => 'required|string|max:36|distinct',
            ], [
                'length.not_in' => 'Le format historique à 14 chiffres conserve sa validation actuelle.',
            ]);

            if ($this->regex[0] !== '^' || substr($this->regex, -1) !== '$'
                || @preg_match(SealedFormatPolicy::pattern($this->regex), '') === false) {
                throw ValidationException::withMessages(['regex' => 'Saisissez une expression valide, sans délimiteurs, commençant par ^ et finissant par $.']);
            }

            $definition = [
                'length' => (int) $this->length,
                'prefix_length' => (int) $this->prefixLength,
                'regex' => $this->regex,
                'ranges' => $this->ranges,
            ];
            foreach ($this->ranges as $index => $range) {
                if (! SealedFormatPolicy::matches($range['from'], $definition)
                    || ! SealedFormatPolicy::matches($range['to'], $definition)
                    || strcmp($range['from'], $range['to']) > 0
                    || substr($range['from'], 0, $definition['prefix_length']) !== substr($range['to'], 0, $definition['prefix_length'])) {
                    throw ValidationException::withMessages(["ranges.{$index}.from" => 'Les bornes doivent respecter la longueur, la regex, le préfixe commun et l’ordre début / fin.']);
                }
            }

            $count = 0;
            foreach (array_chunk($this->cooperativeIds, 500) as $ids) {
                $count += Agribusiness::whereIn('id', $ids)->count();
            }
            if ($count !== count($this->cooperativeIds)) {
                throw ValidationException::withMessages(['cooperativeIds' => 'Une coopérative sélectionnée est introuvable. Rechargez la liste.']);
            }

            DB::transaction(function () use ($definition) {
                $format = $this->editingCode
                    ? SealedFormat::where('code', $this->editingCode)->where('is_active', true)->lockForUpdate()->firstOrFail()
                    : new SealedFormat(['code' => 'format_' . Str::uuid()]);
                if ($format->exists && $format->length !== $definition['length']) {
                    throw ValidationException::withMessages(['length' => 'La longueur d’une règle existante ne peut pas changer. Créez une autre règle.']);
                }
                $format->fill($definition + ['name' => $this->name])->save();
                SealedFormatAuthorization::where('format', $format->code)->delete();
                foreach (array_chunk($this->cooperativeIds, 100) as $ids) {
                    SealedFormatAuthorization::insert(array_map(function ($id) use ($format) {
                        return ['agribusiness_id' => $id, 'format' => $format->code];
                    }, $ids));
                }
            });
        } catch (ValidationException $error) {
            $field = array_key_first($error->errors());
            $this->tab = strpos((string) $field, 'cooperativeIds') === 0 ? 'cooperatives' : 'format';
            throw $error;
        }

        app(SealedFormatRegistry::class)->forget();
        $this->emit('sealedFormatsUpdated');
        $this->closeModal();
    }

    public function render()
    {
        Gate::authorize('manageSealedFormats');
        $cooperatives = collect();
        $selectedCooperatives = collect();
        if ($this->tab !== 'cooperatives') {
            return view('livewire.sealeds.edit-sealed-format', compact('cooperatives', 'selectedCooperatives'));
        }
        $search = is_string($this->cooperativeSearch) ? substr($this->cooperativeSearch, 0, 100) : '';
        $cooperatives = Agribusiness::query()->when($search !== '', function ($query) use ($search) {
            $query->where(function ($query) use ($search) {
                $query->where('name', 'like', '%' . $search . '%')
                    ->orWhere('reference', 'like', '%' . $search . '%')
                    ->orWhere('sigle', 'like', '%' . $search . '%');
            });
        })->orderBy('name')->limit(25)->get(['id', 'name', 'reference']);

        foreach (array_chunk((array) $this->cooperativeIds, 500) as $ids) {
            $selectedCooperatives = $selectedCooperatives->merge(Agribusiness::whereIn('id', $ids)->get(['id', 'name', 'reference']));
        }
        return view('livewire.sealeds.edit-sealed-format', compact('cooperatives', 'selectedCooperatives'));
    }
}
