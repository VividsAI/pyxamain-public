@extends('panel.layout.app', ['disable_tblr' => true])
@section('title', __('Credit Usage'))

@push('css')
    <link
        href="{{ custom_theme_url('/assets/libs/select2/select2.min.css') }}"
        rel="stylesheet"
    />
    <style>
        .video-usage-page {
            @apply mx-auto w-full max-w-[1280px];
        }

        .video-usage-page-header {
            @apply mb-5 rounded-2xl border border-black/5 bg-gradient-to-r from-white to-[#faf8ff] p-5 shadow-sm md:mb-6 md:p-6;
        }

        .video-usage-page-header-title {
            @apply m-0 text-xl font-semibold md:text-2xl;
        }

        .video-usage-page-header-subtitle {
            @apply m-0 mt-1 text-sm text-foreground/60;
        }

        .video-usage-filters {
            @apply mb-6 rounded-2xl border border-black/5 bg-white p-4 shadow-sm md:p-5;
        }

        .video-usage-filters-grid {
            @apply grid grid-cols-1 gap-3 md:grid-cols-12;
        }

        .video-usage-filter-user {
            @apply md:col-span-6 lg:col-span-7;
        }

        .video-usage-filter-date {
            @apply md:col-span-3 lg:col-span-2;
        }

        .video-usage-filter-flow {
            @apply md:col-span-6 lg:col-span-2;
        }

        .video-usage-filter-actions {
            @apply md:col-span-12 lg:col-span-1;
        }

        .video-usage-filters .lqd-input-label {
            @apply mb-1.5 block text-2xs font-medium text-foreground/70;
        }

        .video-usage-filters .form-control,
        .video-usage-filters .select2-container .select2-selection--single {
            height: 42px !important;
            border-radius: 12px !important;
        }

        .video-usage-filters .select2-container .select2-selection--single {
            border: 1px solid hsl(var(--foreground) / 12%) !important;
            display: flex !important;
            align-items: center !important;
        }

        .video-usage-filters .select2-container .select2-selection__rendered {
            line-height: 40px !important;
            padding-left: 12px !important;
            color: hsl(var(--foreground) / 75%) !important;
        }

        .video-usage-filters .select2-container .select2-selection__arrow {
            height: 40px !important;
            right: 8px !important;
        }

        .video-usage-card {
            @apply rounded-2xl border border-black/5 bg-white p-4 shadow-sm md:p-5;
        }

        .video-usage-table-wrap {
            @apply overflow-hidden rounded-2xl border border-black/5 bg-white shadow-sm;
        }

        .video-usage-kpi-value {
            @apply m-0 text-3xl font-bold leading-none tracking-tight text-foreground md:text-4xl;
        }

        .video-usage-kpi-label {
            @apply mb-2 text-xs font-semibold uppercase tracking-[0.08em] text-foreground/85;
        }

        .video-usage-table-empty {
            @apply py-8 text-center text-sm text-foreground/70;
        }

        .video-usage-status-badge {
            @apply inline-flex items-center rounded-full border px-2.5 py-1 text-2xs font-medium;
        }

        .video-usage-status-badge--ok {
            @apply border-emerald-200 bg-emerald-50 text-emerald-700;
        }

        .video-usage-status-badge--danger {
            @apply border-rose-200 bg-rose-50 text-rose-700;
        }

        .video-usage-model {
            @apply inline-block rounded-lg bg-foreground/5 px-2 py-1 text-2xs;
        }

        .video-usage-logs-head {
            @apply flex flex-wrap items-center justify-between gap-2 border-b border-black/5 px-4 py-3;
        }

        .video-usage-logs-meta {
            @apply text-xs text-foreground/60;
        }

    </style>
@endpush

@section('content')
    <div class="py-10">
        <div class="video-usage-page">
            <div class="video-usage-page-header">
                <div>
                    <h2 class="video-usage-page-header-title">{{ __('Credit Usage') }}</h2>
                    <p class="video-usage-page-header-subtitle">{{ __('Track deducted and refunded credits by source, user, and date range.') }}</p>
                </div>
            </div>

            <form
                id="video-credit-usage-form"
                method="GET"
                action="{{ route('dashboard.admin.users.video_credit_usage') }}"
                class="video-usage-filters"
            >
                <div class="video-usage-filters-grid">
                    <div class="lqd-input-container video-usage-filter-user">
                        <label class="lqd-input-label">{{ __('Type') }} <span class="text-red-600">*</span></label>
                        <select
                            name="log_type"
                            class="lqd-input form-control rounded-input w-full"
                            required
                        >
                            <option value="video" @selected(($logType ?? 'video') === 'video')>{{ __('Video') }}</option>
                            <option value="image" @selected(($logType ?? 'video') === 'image')>{{ __('AI Image Pro') }}</option>
                            <option value="chat_image" @selected(($logType ?? 'video') === 'chat_image')>{{ __('AI Chat Pro Image') }}</option>
                            <option value="chat" @selected(($logType ?? 'video') === 'chat')>{{ __('Chat') }}</option>
                        </select>
                    </div>

                    <div class="lqd-input-container video-usage-filter-user">
                        <label class="lqd-input-label">{{ __('User') }} <span class="text-red-600">*</span></label>
                        <select
                            id="video-usage-user-id"
                            name="user_id"
                            class="form-control select2-user-filter"
                            required
                        >
                            <option value="">{{ __('Select user') }}</option>
                            <option value="all" @selected(($isAllUsers ?? false) === true)>{{ __('All Users') }}</option>
                            @foreach ($usersForFilter as $filterUser)
                                <option value="{{ $filterUser->id }}" @selected((string) request('user_id') === (string) $filterUser->id)>
                                    {{ $filterUser->email }} - {{ trim(($filterUser->name ?? '') . ' ' . ($filterUser->surname ?? '')) ?: '-' }} (#{{ $filterUser->id }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="lqd-input-container video-usage-filter-date">
                        <label class="lqd-input-label">{{ __('From Date') }} <span class="text-red-600">*</span></label>
                        <input
                            id="video_usage_from"
                            type="date"
                            name="video_usage_from"
                            class="lqd-input form-control rounded-input w-full"
                            value="{{ $videoUsageFrom ?? '' }}"
                            required
                        >
                    </div>

                    <div class="lqd-input-container video-usage-filter-date">
                        <label class="lqd-input-label">{{ __('To Date') }} <span class="text-red-600">*</span></label>
                        <input
                            id="video_usage_to"
                            type="date"
                            name="video_usage_to"
                            class="lqd-input form-control rounded-input w-full"
                            value="{{ $videoUsageTo ?? '' }}"
                            required
                        >
                        <p id="video-usage-date-rule-hint" class="mt-1 text-2xs text-foreground/60">
                            {{ __('Tip: For All Users, date range is limited to today and previous 44 days.') }}
                        </p>
                        <p id="video-usage-date-rule-error" class="mt-1 hidden text-2xs text-red-600"></p>
                    </div>

                    @if (($logType ?? 'video') !== 'chat')
                        <div class="lqd-input-container video-usage-filter-flow">
                            <label class="lqd-input-label">{{ __('Credit Type') }}</label>
                            <select
                                name="credit_flow"
                                class="lqd-input form-control rounded-input w-full"
                            >
                                <option value="deducted" @selected(($creditFlow ?? 'deducted') === 'deducted')>{{ __('Deducted') }}</option>
                                <option value="refunded" @selected(($creditFlow ?? 'deducted') === 'refunded')>{{ __('Refunded') }}</option>
                            </select>
                        </div>
                    @endif

                    <div class="video-usage-filter-actions flex w-full flex-wrap items-center gap-2 md:justify-end md:pt-7 lg:flex-col lg:items-stretch lg:justify-end lg:pt-0">
                        <x-button type="submit" class="mt-2 min-w-32">
                            <x-tabler-search class="size-4" />
                            {{ __('Filter') }}
                        </x-button>
                        <x-button
                            href="{{ route('dashboard.admin.users.video_credit_usage') }}"
                            variant="ghost-shadow"
                            class="mt-2 min-w-28 rounded-xl"
                        >
                            {{ __('Reset') }}
                        </x-button>
                    </div>
                </div>
            </form>

            @if (!empty($filtersComplete))
                <div class="mb-5 grid grid-cols-1 gap-4 lg:grid-cols-12">
                    <div class="video-usage-card lg:col-span-4">
                        <p class="video-usage-kpi-label">
                            @if (($creditFlow ?? 'deducted') === 'refunded')
                                {{ __('Credits refunded in range') }}
                            @else
                                {{ __('Credits deducted in range') }}
                            @endif
                        </p>
                        @if ($videoCreditsUsedInRange !== null)
                            <p class="video-usage-kpi-value">
                                {{ number_format((int) $videoCreditsUsedInRange) }}
                            </p>
                        @endif
                    </div>

                    <div class="video-usage-card lg:col-span-8">
                        <h3 class="mb-3 text-sm font-semibold">
                            @if (($creditFlow ?? 'deducted') === 'refunded')
                                {{ __('Credits per day (refunded)') }}
                            @else
                                {{ __('Credits per day (deducted)') }}
                            @endif
                        </h3>
                        <div
                            id="video-usage-chart-daily"
                            class="min-h-[300px] w-full [&_.apexcharts-legend-text]:!m-0 [&_.apexcharts-legend-text]:!pe-2 [&_.apexcharts-legend-text]:ps-2 [&_.apexcharts-legend-text]:!text-foreground"
                        ></div>
                    </div>
                </div>
            @endif

            <div class="video-usage-table-wrap">
                <div class="video-usage-logs-head">
                    <h3 class="m-0 text-sm font-semibold">{{ __('Detailed Credit Logs') }}</h3>
                    @if (!empty($filtersComplete))
                        <p class="video-usage-logs-meta m-0">
                            {{ __('Showing') }} {{ $videoUsageLogs->count() }} {{ __('of') }} {{ $videoUsageLogs->total() }} {{ __('records') }}
                        </p>
                    @endif
                </div>
                <x-table>
                    <x-slot:head>
                        <tr>
                            <th>{{ __('ID') }}</th>
                            <th>{{ __('Type') }}</th>
                            <th>{{ __('User') }}</th>
                            <th>{{ __('Model') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th>{{ __('Credits') }}</th>
                            <th>{{ __('Refunded') }}</th>
                            <th>{{ __('Created At') }}</th>
                            <th>{{ __('Refunded At') }}</th>
                        </tr>
                    </x-slot:head>
                    <x-slot:body class="text-xs">
                        @if (empty($filtersComplete))
                            <tr>
                                <td colspan="9" class="video-usage-table-empty">
                                    {{ __('Choose a type, user, and date range, then click Filter to load logs.') }}
                                </td>
                            </tr>
                        @else
                            @forelse ($videoUsageLogs as $usage)
                                <tr>
                                    <td>{{ $usage->id }}</td>
                                    <td>{{ $logTypeConfig[$usage->usage_type]['label'] ?? ucfirst(str_replace('_', ' ', (string) $usage->usage_type)) }}</td>
                                    <td>
                                        <div class="font-medium">{{ $usage->user_email ?? '-' }}</div>
                                        <div class="opacity-60">
                                            {{ trim(($usage->user_name ?? '') . ' ' . ($usage->user_surname ?? '')) ?: '-' }}
                                            / #{{ $usage->user_id ?? '-' }}
                                        </div>
                                    </td>
                                    <td>
                                        <span class="video-usage-model">{{ $usage->model_display ?? $usage->model ?? '-' }}</span>
                                    </td>
                                    <td>{{ $usage->status ?: '-' }}</td>
                                    <td class="font-semibold">{{ (int) ($usage->model_credit_cost ?? 0) }}</td>
                                    <td>
                                        @if (!empty($usage->video_credits_restored_at))
                                            <span class="video-usage-status-badge video-usage-status-badge--danger">{{ __('Yes') }}</span>
                                        @else
                                            <span class="video-usage-status-badge video-usage-status-badge--ok">{{ __('No') }}</span>
                                        @endif
                                    </td>
                                    <td>{{ optional($usage->created_at)->toDateTimeString() }}</td>
                                    <td>{{ optional($usage->video_credits_restored_at)->toDateTimeString() ?: '-' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="video-usage-table-empty">
                                        {{ __('No credit log records found for this range.') }}
                                    </td>
                                </tr>
                            @endforelse
                        @endif
                    </x-slot:body>
                </x-table>
            </div>

            @if (!empty($filtersComplete) && $videoUsageLogs->total() > 0)
                <div class="mt-2 flex items-center justify-end border-t border-black/5 pt-4">
                    <div class="m-0 ms-auto p-0">{{ $videoUsageLogs->links() }}</div>
                </div>
            @endif
        </div>
    </div>
@endsection

@push('script')
    <script src="{{ custom_theme_url('/assets/libs/select2/select2.min.js') }}"></script>
    @if (!empty($filtersComplete))
        <script src="{{ custom_theme_url('/assets/libs/apexcharts/dist/apexcharts.min.js') }}"></script>
    @endif
    <script>
        (() => {
            const toYmd = (d) => {
                const yyyy = d.getFullYear();
                const mm = String(d.getMonth() + 1).padStart(2, '0');
                const dd = String(d.getDate()).padStart(2, '0');
                return `${yyyy}-${mm}-${dd}`;
            };

            const addDays = (ymd, days) => {
                if (!ymd) return '';
                const d = new Date(`${ymd}T00:00:00`);
                if (Number.isNaN(d.getTime())) return '';
                d.setDate(d.getDate() + days);
                return toYmd(d);
            };

            const enforceDateRangeRules = () => {
                const userInput = document.getElementById('video-usage-user-id');
                const fromInput = document.getElementById('video_usage_from');
                const toInput = document.getElementById('video_usage_to');
                const hintEl = document.getElementById('video-usage-date-rule-hint');
                const errorEl = document.getElementById('video-usage-date-rule-error');
                if (!userInput || !fromInput || !toInput) {
                    return;
                }

                const isAllUsers = userInput.value === 'all';
                if (!isAllUsers) {
                    fromInput.removeAttribute('min');
                    fromInput.removeAttribute('max');
                    toInput.removeAttribute('min');
                    toInput.removeAttribute('max');
                    if (hintEl) hintEl.classList.add('hidden');
                    if (errorEl) {
                        errorEl.classList.add('hidden');
                        errorEl.textContent = '';
                    }
                    return;
                }
                if (hintEl) hintEl.classList.remove('hidden');

                const today = new Date();
                const minAllowedFrom = new Date();
                minAllowedFrom.setDate(minAllowedFrom.getDate() - 44);
                const todayStr = toYmd(today);
                const minAllowedFromStr = toYmd(minAllowedFrom);

                const fromValue = fromInput.value;
                const toValue = toInput.value;

                fromInput.setAttribute('min', minAllowedFromStr);
                fromInput.setAttribute('max', todayStr);
                toInput.setAttribute('min', minAllowedFromStr);
                toInput.setAttribute('max', todayStr);

                if (fromValue && fromValue < minAllowedFromStr) {
                    fromInput.value = minAllowedFromStr;
                }
                if (toValue && toValue > todayStr) {
                    toInput.value = todayStr;
                }

                if (fromValue && toValue) {
                    const currentFrom = fromInput.value || fromValue;
                    const maxTo = addDays(currentFrom, 44);
                    if (maxTo && toValue > maxTo) {
                        toInput.value = maxTo;
                    }
                }

                if (errorEl) {
                    errorEl.classList.add('hidden');
                    errorEl.textContent = '';
                }
            };

            const validateBeforeSubmit = () => {
                const userInput = document.getElementById('video-usage-user-id');
                const fromInput = document.getElementById('video_usage_from');
                const toInput = document.getElementById('video_usage_to');
                const errorEl = document.getElementById('video-usage-date-rule-error');
                if (!userInput || !fromInput || !toInput) {
                    return true;
                }

                if (userInput.value !== 'all') {
                    if (errorEl) {
                        errorEl.classList.add('hidden');
                        errorEl.textContent = '';
                    }
                    return true;
                }

                const from = fromInput.value;
                const to = toInput.value;
                if (!from || !to) {
                    return true;
                }

                const todayStr = toYmd(new Date());
                const minAllowedFromStr = addDays(todayStr, -44);
                const maxToForFrom = addDays(from, 44);
                const isInvalid = from < minAllowedFromStr || to > todayStr || (maxToForFrom && to > maxToForFrom);

                if (!isInvalid) {
                    if (errorEl) {
                        errorEl.classList.add('hidden');
                        errorEl.textContent = '';
                    }
                    return true;
                }

                if (errorEl) {
                    errorEl.textContent = '{{ __('For All Users, select dates between today and previous 44 days (maximum 45 days).') }}';
                    errorEl.classList.remove('hidden');
                }
                return false;
            };

            const initUserFilter = () => {
                const userFilter = $('#video-usage-user-id');
                if (!userFilter.length || typeof userFilter.select2 !== 'function') {
                    return;
                }

                userFilter.select2({
                    width: '100%',
                    placeholder: '{{ __('Select user') }}',
                    allowClear: true,
                });

                userFilter.on('change', enforceDateRangeRules);
            };

            if (window.jQuery) {
                $(document).ready(() => {
                    initUserFilter();
                    enforceDateRangeRules();
                    $('#video_usage_from, #video_usage_to').on('change', enforceDateRangeRules);
                    $('#video-credit-usage-form').on('submit', function(e) {
                        if (!validateBeforeSubmit()) {
                            e.preventDefault();
                        }
                    });
                });
            } else {
                document.addEventListener('DOMContentLoaded', () => {
                    enforceDateRangeRules();
                    document.getElementById('video-usage-user-id')?.addEventListener('change', enforceDateRangeRules);
                    document.getElementById('video_usage_from')?.addEventListener('change', enforceDateRangeRules);
                    document.getElementById('video_usage_to')?.addEventListener('change', enforceDateRangeRules);
                    document.getElementById('video-credit-usage-form')?.addEventListener('submit', (e) => {
                        if (!validateBeforeSubmit()) {
                            e.preventDefault();
                        }
                    });
                });
            }
        })();
    </script>
    @if (!empty($filtersComplete))
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                if (!window.ApexCharts) {
                    return;
                }

                const dailyLabels = @json($videoChartDaily['labels'] ?? []);
                const dailySeries = @json($videoChartDaily['series'] ?? []);
                const creditFlow = @json($creditFlow ?? 'deducted');
                const chartSeriesLabel = creditFlow === 'refunded'
                    ? @json(__('Credits (refunded)'))
                    : @json(__('Credits (deducted)'));
                const elDaily = document.querySelector('#video-usage-chart-daily');
                if (elDaily && dailyLabels.length) {
                    new ApexCharts(elDaily, {
                        series: [{
                            name: chartSeriesLabel,
                            data: dailySeries,
                        }],
                        chart: {
                            type: 'area',
                            height: 280,
                            toolbar: { show: false },
                            fontFamily: 'inherit',
                            zoom: { enabled: false },
                        },
                        dataLabels: { enabled: false },
                        stroke: { width: 2, curve: 'smooth', colors: ['#6A22C5'] },
                        fill: {
                            type: 'gradient',
                            gradient: {
                                shade: 'light',
                                type: 'vertical',
                                shadeIntensity: 0.35,
                                opacityFrom: 0.45,
                                opacityTo: 0.02,
                                stops: [0, 100],
                            },
                        },
                        colors: ['#6A22C5'],
                        xaxis: {
                            categories: dailyLabels,
                            tickAmount: Math.min(8, dailyLabels.length),
                            labels: {
                                rotate: dailyLabels.length > 10 ? -30 : 0,
                                hideOverlappingLabels: true,
                                trim: true,
                            },
                        },
                        yaxis: {
                            labels: {
                                formatter: (v) => Math.round(v),
                            },
                        },
                        tooltip: {
                            y: {
                                formatter: (v) => Math.round(v) + ' ' + @json(__('credits')),
                            },
                        },
                        grid: {
                            borderColor: 'hsl(var(--foreground) / 8%)',
                            strokeDashArray: 4,
                        },
                    }).render();
                }

            });
        </script>
    @endif
@endpush
