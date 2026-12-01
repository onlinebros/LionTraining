<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OperatingExpense;
use App\Models\OperationsReserveEntry;
use App\Models\Role;
use App\Models\User;
use App\Services\Commission\OperationsReserve;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * The operations reserve: what came in from orders, the company's expenses,
 * and who is owed for fronting them. Super admins only.
 */
class OperationsReserveController extends Controller
{
    public function __construct(private OperationsReserve $reserve) {}

    public function index(Request $request)
    {
        $status = $request->query('status');
        $expenses = OperatingExpense::with(['reimburseTo', 'createdBy', 'settledBy'])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByRaw("case status when 'owed' then 0 else 1 end")
            ->orderByDesc('incurred_on')->orderByDesc('id')
            ->paginate(50)->withQueryString();

        $owedByPerson = OperatingExpense::with('reimburseTo')
            ->where('status', OperatingExpense::STATUS_OWED)->get()
            ->groupBy(fn ($e) => $e->owedToName())
            ->map(fn ($rows) => ['count' => $rows->count(), 'amount' => (float) $rows->sum('amount')])
            ->sortByDesc('amount');

        $entries = OperationsReserveEntry::with(['vendorLead', 'expense'])->latest('id')->limit(100)->get();

        return view('admin.commissions.operations.index', [
            'summary'      => $this->reserve->summary(),
            'expenses'     => $expenses,
            'owedByPerson' => $owedByPerson,
            'entries'      => $entries,
            'people'       => $this->people(),
            'categories'   => (array) config('commission.expense_categories', []),
            'status'       => $status,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'incurred_on'       => ['required', 'date'],
            'description'       => ['required', 'string', 'max:255'],
            'vendor'            => ['nullable', 'string', 'max:120'],
            'category'          => ['nullable', 'string', 'max:60'],
            'amount'            => ['required', 'numeric', 'min:0.01', 'max:1000000'],
            'reimburse_to_id'   => ['nullable', 'integer', Rule::in($this->people()->pluck('id')->all())],
            'reimburse_to_name' => ['nullable', 'string', 'max:120'],
            'receipt_reference' => ['nullable', 'string', 'max:255'],
            'notes'             => ['nullable', 'string', 'max:2000'],
        ]);

        $expense = $this->reserve->recordExpense($data, $request->user());

        return redirect()->route('admin.commission-operations.index')->with('success', $expense->isOwed()
            ? sprintf('Recorded: $%s owed to %s.', number_format((float) $expense->amount, 2), $expense->owedToName())
            : sprintf('Recorded: $%s paid by the company, taken from the reserve.', number_format((float) $expense->amount, 2)));
    }

    public function reimburse(Request $request, OperatingExpense $expense)
    {
        $data = $request->validate([
            'reimbursement_method'    => ['required', 'string', 'max:60'],
            'reimbursement_reference' => ['nullable', 'string', 'max:120'],
            'reimbursed_on'           => ['nullable', 'date'],
        ]);

        try {
            $this->reserve->reimburse($expense, $data['reimbursement_method'], $data['reimbursement_reference'] ?? null, $data['reimbursed_on'] ?? null, $request->user());
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', sprintf('Marked reimbursed: $%s to %s.', number_format((float) $expense->amount, 2), $expense->owedToName()));
    }

    public function void(Request $request, OperatingExpense $expense)
    {
        $this->reserve->void($expense, $request->user());

        return back()->with('success', 'Expense voided.');
    }

    /** Owners and super admins: the people an expense can be owed to. */
    private function people()
    {
        $emails = array_map('strtolower', array_column((array) config('commission.owners', []), 'email'));

        return User::query()
            ->where(fn ($q) => $q->whereIn(DB::raw('lower(email)'), $emails)
                ->orWhereHas('role', fn ($r) => $r->where('name', Role::SUPER_ADMIN)))
            ->where('account_status', User::ACCOUNT_ACTIVE)
            ->orderBy('name')
            ->get(['id', 'name', 'email']);
    }
}
