<div>
    @if(! empty($mailMessage['greeting']))
        <p>{{ $mailMessage['greeting'] }}</p>
    @endif

    @foreach($mailMessage['introLines'] ?? [] as $line)
        <p>{{ $line }}</p>
    @endforeach

    @if(! empty($mailMessage['actionText']) && ! empty($mailMessage['actionUrl']))
        <p><a href="{{ $mailMessage['actionUrl'] }}">{{ $mailMessage['actionText'] }}</a></p>
    @endif

    @foreach($mailMessage['outroLines'] ?? [] as $line)
        <p>{{ $line }}</p>
    @endforeach

    @if(! empty($mailMessage['salutation']))
        <p>{{ $mailMessage['salutation'] }}</p>
    @endif
    @include('emails.partials.footer')
</div>
