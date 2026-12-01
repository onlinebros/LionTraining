@extends('layouts.admin')

@section('title', 'Order #'.$lead->id.' · Audit Trail')
@section('page-title', 'Order #'.$lead->id.' · How the commission was worked out')

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('admin.commission-split.index') }}">Commission Split</a></li>
    <li class="breadcrumb-item active">Order #{{ $lead->id }}</li>
@endsection

@section('content')
@php
    $money = fn ($n) => '$'.number_format((float) $n, 2);
    $ev = $audit?->evidence;
    $roleLabel = ['buyer' => 'Bought', 'direct' => 'Direct', 'unilevel_1' => 'Unilevel L1', 'unilevel_2' => 'Unilevel L2',
                  'unilevel_3' => 'Unilevel L3', 'bypassed' => 'Skipped: unclaimed spot', 'above' => 'Above L3'];
    $recorded = $allocations->first();
@endphp
<div class="row">
    <div class="col-sm-12">

        {{-- The order and the record --}}
        <div class="card mb-3">
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <div class="text-muted small">Order</div>
                        <div class="fw-semibold">#{{ $lead->id }} · {{ $lead->public_ref }}</div>
                        <div>{{ $lead->productName() }}</div>
                    </div>
                    <div class="col-md-4">
                        <div class="text-muted small">Came in</div>
                        <div class="fw-semibold">{{ $ev['order']['came_in'] ?? $lead->converted_at?->format('Y-m-d H:i:s').' UTC' }}</div>
                        <div>{{ $ev['order']['buyer']['name'] ?? $lead->buyer?->name }} bought their own system</div>
                    </div>
                    <div class="col-md-4">
                        <div class="text-muted small">Split recorded</div>
                        @if($recorded)
                            <div class="fw-semibold">{{ $recorded->created_at->format('Y-m-d H:i') }} UTC</div>
                            <div>by {{ $recorded->createdBy?->name ?? 'a command run' }} · rule <code>{{ $recorded->rule }}</code></div>
                        @else
                            <div class="text-warning">Not split yet</div>
                        @endif
                    </div>
                </div>
                @if($ev)
                    <hr>
                    <div class="small text-muted"><strong>Rule applied:</strong> {{ $ev['rule'] }} Lineups as read from live on {{ $ev['read_from_live'] }}; times are UTC.</div>
                @endif
            </div>
        </div>

        @unless($ev)
            <div class="alert alert-warning">No audit trail was recorded with this order's split.</div>
        @endunless

        {{-- The money --}}
        <div class="card mb-3">
            <div class="card-header"><h5 class="mb-0">Where the $3,000 went</h5></div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Line</th><th>Paid to</th><th>Why</th><th class="text-end">Amount</th><th>Status</th></tr></thead>
                    <tbody>
                    @foreach($allocations as $a)
                        <tr class="{{ $a->status !== 'active' ? 'text-muted text-decoration-line-through' : '' }}">
                            <td class="text-nowrap">{{ $a->label() }}</td>
                            <td class="text-nowrap">{{ $a->payee?->name ?? 'Operations reserve' }}</td>
                            <td class="small text-muted">{{ $a->reason }}</td>
                            <td class="text-end text-nowrap">{{ $money($a->amount) }}</td>
                            <td>{{ $a->ledger ? ucfirst($a->ledger->status) : 'In reserve' }}</td>
                        </tr>
                    @endforeach
                    @foreach($launch as $award)
                        <tr>
                            <td class="text-nowrap">Launch special</td>
                            <td class="text-nowrap">{{ $award->earner?->name }}</td>
                            <td class="small text-muted">Place #{{ $award->place }} of the first 100, paid from breakage</td>
                            <td class="text-end text-nowrap">{{ $money($award->amount) }}</td>
                            <td>{{ ucfirst($award->ledger?->status ?? 'pending') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        @if($ev)
        {{-- Who is above the buyer --}}
        <div class="card mb-3">
            <div class="card-header"><h5 class="mb-0">Step 1 · Who is above the buyer</h5></div>
            <div class="card-body">
                <p class="small text-muted mb-2">From the buyer up to the top position. Unclaimed spots are skipped, so direct and unilevel go to the next real member up.</p>
                <ol class="mb-0">
                    @foreach($ev['upline'] as $u)
                        <li class="{{ $u['status'] === 'holding' ? 'text-muted' : '' }}">
                            {{ $u['id'] === 2 ? 'Quantum 3 Solution (top position)' : $u['name'] }}
                            <span class="badge {{ $u['role'] === 'bypassed' ? 'bg-light text-muted border' : ($u['role'] === 'buyer' ? 'bg-secondary' : 'bg-primary') }}">{{ $u['id'] === 2 && in_array($u['role'], ['direct','unilevel_1','unilevel_2','unilevel_3']) ? $roleLabel[$u['role']].' → owners\' pool' : ($roleLabel[$u['role']] ?? $u['role']) }}</span>
                        </li>
                    @endforeach
                </ol>
            </div>
        </div>

        {{-- Lineups at the minute of the order --}}
        <h5 class="mb-2">Step 2 · Each upline's lineup at {{ $ev['order']['came_in'] }}</h5>
        <p class="small text-muted">Everyone in an upline's lineup in the order they officially joined: when they claimed their spot, or when they signed up. Places 1 and 2 are qualifying; place 3 onward is the Pay Field 1 team. The row marked <span class="badge bg-warning text-dark">this order</span> is the line the sale came through.</p>
        @foreach($ev['lineups'] as $lu)
            @if(! empty($lu['top']))
                <div class="card mb-3"><div class="card-body small">
                    <strong>Quantum 3 Solution (top position)</strong> · the sale came through {{ $lu['line']['name'] }}'s line. Everything the top position receives goes to the owners' pool, so its lineup does not change any amount.
                </div></div>
                @continue
            @endif
            <div class="card mb-3">
                <div class="card-header d-flex justify-content-between flex-wrap gap-2">
                    <div><strong>{{ $lu['upline']['name'] }}</strong> · {{ $lu['size'] }} {{ Str::plural('person', $lu['size']) }} in lineup</div>
                    <div class="small">
                        {{ $lu['line']['name'] }} is <strong>#{{ $lu['position'] }}</strong>:
                        @if($lu['status'] === 'qualifying')
                            <span class="badge bg-secondary">qualifying place, no pay field from this line</span>
                        @else
                            <span class="badge bg-success">Pay Field 1 team</span>
                        @endif
                    </div>
                </div>
                <div class="card-body py-2 small">
                    @if($lu['pf1_open'])
                        Pay Field 1 open since {{ $lu['pf1_opened']['at'] }}, when {{ $lu['pf1_opened']['by'] }} took place #3.
                    @else
                        Pay Field 1 not open: needs 3 people in the lineup, has {{ $lu['size'] }}.
                    @endif
                    @forelse($lu['rotations'] as $r)
                        <br>Rotation {{ $r['on'] }}: {{ $r['moved'] ? $r['moved'].' moved from the front to the end.' : 'fewer than 2 in the lineup, nothing moved.' }}
                    @empty
                        <br>No rotation yet (the first is 2026-10-25).
                    @endforelse
                </div>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th class="text-end">#</th><th>Person</th><th>Officially joined</th><th>How</th><th>Place</th></tr></thead>
                        <tbody>
                        @foreach($lu['entries'] as $e)
                            <tr class="{{ $e['id'] === $lu['line']['id'] ? 'table-warning' : '' }}">
                                <td class="text-end">{{ $e['pos'] }}</td>
                                <td>{{ $e['name'] }} @if($e['id'] === $lu['line']['id'])<span class="badge bg-warning text-dark">this order</span>@endif</td>
                                <td class="text-nowrap">{{ $e['joined'] }}</td>
                                <td class="small">{{ $e['how'] === 'claimed spot' ? 'Claimed spot' : 'Signed up' }}{{ $e['via'] ? ' under '.$e['via'] : '' }}</td>
                                <td>{{ $e['role'] === 'qualifying' ? 'Qualifying' : 'Pay Field 1' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach

        {{-- Pay fields --}}
        <div class="card mb-3">
            <div class="card-header"><h5 class="mb-0">Step 3 · Where each pay field went</h5></div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Field</th><th>Went to</th><th>Why</th><th class="text-end">Amount</th></tr></thead>
                    <tbody>
                    @foreach($ev['pay_fields'] as $f)
                        <tr>
                            <td class="text-nowrap">Pay Field {{ $f['field'] }}{{ ! empty($f['last']) ? '–'.$f['last'] : '' }}</td>
                            <td class="text-nowrap">{{ $f['to']['name'] ?? 'Top position → owners\' pool' }}</td>
                            <td class="small text-muted">{{ $f['why'] }}</td>
                            <td class="text-end">{{ $money($f['amount']) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if(! empty($ev['cascade']))
                <div class="card-body small border-top">
                    @foreach($ev['cascade'] as $c)
                        <div>{{ $c['owner'] }}'s Pay Field {{ $c['field'] }} was open because {{ collect($c['opened_by'])->join(', ', ' and ') }} {{ count($c['opened_by']) === 1 ? 'is' : 'are' }} inside their Pay Field 1 lines with Pay Field 1 open.</div>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="card mb-3">
            <div class="card-body small">
                <strong>Owners' pool from this order:</strong> {{ $money($ev['owners_pool']) }}, which is everything that reached the top position (its unilevel lines and the pay fields nobody qualified for) less the $500 launch special paid from it. It is split John Crim, Michael Stern, Chuck Hanson and Larry Napier 22.5% each and Thomas Gallagher 10%.
            </div>
        </div>
        @endif

    </div>
</div>
@endsection
