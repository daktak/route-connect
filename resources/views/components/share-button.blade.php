@props([
    'url',
    'title',
    'text' => '',
    'label' => 'Share',
])

<button
    type="button"
    x-data="shareLink({ url: @js($url), title: @js($title), text: @js($text), label: @js($label) })"
    x-show="isPwa"
    x-cloak
    @click="share()"
    :disabled="busy"
    :aria-label="copied ? 'Link copied' : ('Share ' + title)"
    {{ $attributes->merge(['class' => 'inline-flex items-center gap-2 px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-lg text-gray-700 dark:text-gray-300 font-medium hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors disabled:opacity-50']) }}
>
    <svg x-show="!copied" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.684 13.342C8.886 12.938 9 12.482 9 12c0-.482-.114-.938-.316-1.342m0 2.684a3 3 0 110-2.684m0 2.684l6.632 3.316m-6.632-6l6.632-3.316m0 0a3 3 0 105.367-2.684 3 3 0 00-5.367 2.684zm0 9.316a3 3 0 105.368 2.684 3 3 0 00-5.368-2.684z" />
    </svg>
    <svg x-show="copied" x-cloak class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
    </svg>
    <span x-text="copied ? 'Copied!' : label"></span>
    <span class="sr-only" aria-live="polite" x-text="copied ? 'Link copied to clipboard' : ''"></span>
</button>
