<div
    class="lqd-cs-home pt-[--header-h] transition-all"
    :class="{
        'opacity-0 invisible pointer-events-none overflow-hidden': currentView !== 'home',
    }"
>
    <div class="container">
        @include('creative-suite::home.includes.generator-form')
        @include('creative-suite::home.includes.recent-grid')
        @include('creative-suite::home.includes.templates-grid')
        @include('creative-suite::home.includes.predefined-artboard')
    </div>
</div>
