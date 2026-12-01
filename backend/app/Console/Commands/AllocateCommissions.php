<?php

namespace App\Console\Commands;

use App\Models\CommissionAllocation;
use App\Models\User;
use App\Models\VendorLead;
use App\Services\Commission\OrderAllocator;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Record the commission plan's split for vendor orders, from a reviewed file.
 *
 * The file (see database/data/commission/) lists, per order, every line of the
 * split with its payee and the reason a member will read. Payees are user ids,
 * or emails for accounts made after the file was written. Without --apply this
 * only shows what would be written and anything that would be refused.
 *
 * An order's optional `evidence` block (lineups at the minute of the order,
 * the upline walked, why each pay field went where it did) is frozen with
 * the split as its audit trail.
 *
 * Deletes the flat 10% credit an order got before the plan: the owners never
 * meant to pay it (2026-11-25). Launch-special rows are kept.
 */
class AllocateCommissions extends Command
{
    protected $signature = 'commission:allocate
        {file : JSON file of orders and their lines}
        {--apply : Write it. Without this, nothing is changed}
        {--actor= : Email of the admin recorded as having made the change}';

    protected $description = 'Record the commission plan split for vendor orders (dry run unless --apply)';

    public function handle(OrderAllocator $allocator): int
    {
        $path = (string) $this->argument('file');
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        if (! is_array($data) || empty($data['rule']) || ! is_array($data['orders'] ?? null)) {
            $this->error("Not a readable allocation file: {$path}");

            return self::FAILURE;
        }

        $actor = $this->option('actor') ? User::whereRaw('lower(email) = ?', [strtolower((string) $this->option('actor'))])->first() : null;
        if ($this->option('actor') && $actor === null) {
            $this->error('No account for --actor '.$this->option('actor'));

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $failed = false;

        foreach ($data['orders'] as $order) {
            $lead = VendorLead::find($order['lead'] ?? 0);
            if ($lead === null) {
                $this->error('Order '.($order['lead'] ?? '?').' not found.');
                $failed = true;

                continue;
            }

            try {
                $lines = array_map(fn (array $l) => [
                    'line'     => $l['line'],
                    'payee_id' => $this->payee($l['payee'] ?? null),
                    'amount'   => $l['amount'],
                    'reason'   => $l['reason'] ?? null,
                ], $order['lines']);
            } catch (RuntimeException $e) {
                $this->error("Order {$lead->id} ({$lead->public_ref}): ".$e->getMessage());
                $failed = true;

                continue;
            }

            $this->line('');
            $this->info("Order {$lead->id} · {$lead->public_ref}");
            $legacy = $allocator->legacyCredit($lead);
            if ($legacy !== null) {
                $this->line(sprintf('  delete ledger #%d  %s  $%s  (%s, old 10%% credit)', $legacy->id, $legacy->earner?->name, number_format((float) $legacy->amount, 2), $legacy->status));
            }
            foreach ($lines as $l) {
                $this->line(sprintf('  add    %-20s %-32s $%9s  %s',
                    CommissionAllocation::LINES[$l['line']] ?? $l['line'],
                    $l['payee_id'] ? User::find($l['payee_id'])?->name : '—',
                    number_format((float) $l['amount'], 2),
                    $l['reason'] ?? ''));
            }

            $problems = $allocator->problems($lead, $lines);
            if ($problems !== []) {
                foreach ($problems as $p) {
                    $this->error('  '.$p);
                }
                $failed = true;

                continue;
            }

            if ($apply) {
                $allocator->allocate($lead, $lines, (string) $data['rule'], $actor, $order['evidence'] ?? null);
                $this->info('  written');
            }
        }

        $this->line('');
        if (! $apply) {
            $this->comment('Dry run: nothing was changed. Re-run with --apply to write it.');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function payee(mixed $ref): ?int
    {
        if ($ref === null) {
            return null;
        }
        if (is_int($ref)) {
            return $ref;
        }
        $user = User::whereRaw('lower(email) = ?', [strtolower((string) $ref)])->first();
        if ($user === null) {
            throw new RuntimeException("no account with email {$ref}");
        }

        return $user->id;
    }
}
