/**
 * Remote options for the command menu and the combobox: ask a server for the options matching what was typed.
 *
 * The endpoint receives the text as a query parameter (`q` by default) and answers JSON: a list of options, or `{ "data": [...] }`.
 * An option is `{ value, label }` with optional `description`, `group`, `icon`, `shortcut`, `keywords`, `disabled`, `href`, `event`.
 * The server decides who may see what: the endpoint must authorise the request, and nothing here is a permission check. The
 * response is treated as untrusted: only the known fields are kept, as strings, links are limited to safe URLs, and at most
 * 100 options are used. Rendering goes through Alpine's x-text, so option text is never interpreted as markup.
 *
 * Requests wait for a pause in typing, a newer request cancels an older one, and a late answer to an old query is ignored.
 */

const SAFE_SCHEME = /^(https?|mailto|tel):/i;

/** The request URL for a query, keeping any parameters the source already has. */
export function architectRemoteUrl(source, query, param = 'q') {
    const url = new URL(source, typeof window !== 'undefined' ? window.location.href : 'http://localhost/');
    url.searchParams.set(param, query);

    return url.pathname + url.search + url.hash;
}

/** A link that may be followed: relative, or http(s), mailto, tel. Anything else (javascript:, data:) is refused. */
export function architectRemoteSafeHref(href) {
    if (typeof href !== 'string' || href === '' || href.length > 2048 || /[\u0000-\u0020\u007f]/.test(href)) return null;
    if (/^[a-z][a-z0-9+.-]*:/i.test(href)) return SAFE_SCHEME.test(href) ? href : null;

    return href;
}

/** The options from a response body, cleaned; or null when the body is not a list of options. */
export function architectRemoteNormalise(payload, limit = 100) {
    const list = Array.isArray(payload) ? payload : (payload && Array.isArray(payload.data) ? payload.data : null);
    if (list === null) return null;
    const seen = new Set();
    const options = [];

    for (const entry of list) {
        if (options.length >= limit) break;
        if (!entry || typeof entry !== 'object') continue;
        const value = entry.value === undefined ? undefined : String(entry.value);
        const label = entry.label === undefined ? undefined : String(entry.label);
        if (!value || !label || seen.has(value)) continue;
        seen.add(value);
        const text = (field) => (typeof entry[field] === 'string' && entry[field] !== '' ? entry[field].slice(0, 300) : null);
        options.push({
            value: value.slice(0, 300),
            label: label.slice(0, 300),
            keywords: text('keywords') ?? '',
            group: text('group'),
            description: text('description'),
            icon: typeof entry.icon === 'string' && /^[a-z0-9 _-]{1,60}$/.test(entry.icon) ? entry.icon : null,
            shortcut: text('shortcut'),
            disabled: entry.disabled === true,
            href: architectRemoteSafeHref(entry.href),
            event: typeof entry.event === 'string' && /^[A-Za-z][A-Za-z0-9:._-]{0,80}$/.test(entry.event) ? entry.event : null,
        });
    }

    return options;
}

/**
 * A loader for one component. `request(query, done)` waits for a pause, fetches, and calls `done` with
 * `{ status: 'loading' | 'ready' | 'error', options?, query }`: first loading, then ready or error. `cancel()` drops anything pending.
 */
export function architectRemoteLoader({ source, param = 'q', debounce = 250, fetcher = null } = {}) {
    let timer = null;
    let controller = null;
    let sequence = 0;

    const cancel = () => {
        clearTimeout(timer);
        controller?.abort();
        controller = null;
        sequence++;
    };

    return {
        cancel,

        request(query, done) {
            cancel();
            const mine = sequence;
            done({ status: 'loading', query });
            timer = setTimeout(async () => {
                controller = typeof AbortController === 'function' ? new AbortController() : null;
                try {
                    const send = fetcher ?? ((url, init) => fetch(url, init));
                    const response = await send(architectRemoteUrl(source, query, param), {
                        credentials: 'same-origin',
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        signal: controller?.signal,
                    });
                    if (!response.ok) throw new Error(String(response.status));
                    const options = architectRemoteNormalise(await response.json());
                    if (options === null) throw new Error('unexpected response');
                    if (mine === sequence) done({ status: 'ready', options, query });
                } catch (error) {
                    // A cancelled request is not a failure, and a late failure of an old query is not news.
                    if (error?.name !== 'AbortError' && mine === sequence) done({ status: 'error', query });
                }
            }, debounce);
        },
    };
}
