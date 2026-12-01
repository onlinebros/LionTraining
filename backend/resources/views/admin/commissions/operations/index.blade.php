@extends('layouts.admin')

@section('title', 'Operations Reserve')
@section('page-title', 'Operations Reserve')

@section('breadcrumb')
    <li class="breadcrumb-item">Commissions</li>
    <li class="breadcrumb-item active">Operations Reserve</li>
@endsection

@section('content')
@php $money = fn ($n) => '$'.number_format((float) $n, 2); @endphp
<div class="row">
    <div class="col-sm-12">

        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif

        {{-- Where the reserve stands --}}
        <div class="row g-3 mb-3">
            <div class="col-6 col-lg">
                <div class="card h-100 mb-0"><div class="card-body">
                    <div class="text-muted small">In from orders</div>
                    <h4 class="mb-0">{{ $money($summary['in']) }}</h4>
                    <div class="text-muted small">$200 kept from each order</div>
                </div></div>
            </div>
            <div class="col-6 col-lg">
                <div class="card h-100 mb-0"><div class="card-body">
                    <div class="text-muted small">Paid out</div>
                    <h4 class="mb-0">{{ $money($summary['out']) }}</h4>
                    <div class="text-muted small">reimbursed or paid directly</div>
                </div></div>
            </div>
            <div class="col-6 col-lg">
                <div class="card h-100 mb-0"><div class="card-body">
                    <div class="text-muted small">Balance</div>
                    <h4 class="mb-0">{{ $money($summary['balance']) }}</h4>
                    <div class="text-muted small">in less paid out</div>
                </div></div>
            </div>
            <div class="col-6 col-lg">
                <div class="card h-100 mb-0 {{ $summary['owed'] > 0 ? 'border-warning' : '' }}"><div class="card-body">
                    <div class="text-muted small">Owed to people</div>
                    <h4 class="mb-0">{{ $money($summary['owed']) }}</h4>
                    <div class="text-muted small">expenses not yet reimbursed</div>
                </div></div>
            </div>
            <div class="col-12 col-lg">
                <div class="card h-100 mb-0 {{ $summary['available'] < 0 ? 'border-danger' : '' }}"><div class="card-body">
                    <div class="text-muted small">Left after paying what's owed</div>
                    <h4 class="mb-0 {{ $summary['available'] < 0 ? 'text-danger' : '' }}">{{ $money($summary['available']) }}</h4>
                    <div class="text-muted small">{{ $summary['available'] < 0 ? 'the reserve can\'t cover everything owed yet' : 'the reserve covers everything owed' }}</div>
                </div></div>
            </div>
        </div>

        @if($owedByPerson->isNotEmpty())
        <div class="card mb-3">
            <div class="card-header"><h6 class="mb-0">Who is owed reimbursement</h6></div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Person</th><th class="text-end">Expenses</th><th class="text-end">Owed</th></tr></thead>
                    <tbody>
                    @foreach($owedByPerson as $name => $row)
                        <tr><td>{{ $name }}</td><td class="text-end">{{ $row['count'] }}</td><td class="text-end">{{ $money($row['amount']) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @endif

        {{-- Add an expense --}}
        <div class="card mb-3">
            <div class="card-header"><h6 class="mb-0">Record an expense</h6></div>
            <div class="card-body">
                <form action="{{ route('admin.commission-operations.store') }}" method="POST" class="row g-2 align-items-end">
                    @csrf
                    <div class="col-md-2">
                        <label class="form-label form-label-sm" for="incurred_on">Date</label>
                        <input type="date" id="incurred_on" name="incurred_on" value="{{ old('incurred_on', now()->toDateString()) }}" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label form-label-sm" for="description">What it was for</label>
                        <input type="text" id="description" name="description" value="{{ old('description') }}" maxlength="255" class="form-control form-control-sm" placeholder="e.g. Domain renewal, q3.life" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label form-label-sm" for="vendor">Paid to</label>
                        <input type="text" id="vendor" name="vendor" value="{{ old('vendor') }}" maxlength="120" class="form-control form-control-sm" placeholder="Vendor">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label form-label-sm" for="category">Category</label>
                        <select id="category" name="category" class="form-select form-select-sm">
                            <option value="">—</option>
                            @foreach($categories as $c)
                                <option value="{{ $c }}" @selected(old('category') === $c)>{{ $c }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label form-label-sm" for="amount">Amount ($)</label>
                        <input type="number" id="amount" name="amount" value="{{ old('amount') }}" step="0.01" min="0.01" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label form-label-sm" for="reimburse_to_id">Who paid it (to reimburse)</label>
                        <select id="reimburse_to_id" name="reimburse_to_id" class="form-select form-select-sm">
                            <option value="">The company paid it directly</option>
                            @foreach($people as $p)
                                <option value="{{ $p->id }}" @selected((string) old('reimburse_to_id') === (string) $p->id)>{{ $p->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label form-label-sm" for="reimburse_to_name">…or someone without an account</label>
                        <input type="text" id="reimburse_to_name" name="reimburse_to_name" value="{{ old('reimburse_to_name') }}" maxlength="120" class="form-control form-control-sm" placeholder="Name">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label form-label-sm" for="receipt_reference">Receipt</label>
                        <input type="text" id="receipt_reference" name="receipt_reference" value="{{ old('receipt_reference') }}" maxlength="255" class="form-control form-control-sm" placeholder="Invoice number or link">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label form-label-sm" for="notes">Notes</label>
                        <input type="text" id="notes" name="notes" value="{{ old('notes') }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-1">
                        <button class="btn btn-primary btn-sm w-100">Add</button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Expenses --}}
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h5 class="mb-0">Expenses</h5>
                <div class="btn-group btn-group-sm">
                    <a href="{{ route('admin.commission-operations.index') }}" class="btn btn-outline-secondary {{ ! $status ? 'active' : '' }}">All</a>
                    <a href="{{ route('admin.commission-operations.index', ['status' => 'owed']) }}" class="btn btn-outline-secondary {{ $status === 'owed' ? 'active' : '' }}">Owed</a>
                    <a href="{{ route('admin.commission-operations.index', ['status' => 'reimbursed']) }}" class="btn btn-outline-secondary {{ $status === 'reimbursed' ? 'active' : '' }}">Reimbursed</a>
                    <a href="{{ route('admin.commission-operations.index', ['status' => 'company_paid']) }}" class="btn btn-outline-secondary {{ $status === 'company_paid' ? 'active' : '' }}">Company paid</a>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Date</th><th>Expense</th><th>Category</th><th class="text-end">Amount</th><th>Owed to</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    @forelse($expenses as $e)
                        <tr>
                            <td class="text-nowrap">{{ $e->incurred_on->format('M j, Y') }}</td>
                            <td>
                                {{ $e->description }}
                                @if($e->vendor)<span class="text-muted"> · {{ $e->vendor }}</span>@endif
                                @if($e->receipt_reference)<div class="small text-muted">Receipt: {{ $e->receipt_reference }}</div>@endif
                                @if($e->notes)<div class="small text-muted">{{ $e->notes }}</div>@endif
                            </td>
                            <td>{{ $e->category ?? '—' }}</td>
                            <td class="text-end text-nowrap">{{ $money($e->amount) }}</td>
                            <td>{{ $e->owedToName() ?? '—' }}</td>
                            <td>
                                @switch($e->status)
                                    @case('owed') <span class="badge bg-warning text-dark">Owed</span> @break
                                    @case('reimbursed') <span class="badge bg-success">Reimbursed</span>
                                        <div class="small text-muted">{{ $e->reimbursed_on?->format('M j') }} · {{ $e->reimbursement_method }}{{ $e->reimbursement_reference ? ' · '.$e->reimbursement_reference : '' }}</div> @break
                                    @case('company_paid') <span class="badge bg-info">Company paid</span> @break
                                    @default <span class="badge bg-secondary">Void</span>
                                @endswitch
                            </td>
                            <td class="text-end text-nowrap">
                                @if($e->isOwed())
                                    <form action="{{ route('admin.commission-operations.reimburse', $e) }}" method="POST" class="d-inline-flex gap-1 align-items-center">
                                        @csrf
                                        <label class="visually-hidden" for="method-{{ $e->id }}">Method</label>
                                        <select id="method-{{ $e->id }}" name="reimbursement_method" class="form-select form-select-sm" style="width:auto" required>
                                            <option>Bank transfer</option><option>Check</option><option>Zelle</option><option>Stripe payout</option><option>Other</option>
                                        </select>
                                        <label class="visually-hidden" for="ref-{{ $e->id }}">Reference</label>
                                        <input id="ref-{{ $e->id }}" name="reimbursement_reference" class="form-control form-control-sm" style="width:9rem" placeholder="Reference">
                                        <button class="btn btn-success btn-sm">Mark reimbursed</button>
                                    </form>
                                @endif
                                @if($e->status !== 'void')
                                    <form action="{{ route('admin.commission-operations.void', $e) }}" method="POST" class="d-inline" onsubmit="return confirm('Void this expense? Anything it took from the reserve goes back.')">
                                        @csrf
                                        <button class="btn btn-outline-danger btn-sm">Void</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted py-4">No expenses recorded yet. Add the first one above.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if($expenses->hasPages())<div class="card-footer">{{ $expenses->links() }}</div>@endif
        </div>

        {{-- Reserve movements --}}
        <div class="card">
            <div class="card-header"><h6 class="mb-0">Reserve movements</h6></div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>When</th><th>What</th><th class="text-end">In</th><th class="text-end">Out</th><th>Status</th></tr></thead>
                    <tbody>
                    @forelse($entries as $m)
                        <tr class="{{ $m->status !== 'active' ? 'text-muted' : '' }}">
                            <td class="text-nowrap">{{ $m->created_at->format('M j, Y') }}</td>
                            <td>{{ $m->description }}</td>
                            <td class="text-end">{{ $m->type === 'credit' ? $money($m->amount) : '' }}</td>
                            <td class="text-end">{{ $m->type === 'debit' ? $money($m->amount) : '' }}</td>
                            <td>{{ $m->status === 'active' ? '' : 'voided' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">Nothing has come into the reserve yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</div>
@endsection
