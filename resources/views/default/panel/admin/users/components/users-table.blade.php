<x-table>
    <x-slot:head>
        <tr>
                 <th>
                <button
                    class="table-sort"
                    data-sort="sort-name"
                >
                    {{ __('id') }}
                </button>
            </th>
            <th>
                <button
                    class="table-sort"
                    data-sort="sort-name"
                >
                    {{ __('Name') }}
                </button>
            </th>
            <th>
                <button
                    class="table-sort"
                    data-sort="sort-group"
                >
                    {{ __('Role') }}
                </button>
            </th>
            <th>
                <button
                    class="table-sort"
                    data-sort="sort-remaining-words"
                >
                    {{ __('Words Left') }}
                </button>
            </th>
            <th>
                <button
                    class="table-sort"
                    data-sort="sort-remaining-images"
                >
                    {{ __('Images Left') }}
                </button>
            </th>
            <th>
                <button
                    class="table-sort"
                    data-sort="sort-video-credits"
                >
                    {{ __('Video Credits') }}
                </button>
            </th>
            <th>
                <button
                    class="table-sort"
                    data-sort="sort-image-credits"
                >
                    {{ __('Image Credits') }}
                </button>
            </th>
            <th>
                <button
                    class="table-sort"
                    data-sort="sort-country"
                >
                    {{ __('Country') }}
                </button>
            </th>
            <th>
                <button
                    class="table-sort"
                    data-sort="sort-status"
                >
                    {{ __('Status') }}
                </button>
            </th>
            <th>
                <button
                    class="table-sort"
                    data-sort="sort-date"
                >
                    {{ __('Created At') }}
                </button>
            </th>
            <th class="text-end">
                {{ __('Actions') }}
            </th>
        </tr>
    </x-slot:head>

    <x-slot:body
        class="text-xs"
        id="users-list"
    >
        @if ($app_is_not_demo)
            @forelse ($users as $user)
                <tr>
                    <td class="sort-name">
                        {{ $user?->id }}
                    </td>
                    <td class="sort-name">
                        {{ $user?->fullName() }}
                    </td>
                    <td class="sort-group">
                        {{ $user->type->label() }}
                    </td>
                    <td class="sort-remaining-words" id="word-credits-{{ $user->id }}">
                        <button
                            type="button"
                            class="load-credits-btn inline-flex items-center gap-1 rounded-md bg-primary/10 px-2 py-1 text-xs font-medium text-primary transition-colors hover:bg-primary/20"
                            data-user-id="{{ $user->id }}"
                            onclick="loadUserCredits({{ $user->id }})"
                        >
                            <x-tabler-refresh class="size-3" />
                            {{ __('Load Credits') }}
                        </button>
                    </td>
                    <td class="sort-remaining-images" id="image-credits-{{ $user->id }}">
                        <span class="text-muted text-xs">{{ __('—') }}</span>
                    </td>
                    <td class="sort-video-credits">
                        <span class="font-medium">{{ number_format($user->video_credits ?? 0) }}</span>
                    </td>
                    <td class="sort-image-credits">
                        <span class="font-medium">{{ number_format($user->image_credits ?? 0) }}</span>
                    </td>
                    <td class="sort-country">
                        {{ $user->country ?? __('Unknown') }}
                    </td>
                    <td class="sort-status">
                        {{ $user->status == 1 ? __('Active') : __('Passive') }}
                    </td>
                    <td
                        class="sort-date"
                        data-date="{{ strtotime($user->created_at) }}"
                    >
                        <p class="m-0">
                            {{ date('j.n.Y', strtotime($user->created_at)) }}
                        </p>
                        <p class="opacity-50">
                            {{ date('H:i:s', strtotime($user->created_at)) }}
                        </p>
                    </td>
                    <td class="whitespace-nowrap text-end">
                        <x-button
                            class="size-9"
                            href="{{  (route('dashboard.user.orders.list', $user)) }}"
                            size="none"
                            variant="ghost-shadow"
                            title="{{ __('Invoice') }}"
                        >
                            <x-tabler-news class="size-4" />
                        </x-button>
                        <x-button
                            class="size-9"
                            hover-variant="primary"
                            size="none"
                            variant="ghost-shadow"
                            href="{{ route('dashboard.admin.users.finance', $user->id) }}"
                            title="{{ __('Finance Management') }}"
                        >
                            <x-tabler-currency-dollar class="size-4" />
                        </x-button>
                        <x-button
                            class="size-9"
                            hover-variant="primary"
                            size="none"
                            variant="ghost-shadow"
                            href="{{ route('dashboard.admin.users.edit', $user->id) }}"
                            title="{{ __('Edit') }}"
                        >
                            <x-tabler-pencil-minus class="size-4" />
                        </x-button>
                        <x-button
                            class="size-9"
                            hover-variant="danger"
                            size="none"
                            variant="ghost-shadow"
                            href="{{ route('dashboard.admin.users.delete', $user->id) }}"
                            onclick="return confirm('{{ __('Are you sure? This is permanent and will delete all documents related to user.') }}')"
                            title="{{ __('Delete') }}"
                        >
                            <x-tabler-x class="size-4" />
                        </x-button>

                        @includeFirst(['affilate::affiliate-setting', 'panel.admin.settings.particles.affiliate-setting', 'vendor.empty'], ['td_wrap' => false])
                    </td>
                </tr>
            @empty
                <tr>
                    <td
                        class="text-center"
                        colspan="10"
                    >
                        {{ __('No users found.') }}
                    </td>
                </tr>
            @endforelse
        @else
            <tr>
                <td colspan="10">
                    {{ __('User Informations are hidden in demo due to GDPR. See') }}
                    <a
                        href="https://en.wikipedia.org/wiki/General_Data_Protection_Regulation"
                        target="_blank"
                    >
                        {{ __('What is GDPR') }}
                    </a>
                </td>
            </tr>
            <tr>
                <td class="sort-name">
                    John Doe
                </td>
                <td class="sort-group">
                    User
                </td>
                <td class="sort-remaining-words">
                    12.154
                </td>
                <td class="sort-remaining-images">
                    940
                </td>
                <td class="sort-country">
                    Hungary
                </td>
                <td class="sort-status">
                    Active
                </td>
                <td
                    class="sort-date"
                    data-date="19-12-2022"
                >
                    <p class="m-0">
                        19-12-2022
                    </p>
                    <p class="opacity-50">
                        19-12-2022
                    </p>
                </td>
                <td class="whitespace-nowrap text-end">
                    <x-button
                        class="size-9"
                        hover-variant="primary"
                        size="none"
                        variant="ghost-shadow"
                        onclick="return toastr.info('You cannot edit or remove user in demo mode.')"
                        title="{{ __('Finance Management') }}"
                    >
                        <x-tabler-currency-dollar class="size-4" />
                    </x-button>
                    <x-button
                        class="size-9"
                        hover-variant="primary"
                        size="none"
                        variant="ghost-shadow"
                        onclick="return toastr.info('You cannot edit or remove user in demo mode.')"
                        title="{{ __('Edit') }}"
                    >
                        <x-tabler-pencil-minus class="size-4" />
                    </x-button>
                    <x-button
                        class="size-9"
                        hover-variant="danger"
                        size="none"
                        variant="ghost-shadow"
                        onclick="return toastr.info('You cannot edit or remove user in demo mode.')"
                        title="{{ __('Delete') }}"
                    >
                        <x-tabler-x class="size-4" />
                    </x-button>
                </td>
            </tr>
            <tr>
                <td class="sort-name">
                    Patricia Foe
                </td>
                <td class="sort-group">
                    User
                </td>
                <td class="sort-remaining-words">
                    10.154
                </td>
                <td class="sort-remaining-images">
                    120
                </td>
                <td class="sort-country">
                    Albania
                </td>
                <td class="sort-status">
                    Active
                </td>
                <td
                    class="sort-date"
                    data-date="19-12-2022"
                >
                    <p class="m-0">
                        12-12-2022
                    </p>
                    <p class="opacity-50">
                        19-12-2022
                    </p>
                </td>
                <td class="whitespace-nowrap text-end">
                    <x-button
                        class="size-9"
                        hover-variant="primary"
                        size="none"
                        variant="ghost-shadow"
                        onclick="return toastr.info('You cannot edit or remove user in demo mode.')"
                        title="{{ __('Finance Management') }}"
                    >
                        <x-tabler-currency-dollar class="size-4" />
                    </x-button>
                    <x-button
                        class="size-9"
                        hover-variant="primary"
                        size="none"
                        variant="ghost-shadow"
                        onclick="return toastr.info('You cannot edit or remove user in demo mode.')"
                        title="{{ __('Edit') }}"
                    >
                        <x-tabler-pencil-minus class="size-4" />
                    </x-button>
                    <x-button
                        class="size-9"
                        hover-variant="danger"
                        size="none"
                        variant="ghost-shadow"
                        onclick="return toastr.info('You cannot edit or remove user in demo mode.')"
                        title="{{ __('Delete') }}"
                    >
                        <x-tabler-x class="size-4" />
                    </x-button>
                </td>
            </tr>
        @endif
    </x-slot:body>
