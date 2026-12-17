import AxeBuilder from '@axe-core/playwright';
import { expect, type Page, type TestInfo } from '@playwright/test';

export interface KnownViolation {
    rule: string;
    /** Part of the failing node's selector, as axe reports it. Omit to allow the rule everywhere on the page. */
    target?: string;
    reason: string;
}

/**
 * Runs axe against WCAG 2.2 A/AA and fails on serious or critical violations. The full result is attached to the
 * report, so moderate and minor findings can be read there too.
 */
export async function expectAccessible(page: Page, testInfo: TestInfo, options: { include?: string; known?: KnownViolation[] } = {}): Promise<void> {
    let builder = new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice']);
    if (options.include) builder = builder.include(options.include);

    const results = await builder.analyze();
    await testInfo.attach(`axe-${testInfo.attachments.length}`, { body: JSON.stringify(results.violations, null, 2), contentType: 'application/json' });

    const known = options.known ?? [];
    const failures = results.violations
        .filter((violation) => violation.impact === 'serious' || violation.impact === 'critical')
        .map((violation) => ({
            ...violation,
            nodes: violation.nodes.filter((node) => !known.some((k) => k.rule === violation.id && (k.target === undefined || node.target.join(' ').includes(k.target)))),
        }))
        .filter((violation) => violation.nodes.length > 0)
        .map((violation) => `${violation.impact} ${violation.id}: ${violation.help}\n${violation.nodes.map((node) => `    ${node.target.join(' ')}`).join('\n')}`);

    expect(failures, 'serious or critical accessibility violations').toEqual([]);
}
