<x-card
    class:body="px-5 lg:px-10 py-6 lg:py-8 flex items-center flex-wrap gap-y-5"
    class="mb-9"
>
    <div class="w-full shrink lg:basis-1/3">
        <p class="mb-0 font-heading text-xl font-semibold text-heading-foreground">
            @lang('Summary')
        </p>
    </div>

    <div class="w-full lg:basis-2/3">
        <div class="flex flex-col gap-y-4 md:flex-row">
            <div class="flex grow flex-col gap-1 border-b pb-4 text-heading-foreground md:border-b-0 md:border-e md:pb-0 md:pe-3 xl:px-10">
                <span>{{ __('Profile Limit') }}</span>
                <span class="flex font-heading text-[23px]/none font-semibold">
                    {{ ($lateUnlimited ?? false) ? __('Unlimited') : data_get($summary ?? [], 'profile_limit', 0) }}
                </span>
            </div>

            <div class="flex grow flex-col gap-1 border-b pb-4 text-heading-foreground md:border-b-0 md:border-e md:px-3 md:pb-0 xl:px-10">
                <span>{{ __('Total Accounts') }}</span>
                <span class="flex font-heading text-[23px]/none font-semibold">
                    {{ ($lateUnlimited ?? false) ? __('Unlimited') : data_get($summary ?? [], 'total_accounts', 0) }}
                </span>
            </div>

            <div class="flex grow flex-col gap-1 border-b pb-4 text-heading-foreground md:border-b-0 md:border-e md:px-3 md:pb-0 xl:px-10">
                <span>{{ __('Active Accounts') }}</span>
                <span class="flex font-heading text-[23px]/none font-semibold">
                    {{ data_get($summary ?? [], 'active_accounts', 0) }}
                </span>
            </div>

            <div class="flex grow flex-col gap-1 text-heading-foreground md:px-3 xl:px-10">
                <span>{{ __('Inactive Accounts') }}</span>
                <span class="flex font-heading text-[23px]/none font-semibold">
                    {{ ($lateUnlimited ?? false) ? __('Unlimited') : data_get($summary ?? [], 'inactive_accounts', 0) }}
                </span>
            </div>
        </div>
    </div>
</x-card>
