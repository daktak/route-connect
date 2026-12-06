<div>
    @if(! empty($message['greeting']))
        <p>{{ $message['greeting'] }}</p>
    @endif

    @foreach($message['introLines'] ?? [] as $line)
        <p>{{ $line }}</p>
    @endforeach

    @if(! empty($message['actionText']) && ! empty($message['actionUrl']))
        <p><a href="{{ $message['actionUrl'] }}">{{ $message['actionText'] }}</a></p>
    @endif

    @foreach($message['outroLines'] ?? [] as $line)
        <p>{{ $line }}</p>
    @endforeach

    @if(! empty($message['salutation']))
        <p>{{ $message['salutation'] }}</p>
    @endif
</div>
