<div>
    <h1>Ride invitation</h1>
    @php
        $ride = $invitation->ride;
    @endphp
    <p>
        {{ $invitation->inviter?->name ?? 'A ride organizer' }} invited you to
        <strong>{{ $ride?->title ?: $ride?->route?->name ?: 'a ride' }}</strong>
        @if($ride?->route?->name)
            using route <strong>{{ $ride->route->name }}</strong>
        @endif
        .
    </p>

    <p><a href="{{ $acceptUrl }}">View invitation</a></p>

    <p>
        Need an account? <a href="{{ $registerUrl }}">Create one</a>.
        Already registered? <a href="{{ $loginUrl }}">Log in</a>.
    </p>

    <p>
        This invitation was sent to {{ $invitation->inviteeEmail() }}.
        @if($invitation->expires_at)
            It expires {{ $invitation->expires_at->format('M j, Y g:i A') }}.
        @endif
    </p>

    <p>{{ config('app.name') }}: {{ url('/') }}</p>
</div>
