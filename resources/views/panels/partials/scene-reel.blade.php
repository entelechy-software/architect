@php
/**
 * @var \Entelechy\Architect\Panels\Panels\SceneReelPanel $panel
 * @var \Entelechy\Architect\Panels\ArchitectPanelDefinition $def
 */
$slides = $panel->getSlides();
@endphp

<section
    class="arch-panel arch-scene-reel"
    role="region"
    aria-roledescription="{{ __('architect::architect.scene_reel_role') }}"
    aria-label="{{ $def->title ?? __('architect::architect.scene_reel_label') }}"
    data-arch-scene-reel
    x-data="architectSceneReel({
        slideCount: {{ count($slides) }},
        autoAdvanceMilliseconds: {{ $panel->getAutoAdvanceMilliseconds() ?? 'null' }},
        pauseOnHover: {{ $panel->pausesOnHover() ? 'true' : 'false' }},
        pauseLabel: @js(__('architect::architect.scene_reel_pause')),
        resumeLabel: @js(__('architect::architect.scene_reel_resume')),
        locale: @js(\Entelechy\Architect\Support\LocaleFormatter::locale()),
    })"
    @keydown="onKeydown($event)"
    @mouseenter="onPointerEnter()"
    @mouseleave="onPointerLeave()"
    @focusin="onFocusIn()"
    @focusout="onFocusOut($event)"
>
    @if ($def->title)
        <h3 class="arch-panel__title">{{ $def->title }}</h3>
    @endif

    @if ($panel->isLoading())
        <p class="arch-scene-reel__status" role="status">{{ __('architect::architect.scene_reel_loading') }}</p>
    @elseif (count($slides) === 0)
        <p class="arch-scene-reel__empty">{{ $panel->getEmptyMessage() }}</p>
    @endif

    @if ($panel->getError())
        <p class="arch-scene-reel__error" role="alert">{{ $panel->getError() }}</p>
    @endif

    @if (count($slides) > 0)
        <div class="arch-scene-reel__slides" aria-live="off">
            @foreach ($slides as $index => $slide)
                <div
                    class="arch-scene-reel__slide"
                    role="group"
                    aria-roledescription="{{ __('architect::architect.scene_reel_slide_role') }}"
                    aria-label="{{ __('architect::architect.scene_reel_slide', ['current' => $index + 1, 'total' => count($slides)]) }}"
                    x-show="current === {{ $index }}"
                    :aria-hidden="current !== {{ $index }} ? 'true' : 'false'"
                    :inert="current !== {{ $index }}"
                >
                    {!! $panel->renderSlide($slide) !!}
                </div>
            @endforeach
        </div>

        @if (count($slides) > 1)
            <div class="arch-scene-reel__controls">
                <button type="button" class="arch-scene-reel__control" @click="previous()" aria-label="{{ __('architect::architect.scene_reel_previous') }}">
                    <x-architect::icon name="heroicon-m-chevron-left" />
                </button>
                <span
                    class="arch-scene-reel__position"
                    :aria-live="(!autoAdvanceMilliseconds || shouldPause) ? 'polite' : 'off'"
                    x-text="positionLabel"
                ></span>
                <button type="button" class="arch-scene-reel__control" @click="next()" aria-label="{{ __('architect::architect.scene_reel_next') }}">
                    <x-architect::icon name="heroicon-m-chevron-right" />
                </button>
                @if ($panel->getAutoAdvanceMilliseconds() !== null)
                    <button
                        type="button"
                        class="arch-scene-reel__control"
                        @click="togglePaused()"
                        :aria-label="paused ? resumeLabel : pauseLabel"
                        :aria-pressed="paused ? 'true' : 'false'"
                    >
                        <span x-text="paused ? resumeLabel : pauseLabel"></span>
                    </button>
                @endif
            </div>
        @endif
    @endif
</section>
