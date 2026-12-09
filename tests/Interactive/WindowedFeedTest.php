<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Interactive;

use Entelechy\Architect\Interactive\WindowedFeed;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use UnexpectedValueException;

final class WindowedFeedTest extends TestCase
{
    #[Test]
    public function it_renders_escaped_items_and_stable_keys_as_window_data(): void
    {
        $html = WindowedFeed::make(
            'activity-feed',
            [['id' => 7, 'label' => '<script>alert(1)</script>']],
            'id',
            static fn (array $item): string => $item['label'],
        )->toHtml();

        self::assertStringContainsString('id="activity-feed"', $html);
        self::assertStringContainsString('data-arch-windowed-feed', $html);
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        $entries = $this->entriesFrom($html);
        self::assertSame('7', $entries[0]['key']);
        self::assertSame('&lt;script&gt;alert(1)&lt;/script&gt;', $entries[0]['html']);
    }

    #[Test]
    public function it_inserts_group_headers_and_keeps_server_rendered_html_explicitly_trusted(): void
    {
        $html = WindowedFeed::make(
            'grouped-feed',
            [['id' => 1, 'kind' => 'news'], ['id' => 2, 'kind' => 'news'], ['id' => 3, 'kind' => 'alerts']],
            'id',
            static fn (array $item): HtmlString => new HtmlString('<strong>'.$item['id'].'</strong>'),
        )->groupBy(
            static fn (array $item): string => $item['kind'],
            static fn (string $group): string => strtoupper($group),
        )->toHtml();

        $entries = $this->entriesFrom($html);
        self::assertSame(['group', 'item', 'item', 'group', 'item'], array_column($entries, 'type'));
        self::assertSame(['NEWS', 'ALERTS'], array_column(array_filter($entries, static fn (array $entry): bool => $entry['type'] === 'group'), 'label'));
        self::assertSame('<strong>1</strong>', $entries[1]['html']);
    }

    #[Test]
    public function duplicate_or_missing_item_keys_fail_explicitly(): void
    {
        $duplicate = WindowedFeed::make('duplicate-feed', [['id' => 1], ['id' => 1]], 'id', static fn () => 'item');
        $missing = WindowedFeed::make('missing-feed', [['label' => 'No key']], 'id', static fn () => 'item');

        try {
            $duplicate->render();
            self::fail('Duplicate item keys must be rejected.');
        } catch (UnexpectedValueException $exception) {
            self::assertStringContainsString('must be unique', $exception->getMessage());
        }

        $this->expectException(UnexpectedValueException::class);
        $missing->render();
    }

    #[Test]
    public function configuration_is_bounded_and_grouping_cannot_be_reordered(): void
    {
        foreach ([
            static fn () => WindowedFeed::make('1feed', [], 'id', static fn () => 'item'),
            static fn () => WindowedFeed::make('feed', [], 'id', static fn () => 'item')->itemHeight(0),
            static fn () => WindowedFeed::make('feed', [], 'id', static fn () => 'item')->overscan(9),
            static fn () => WindowedFeed::make('feed', [], 'id', static fn () => 'item')->maxVisibleItems(41),
        ] as $invalid) {
            try {
                $invalid();
                self::fail('Invalid feed configuration must be rejected.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $feed = WindowedFeed::make('grouped-feed', [], 'id', static fn () => 'item')
            ->groupBy(static fn () => 'group')
            ->reorderable();

        $this->expectException(LogicException::class);
        $feed->render();
    }

    /** @return list<array<string, mixed>> */
    private function entriesFrom(string $html): array
    {
        self::assertSame(1, preg_match('/data-items="([^"]*)"/', $html, $matches));

        return json_decode(html_entity_decode($matches[1], ENT_QUOTES), true, flags: JSON_THROW_ON_ERROR);
    }
}
