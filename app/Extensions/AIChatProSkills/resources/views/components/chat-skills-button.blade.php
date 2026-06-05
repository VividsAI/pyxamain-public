@php
    $skillCreator = \App\Extensions\AIChatProSkills\System\Models\Skill::query()->where('source', 'seeded')->where('slug', 'skill-creator')->active()->first();
@endphp

@if ((bool) setting('ai_chat_pro_skills_enabled', '1'))
    <button
        class="lqd-generator-skills-trigger group"
        type="button"
        title="{{ __('Skills') }}"
        @click.prevent="window.dispatchEvent(new CustomEvent('open-skills-modal')); toggle(false)"
    >
        <x-tabler-clipboard class="size-4.5 shrink-0 opacity-75" />

        <span class="truncate">
            {{ __('Skills') }}
        </span>
    </button>

    @pushOnce('script')
        <script>
            window.__skillsAuth = {{ auth()->check() ? 'true' : 'false' }};
            window.__skillsPlan =
                {{ auth()->check() && (auth()->user()->isAdmin() || (auth()->user()->relationPlan && auth()->user()->relationPlan->checkOpenAiItem('ai_chat_pro_skills'))) ? 'true' : 'false' }};
            window.__skillsUploadLimit = {{ auth()->check() ? (int) (auth()->user()->skills_limit ?? 0) : 0 }};
            window.__skillsPersonalCount = {{ auth()->check() ? (int) \App\Extensions\AIChatProSkills\System\Models\Skill::query()->active()->personal(auth()->id())->count() : 0 }};
            window.__skillsIsAdmin = {{ auth()->check() && auth()->user()->isAdmin() ? 'true' : 'false' }};
            window.__skillCreatorId = {{ $skillCreator?->id ?? 'null' }};
            window.__skillsMaxActive = 2;
        </script>
    @endPushOnce
@endif
