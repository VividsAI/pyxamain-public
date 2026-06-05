<table class="mb-4 w-full table-auto border-collapse border">
    <thead>
        <tr class="bg-foreground/10">
            <th class="border p-2 text-start">{{ __('Model') }}</th>
            <th class="border p-2 text-end">{{ __('Credits') }}</th>
        </tr>
    </thead>
    <tbody>
        @if (isset($video_credits))
            <tr>
                <td class="border-b p-2">{{ __('Video Credits') }}</td>
                <td class="border-b p-2 text-end">{{ $video_credits }}</td>
            </tr>
        @endif
        @if (isset($image_credits))
            @php
                $imageCreditsUnlimitedNote = null;
                if (!isset($plan) || !$plan->exists) {
                    $ec = auth()->user()?->entity_credits ?? [];
                    if (is_string($ec)) {
                        $ec = json_decode($ec, true) ?? [];
                    }
                    $fal = $ec['fal_ai'] ?? [];
                    $piapi = $ec['piapi'] ?? [];
                    $fluxUnlimited = !empty($fal['flux/schnell']['isUnlimited']);
                    $mjUnlimited = !empty($piapi['midjourney']['isUnlimited']) || !empty($fal['features/mj-api-fast']['isUnlimited']);
                    if ($fluxUnlimited && $mjUnlimited) {
                        $imageCreditsUnlimitedNote = __('Flux & Midjourney are Unlimited.');
                    } elseif ($fluxUnlimited) {
                        $imageCreditsUnlimitedNote = __('Flux is Unlimited.');
                    } elseif ($mjUnlimited) {
                        $imageCreditsUnlimitedNote = __('Midjourney is Unlimited.');
                    }
                }
            @endphp
            <tr>
                <td class="flex justify-between border-b p-2">
                    {{ __('Image Credits') }}
                    @if ($imageCreditsUnlimitedNote)
                        <x-info-tooltip :text="$imageCreditsUnlimitedNote" />
                    @endif
                </td>
                <td class="border-b p-2 text-end">{{ $image_credits }}</td>
            </tr>
        @endif
        @foreach ($categories as $key => $model)
			@php
				if (isset($plan) && $plan->exists) {
					$drivers = $model->forPlan($plan)->list();
				} else {
					$drivers = $model->forUser(auth()->user())->list();
				}

				$groupName = $drivers->isNotEmpty() ? $drivers->first()->enum()->subLabel() : '';
				$isUnlimited = $model->checkIfThereUnlimited();
				$credits = $model->totalCredits();
				$tooltip_anchor = $loop->index < 4 ? 'top' : 'bottom';

                // Hide specific rows from the credit list modal
                $hiddenGroups = [
                    __('Images'),
                    __('Video'),
                    __('Seconds'),
                    __('Image to Video'),
                    __('Text to Video'),
                ];

                if (in_array($groupName, $hiddenGroups, true)) {
                    continue;
                }
			@endphp

			@if (!$isUnlimited && $credits <= 0)
                @continue
            @endif
            <tr>
                <td class="flex justify-between border-b p-2">
                    {{ $groupName }}
                    <x-info-tooltip
                        class:content="max-h-48 overflow-y-auto"
                        :drivers="$drivers"
                        :anchor="$tooltip_anchor"
                    />
                </td>
                <td class="border p-2 text-end">
                    {{ $isUnlimited ? __('Unlimited') : $credits }}
                </td>
            </tr>
        @endforeach
        @if (!isset($plan) || !$plan->exists)
            @php
                $userCredits = auth()->user()?->entity_credits ?? [];
                if (is_string($userCredits)) {
                    $userCredits = json_decode($userCredits, true) ?? [];
                }
                $heygen = $userCredits['heygen']['heygen'] ?? null;
            @endphp
            @if (is_array($heygen))
                <tr>
                    <td class="border-b p-2">{{ __('Heygen') }}</td>
                    <td class="border-b p-2 text-end">{{ !empty($heygen['isUnlimited']) ? __('Unlimited') : (int) ($heygen['credit'] ?? 0) }}</td>
                </tr>
            @endif
        @endif
    </tbody>
</table>
