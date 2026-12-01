<?php

namespace Tests\Feature\Commission;

use App\Models\CommissionAllocation;
use App\Models\CommissionLedger;
use App\Models\OperationsReserveEntry;
use App\Models\User;
use App\Models\VendorLead;
use App\Services\Commission\OrderAllocator;
use App\Services\Vendor\VendorReferralService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * Replacing the flat 10% credit on an order with the commission plan's split
 * (owner, 2026-11-02): every line a pending credit, the operations line into
 * the reserve, the launch special left as it was, and nothing written unless
 * the whole thing adds up to our share.
 */
class OrderAllocationTest extends TestCase
{
    use RefreshDatabase;

    private User $top;

    private User $michael;

    private User $leszek;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-09-19 12:00:00');

        config()->set('vendors.vendors.plasmaguard.enabled', true);
        // The flat rate as it was before the plan, so orders arrive with the $300 credit to replace.
        config()->set('vendors.vendors.plasmaguard.commission.rate', 0.10);
        config()->set('vendors.vendors.plasmaguard.commission.basis', 'revenue_share');
        config()->set('vendors.vendors.plasmaguard.products.pro-in-duct.revenue_share_per_unit', 300000);

        $key = 'promotions.promotions.plasmaguard-pro-first-100';
        config()->set("{$key}.enabled", true);
        config()->set("{$key}.cap", 100);
        config()->set("{$key}.counts", 'units');
        config()->set("{$key}.starts_at", '2026-09-01 00:00:00');
        config()->set("{$key}.ends_at", null);
        config()->set("{$key}.bonus", ['enabled' => true, 'place_amount' => 500, 'pool_units' => 500, 'pool_per_unit' => 100, 'lock_days' => 60]);

