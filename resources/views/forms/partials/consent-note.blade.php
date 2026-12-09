@php
    /** @var \Entelechy\Architect\Forms\Fields\Field $field */
    $consent = method_exists($field, 'getConsent') ? $field->getConsent() : null;
    $info = $consent !== null ? ($consentInfo[$field->getName()] ?? null) : null;
@endphp
@if ($info !== null)
    <div class="arch-consent" data-consent-status="{{ $info['status'] }}" data-consent-policy="{{ $consent->policy }}">
        @if ($info['text'] !== '')
            <div class="arch-consent__text">{{ $info['text'] }}@if ($info['url']) <a href="{{ $info['url'] }}" target="_blank" rel="noopener noreferrer">{{ __('architect::architect.forms_read_the_policy') }}</a>@endif</div>
        @endif
        @if ($info['status'] === 'outdated')
            <div class="arch-consent__note arch-consent__note--outdated" role="status">{{ __('architect::architect.forms_this_has_changed_since_you_agreed_on_date_version_old_please_read_it_and_agree_again_version_new', ['date' => $info['since'], 'old' => $info['recordedVersion'], 'new' => $info['currentVersion']]) }}</div>
        @elseif ($info['status'] === 'granted')
            <div class="arch-consent__note arch-consent__note--granted">{{ __('architect::architect.forms_you_agreed_on_date_version_version', ['date' => $info['since'], 'version' => $info['recordedVersion']]) }}</div>
        @elseif ($info['status'] === 'withdrawn')
            <div class="arch-consent__note arch-consent__note--withdrawn">{{ __('architect::architect.forms_you_withdrew_your_consent_tick_the_box_to_agree_again') }}</div>
        @endif
    </div>
@endif
