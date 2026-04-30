@extends('panel.layout.app', ['disable_tblr' => true])
@section('title', __('Add On Credit Logs'))

@push('css')
    <link
        href="{{ custom_theme_url('/assets/libs/select2/select2.min.css') }}"
        rel="stylesheet"
    />
    <style>
        .add-on-credit-filters {
            @apply rounded-2xl border border-black/5 bg-white/70 p-4 md:p-5;
        }

        .add-on-credit-filters .lqd-input-label {
            @apply mb-1.5 block text-2xs font-medium text-foreground/70;
        }

        .add-on-credit-filters .form-control,
        .add-on-credit-filters .select2-container .select2-selection--single {
            height: 42px !important;
            border-radius: 12px !important;
        }

        .add-on-credit-filters .select2-container .select2-selection--single {
            border: 1px solid hsl(var(--foreground) / 12%) !important;
            display: flex !important;
            align-items: center !important;
        }

        .add-on-credit-filters .select2-container .select2-selection__rendered {
            line-height: 40px !important;
            padding-left: 12px !important;
            color: hsl(var(--foreground) / 75%) !important;
        }

        .add-on-credit-filters .select2-container .select2-selection__arrow {
            height: 40px !important;
            right: 8px !important;
        }
    </style>
@endpush

@section('content')
    <div class="py-10">
        <form
            method="GET"
            action="{{ route('dashboard.admin.users.add_on_credit_logs') }}"
            class="add-on-credit-filters mb-5 flex flex-col gap-3 md:flex-row md:flex-nowrap md:items-end"
        >
            <div class="lqd-input-container w-full md:w-[52%]">
                <label class="lqd-input-label">{{ __('User') }}</label>
                <select
                    id="add-on-user-id"
                    name="user_id"
                    class="form-control select2-user-filter"
                >
                    <option value="">{{ __('All Users') }}</option>
                    @foreach ($usersForFilter as $filterUser)
                        <option value="{{ $filterUser->id }}" @selected((string) request('user_id') === (string) $filterUser->id)>
                            {{ $filterUser->email }} - {{ trim(($filterUser->name ?? '') . ' ' . ($filterUser->surname ?? '')) ?: '-' }} (#{{ $filterUser->id }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="lqd-input-container w-full md:w-[20%]">
                <label class="lqd-input-label">{{ __('Type') }}</label>
                <select
                    name="type"
                    class="lqd-input form-control rounded-input w-full"
                >
                    <option value="">{{ __('All Types') }}</option>
                    <option value="video" @selected(request('type') === 'video')>{{ __('Video') }}</option>
                    <option value="image" @selected(request('type') === 'image')>{{ __('Image') }}</option>
                </select>
            </div>

            <div class="flex w-full items-center justify-start gap-2 md:w-[28%] md:justify-end md:pt-7">
                <x-button type="submit" class="min-w-32">
                    <x-tabler-search class="size-4" />
                    {{ __('Filter') }}
                </x-button>
                <x-button
                    href="{{ route('dashboard.admin.users.add_on_credit_logs') }}"
                    variant="ghost-shadow"
                    class="min-w-28 rounded-xl"
                >
                    {{ __('Reset') }}
                </x-button>
            </div>
        </form>

        @if (in_array(request('type'), ['video', 'image'], true))
            <div class="mb-5 rounded-2xl border border-black/5 bg-white/70 p-4 md:p-5">
                <p class="mb-1 text-2xs font-medium text-foreground/60">
                    {{ request('type') === 'video' ? __('Video Credit Used') : __('Image Credit Used') }}
                </p>
                @if (!empty(request('user_id')) && ((request('type') === 'video' && $videoCreditUsed !== null) || (request('type') === 'image' && $imageCreditUsed !== null)))
                    <p class="m-0 text-xl font-semibold">
                        {{ number_format((int) (request('type') === 'video' ? $videoCreditUsed : $imageCreditUsed)) }}
                    </p>
                @else
                    <p class="m-0 text-sm text-foreground/60">
                        {{ request('type') === 'video' ? __('Select a user to view video credit used.') : __('Select a user to view image credit used.') }}
                    </p>
                @endif
            </div>
        @endif

        <div class="overflow-hidden rounded-2xl border border-black/5 bg-white/70">
        <x-table>
            <x-slot:head>
                <tr>
                    <th>{{ __('ID') }}</th>
                    <th>{{ __('User') }}</th>
                    <th>{{ __('Type') }}</th>
                    <th>{{ __('Amount') }}</th>
                    <th>{{ __('Before') }}</th>
                    <th>{{ __('After') }}</th>
                    <th>{{ __('Created At') }}</th>
                </tr>
            </x-slot:head>
            <x-slot:body class="text-xs">
                @forelse ($logs as $log)
                    <tr>
                        <td>{{ $log->id }}</td>
                        <td>
                            <div>{{ $log->user_email ?? '-' }}</div>
                            <div class="opacity-60">
                                {{ trim(($log->user_name ?? '') . ' ' . ($log->user_surname ?? '')) ?: '-' }}
                                / #{{ $log->user_id ?? '-' }}
                            </div>
                        </td>
                        <td>{{ $log->type }}</td>
                        <td>{{ $log->amount }}</td>
                        <td>{{ $log->credits_before }}</td>
                        <td>{{ $log->credits_after }}</td>
                        <td>{{ optional($log->created_at)->toDateTimeString() }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center">{{ __('No add on credit logs found.') }}</td>
                    </tr>
                @endforelse
            </x-slot:body>
        </x-table>
        </div>

        <div class="mt-1 flex items-center justify-end border-t pt-4">
            <div class="m-0 ms-auto p-0">{{ $logs->links() }}</div>
        </div>
    </div>
@endsection

@push('script')
    <script src="{{ custom_theme_url('/assets/libs/select2/select2.min.js') }}"></script>
    <script>
        (() => {
            const initUserFilter = () => {
                const userFilter = $('#add-on-user-id');
                if (!userFilter.length || typeof userFilter.select2 !== 'function') {
                    return;
                }

                userFilter.select2({
                    width: '100%',
                    placeholder: '{{ __('Select user') }}',
                    allowClear: true,
                });
            };

            if (window.jQuery) {
                $(document).ready(initUserFilter);
            }
        })();
    </script>
@endpush