        $this->top = User::factory()->create(['name' => 'Quantum 3 Solution', 'billing_exempt' => true]);
        $this->michael = User::factory()->create(['name' => 'Michael Stern', 'sponsor_id' => $this->top->id, 'billing_exempt' => true]);
        $this->leszek = User::factory()->create(['name' => 'Leszek Kudla', 'sponsor_id' => $this->michael->id, 'billing_exempt' => true]);
        $this->owner = User::factory()->create(['name' => 'Chuck Hanson', 'sponsor_id' => $this->top->id, 'billing_exempt' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_plan_split_replaces_the_flat_credit_and_keeps_the_launch_special(): void
    {
        $lead = $this->ownPurchase($this->leszek);
        $legacy = CommissionLedger::find($lead->commission_ledger_id);
        $this->assertEqualsWithDelta(300.0, (float) $legacy->amount, 0.001);

        app(OrderAllocator::class)->allocate($lead, $this->lines(), 'test-rule');

        // The flat 10% credit was never the plan: it is gone, not voided.
        $this->assertNull(CommissionLedger::find($legacy->id));
        $this->assertSame(0, CommissionLedger::where('status', 'voided')->count());
        $this->assertSame([
            'Chuck Hanson'  => 800.0,
            'Leszek Kudla'  => 500.0,   // launch special, untouched
            'Michael Stern' => 1500.0,
        ], $this->pending());

        $this->assertSame(200.0, (float) OperationsReserveEntry::active()->where('vendor_lead_id', $lead->id)->sum('amount'));
        $this->assertSame(4, CommissionAllocation::where('vendor_lead_id', $lead->id)->count());

        // The order now points at its direct credit, so the flat-rate path stays shut.
        $direct = CommissionAllocation::where('vendor_lead_id', $lead->id)->where('line', 'direct')->first();
        $this->assertSame($direct->commission_ledger_id, $lead->fresh()->commission_ledger_id);
        $pf1 = CommissionAllocation::where('vendor_lead_id', $lead->id)->where('line', 'pay_field_1')->first();
        $this->assertStringContainsString('Pay Field 1 · Leszek is #6 of 6', $pf1->ledger->notes);
    }

    public function test_nothing_is_written_unless_the_split_adds_up_to_our_share(): void
    {
        $lead = $this->ownPurchase($this->leszek);
        $lines = $this->lines();
        $lines[0]['amount'] = 900;

        try {
            app(OrderAllocator::class)->allocate($lead, $lines, 'test-rule');
            $this->fail('A split that does not add up was accepted.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('not our share of 3,000.00', $e->getMessage());
        }

        $this->assertSame(0, CommissionAllocation::count());
        $this->assertSame('pending', CommissionLedger::find($lead->commission_ledger_id)->status);
    }

    public function test_a_new_order_gets_no_flat_percentage(): void
    {
        $shipped = require config_path('vendors.php');
        config()->set('vendors.vendors.plasmaguard.commission.rate', $shipped['vendors']['plasmaguard']['commission']['rate']);

        $lead = $this->ownPurchase($this->leszek);

        $this->assertNull($lead->commission_ledger_id);
        $this->assertSame(['Leszek Kudla' => 500.0], $this->pending()); // only the launch special
    }

    public function test_an_order_is_only_allocated_once(): void
    {
        $lead = $this->ownPurchase($this->leszek);
        app(OrderAllocator::class)->allocate($lead, $this->lines(), 'test-rule');

        $this->assertSame(["Order {$lead->public_ref} is already allocated."], app(OrderAllocator::class)->problems($lead->fresh(), $this->lines()));
    }

    public function test_an_unclaimed_spot_cannot_be_a_payee(): void
    {
        $lead = $this->ownPurchase($this->leszek);
        $spot = User::factory()->create(['name' => 'Spot iHub-2886', 'account_status' => User::ACCOUNT_HOLDING]);
        $lines = $this->lines();
        $lines[0]['payee_id'] = $spot->id;

        $this->assertStringContainsString('cannot earn', app(OrderAllocator::class)->problems($lead, $lines)[0]);
    }

    public function test_an_approved_flat_credit_has_to_be_clawed_back_first(): void
    {
        $lead = $this->ownPurchase($this->leszek);
        CommissionLedger::find($lead->commission_ledger_id)->forceFill(['status' => 'approved'])->save();

        $this->assertStringContainsString('Claw it back', app(OrderAllocator::class)->problems($lead, $this->lines())[0]);
    }

    public function test_a_refund_voids_every_line_and_the_reserve_credit(): void
    {
        $lead = $this->ownPurchase($this->leszek);
        app(OrderAllocator::class)->allocate($lead, $this->lines(), 'test-rule');

        app(VendorReferralService::class)->refund($lead->fresh());

        $this->assertSame(0, CommissionAllocation::active()->count());
        $this->assertSame(0.0, (float) OperationsReserveEntry::active()->sum('amount'));
        $this->assertArrayNotHasKey('Michael Stern', $this->pending());
        $this->assertArrayNotHasKey('Chuck Hanson', $this->pending());
    }

    public function test_the_command_is_a_dry_run_unless_told_to_apply(): void
    {
        $lead = $this->ownPurchase($this->leszek);
        $file = tempnam(sys_get_temp_dir(), 'alloc');
        file_put_contents($file, json_encode(['rule' => 'test-rule', 'orders' => [[
            'lead'  => $lead->id,
            'lines' => array_map(fn ($l) => ['line' => $l['line'], 'payee' => $l['payee_id'] ? User::find($l['payee_id'])->email : null, 'amount' => $l['amount'], 'reason' => $l['reason']], $this->lines()),
        ]]]));

        $this->artisan('commission:allocate', ['file' => $file])->assertSuccessful();
        $this->assertSame(0, CommissionAllocation::count());

        $this->artisan('commission:allocate', ['file' => $file, '--apply' => true])->assertSuccessful();
        $this->assertSame(4, CommissionAllocation::count());

        // Running it again changes nothing and says why.
        $this->artisan('commission:allocate', ['file' => $file, '--apply' => true])->assertFailed();
        $this->assertSame(4, CommissionAllocation::count());

        unlink($file);
    }

    public function test_the_split_page_shows_who_is_owed_what(): void
    {
        $this->seed(\Database\Seeders\RoleSeeder::class);
        $lead = $this->ownPurchase($this->leszek);
        app(OrderAllocator::class)->allocate($lead, $this->lines(), 'test-rule');
        $admin = User::factory()->create(['name' => 'Owner Admin']);
        $admin->forceFill(['role_id' => \App\Models\Role::findByName('super_admin')->id, 'is_active' => true])->save();

        $this->actingAs($admin)->get(route('admin.commission-split.index'))
            ->assertOk()
            ->assertSeeInOrder(['Michael Stern', '$1,000.00', '$1,500.00'])
            ->assertSee('Leszek is #6 of 6 in your lineup')
            ->assertDontSee('Old 10% credit')
            ->assertDontSee('$300.00')
            ->assertSee('$3,000.00 of $3,000.00');
    }

    public function test_the_evidence_is_frozen_with_the_split_and_shown_as_its_audit_trail(): void
    {
        $this->seed(\Database\Seeders\RoleSeeder::class);
        $lead = $this->ownPurchase($this->leszek);
        $evidence = [
            'order' => ['lead' => $lead->id, 'came_in' => '2026-09-19 17:41:58 UTC', 'buyer' => ['id' => $this->leszek->id, 'name' => 'Leszek Kudla'], 'kind' => 'own purchase'],
            'rule' => 'Lineups in order of when each person officially joined.',
            'upline' => [
                ['id' => $this->leszek->id, 'name' => 'Leszek Kudla', 'status' => 'active', 'role' => 'buyer'],
                ['id' => $this->michael->id, 'name' => 'Michael Stern', 'status' => 'active', 'role' => 'direct'],
            ],
            'lineups' => [[
                'upline' => ['id' => $this->michael->id, 'name' => 'Michael Stern'], 'line' => ['id' => $this->leszek->id, 'name' => 'Leszek Kudla'],
                'position' => 3, 'size' => 3, 'status' => 'pay_field_1', 'pf1_open' => true,
                'pf1_opened' => ['at' => '2026-09-19 15:24:08 UTC', 'by' => 'Leszek Kudla'], 'rotations' => [],
                'entries' => [
                    ['pos' => 1, 'id' => 901, 'name' => 'Paul Taira', 'joined' => '2026-09-18 18:56:16 UTC', 'how' => 'claimed spot', 'via' => null, 'role' => 'qualifying'],
                    ['pos' => 2, 'id' => 902, 'name' => 'Brennys Aguilar', 'joined' => '2026-09-18 21:08:46 UTC', 'how' => 'claimed spot', 'via' => 'Spot iHub-68963', 'role' => 'qualifying'],
                    ['pos' => 3, 'id' => $this->leszek->id, 'name' => 'Leszek Kudla', 'joined' => '2026-09-19 15:24:08 UTC', 'how' => 'signed up', 'via' => null, 'role' => 'pay_field_1'],
                ],
            ]],
            'pay_fields' => [['field' => 1, 'to' => ['id' => $this->michael->id, 'name' => 'Michael Stern'], 'amount' => 500, 'why' => 'Leszek is #3 of 3']],
            'cascade' => [], 'owners_pool' => 800, 'read_from_live' => '2026-11-25',
        ];

        app(OrderAllocator::class)->allocate($lead, $this->lines(), 'test-rule', null, $evidence);

        $this->assertEquals($evidence, \App\Models\CommissionOrderAudit::where('vendor_lead_id', $lead->id)->sole()->evidence);

        $admin = User::factory()->create(['name' => 'Owner Admin']);
        $admin->forceFill(['role_id' => \App\Models\Role::findByName('super_admin')->id, 'is_active' => true])->save();
        $this->actingAs($admin)->get(route('admin.commission-split.show', $lead))
            ->assertOk()
            ->assertSeeInOrder(['Step 1', 'Michael Stern', 'Direct', 'Step 2', 'Paul Taira', 'Claimed spot', 'Brennys Aguilar', 'under Spot iHub-68963', 'Leszek Kudla', 'this order', 'Step 3', 'Pay Field 1'])
            ->assertSee('Pay Field 1 open since 2026-09-19 15:24:08 UTC');
    }

    /** Leszek's own purchase, as order #8: $1,000 direct + $500 PF1 to Michael, $800 to the pool, $200 operations, $500 launch. */
    private function lines(): array
    {
        return [
            ['line' => 'direct', 'payee_id' => $this->michael->id, 'amount' => 1000, 'reason' => "Leszek Kudla's own purchase; you are his sponsor"],
            ['line' => 'pay_field_1', 'payee_id' => $this->michael->id, 'amount' => 500, 'reason' => 'Leszek is #6 of 6 in your lineup'],
            ['line' => 'owner_share', 'payee_id' => $this->owner->id, 'amount' => 800, 'reason' => 'The whole pool, in this test'],
            ['line' => 'operations', 'payee_id' => null, 'amount' => 200, 'reason' => 'Kept by Q3 for operating costs'],
        ];
    }

    private function ownPurchase(User $buyer): VendorLead
    {
        Carbon::setTestNow(Carbon::now()->addMinute());
        $service = app(VendorReferralService::class);
        $lead = $service->capture('plasmaguard', 'pro-in-duct', $buyer, [
            'first_name' => 'Buyer'.Str::random(4),
            'email'      => $buyer->email,
            'quantity'   => 1,
        ]);

        $lead = $service->convert($lead, ['amount_total' => 600000, 'currency' => 'USD'], VendorLead::VIA_MANUAL);
        // Live orders carry our share as recorded at checkout.
        $lead->forceFill(['our_share_amount' => 300000])->save();

        return $lead->fresh();
    }

    /** @return array<string,float> */
    private function pending(): array
    {
        return CommissionLedger::where('status', 'pending')->credits()->with('earner')->get()
            ->groupBy(fn ($r) => $r->earner->name)
            ->map(fn ($rows) => round((float) $rows->sum('amount'), 4))
            ->sortKeys()->all();
    }
}
