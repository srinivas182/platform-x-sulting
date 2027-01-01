@foreach($m['paragraphs'] as $l){!! $l !!}

@endforeach
@if($m['button'] && $m['url']){!! $m['button'] !!}: {!! $m['url'] !!}

@endif
--
{!! $m['why'] !!}
@if($m['stop'])Stop these emails: {!! $m['stop'] !!}
@endif
{!! $legal !!}@if($address), {!! $address !!}@endif
