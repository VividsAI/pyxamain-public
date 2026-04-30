@if ($paginator->hasPages())
    <nav class="lqd-pagination flex flex-wrap items-center justify-between gap-4 pb-6 pt-10">
        <div class="flex flex-wrap items-center gap-4">
            <p class="m-0 text-sm text-foreground/70">
                {{ __('Showing') }}
                <span class="font-medium">{{ $paginator->firstItem() }}</span>
                {{ __('to') }}
                <span class="font-medium">{{ $paginator->lastItem() }}</span>
                {{ __('of') }}
                <span class="font-medium">{{ $paginator->total() }}</span>
                {{ isset($itemType) ? __($itemType) : __('results') }}
            </p>
            @if (isset($showPerPage) && $showPerPage)
                <div class="flex items-center gap-2">
                    <label for="per_page_select" class="text-sm text-foreground/70 whitespace-nowrap">
                        {{ __('Per page') }}:
                    </label>
                    <select
                        id="per_page_select"
                        name="per_page"
                        class="h-8 min-w-[70px] rounded-md border border-foreground/20 bg-background px-2.5 py-1 text-sm text-foreground transition-colors hover:border-foreground/30 focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                        onchange="changePerPage(this.value)"
                        style="width:60px"
                    >
                        <option value="10" {{ $paginator->perPage() == 10 ? 'selected' : '' }}>10</option>
                        <option value="20" {{ $paginator->perPage() == 20 ? 'selected' : '' }}>20</option>
                        <option value="30" {{ $paginator->perPage() == 30 ? 'selected' : '' }}>30</option>
                    </select>
                </div>
            @endif
        </div>

        <ul class="lqd-pagination-list flex items-center gap-1">
            {{-- Previous Page Link --}}
            <li
                @class([
                    'lqd-pagination-item flex w-7 h-7 items-center justify-center rounded-full',
                    'opacity-50 pointer-events-none' => $paginator->onFirstPage(),
                ])
                aria-label="{{ __('Prev') }}"
                @disabled($paginator->onFirstPage())
            >
                @if (!$paginator->onFirstPage())
                    <a
                        class="lqd-pagination-link flex h-full w-full items-center justify-center rounded-full transition-all hover:-translate-x-0.5 hover:bg-primary/10"
                        href="{{ $paginator->previousPageUrl() }}"
                    >
                @endif
                <x-tabler-chevron-left
                    class="size-5"
                    aria-hidden="true"
                />
                @if (!$paginator->onFirstPage())
                    </a>
                @endif
            </li>

            {{-- Pagination Elements --}}
            @foreach ($elements as $element)
                {{-- "Three Dots" Separator --}}
                @if (is_string($element))
                    <li
                        class="lqd-pagination-item size-7 pointer-events-none flex items-center justify-center rounded-full opacity-50"
                        aria-disabled="true"
                        aria-hidden="true"
                    >
                        <span class="lqd-pagination-link flex h-full w-full items-center justify-center">
                            {{ $element }}
                        </span>
                    </li>
                @endif

                {{-- Array Of Links --}}
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        <li @class([
                            'lqd-pagination-item flex size-7 items-center justify-center rounded-full transition-colors',
                            'active bg-primary text-primary-foreground' =>
                                $page == $paginator->currentPage(),
                            'hover:bg-primary/10' => $page != $paginator->currentPage(),
                        ])>
                            @if ($page != $paginator->currentPage())
                                <a
                                    class="lqd-pagination-link flex h-full w-full items-center justify-center rounded-full"
                                    href="{{ $url }}"
                                >
                            @endif
                            {{ $page }}
                            @if ($page != $paginator->currentPage())
                                </a>
                            @endif
                        </li>
                    @endforeach
                @endif
            @endforeach

            {{-- Next Page Link --}}
            <li
                @class([
                    'lqd-pagination-item flex w-7 h-7 items-center justify-center rounded-full',
                    'opacity-50 pointer-events-none' => !$paginator->hasMorePages(),
                ])
                aria-label="{{ __('Next') }}"
                @disabled(!$paginator->hasMorePages())
            >
                @if ($paginator->hasMorePages())
                    <a
                        class="lqd-pagination-link flex h-full w-full items-center justify-center rounded-full transition-all hover:translate-x-0.5 hover:bg-primary/10"
                        href="{{ $paginator->nextPageUrl() }}"
                    >
                @endif
                <x-tabler-chevron-right
                    class="size-5"
                    aria-hidden="true"
                />
                @if ($paginator->hasMorePages())
                    </a>
                @endif
            </li>
        </ul>
    </nav>
@endif

