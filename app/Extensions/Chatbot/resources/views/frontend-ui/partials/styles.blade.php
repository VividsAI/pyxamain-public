@php
    $chatbotStylesheet = asset('vendor/chatbot/css/external-chatbot.css');
    $manifestPath = public_path('build/manifest.json');
    $manifestEntry = 'app/Extensions/Chatbot/resources/assets/scss/external-chatbot.scss';

    if (is_readable($manifestPath)) {
        $manifest = json_decode(file_get_contents($manifestPath), true);

        if (! empty($manifest[$manifestEntry]['file'])) {
            $chatbotStylesheet = asset('build/' . $manifest[$manifestEntry]['file']);
        }
    }
@endphp

<link
    rel="stylesheet"
    href="{{ $chatbotStylesheet }}"
/>
