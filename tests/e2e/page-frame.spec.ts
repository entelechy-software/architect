import { expect, test } from './support/fixtures';

/* Blocks placed straight into a page frame's content are spaced by the frame's gap, not left touching. */

test('the frame gap spaces the blocks in its content', async ({ page }) => {
    await page.goto('/page-frame');

    const { gap, spaces } = await page.evaluate(() => {
        const frame = document.querySelector('[data-frame]') as HTMLElement;
        const blocks = [...document.querySelectorAll('[data-block]')].map((el) => el.getBoundingClientRect());
        return {
            gap: parseFloat(getComputedStyle(frame).rowGap),
            spaces: blocks.slice(1).map((box, i) => Math.round(box.top - blocks[i].bottom)),
        };
    });

    expect(gap).toBeGreaterThan(0);
    expect(spaces).toEqual([Math.round(gap), Math.round(gap)]);
});
