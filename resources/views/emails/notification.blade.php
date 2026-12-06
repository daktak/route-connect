<div>
    <h1>{{ $data['title'] ?? config('app.name') }}</h1>
    <p>{{ $data['message'] ?? '' }}</p>

    @if(! empty($data['url']))
        <p><a href="{{ $data['url'] }}">View</a></p>
    @endif
    @include('emails.partials.footer')
</div>
