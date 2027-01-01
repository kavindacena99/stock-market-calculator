@foreach($securities as $s)
<option value="{{ $s->id }}" @selected(session('selected',old('security_id',$trade?->security_id??request('security_id')))==$s->id)>{{ $s->symbol }} {{ $s->archived?'(archived)':'' }}</option>
@endforeach