</x-table>

@push('script')
    <script>
        function loadUserCredits(userId) {
            const wordCell = document.getElementById('word-credits-' + userId);
            const imageCell = document.getElementById('image-credits-' + userId);
            const button = document.querySelector(`[data-user-id="${userId}"].load-credits-btn`);
            
            if (!button) return;
            
            // Store original button content
            const originalContent = button.innerHTML;
            
            // Disable button and show loading state
            button.disabled = true;
            button.innerHTML = '<span class="inline-block size-3 animate-spin rounded-full border-2 border-current border-t-transparent"></span> {{ __('Loading...') }}';
            button.classList.add('opacity-50', 'cursor-not-allowed');

            fetch('{{ route('dashboard.admin.users.credits', ':id') }}'.replace(':id', userId))
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Network response was not ok');
                    }
                    return response.json();
                })
                .then(data => {
                    if (data.success) {
                        // Update word credits
                        const wordText = data.data.word_credits_unlimited 
                            ? '{{ __('Unlimited') }}' 
                            : new Intl.NumberFormat().format(data.data.word_credits_total);
                        wordCell.innerHTML = '<span class="font-medium">' + wordText + '</span>';

                        // Update image credits
                        const imageText = data.data.image_credits_unlimited 
                            ? '{{ __('Unlimited') }}' 
                            : new Intl.NumberFormat().format(data.data.image_credits_total);
                        imageCell.innerHTML = '<span class="font-medium">' + imageText + '</span>';
                        
                        // Hide button after successful load
                        button.style.display = 'none';
                    } else {
                        // Show error and restore button
                        wordCell.innerHTML = '<span class="text-red-500 text-xs">{{ __('Error loading') }}</span>';
                        imageCell.innerHTML = '<span class="text-red-500 text-xs">{{ __('Error loading') }}</span>';
                        button.disabled = false;
                        button.innerHTML = originalContent;
                        button.classList.remove('opacity-50', 'cursor-not-allowed');
                    }
                })
                .catch(error => {
                    console.error('Error loading credits:', error);
                    wordCell.innerHTML = '<span class="text-red-500 text-xs">{{ __('Error loading') }}</span>';
                    imageCell.innerHTML = '<span class="text-red-500 text-xs">{{ __('Error loading') }}</span>';
                    button.disabled = false;
                    button.innerHTML = originalContent;
                    button.classList.remove('opacity-50', 'cursor-not-allowed');
                });
        }

        function loadAllUsersCredits() {
            const loadAllBtn = document.getElementById('load-all-credits-btn');
            if (!loadAllBtn) return;

            // Get all user IDs from the table
            const userButtons = document.querySelectorAll('.load-credits-btn[data-user-id]');
            const userIds = Array.from(userButtons).map(btn => parseInt(btn.getAttribute('data-user-id')));

            if (userIds.length === 0) {
                if (typeof toastr !== 'undefined') {
                    toastr.info('{{ __('No users found on this page') }}');
                }
                return;
            }

            // Store original button content
            const originalContent = loadAllBtn.innerHTML;
            const originalDisabled = loadAllBtn.disabled;

            // Disable button and show loading state
            loadAllBtn.disabled = true;
            loadAllBtn.innerHTML = '<span class="inline-block size-4 animate-spin rounded-full border-2 border-current border-t-transparent"></span> {{ __('Loading...') }}';
            loadAllBtn.classList.add('opacity-50', 'cursor-not-allowed');

            // Track progress
            let completed = 0;
            let failed = 0;
            const total = userIds.length;

            // Load credits for all users
            const promises = userIds.map(userId => {
                return new Promise((resolve) => {
                    // Create a temporary button-like element to track this user's loading
                    const wordCell = document.getElementById('word-credits-' + userId);
                    const imageCell = document.getElementById('image-credits-' + userId);
                    const button = document.querySelector(`[data-user-id="${userId}"].load-credits-btn`);
                    
                    if (!button || !wordCell || !imageCell) {
                        completed++;
                        resolve();
                        return;
                    }

                    // Store original button content
                    const originalBtnContent = button.innerHTML;
                    
                    // Disable individual button
                    button.disabled = true;
                    button.innerHTML = '<span class="inline-block size-3 animate-spin rounded-full border-2 border-current border-t-transparent"></span> {{ __('Loading...') }}';
                    button.classList.add('opacity-50', 'cursor-not-allowed');

                    fetch('{{ route('dashboard.admin.users.credits', ':id') }}'.replace(':id', userId))
                        .then(response => {
                            if (!response.ok) {
                                throw new Error('Network response was not ok');
                            }
                            return response.json();
                        })
                        .then(data => {
                            if (data.success) {
                                // Update word credits
                                const wordText = data.data.word_credits_unlimited 
                                    ? '{{ __('Unlimited') }}' 
                                    : new Intl.NumberFormat().format(data.data.word_credits_total);
                                wordCell.innerHTML = '<span class="font-medium">' + wordText + '</span>';

                                // Update image credits
                                const imageText = data.data.image_credits_unlimited 
                                    ? '{{ __('Unlimited') }}' 
                                    : new Intl.NumberFormat().format(data.data.image_credits_total);
                                imageCell.innerHTML = '<span class="font-medium">' + imageText + '</span>';
                                
                                // Hide button after successful load
                                button.style.display = 'none';
                                completed++;
                            } else {
                                // Show error and restore button
                                wordCell.innerHTML = '<span class="text-red-500 text-xs">{{ __('Error loading') }}</span>';
                                imageCell.innerHTML = '<span class="text-red-500 text-xs">{{ __('Error loading') }}</span>';
                                button.disabled = false;
                                button.innerHTML = originalBtnContent;
                                button.classList.remove('opacity-50', 'cursor-not-allowed');
                                failed++;
                            }
                            resolve();
                        })
                        .catch(error => {
                            console.error('Error loading credits for user ' + userId + ':', error);
                            wordCell.innerHTML = '<span class="text-red-500 text-xs">{{ __('Error loading') }}</span>';
                            imageCell.innerHTML = '<span class="text-red-500 text-xs">{{ __('Error loading') }}</span>';
                            button.disabled = false;
                            button.innerHTML = originalBtnContent;
                            button.classList.remove('opacity-50', 'cursor-not-allowed');
                            failed++;
                            resolve();
                        });
                });
            });

            // Wait for all requests to complete
            Promise.all(promises).then(() => {
                // Restore button
                loadAllBtn.disabled = originalDisabled;
                loadAllBtn.innerHTML = originalContent;
                loadAllBtn.classList.remove('opacity-50', 'cursor-not-allowed');

                // Show completion message
                if (typeof toastr !== 'undefined') {
                    if (failed === 0) {
                        toastr.success(`{{ __('Successfully loaded credits for') }} ${completed} {{ __('users') }}`);
                    } else {
                        toastr.warning(`{{ __('Loaded credits for') }} ${completed} {{ __('users') }}, ${failed} {{ __('failed') }}`);
                    }
                }
            });
        }
    </script>
@endpush
