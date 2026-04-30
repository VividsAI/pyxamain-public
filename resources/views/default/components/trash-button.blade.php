@php
    $base_class = 'lqd-fav-btn z-10 size-9';
@endphp

<x-button
    id="fav-btn-{{ $id }}"
    {{ $attributes->withoutTwMergeClasses()->twMerge($base_class, $attributes->get('class')) }}
    size="none"
    variant="ghost-shadow"
    @click.prevent="$ajax('{{ $deleteUrl }}', {
		method: 'post',
		body: { _token: '{{ csrf_token() }}', id: {{ $id }} },
		events: true,
	})"
    @ajax:missing="$event.preventDefault()"
    @ajax:after="(function () { const card = $el.closest('[data-prompt]'); if (card) { card.remove(); return; } const list = document.getElementById('lqd-prompt-list'); if (list && $el.parentElement) list.removeChild($el.parentElement); })()"
    href="#"
    title="{{ __('Delete') }}"
>
    <x-tabler-trash class="size-5" />
</x-button>
