@props(['suites', 'duration' => null])
@php
    if (! is_array($suites) || ! array_is_list($suites) || $suites === [] || count($suites) > 50) {
        throw new \InvalidArgumentException('Test results require a list of one to 50 suites.');
    }
    if ($duration !== null && (! is_string($duration) || trim($duration) === '')) {
        throw new \InvalidArgumentException('A test results duration must be a non-empty string or null.');
    }
    $__counts = ['pass' => 0, 'fail' => 0, 'skip' => 0];
    foreach ($suites as $__suite) {
        if (! is_array($__suite) || array_diff(array_keys($__suite), ['name', 'tests']) !== [] || ! isset($__suite['name'], $__suite['tests']) || ! is_string($__suite['name']) || trim($__suite['name']) === ''
            || ! is_array($__suite['tests']) || ! array_is_list($__suite['tests']) || count($__suite['tests']) > 500) {
            throw new \InvalidArgumentException('Each suite needs a name and a list of up to 500 tests.');
        }
        foreach ($__suite['tests'] as $__test) {
            if (! is_array($__test) || array_diff(array_keys($__test), ['name', 'status', 'duration', 'message']) !== [] || ! isset($__test['name'], $__test['status']) || ! is_string($__test['name'])
                || ! in_array($__test['status'], ['pass', 'fail', 'skip'], true) || (isset($__test['duration']) && ! is_string($__test['duration'])) || (isset($__test['message']) && ! is_string($__test['message']))) {
                throw new \InvalidArgumentException('Each test needs a name and a status of pass, fail or skip, and may have a duration and a message.');
            }
            $__counts[$__test['status']]++;
        }
    }
    $__total = array_sum($__counts);
@endphp
{{-- A test run: totals, then suites with their tests. A suite with a failure is open. Failure messages are shown as given. --}}
<div {{ $attributes->class(['arch-test-results']) }} data-outcome="{{ $__counts['fail'] > 0 ? 'fail' : 'pass' }}">
    <div class="arch-test-results__summary" role="status">
        <span class="arch-test-results__headline">{{ $__counts['fail'] > 0 ? __('architect::architect.tests_failed') : __('architect::architect.tests_passed') }}</span>
        <span class="arch-badge" data-color="success" data-size="sm">{{ __('architect::architect.tests_count_pass', ['count' => $__counts['pass']]) }}</span>
        @if ($__counts['fail'] > 0)<span class="arch-badge" data-color="danger" data-variant="solid" data-size="sm">{{ __('architect::architect.tests_count_fail', ['count' => $__counts['fail']]) }}</span>@endif
        @if ($__counts['skip'] > 0)<span class="arch-badge" data-color="gray" data-size="sm">{{ __('architect::architect.tests_count_skip', ['count' => $__counts['skip']]) }}</span>@endif
        <span class="arch-test-results__total">{{ __('architect::architect.tests_total', ['count' => $__total]) }}@if ($duration !== null) · {{ $duration }}@endif</span>
    </div>
    @foreach ($suites as $__suite)
        @php $__failed = collect($__suite['tests'])->contains(fn ($t) => $t['status'] === 'fail'); @endphp
        <details class="arch-test-results__suite" @if ($__failed) open @endif>
            <summary class="arch-test-results__suite-name"><i class="fas {{ $__failed ? 'fa-circle-xmark' : 'fa-circle-check' }} arch-test-results__suite-icon" aria-hidden="true"></i> {{ $__suite['name'] }} <span class="arch-test-results__suite-count">({{ count($__suite['tests']) }})</span></summary>
            <ul class="arch-test-results__list">
                @foreach ($__suite['tests'] as $__test)
                    <li class="arch-test-results__test" data-status="{{ $__test['status'] }}">
                        <i class="fas {{ ['pass' => 'fa-check', 'fail' => 'fa-xmark', 'skip' => 'fa-minus'][$__test['status']] }} arch-test-results__icon" aria-hidden="true"></i>
                        <span class="arch-sr-only">{{ __('architect::architect.tests_status_'.$__test['status']) }}</span>
                        <span class="arch-test-results__name">{{ $__test['name'] }}</span>
                        @if (! empty($__test['duration']))<span class="arch-test-results__duration">{{ $__test['duration'] }}</span>@endif
                        @if (! empty($__test['message']))<div class="arch-test-results__message">{{ $__test['message'] }}</div>@endif
                    </li>
                @endforeach
            </ul>
        </details>
    @endforeach
</div>
