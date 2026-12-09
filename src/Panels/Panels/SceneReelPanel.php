<?php

declare(strict_types=1);

namespace Entelechy\Architect\Panels\Panels;

use Closure;
use Entelechy\Architect\Panels\ArchitectPanelDefinition;
use Entelechy\Architect\Panels\Contracts\Panel;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;

final class SceneReelPanel implements Panel
{
    protected ?string $title = null;

    /** @var list<string|Htmlable|View|Closure(): (string|Htmlable|View)> */
    protected array $slides = [];

    protected ?int $autoAdvanceMilliseconds = null;

    protected bool $pauseOnHover = true;

    protected bool $loading = false;

    protected ?string $error = null;

    protected ?string $emptyMessage = null;

    final public function __construct() {}

    public static function make(): static
    {
        return new static;
    }

    public function title(string $title): static
    {
        $clone = clone $this;
        $clone->title = $title;

        return $clone;
    }

    /** @param array<int|string, mixed> $slides */
    public function slides(array $slides): static
    {
        $normalized = [];
        foreach ($slides as $slide) {
            if (is_string($slide)) {
                $normalized[] = $slide;
            } elseif ($slide instanceof Htmlable) {
                $normalized[] = $slide;
            } elseif ($slide instanceof View) {
                $normalized[] = $slide;
            } elseif ($slide instanceof Closure) {
                $normalized[] = $slide;
            } else {
                throw new \InvalidArgumentException('SceneReel slides must be strings, Htmlable values, views or closures returning one of those types.');
            }
        }

        $clone = clone $this;
        $clone->slides = $normalized;

        return $clone;
    }

    public function autoAdvance(?int $milliseconds): static
    {
        if ($milliseconds !== null && ($milliseconds < 1000 || $milliseconds > 120000)) {
            throw new \InvalidArgumentException("SceneReel autoAdvance interval must be between 1000 and 120000 milliseconds, got {$milliseconds}.");
        }

        $clone = clone $this;
        $clone->autoAdvanceMilliseconds = $milliseconds;

        return $clone;
    }

    public function pauseOnHover(bool $pause = true): static
    {
        $clone = clone $this;
        $clone->pauseOnHover = $pause;

        return $clone;
    }

    public function loading(bool $loading = true): static
    {
        $clone = clone $this;
        $clone->loading = $loading;

        return $clone;
    }

    public function error(?string $message): static
    {
        $clone = clone $this;
        $clone->error = $message === null || trim($message) === '' ? null : trim($message);

        return $clone;
    }

    public function emptyMessage(string $message): static
    {
        $clone = clone $this;
        $clone->emptyMessage = $message;

        return $clone;
    }

    public function getType(): string
    {
        return 'scene-reel';
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    /** @return list<string|Htmlable|View|Closure(): (string|Htmlable|View)> */
    public function getSlides(): array
    {
        return $this->slides;
    }

    public function renderSlide(string|Htmlable|View|Closure $slide): string
    {
        $content = $slide instanceof Closure ? $slide() : $slide;

        return match (true) {
            $content instanceof View => $content->render(),
            $content instanceof Htmlable => $content->toHtml(),
            is_string($content) => e($content),
            default => throw new \UnexpectedValueException('SceneReel slide closures must return a string, Htmlable value or view.'),
        };
    }

    public function getAutoAdvanceMilliseconds(): ?int
    {
        return $this->autoAdvanceMilliseconds;
    }

    public function pausesOnHover(): bool
    {
        return $this->pauseOnHover;
    }

    public function isLoading(): bool
    {
        return $this->loading;
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    public function getEmptyMessage(): string
    {
        return $this->emptyMessage ?? __('architect::architect.scene_reel_empty');
    }

    public function build(): ArchitectPanelDefinition
    {
        return new ArchitectPanelDefinition(
            type: $this->getType(),
            title: $this->title,
            config: [
                'slideCount' => count($this->slides),
                'autoAdvanceMilliseconds' => $this->autoAdvanceMilliseconds,
                'pauseOnHover' => $this->pauseOnHover,
                'loading' => $this->loading,
                'error' => $this->error,
            ],
            panel: $this,
        );
    }
}
