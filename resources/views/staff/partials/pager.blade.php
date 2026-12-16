{{--
    FILE PURPOSE
    File   : resources/views/staff/partials/pager.blade.php
    Feature: Core
    Purpose: Page number (pagination) controls used by the lists.
--}}

@php($anchorSuffix = filled($anchor ?? null) ? '#' . $anchor : '')
@if ($paginator->hasPages())
    <nav class="pager" aria-label="{{ __('Page navigation') }}">
        @if ($paginator->onFirstPage())
        <span class="page-btn disabled" aria-hidden="true">‹</span>@else<a class="page-btn"
                href="{{ $paginator->previousPageUrl() }}{{ $anchorSuffix }}" aria-label="{{ __('Previous page') }}">‹</a>
        @endif
        @foreach ($elements as $element)
            @if (is_string($element))
                <span class="page-gap">{{ $element }}</span>
            @endif
            @if (is_array($element))
                @foreach ($element as $page => $url)
                    @if ($page === $paginator->currentPage())
                    <span class="page-btn active" aria-current="page">{{ $page }}</span>@else<a class="page-btn"
                            href="{{ $url }}{{ $anchorSuffix }}">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach
        @if ($paginator->hasMorePages())
        <a class="page-btn" href="{{ $paginator->nextPageUrl() }}{{ $anchorSuffix }}" aria-label="{{ __('Next page') }}">›</a>@else<span
                class="page-btn disabled" aria-hidden="true">›</span>
        @endif
        @if ($paginator->lastPage() > 7)
            <form class="pager-go" method="get" action="{{ strtok((string) $paginator->url(1), '?') }}{{ $anchorSuffix }}">
                @foreach (request()->except($paginator->getPageName()) as $key => $value)
                    @if (is_scalar($value) && (string) $value !== '')
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endif
                @endforeach
                <label>{{ __('Page') }} <input type="number" name="{{ $paginator->getPageName() }}" min="1" max="{{ $paginator->lastPage() }}"
                        value="{{ $paginator->currentPage() }}" aria-label="Go to page, 1 to {{ $paginator->lastPage() }}"></label>
                <button type="submit">{{ __('Go') }}</button>
            </form>
        @endif
    </nav>
@endif
