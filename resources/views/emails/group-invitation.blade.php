<div>
    <h1>Group invitation</h1>
    <p>
        {{ $invitation->inviter?->name ?? 'A group admin' }} invited you to join
        <strong>{{ $invitation->group?->name }}</strong>.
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
