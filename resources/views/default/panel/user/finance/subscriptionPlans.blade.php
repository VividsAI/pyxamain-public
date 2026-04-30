@php
	$team = Auth::user()->getAttribute('team');
	$teamManager = Auth::user()->getAttribute('teamManager');

	$titlebar_links = [];
	$filters = [];
	if ($plansSubscriptionMonthly->count() > 0) {
		$titlebar_links[] = [
			'label' => 'Monthly',
			'link' => '#monthly',
		];
		$filters[] = 'Monthly';
	}
	if ($plansSubscriptionAnnual->count() > 0) {
		$titlebar_links[] = [
			'label' => 'Yearly',
			'link' => '#yearly',
		];
		$filters[] = 'Yearly';
	}
	if ($prepaidplans->count() > 0) {
		$titlebar_links[] = [
			'label' => 'Pre-Paid',
			'link' => '#pre-paid',
		];
		$filters[] = 'Pre-Paid';
	}
	if ($plansSubscriptionLifetime->count() > 0) {
		$titlebar_links[] = [
			'label' => 'Lifetime',
			'link' => '#lifetime',
		];
		$filters[] = 'Lifetime';
	}
@endphp

@extends('panel.layout.app', ['disable_tblr' => true])
@section('title', __('Plans and Pricing'))
@section('titlebar_actions', '')

@inject('paymentControls', 'App\Http\Controllers\Finance\PaymentProcessController')
@inject('gatewayControls', 'App\Http\Controllers\Finance\GatewayController')

@section('content')
	<div class="py-10">
		<div class="flex flex-col gap-14">
			<div class="w-full">
				<h2 class="mb-5">
					{{ __('Select a Plan') }}:
				</h2>
				<p class="mb-5 ">
					@lang('Please select a subscription plan or a token pack to upgrade your current plan.')
				</p>

            <div class="grid scroll-mt-28 grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-4">
                @php
                    $plans = [
                        ['name' => 'Master To Ultimate Creator Upgrade', 'price' => '50.00', 'url' => 'https://link.fastpaydirect.com/payment-link/69d6648ec6a0e600f4d08544'],
                        ['name' => 'Master To Premium Creator Upgrade', 'price' => '100.00', 'url' => 'https://link.fastpaydirect.com/payment-link/69d6652ec6a0e600f4d08545'],
                        ['name' => 'Ultimate To Premium Creator Upgrade', 'price' => '50.00', 'url' => 'https://link.fastpaydirect.com/payment-link/69d66553c6a0e600f4d08546'],
                    ];
                @endphp

                @foreach ($plans as $plan)
                    <div class="flex h-full flex-col rounded-2xl border border-foreground/10 bg-background p-6 shadow-sm">
                        <h3 class="mb-2 text-base font-semibold text-heading-foreground">{{ $plan['name'] }}</h3>
                        <p class="mb-6 text-sm text-foreground/70">
                            {{ __('One-time upgrade') }} - <strong>${{ $plan['price'] }}</strong>
                        </p>
                        <div class="mt-auto text-center">
                           <a
                                href="{{ $plan['url'] }}"
                                target="_blank"
                                class="inline-block w-full rounded-xl bg-primary px-6 py-3 text-sm font-semibold text-white shadow transition-all hover:bg-primary/90"
                            >
                                {{ __('Upgrade Now!') }}
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
@endsection

@push('script')
	<script>
		$(document).ready(function () {
			let plan = '{{ request('plan') }}';

			if (plan) {
				$('#gatewayModal_' + plan).modal('show');
			}
		});

		document.addEventListener('alpine:init', () => {
			Alpine.store('plansFilter', {
				active: 'monthly',
				toggle(filter) {
					const f = filter.replace('#', '').toLowerCase();
					if (this.active === f) return;
					this.active = f;
					setTimeout(() => {
						const el = document.getElementById(this.active);
						if (el) {
							el.scrollIntoView({
								behavior: 'smooth'
							});
						}
					}, 0);
				},
				isActive(filter) {
					const f = filter.replace('#', '').toLowerCase();
					return this.active === f;
				},
				tabsClicked() {
					return this.active !== 'monthly';
				}
			});
		});
	</script>
@endpush
