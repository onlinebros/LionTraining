@extends('layouts.admin')

@section('title', 'Commission Split')
@section('page-title', 'Commission Split')

@section('breadcrumb')
    <li class="breadcrumb-item">Commissions</li>
    <li class="breadcrumb-item active">Commission Split</li>
@endsection

@section('content')
@php
    $money = fn ($n) => '$'.number_format((float) $n, 2);
    $dash = fn ($n) => $n > 0 ? '$'.number_format((float) $n, 2) : '–';
    $paid = collect($people)->contains(fn ($p) => isset($p['statuses']['paid']));
@endphp
<div class="row">
    <div class="col-sm-12">

        <div class="alert alert-light border mb-3">
            Each vendor order's share split under the commission plan. A person's place in a lineup is when they officially joined (claimed their spot or signed up); places 1 and 2 qualify them and place 3 onward is their Pay Field 1 team. The front place moves to the end on the 25th of each month, from 25 Oct 2026. Everything stays <strong>pending</strong> until the vendor pays us and a payout is approved.
        </div>

        @if($unallocated->isNotEmpty())
            <div class="alert alert-warning">
                {{ $unallocated->count() }} {{ Str::plural('order', $unallocated->count()) }} not split yet:
                {{ $unallocated->map(fn ($l) => '#'.$l->id.' ('.$l->converted_at?->format('M j').')')->join(', ') }}.
            </div>
        @endif

        <div class="row g-3 mb-3">
            <div class="col-6 col-lg"><div class="card h-100 mb-0"><div class="card-body">
                <div class="text-muted small">Our share of the orders</div>
                <h4 class="mb-0">{{ $money($totals['share']) }}</h4>
                <div class="text-muted small">{{ $leads->where('status', 'converted')->count() }} orders</div>
            </div></div></div>
            <div class="col-6 col-lg"><div class="card h-100 mb-0"><div class="card-body">
                <div class="text-muted small">Owed to members</div>
                <h4 class="mb-0">{{ $money($totals['members'] + $totals['launch']) }}</h4>
                <div class="text-muted small">direct, unilevel, pay fields, launch</div>
            </div></div></div>
            <div class="col-6 col-lg"><div class="card h-100 mb-0 border-primary"><div class="card-body">
                <div class="text-muted small">Owners' pool</div>
                <h4 class="mb-0 text-primary">{{ $money($totals['owners']) }}</h4>
                <div class="text-muted small">top position's lines and breakage, less the launch special</div>
            </div></div></div>
            <div class="col-6 col-lg"><div class="card h-100 mb-0"><div class="card-body">
                <div class="text-muted small">Operations reserve</div>
                <h4 class="mb-0">{{ $money($totals['operations']) }}</h4>
                <div class="text-muted small"><a href="{{ route('admin.commission-operations.index') }}">{{ $money($reserve['available']) }} left after what's owed</a></div>
            </div></div></div>
        </div>

        {{-- Who is owed what --}}
        <div class="card mb-3">
            <div class="card-header"><h5 class="mb-0">Who is owed what</h5></div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr>
                        <th>Person</th><th class="text-end">Direct</th><th class="text-end">Unilevel</th><th class="text-end">Pay fields</th>
                        <th class="text-end">Launch special</th><th class="text-end">Owners' share</th><th class="text-end">Total</th><th>Status</th>
                    </tr></thead>
                    <tbody>
                    @foreach($people as $p)
                        <tr>
                            <td>{{ $p['name'] }}</td>
                            <td class="text-end">{{ $dash($p['direct']) }}</td>
                            <td class="text-end">{{ $dash($p['unilevel']) }}</td>
                            <td class="text-end">{{ $dash($p['pay_fields']) }}</td>
                            <td class="text-end">{{ $dash($p['launch']) }}</td>
                            <td class="text-end">{{ $dash($p['owner_share']) }}</td>
                            <td class="text-end fw-semibold">{{ $money($p['total']) }}</td>
                            <td>
                                @foreach(array_keys($p['statuses']) as $s)
                                    <span class="badge {{ $s === 'paid' ? 'bg-success' : ($s === 'approved' ? 'bg-info' : 'bg-warning text-dark') }}">{{ ucfirst($s) }}</span>
                                @endforeach
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot class="table-light fw-semibold">
                        <tr>
                            <td>Everyone</td>
                            <td colspan="5"></td>
                            <td class="text-end">{{ $money(collect($people)->sum('total')) }}</td>
                            <td></td>
                        </tr>
                        <tr class="text-muted fw-normal">
                            <td>Operations reserve (kept)</td>
                            <td colspan="5"></td>
                            <td class="text-end">{{ $money($totals['operations']) }}</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        {{-- Order by order --}}
        <h5 class="mb-2">Order by order</h5>
        @foreach($leads as $lead)
            @php
                $lines = $allocations->get($lead->id, collect());
                $awards = $launch->get($lead->id, collect());
                $sum = $lines->where('status', 'active')->sum('amount') + $awards->sum('amount');
            @endphp
            <div class="card mb-3">
                <div class="card-header d-flex justify-content-between flex-wrap gap-2">
                    <div>
                        <strong>#{{ $lead->id }}</strong> · {{ $lead->converted_at?->format('M j, Y g:ia') }} ·
                        {{ $lead->buyer?->name ?? trim($lead->first_name.' '.$lead->last_name) }}
                        <span class="text-muted">{{ $lead->isOwnPurchase() ? 'bought their own system' : 'customer sale' }}</span>
                    </div>
                    <div>
                        @if($lead->status !== 'converted')
                            <span class="badge bg-secondary">{{ ucfirst($lead->status) }}</span>
                        @elseif($lines->isEmpty())
                            <span class="badge bg-warning text-dark">Not split yet</span>
                        @else
                            <span class="text-muted small">{{ $money($sum) }} of {{ $money($lead->our_share_amount / 100) }}</span>
                            · <a href="{{ route('admin.commission-split.show', $lead) }}" class="small">How this was worked out</a>
                        @endif
                    </div>
                </div>
                @if($lines->isNotEmpty() || $awards->isNotEmpty())
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Line</th><th>Paid to</th><th>Why</th><th class="text-end">Amount</th></tr></thead>
                        <tbody>
                        @foreach($lines as $a)
                            <tr class="{{ $a->status !== 'active' ? 'text-muted text-decoration-line-through' : '' }}">
                                <td class="text-nowrap">{{ $a->label() }}</td>
                                <td class="text-nowrap">{{ $a->payee?->name ?? 'Operations reserve' }}</td>
                                <td class="small text-muted">{{ $a->reason }}</td>
                                <td class="text-end text-nowrap">{{ $money($a->amount) }}</td>
                            </tr>
                        @endforeach
                        @foreach($awards as $award)
                            <tr>
                                <td class="text-nowrap">Launch special</td>
                                <td class="text-nowrap">{{ $award->earner?->name }}</td>
                                <td class="small text-muted">Place #{{ $award->place }} of the first 100, paid from breakage</td>
                                <td class="text-end text-nowrap">{{ $money($award->amount) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @endif
            </div>
        @endforeach

    </div>
</div>
@endsection
