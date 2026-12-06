<div>
    <h1>Your {{ $frequency }} Route Connect summary</h1>

    @foreach($groups as $group)
        <h2>{{ $group['label'] }} ({{ count($group['items']) }})</h2>
        <ul>
            @foreach($group['items'] as $item)
                <li>
                    @if(! empty($item['url']))
                        <a href="{{ $item['url'] }}">{{ $item['title'] ?? $item['message'] ?? 'View notification' }}</a>
                    @else
                        {{ $item['title'] ?? $item['message'] ?? 'Notification' }}
                    @endif
                    @if(! empty($item['message']) && ! empty($item['title']))
                        <p>{{ $item['message'] }}</p>
                    @endif
                </li>
            @endforeach
        </ul>
    @endforeach
    @include('emails.partials.footer')
</div>
