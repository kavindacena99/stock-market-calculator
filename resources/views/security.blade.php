<form method="post" action="/securities" class="fields">@csrf
@foreach(['symbol','company','exchange','sector'] as $name)<label>{{ ucfirst($name) }}<input name="{{ $name }}" value="{{ old($name) }}" @required(in_array($name,['symbol','company']))></label>@endforeach
<button>Add security</button></form>
