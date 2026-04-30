@php
    use App\Domains\Entity\EntityStats;
    $wordModels = EntityStats::word();
    $imageModels = EntityStats::image();
    $activePlanName = auth()->user()->activePlanName();
    $currentUser = auth()->user();
    $toBool = static function ($value): bool {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false;
    };
    $hasUnlimitedGpt4o = $toBool(data_get($currentUser?->entity_credits, 'openai.gpt-4o.isUnlimited', false));
    $hasUnlimitedFluxSchnell = $toBool($currentUser?->entity_credits['fal_ai']['flux/schnell']['isUnlimited'] ?? false);

    $team = Auth::user()->getAttribute('team');
    $teamManager = Auth::user()->getAttribute('teamManager');

    $hasUnlimitedWords = $hasUnlimitedGpt4o;
    $remainingWords = $wordModels->totalCredits();
    $userImageCredits = auth()->user()->image_credits ?? $imageModels->totalCredits();
    $usedWords = max(0, (int) $total_words);
    $totalAllocationWords = $hasUnlimitedWords ? null : max(1, $remainingWords + $usedWords);

    if ($hasUnlimitedWords) {
        $remainingPercentage = 100;
    } else {
        $remainingPercentage = round(($remainingWords / $totalAllocationWords) * 100, 2);
    }
    $remainingPercentage = max(0, min(100, $remainingPercentage));
    $usedPercentage = max(0, min(100, 100 - $remainingPercentage));
@endphp

