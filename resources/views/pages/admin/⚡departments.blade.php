<?php

use App\Enums\Permission;
use App\Models\Department;
use App\Services\AuditLogger;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Departments')] class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Locked]
    public ?int $editingId = null;

    public string $code = '';

    public string $name = '';

    public string $description = '';

    public bool $is_active = true;

    public function mount(): void
    {
        $this->authorize(Permission::DepartmentsManage->value);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function departments()
    {
        $this->authorize(Permission::DepartmentsManage->value);

        return Department::query()
            ->withCount(['users', 'tickets'])
            ->when($this->search !== '', function (Builder $q) {
                $term = '%'.str_replace(['%', '_'], ['\%', '\_'], $this->search).'%';
                $q->where(fn (Builder $q) => $q->where('name', 'like', $term)->orWhere('code', 'like', $term));
            })
            ->orderBy('name')
            ->paginate(15);
    }

    public function create(): void
    {
        $this->authorize(Permission::DepartmentsManage->value);
        $this->resetForm();
        Flux::modal('department-form')->show();
    }

    public function edit(int $id): void
    {
        $this->authorize(Permission::DepartmentsManage->value);
        $department = Department::findOrFail($id);

        $this->resetValidation();
        $this->editingId = $department->id;
        $this->code = $department->code;
        $this->name = $department->name;
        $this->description = $department->description ?? '';
        $this->is_active = $department->is_active;

        Flux::modal('department-form')->show();
    }

    public function save(AuditLogger $audit): void
    {
        $this->authorize(Permission::DepartmentsManage->value);

        $this->code = Str::upper(trim($this->code));

        $validated = $this->validate([
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9\-]+$/', Rule::unique(Department::class)->ignore($this->editingId)],
            'name' => ['required', 'string', 'max:150', Rule::unique(Department::class)->ignore($this->editingId)],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ], ['code.regex' => __('Use letters, numbers and dashes only.')]);

        $validated['description'] = $validated['description'] ?: null;

        if ($this->editingId) {
            $department = Department::findOrFail($this->editingId);
            $department->update($validated);
            $audit->logChanges('department.updated', $department);
        } else {
            $department = Department::create($validated);
            $audit->log('department.created', $department, new: $validated);
        }

        Flux::modal('department-form')->close();
        Flux::toast(variant: 'success', text: __('Department saved.'));
        $this->resetForm();
    }

    public function toggleActive(int $id, AuditLogger $audit): void
    {
        $this->authorize(Permission::DepartmentsManage->value);

        $department = Department::findOrFail($id);
        $department->update(['is_active' => ! $department->is_active]);
        $audit->log($department->is_active ? 'department.activated' : 'department.deactivated', $department);

        Flux::toast(text: $department->is_active ? __('Department activated.') : __('Department deactivated.'));
    }

    private function resetForm(): void
    {
        $this->reset('editingId', 'code', 'name', 'description', 'is_active');
        $this->resetValidation();
    }
}; ?>

<section class="w-full space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Departments') }}</flux:heading>
            <flux:subheading>{{ __('Colleges and offices that requesters belong to. Used for routing and reports.') }}</flux:subheading>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="create">{{ __('New department') }}</flux:button>
    </div>

    <div class="max-w-sm">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search departments…')" :aria-label="__('Search departments')" />
    </div>

    @if ($this->departments->isEmpty())
        <div class="rounded-xl border border-dashed border-zinc-300 p-10 text-center dark:border-zinc-700">
            <flux:icon.building-office-2 class="mx-auto size-8 text-zinc-400" />
            <flux:heading class="mt-3">{{ $search ? __('No departments match your search') : __('No departments yet') }}</flux:heading>
            @unless ($search)
                <flux:text class="mt-1">{{ __('Add the colleges and offices of your university so requesters can select them.') }}</flux:text>
                <flux:button variant="primary" size="sm" class="mt-4" wire:click="create">{{ __('Add the first department') }}</flux:button>
            @endunless
        </div>
    @else
        <flux:table :paginate="$this->departments">
            <flux:table.columns>
                <flux:table.column>{{ __('Code') }}</flux:table.column>
                <flux:table.column>{{ __('Name') }}</flux:table.column>
                <flux:table.column class="max-sm:hidden">{{ __('Users') }}</flux:table.column>
                <flux:table.column class="max-sm:hidden">{{ __('Tickets') }}</flux:table.column>
                <flux:table.column>{{ __('Status') }}</flux:table.column>
                <flux:table.column><span class="sr-only">{{ __('Actions') }}</span></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->departments as $department)
                    <flux:table.row :key="$department->id">
                        <flux:table.cell class="font-mono text-xs">{{ $department->code }}</flux:table.cell>
                        <flux:table.cell>
                            <div class="font-medium text-zinc-800 dark:text-white">{{ $department->name }}</div>
                            @if ($department->description)
                                <div class="text-xs text-zinc-500">{{ $department->description }}</div>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell class="max-sm:hidden">{{ $department->users_count }}</flux:table.cell>
                        <flux:table.cell class="max-sm:hidden">{{ $department->tickets_count }}</flux:table.cell>
                        <flux:table.cell>
                            <flux:badge size="sm" :color="$department->is_active ? 'green' : 'zinc'">
                                {{ $department->is_active ? __('Active') : __('Inactive') }}
                            </flux:badge>
                        </flux:table.cell>
                        <flux:table.cell align="end">
                            <flux:dropdown align="end">
                                <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" :aria-label="__('Actions for :name', ['name' => $department->name])" />
                                <flux:menu>
                                    <flux:menu.item icon="pencil-square" wire:click="edit({{ $department->id }})">{{ __('Edit') }}</flux:menu.item>
                                    <flux:menu.item
                                        :icon="$department->is_active ? 'pause-circle' : 'play-circle'"
                                        wire:click="toggleActive({{ $department->id }})"
                                        wire:confirm="{{ $department->is_active ? __('Deactivate :name? It will no longer appear in registration and ticket forms.', ['name' => $department->name]) : __('Reactivate :name?', ['name' => $department->name]) }}"
                                    >
                                        {{ $department->is_active ? __('Deactivate') : __('Activate') }}
                                    </flux:menu.item>
                                </flux:menu>
                            </flux:dropdown>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif

    <flux:modal name="department-form" class="w-full max-w-md">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId ? __('Edit department') : __('New department') }}</flux:heading>
            <flux:input wire:model="code" :label="__('Code')" placeholder="CCS" required />
            <flux:input wire:model="name" :label="__('Name')" placeholder="College of Computer Studies" required />
            <flux:textarea wire:model="description" :label="__('Description')" rows="2" />
            <flux:switch wire:model="is_active" :label="__('Active')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
