<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use Entelechy\Architect\Mcp\Support\ComponentCatalogue;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use InvalidArgumentException;

class MediaViewerTest extends TestCase
{
    public function test_grouped_viewer_renders_thumbnails_named_modal_and_navigation(): void
    {
        $html = Blade::render('<x-architect::media-viewer label="Gallery" :images="$images" />', ['images' => [
            ['src' => '/one.png', 'alt' => 'First <image>', 'caption' => 'One'],
            ['src' => '/two.png', 'thumbnail' => '/thumb.png', 'alt' => 'Second'],
        ]]);
        $this->assertStringContainsString('aria-label="Open preview: First &lt;image&gt;"', $html);
        $this->assertStringContainsString('src="/thumb.png"', $html);
        $this->assertStringContainsString('<dialog class="arch-media-viewer__dialog"', $html);
        $this->assertStringContainsString('aria-label="Gallery"', $html);
        $this->assertStringContainsString('Previous image', $html);
        $this->assertStringContainsString('Next image', $html);
        $this->assertStringContainsString('role="alert"', $html);
        $this->assertContains('<x-architect::media-viewer>', array_column((new ComponentCatalogue)->blade(), 'tag'));
    }

    public function test_invalid_media_lists_fail_explicitly(): void
    {
        foreach ([
            '<x-architect::media-viewer label="" :images="[[\'src\' => \'/a\', \'alt\' => \'A\']]" />',
            '<x-architect::media-viewer label="Gallery" :images="[]" />',
            '<x-architect::media-viewer label="Gallery" :images="[[\'src\' => \'/a\', \'alt\' => \'\']]" />',
            '<x-architect::media-viewer label="Gallery" :images="[[\'src\' => \'/a\', \'alt\' => \'A\', \'thumbnail\' => \'\']]" />',
            '<x-architect::media-viewer label="Gallery" size="huge" :images="[[\'src\' => \'/a\', \'alt\' => \'A\']]" />',
        ] as $template) {
            try {
                Blade::render($template);
                $this->fail('Invalid media viewer configuration should fail.');
            } catch (ViewException $exception) {
                $cause = $exception;
                while ($cause instanceof ViewException && $cause->getPrevious() !== null) {
                    $cause = $cause->getPrevious();
                }
                $this->assertInstanceOf(InvalidArgumentException::class, $cause);
            }

        }
    }

    public function test_presentation_options_control_dialog_width_and_captions(): void
    {
        $html = Blade::render('<x-architect::media-viewer label="Gallery" size="compact" :show-captions="false" :images="[[\'src\' => \'/a\', \'alt\' => \'A\', \'caption\' => \'Caption\']]" />');
        $this->assertStringContainsString('data-size="compact"', $html);
        $this->assertStringNotContainsString('<figcaption', $html);
    }
}
