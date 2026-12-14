/**
 * ApexCharts makes its <svg> focusable (tabindex 0) as well as every legend entry. The drawing itself is not something a
 * keyboard or screen reader user can use (the same numbers are offered as a table next to it), so it leaves the tab order and
 * the accessibility tree. The legend entries are left to ApexCharts, which names them ("Series, visible. Press Enter or Space
 * to toggle.") and toggles them from the keyboard itself.
 *
 * @param {HTMLElement} root
 */
export function tidyChartAccessibility(root) {
    root.querySelectorAll('svg.apexcharts-svg').forEach((svg) => {
        svg.removeAttribute('tabindex');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('focusable', 'false');
    });
}
