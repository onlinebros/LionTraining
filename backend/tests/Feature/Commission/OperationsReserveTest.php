<?php

namespace Tests\Feature\Commission;

use App\Models\OperatingExpense;
use App\Models\OperationsReserveEntry;
use App\Models\Role;
use App\Models\User;
use App\Services\Commission\OperationsReserve;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The operations reserve (owner, 2026-11-02): $200 per order in, expenses out,
 * and a record of who fronted what until they are paid back.
 */
class OperationsReserveTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RoleSeeder::class);
        $this->owner = $this->user(Role::SUPER_ADMIN, 'Michael Stern');
        OperationsReserveEntry::create(['type' => 'credit', 'amount' => 1000, 'description' => 'Five orders']);
    }

    public function test_an_expense_someone_fronted_is_owed_until_reimbursed(): void
    {
        $this->actingAs($this->owner)->post(route('admin.commission-operations.store'), [
            'incurred_on'     => '2026-10-20',
            'description'     => 'Domain renewal',
            'amount'          => '120.50',
            'reimburse_to_id' => $this->owner->id,
        ])->assertRedirect()->assertSessionHas('success', 'Recorded: $120.50 owed to Michael Stern.');

        $reserve = app(OperationsReserve::class);
        $this->assertSame(['in' => 1000.0, 'out' => 0.0, 'balance' => 1000.0, 'owed' => 120.5, 'available' => 879.5], $reserve->summary());

        $expense = OperatingExpense::first();
        $this->actingAs($this->owner)->post(route('admin.commission-operations.reimburse', $expense), [
            'reimbursement_method'    => 'Zelle',
            'reimbursement_reference' => 'ZL-1',
        ])->assertRedirect();

        $this->assertSame('reimbursed', $expense->fresh()->status);
        $this->assertSame(['in' => 1000.0, 'out' => 120.5, 'balance' => 879.5, 'owed' => 0.0, 'available' => 879.5], $reserve->summary());
    }

    public function test_an_expense_the_company_paid_comes_straight_out_of_the_reserve(): void
    {
        app(OperationsReserve::class)->recordExpense(['incurred_on' => '2026-10-21', 'description' => 'Hosting', 'amount' => 48], $this->owner);

        $this->assertSame('company_paid', OperatingExpense::first()->status);
        $this->assertSame(952.0, app(OperationsReserve::class)->summary()['balance']);
    }

    public function test_someone_without_an_account_can_be_owed(): void
    {
        $expense = app(OperationsReserve::class)->recordExpense([
            'incurred_on' => '2026-10-22', 'description' => 'Booth deposit', 'amount' => 300, 'reimburse_to_name' => 'Pat Contractor',
        ], $this->owner);

        $this->assertSame('Pat Contractor', $expense->owedToName());
        $this->assertSame(300.0, app(OperationsReserve::class)->summary()['owed']);
    }

    public function test_voiding_a_paid_expense_puts_the_money_back(): void
    {
        $reserve = app(OperationsReserve::class);
        $expense = $reserve->recordExpense(['incurred_on' => '2026-10-21', 'description' => 'Typo', 'amount' => 999], $this->owner);
        $reserve->void($expense, $this->owner);

        $this->assertSame(1000.0, $reserve->summary()['balance']);
        $this->assertSame('void', $expense->fresh()->status);
    }

    public function test_only_super_admins_see_the_reserve(): void
    {
        $this->actingAs($this->owner)->get(route('admin.commission-operations.index'))
            ->assertOk()->assertSee('Operations Reserve')->assertSee('$1,000.00');

        $this->actingAs($this->user(Role::SUPPORT_ADMIN, 'Support Person'))
            ->get(route('admin.commission-operations.index'))->assertForbidden();
    }

    public function test_an_expense_cannot_be_owed_to_an_arbitrary_member(): void
    {
        $member = $this->user(Role::PAID_MEMBER, 'Random Member');

        $this->actingAs($this->owner)->post(route('admin.commission-operations.store'), [
            'incurred_on' => '2026-10-20', 'description' => 'x', 'amount' => '5', 'reimburse_to_id' => $member->id,
        ])->assertSessionHasErrors('reimburse_to_id');
    }

    private function user(string $role, string $name): User
    {
        $user = User::create(['name' => $name, 'email' => Str::slug($name).'-'.uniqid().'@example.com', 'password' => 'password']);
        $user->forceFill(['role_id' => Role::findByName($role)->id, 'is_active' => true, 'billing_exempt' => true])->save();

        return $user;
    }
}
