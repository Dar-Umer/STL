<?php

namespace App\Livewire\Admin;

use App\Models\Lab;
use App\Models\LabChemical;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class InventoryManager extends Component
{
    use AuthorizesRequests, WithPagination;

    public $search = '';
    #[Locked]
    public $labId = '';
    public $showAddForm = false;
    public $showStockForm = false;
    public $showHistory = false;
    public $historyChemical = null;

    #[Locked]
    public $editId = null;
    public $name = '';
    public $sku = '';
    public $unit = '';
    public $minimumStock = '';
    public $selectedLab = '';

    #[Locked]
    public $stockChemicalId = '';
    public $stockQuantity = '';
    public $stockNotes = '';

    private function authorizeChemicalAccess(LabChemical $c): void
    {
        $this->authorize('manage-inventory');
        $user = auth()->user();
        if (!$user->hasRole('Admin') && (!$user->lab_id || $c->lab_id !== $user->lab_id)) {
            abort(403, 'Unauthorized access to another lab chemical.');
        }
    }

    public function mount()
    {
        $this->authorize('manage-inventory');
        $user = auth()->user();
        if (!$user->hasRole('Admin')) {
            $this->labId = $user->lab_id;
        }
    }

    public function render()
    {
        $this->authorize('manage-inventory');

        $query = LabChemical::with('lab')
            ->when($this->labId, fn($q) => $q->where('lab_id', $this->labId))
            ->when($this->search, fn($q) => $q->where(function ($q) {
                $q->where('name', 'like', "%{$this->search}%")
                  ->orWhere('sku', 'like', "%{$this->search}%");
            }))
            ->latest();

        return view('livewire.admin.inventory-manager', [
            'chemicals' => $query->paginate(15),
            'labs' => Lab::orderBy('name')->get(),
        ])->layout('layouts.app');
    }

    public function openAdd()
    {
        $this->resetForm();
        $this->showAddForm = true;
    }

    public function edit($id)
    {
        $c = LabChemical::findOrFail($id);
        $this->authorizeChemicalAccess($c);
        $this->editId = $c->id;
        $this->name = $c->name;
        $this->sku = $c->sku;
        $this->unit = $c->unit;
        $this->minimumStock = $c->minimum_stock;
        $this->selectedLab = $c->lab_id;
        $this->showAddForm = true;
    }

    public function save()
    {
        $this->authorize('manage-inventory');
        $this->validate([
            'name' => 'required|string|max:255',
            'sku' => ['required', 'string', 'max:255', \Illuminate\Validation\Rule::unique('lab_chemicals', 'sku')->ignore($this->editId)],
            'unit' => 'required|string|max:50',
            'minimumStock' => 'nullable|numeric|min:0',
            'selectedLab' => auth()->user()->hasRole('Admin') ? 'required|exists:labs,id' : '',
        ]);

        if ($this->editId) {
            $c = LabChemical::findOrFail($this->editId);
            $this->authorizeChemicalAccess($c);
            $c->update([
                'name' => $this->name,
                'sku' => $this->sku,
                'unit' => $this->unit,
                'minimum_stock' => $this->minimumStock ?: null,
                'lab_id' => auth()->user()->hasRole('Admin') ? $this->selectedLab : auth()->user()->lab_id,
            ]);
            session()->flash('success', 'Chemical updated.');
        } else {
            LabChemical::create([
                'lab_id' => auth()->user()->hasRole('Admin') ? $this->selectedLab : auth()->user()->lab_id,
                'name' => $this->name,
                'sku' => $this->sku,
                'unit' => $this->unit,
                'minimum_stock' => $this->minimumStock ?: null,
            ]);
            session()->flash('success', 'Chemical added.');
        }

        $this->showAddForm = false;
        $this->resetForm();
    }

    public function toggleActive($id)
    {
        $c = LabChemical::findOrFail($id);
        $this->authorizeChemicalAccess($c);
        $c->update(['is_active' => !$c->is_active]);
    }

    public function openStockForm($chemicalId)
    {
        $c = LabChemical::findOrFail($chemicalId);
        $this->authorizeChemicalAccess($c);
        $this->stockChemicalId = $c->id;
        $this->stockQuantity = '';
        $this->stockNotes = '';
        $this->showStockForm = true;
    }

    public function addStock()
    {
        $this->authorize('manage-inventory');
        $this->validate([
            'stockQuantity' => 'required|numeric|min:0.01',
            'stockNotes' => 'nullable|string|max:500',
        ]);

        $chemical = LabChemical::findOrFail($this->stockChemicalId);
        $this->authorizeChemicalAccess($chemical);
        $quantity = (float) $this->stockQuantity;

        \DB::transaction(function () use ($chemical, $quantity) {
            $locked = LabChemical::where('id', $chemical->id)->lockForUpdate()->firstOrFail();
            $before = (float) $locked->current_stock;
            $after = $before + $quantity;
            $locked->increment('current_stock', $quantity);
            $locked->stockMovements()->create([
                'type' => 'in',
                'quantity' => $quantity,
                'balance_before' => $before,
                'balance_after' => $after,
                'notes' => $this->stockNotes ?: 'Manual stock addition',
                'created_by' => auth()->id(),
            ]);
        });

        session()->flash('success', 'Stock added.');
        $this->showStockForm = false;
    }

    public function openHistory($chemicalId)
    {
        $c = LabChemical::with('stockMovements.creator')->findOrFail($chemicalId);
        $this->authorizeChemicalAccess($c);
        $this->historyChemical = $c;
        $this->showHistory = true;
    }

    public function closeHistory()
    {
        $this->showHistory = false;
        $this->historyChemical = null;
    }

    private function resetForm()
    {
        $this->editId = null;
        $this->name = '';
        $this->sku = '';
        $this->unit = '';
        $this->minimumStock = '';
        $this->selectedLab = '';
    }
}
