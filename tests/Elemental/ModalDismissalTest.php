<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;

class ModalDismissalTest extends TestCase
{
    public function test_outside_click_handler_is_scoped_to_the_wrapper_and_disabled_when_requested(): void
    {
        $modal = Blade::render('<x-architect::modal name="example"><button>Inside</button></x-architect::modal>');
        $this->assertMatchesRegularExpression('/class="arch-modal__wrapper"\\s+x-show="open"\\s+@click\\.self="open = false"/', $modal);
        $this->assertStringContainsString('architect:modal:open:example', $modal);
        $this->assertStringContainsString('architect:modal:close:example', $modal);

        $locked = Blade::render('<x-architect::modal name="example" :dismissable="false">Body</x-architect::modal>');
        $this->assertStringNotContainsString('@click.self', $locked);
        $this->assertStringNotContainsString('@click="open = false"', $locked);
    }
}
