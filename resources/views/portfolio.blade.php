<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ ucfirst($page) }} | Folio</title>
@vite(['resources/css/app.css','resources/js/app.js'])
</head><body class="{{ auth()->user()?->compact?'compact':'' }}">
@php
$nav=['dashboard'=>'Overview','holdings'=>'Holdings','trades'=>'Transactions','securities'=>'Securities','prices'=>'Prices','settings'=>'Settings'];
$amount=fn($v,$places=2)=>$v===null?'N/A':preg_replace('/\B(?=(\d{3})+(?!\d))/',',',explode('.',(string)App\Ledger::round($v,$places))[0]).($places?'.'.str_pad(explode('.',(string)App\Ledger::round($v,$places))[1]??'',$places,'0'):'');
$sign=fn($v)=>$v===null?0:bccomp((string)App\Ledger::round($v),'0',2);
$trade=$trade??null;
@endphp
<header><nav><a href="/" class="brand"><i></i>Folio</a>
@auth
@foreach($nav as $path=>$title)
<a href="/{{ $path }}" @class(['active'=>$page==$path||($page=='closed'&&$path=='holdings')])>{{ $title }}</a>
@endforeach
<form action="/logout" method="post">@csrf<button class="link">Sign out</button></form>
@endauth
</nav></header>
<main>
@if($errors->any())<section role="alert" class="loss">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</section>@endif
@if(session('message'))<section role="status">{{ session('message') }}</section>@endif
<div class="heading"><div><small>{{ today()->format('D, d M Y') }} &middot; Colombo &middot; LKR</small>
<h1>{{ $nav[$page]??(['login'=>'Owner sign in','edit'=>'Edit execution','new'=>'Record execution','detail'=>'Execution #'.$trade?->id,'closed'=>'Closed positions'][$page]??'') }}</h1></div>
@auth
@if(in_array($page,['holdings','trades','closed']))<a class="secondary" href="{{ request()->fullUrlWithQuery(['csv'=>1]) }}">Export CSV</a>@endif
<a class="button" href="/new">+ Add trade</a>
@endauth</div>
@if($page=='login')
<form class="card" method="post">@csrf<label>Email<input name="email" type="email" required></label><label>Password<input type="password" name="password" required></label><button>Sign in</button></form>
@else
@switch($page)
@case('dashboard')
<div class="metrics">
<article class="hero"><small>Market value &middot; priced holdings</small>
<h2>{{ $positions->count()>$missing?$amount($totals['market']):'N/A' }}</h2>
<a href="/prices">{{ $positions->count()-$missing }} of {{ $positions->count() }} priced &middot; {{ $missing }} missing &rarr;</a></article>
@foreach(['cost'=>'Remaining cost','realized'=>'Realized P/L','after'=>'Unrealized after fees'] as $k=>$title)
<article>{{ $title }}<h2>@if($k=='cost'){{ $amount($totals[$k]) }}@else @include('gain',['v'=>$k=='after'&&$positions->count()==$missing?null:$totals[$k]]) @endif</h2>
<small>{{ ['cost'=>'Includes buy charges','realized'=>'All sales','after'=>'Priced positions'][$k] }}</small></article>
@endforeach</div>
<div class="split"><section><div class="heading"><h3>Position values</h3><a href="/holdings">View holdings &rarr;</a></div>
<p><b class="key"></b> Cost basis &nbsp; <b class="key teal"></b> Manual market value</p>
@forelse($positions as $p)
@php($max=max((string)$p['cost'],(string)($p['market']??0),'0.01'))
<div class="bar"><strong>{{ $p['symbol'] }}</strong><div>
@foreach(['cost','market'] as $k)
@if(isset($p[$k]))<div class="track"><i class="{{ $k=='market'?'teal':'' }}" style="width:{{ bcdiv(bcmul($p[$k],100,16),$max,3) }}%"></i></div>
@else<a href="/prices">Add price</a>@endif
@endforeach</div><div>{{ $amount($p['cost']) }}<br>{{ $amount($p['market']??null) }}</div></div>
@if(isset($p['type']))<small>{{ $p['type'] }} &middot; {{ $p['observed'] }} &middot; {{ \Carbon\Carbon::parse($p['observed'])->diffForHumans() }}</small>@endif
@empty<p>No open positions. Record an executed buy to see its cost and value.</p>@endforelse
</section><section><h3>Trading result</h3><p>All realized gains plus priced holdings only</p>
@foreach(['before'=>'Unrealized before sale fees','estimated'=>'Estimated sale fees ('.auth()->user()->rate.'%)','after'=>'Unrealized after sale fees','result'=>'Combined after sale fees','paid'=>'Recorded charges already included'] as $key=>$title)
<div class="line">{{ $title }} <strong>
@if(in_array($key,['paid','estimated'])){{ $key=='estimated'&&$positions->count()==$missing?'N/A':$amount($totals[$key]) }}
@else @include('gain',['v'=>$positions->count()==$missing&&$key!='result'?null:$totals[$key]]) @endif
</strong></div>
@endforeach
<a href="/settings">Adjust fee estimate &rarr;</a></section></div>
@break
@case('closed')
@case('holdings')
<p><a href="/holdings">Open</a> &nbsp; <a href="/closed">Closed positions</a> &middot; Manual prices &middot; Returns after selling fees</p>
<section><table><thead><tr><th>Security / trades</th><th>Shares</th><th>Cost</th><th>Average</th><th>Price / observed</th><th>Market</th><th>Sale fees</th><th>Liquidation</th><th>P/L before</th><th>P/L after</th><th>Return %</th><th>Realized</th></tr></thead>
@forelse($positions as $id=>$p)
<tr><td><a href="/trades?security_id={{ $id }}&sort=asc">{{ $p['symbol'] }}</a></td><td>{{ $p['quantity'] }}</td><td>{{ $amount($p['cost']) }}</td><td>{{ $amount($p['average'],6) }}</td>
<td>{{ $p['price']??'Unknown' }}<br>{{ $p['type'] }} {{ $p['observed'] }}<br>{{ $p['observed']?\Carbon\Carbon::parse($p['observed'])->diffForHumans():'' }}</td>
@foreach(['market','estimated','liquidation'] as $key)<td>{{ $amount($p[$key]??null) }}</td>@endforeach
@foreach(['before','after','return','realized'] as $key)<td>@include('gain',['v'=>$p[$key]??null])</td>@endforeach</tr>
@empty<tr><td colspan="12">No positions in this view.</td></tr>@endforelse
</table></section>
@if($page=='holdings')<p>Cost {{ $amount($totals['cost']) }} &middot; Priced market value {{ $positions->count()>$missing?$amount($totals['market']):'N/A' }} &middot; {{ $missing }} missing. Totals round after summing. Rounded rows may differ by a cent.</p>@endif
@break
@case('trades')
<form class="fields"><label>Security<select name="security_id"><option value="">All securities</option>@include('options')</select></label>
<label>Side<select name="side"><option value="">Both</option>@foreach(['BUY','SELL'] as $side)<option @selected(request('side')==$side)>{{ $side }}</option>@endforeach</select></label>
@foreach(['from','to'] as $key)<label>{{ ucfirst($key) }}<input type="date" name="{{ $key }}" value="{{ request($key) }}"></label>@endforeach
<label>Order<select name="sort"><option value="desc">Newest first</option><option value="asc" @selected(request('sort')=='asc')>Oldest first</option></select></label><button>Filter</button><a href="/trades">Clear</a></form>
<section><table><thead><tr>@foreach(['ID','Date','Seq','Time','Security','Side','Shares','Unit','Gross','Fees','Net','Status'] as $column)<th>{{ $column }}</th>@endforeach</tr></thead>
@forelse($rows as $row)<tr>
@foreach(array_slice($row,0,12) as $key=>$value)<td><a href="/trades/{{ $row['id'] }}">{{ $value??'-' }}</a></td>@endforeach</tr>
@empty<tr><td colspan="12">No matching executions.</td></tr>@endforelse
@foreach($summary as $side=>$values)<tr><th colspan="8">{{ $side }} total</th>@foreach($values as $value)<th>{{ $amount($value) }}</th>@endforeach<th></th></tr>@endforeach
</table></section>{{ $rows->links() }}
@break
@case('detail')
<section><h3>{{ $trade->security->symbol }} &middot; {{ $trade->side }}</h3>
@foreach($trade->only(['day','sequence','execution','quantity','price','gross','mode','status','fees','net','settlement','reference','notes'])+$trade->items as $key=>$value)
<div class="line">{{ ucfirst($key) }} <strong>{{ $value }}</strong></div>
@endforeach
<a href="/trades/{{ $trade->id }}/edit">Edit execution</a>
<form action="/void/{{ $trade->id }}" method="post" onsubmit="return confirm('Void this execution and recalculate all later trades?')">@csrf<button class="danger">Void execution</button></form></section>
@break
@case('new')
@case('edit')
<details><summary>+ Quick add security</summary>@include('security')</details>
<form method="post" action="/trades/{{ $trade?->id }}" id="entry" class="card" @if($trade) onsubmit="return confirm('Save this correction and recalculate later trades?')" @endif>
@csrf
<input type="hidden" name="token" value="{{ old('token',Str::uuid()) }}">
<div class="fields"><label>Security<select name="security_id" required><option value="">Select symbol</option>@include('options')</select></label>
<label>Executed side<select name="side">@foreach(['BUY','SELL'] as $side)<option @selected(old('side',$trade?->side)==$side)>{{ $side }}</option>@endforeach</select></label>
@foreach(['day'=>'Trade date','sequence'=>'Day sequence','execution'=>'Time','quantity'=>'Shares','price'=>'Unit price'] as $field=>$label)
<label>{{ $label }}<input name="{{ $field }}" type="{{ ['day'=>'date','execution'=>'time'][$field]??'text' }}" value="{{ old($field,$field=='execution'?substr($trade?->execution??'',0,5):($trade?->$field??(['day'=>today()->toDateString(),'sequence'=>1][$field]??''))) }}" @required($field!='execution')></label>@endforeach</div>
<p>Same-day trades follow sequence, then ID. Time is informational.</p>
<div class="fields"><label>Charge entry<select name="mode"><option value="total">Total only</option><option value="breakdown" @selected(old('mode',$trade?->mode)=='breakdown')>Breakdown</option></select></label>
<label>Fee status<select name="status"><option value="confirmed">Confirmed</option><option value="estimated" @selected(old('status',$trade?->status)=='estimated')>Estimated</option></select></label>
<label id="combined">Contract charges<input name="fees" value="{{ old('fees',$trade?->fees) }}"></label></div>
<div class="fields" id="parts">
@foreach(App\Http\Requests\EntryRequest::COMPONENTS as $name)
<label>{{ $name }}<input name="items[{{ $name }}]" value="{{ old('items.'.$name,$trade?->items[$name]??'0') }}"></label>
@endforeach
@php($extra=collect($trade?->items)->filter(fn($v,$k)=>str_starts_with($k,'Other - ')))
<label>Other name<input name="label" value="{{ old('label',substr($extra->keys()->first()??'',8)) }}"></label><label>Other amount<input name="other" value="{{ old('other',$extra->first()) }}"></label></div>
<div class="fields">
@foreach(['reference'=>'Broker reference','settlement'=>'Settlement date','notes'=>'Notes'] as $field=>$label)
<label>{{ $label }}<input type="{{ $field=='settlement'?'date':'text' }}" name="{{ $field }}" value="{{ old($field,$trade?->$field) }}"></label>@endforeach</div>
<div class="line"><output></output><button>Save execution</button></div></form>
@break
@case('securities')
@include('security')
<section><table><tr><th>Symbol</th><th>Company</th><th>Exchange</th><th>Sector</th><th>Actions</th></tr>
@forelse($securities as $s)<tr><td>{{ $s->symbol }}</td><td>{{ $s->company }}</td><td>{{ $s->exchange }}</td><td>{{ $s->sector }}</td><td>
@foreach([$s->archived?'restore':'archive','delete'] as $action)<form class="inline" action="/securities/{{ $s->id }}/{{ $action }}" method="post">@csrf<button class="link">{{ ucfirst($action) }}</button></form>@endforeach</td></tr>
@empty<tr><td colspan="5">Add your first symbol above.</td></tr>@endforelse</table></section>
@break
@case('prices')
<p>Manual observations in Colombo time. The latest observation per symbol sets its valuation.</p>
<form class="fields" method="post">@csrf<label>Security<select name="security_id" required>@include('options')</select></label>
<label>Price<input name="price" required value="{{ old('price') }}"></label>
<label>Observed<input type="datetime-local" name="observed_at" value="{{ old('observed_at',now()->format('Y-m-d\TH:i')) }}" required></label>
<label>Quote type<select name="kind">@foreach(['Official close','Last trade','Bid','Manual assumption'] as $kind)<option @selected(old('kind')==$kind)>{{ $kind }}</option>@endforeach</select></label>
<label>Source<input name="source" value="{{ old('source') }}" required></label><button>Save price</button></form>
<section><table><tr><th>Symbol</th><th>Price</th><th>Observed</th><th>Age</th><th>Type</th><th>Source</th></tr>
@forelse($quotes as $quote)<tr><td>{{ $quote->symbol }}</td><td>{{ $quote->price }}</td><td>{{ $quote->observed_at }}</td><td>{{ \Carbon\Carbon::parse($quote->observed_at)->diffForHumans() }}</td><td>{{ $quote->kind }}</td><td>{{ $quote->source }}</td></tr>
@empty<tr><td colspan="6">No observations recorded.</td></tr>@endforelse</table></section>
@break
@case('settings')
<form class="card" method="post">@csrf<label>Estimated selling fee (%)<input name="rate" value="{{ old('rate',auth()->user()->rate) }}"></label>
<p>1.12% is illustrative. Match this estimate to your broker. Recorded charges stay fixed.</p>
<label>Table spacing<select name="compact"><option value="0">Comfortable</option><option value="1" @selected(auth()->user()->compact)>Compact</option></select></label><button>Save settings</button></form>
@endswitch
@endif
</main></body></html>

