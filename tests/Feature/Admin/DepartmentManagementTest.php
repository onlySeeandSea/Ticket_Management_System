<?php

namespace Tests\Feature\Admin;

use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DepartmentManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_edit_and_deactivate_departments(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test('pages::admin.departments')
            ->call('create')
            ->set('code', 'ccs')
            ->set('name', 'College of Computer Studies')
            ->call('save')
            ->assertHasNoErrors();

        $department = Department::where('code', 'CCS')->firstOrFail();
        $this->assertTrue($department->is_active);
        $this->assertDatabaseHas('audit_logs', ['event' => 'department.created', 'auditable_id' => $department->id]);

        Livewire::test('pages::admin.departments')
            ->call('edit', $department->id)
            ->set('name', 'College of Computing Studies')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('College of Computing Studies', $department->fresh()->name);
        $this->assertDatabaseHas('audit_logs', ['event' => 'department.updated', 'auditable_id' => $department->id]);

        Livewire::test('pages::admin.departments')->call('toggleActive', $department->id);

        $this->assertFalse($department->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', ['event' => 'department.deactivated', 'auditable_id' => $department->id]);
    }

    public function test_department_code_and_name_must_be_unique_and_valid(): void
    {
        Department::factory()->create(['code' => 'REG', 'name' => 'Office of the Registrar']);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test('pages::admin.departments')
            ->call('create')
            ->set('code', 'reg')
            ->set('name', 'Office of the Registrar')
            ->call('save')
            ->assertHasErrors(['code', 'name']);

        Livewire::test('pages::admin.departments')
            ->call('create')
            ->set('code', 'bad code!')
            ->set('name', 'Something')
            ->call('save')
            ->assertHasErrors(['code']);
    }

    public function test_inactive_departments_are_not_offered_at_registration(): void
    {
        Department::factory()->create(['name' => 'Active Office']);
        Department::factory()->inactive()->create(['name' => 'Closed Office']);

        $this->get(route('register'))
            ->assertOk()
            ->assertSee('Active Office')
            ->assertDontSee('Closed Office');
    }
}