@push('css')
    <style>
        .upgrade-card { background:#eef0f5; border:1px solid #e3e7ef; border-radius:14px; padding:22px; width:100%; max-width:none; margin:0 auto; font-family:-apple-system,"Segoe UI",sans-serif; }
        .card-header { display:flex; align-items:center; justify-content:space-between; margin-bottom:16px; }
        .card-header-left { display:flex; align-items:center; gap:9px; }
        .icon-wrap { width:32px; height:32px; background:#e6f8f9; border-radius:8px; display:flex; align-items:center; justify-content:center; flex-shrink:0; }
        .icon-wrap svg { width:16px; height:16px; }
        .card-title { font-size:15px; font-weight:700; color:#111827; }
        .plan-badge { font-size:11px; font-weight:700; padding:4px 10px; border-radius:20px; background:#e6f8f9; color:#0a7a88; letter-spacing:.02em; white-space:nowrap; }
        .renewal-row { display:flex; align-items:center; gap:6px; margin-bottom:18px; font-size:12.5px; color:#6b7280; }
        .renewal-dot { width:6px; height:6px; border-radius:50%; background:#f0c040; flex-shrink:0; }
        .renewal-row strong { color:#111827; font-weight:700; }
        .usage-section { background:#ffffff; border-radius:10px; padding:14px 16px; margin-bottom:14px; }
        .usage-label-row { display:flex; justify-content:space-between; align-items:center; margin-bottom:9px; }
        .usage-label { font-size:11px; color:#6b7280; font-weight:700; text-transform:uppercase; letter-spacing:.07em; }
        .usage-count { font-size:12px; color:#6b7280; }
        .usage-count strong { color:#111827; font-weight:700; }
        .bar-track { height:7px; background:#dcdcdc; border-radius:99px; overflow:hidden; margin-bottom:6px; }
        .bar-fill { height:100%; border-radius:99px; background:linear-gradient(90deg,#3ab5c6,#5b8fd9); width:0%; transition:width 1.3s cubic-bezier(0.16,1,0.3,1); }
        .bar-note { font-size:11px; color:#6b7280; }
        .stats-row { display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-bottom:16px; }
        .stat-card { background:#ffffff; border-radius:10px; padding:12px 14px; }
        .stat-label { font-size:10.5px; color:#6b7280; letter-spacing:.05em; text-transform:uppercase; font-weight:700; margin-bottom:4px; }
        .stat-value { font-size:21px; font-weight:800; color:#111827; line-height:1.1; }
        .stat-sub { font-size:11px; color:#6b7280; margin-top:2px; }
        .action-row { display:flex; gap:10px; }
        .action-item { flex:1; min-width:0; }
        .upgrade-btn-ghost { width:100%; flex:1; padding:10px 0; border-radius:8px; border:none; background:#111827; font-size:13px; font-weight:700; color:#fff; text-align:center; transition:background .15s; }
        .upgrade-btn-ghost:hover { background:#374151; }
        .upgrade-btn-primary { width:100%; flex:1; padding:10px 0; border-radius:8px; border:none; background:#1a9db0; font-size:13px; font-weight:700; color:#fff; display:flex; align-items:center; justify-content:center; gap:6px; transition:background .15s; letter-spacing:.01em; }
        .upgrade-btn-primary:hover { background:#157f90; }
        .upgrade-btn-primary svg { width:13px; height:13px; flex-shrink:0; }
    </style>
@endpush


    <div class="upgrade-card">
        <div class="card-header">
            <div class="card-header-left">
                <div class="icon-wrap">
                    <svg viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M10 2L12.5 7.5H18L13.5 11L15.5 17L10 13.5L4.5 17L6.5 11L2 7.5H7.5L10 2Z" fill="#3ab5c6" />
                    </svg>
                </div>
                <span class="card-title">{{ __('Your Plan') }}</span>
            </div>
            <span class="plan-badge">{{ $activePlanName ?? __('No Active Plan') }}</span>
        </div>

        <div class="renewal-row">
            <span class="renewal-dot"></span>
            <span>{{ __('Token renewal in') }} <strong>{{ getSubscriptionDaysLeft() }} {{ __('days') }}</strong></span>
        </div>

        <div class="usage-section">
            <div class="usage-label-row">
                <span class="usage-label">{{ __('Words') }}</span>
                <span class="usage-count">
                    @if ($hasUnlimitedWords)
                        <strong>{{ __('Unlimited') }}</strong>
                    @else
                        <strong>{{ number_format($remainingWords) }}</strong> / {{ number_format($totalAllocationWords) }}
                    @endif
                </span>
            </div>
            <div class="bar-track">
                <div class="bar-fill" id="words-bar"></div>
            </div>
            <div class="bar-note">
                {{ $hasUnlimitedWords ? __('Unlimited plan') : number_format($remainingPercentage, 1) . '% ' . __('remaining') }}
            </div>
        </div>

        <div class="stats-row">
            <div class="stat-card">
                <div class="stat-label">{{ __('Used') }}</div>
                <div class="stat-value">{{ number_format($usedPercentage, 1) }}%</div>
                <div class="stat-sub">{{ __('of total allocation') }}</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">{{ __('Images') }}</div>
                <div class="stat-value">
                    {{ $hasUnlimitedFluxSchnell ? __('Unlimited') : number_format((float) $userImageCredits) }}
                </div>
                @if (!$hasUnlimitedFluxSchnell)
                <div class="stat-sub">{{ __('tokens left') }}</div>
                    
                @endif
            </div>
        </div>

        <div class="action-row">
            <div class="action-item">
                <x-credit-list
                    showType="button"
                    modal-trigger-pos="block"
                    modal-trigger-variant="none"
                    expanded-modal-trigger
                    trigger_label="{{ __('View credits') }}"
                    class:modal-trigger="upgrade-btn-ghost"
                />
            </div>
                <div class="action-item">
                    <x-button
                        class="upgrade-btn-primary hover:translate-y-0 hover:shadow-none"
                        variant="none"
                        href="{{ route('dashboard.user.payment.subscription') }}"
                    >
                        <svg viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M8 2v12M3 7l5-5 5 5" stroke="#fff" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                        {{ __('Upgrade plan') }}
                    </x-button>
                </div>
        </div>
    </div>

@push('script')
    <script>
        document.addEventListener("DOMContentLoaded", function() {
            "use strict";
            const wordsBar = document.getElementById('words-bar');
            if (wordsBar) {
                setTimeout(function () {
                    wordsBar.style.width = '{{ $remainingPercentage }}%';
                }, 300);
            }
        });
    </script>
@endpush
