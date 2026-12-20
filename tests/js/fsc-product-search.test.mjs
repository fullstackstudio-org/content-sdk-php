// Tests of resources/assets/fsc-product-search.js with a minimal fake browser (no dependencies). Run: `bun test packages/content-sdk-php/tests/js`.
import { describe, expect, it } from 'bun:test';
import { readFileSync } from 'node:fs';
import { join } from 'node:path';

const source = readFileSync(join(import.meta.dir, '../../resources/assets/fsc-product-search.js'), 'utf8');

function matches(node, selector) {
    const attr = /^\[([a-z-]+)(?:=([a-z-]+))?\]$/.exec(selector);

    if (attr) {
        return attr[2] ? node.attrs[attr[1]] === attr[2] : attr[1] in node.attrs;
    }

    return false;
}

function el(tag, attrs = {}) {
    const listeners = {};
    let ownText = '';
    const node = {
        tagName: tag,
        attrs: { ...attrs },
        children: [],
        hidden: false,
        value: '',
        id: attrs.id || '',
        className: '',
        _classes: new Set(),
        classList: {
            add: (c) => node._classes.add(c),
            remove: (c) => node._classes.delete(c),
            toggle: (c, on) => (on ? node._classes.add(c) : node._classes.delete(c)),
            has: (c) => node._classes.has(c),
        },
        getAttribute: (n) => (n in node.attrs ? node.attrs[n] : null),
        setAttribute: (n, v) => { node.attrs[n] = String(v); },
        removeAttribute: (n) => { delete node.attrs[n]; },
        appendChild: (c) => { node.children.push(c); return c; },
        addEventListener: (type, fn) => { (listeners[type] ||= []).push(fn); },
        focus: () => {},
        scrollIntoView: () => {},
        querySelector: (selector) => node.querySelectorAll(selector)[0] || null,
        querySelectorAll: (selector) => {
            const out = [];
            const walk = (n) => n.children.forEach((c) => {
                if (matches(c, selector)) { out.push(c); }
                walk(c);
            });
            walk(node);
            return out;
        },
        fire: (type, extra = {}) => {
            const event = { type, preventDefault() { this.prevented = true; }, ...extra };
            (listeners[type] || []).forEach((fn) => fn(event));
            return event;
        },
        find: (className) => {
            const out = [];
            const walk = (n) => n.children.forEach((c) => {
                if (c._classes.has(className)) { out.push(c); }
                walk(c);
            });
            walk(node);
            return out;
        },
    };
    Object.defineProperty(node, 'className', {
        get: () => [...node._classes].join(' '),
        set: (v) => { node._classes = new Set(String(v).split(' ').filter(Boolean)); },
    });
    Object.defineProperty(node, 'textContent', {
        get: () => ownText + node.children.map((c) => c.textContent).join(''),
        set: (v) => { node.children = []; ownText = String(v); },
    });
    return node;
}

const text = (value) => ({ tagName: '#text', attrs: {}, children: [], _classes: new Set(), textContent: value });

function build(extra = {}) {
    const config = {
        searchUrl: '/_fsc/products/search', name: 'q', categoryParam: 'category', limit: 6, locale: 'nl', hubLocale: null,
        labels: { allResults: 'Alle resultaten ({count})', results: '{count} resultaten', noResults: 'Geen producten gevonden', from: 'vanaf', outOfStock: 'Niet leverbaar', was: 'Was' },
        ...extra,
    };
    const root = el('div', { id: 'p1', 'data-fsc-psearch': '', 'data-fsc-config': JSON.stringify(config) });
    const form = el('form', { action: '/zoeken' });
    const input = el('input', { id: 'p1-q', 'data-fsc-q': '' });
    input.form = form;
    const list = el('ul', { id: 'p1-list', 'data-fsc-list': '' });
    list.hidden = true;
    const status = el('p', { 'data-fsc-status': '' });
    form.appendChild(input);
    form.appendChild(list);
    root.appendChild(form);
    root.appendChild(status);

    return { root, input, list, status, form };
}

const PRODUCT = {
    id: '1', name: 'AMD Ryzen 7 9800X3D', summary: 'Processor voor gamers.', path: '/producten/ryzen', image: { url: 'https://hub.test/media/1', width: 1200, height: 1200 },
    currency: 'EUR', priceFromCents: 44900, priceToCents: 44900, compareAtPriceCents: 49900, discountPercent: 10, inStock: true,
};
const ANSWER = { enabled: true, query: 'ryzen', total: 12, products: [PRODUCT, { ...PRODUCT, id: '2', name: 'Ryzen 5', path: '/producten/ryzen-5', priceToCents: 55900, compareAtPriceCents: null, discountPercent: null, inStock: false, image: null }], categories: [{ slug: 'processors', name: 'Processors', count: 9 }] };

function run(dom, responses, viewport = 0) {
    const timers = [];
    const requests = [];
    const assigned = [];
    const resolvers = [];
    const document = {
        readyState: 'complete',
        documentElement: { lang: 'nl', clientWidth: viewport },
        querySelectorAll: () => [dom.root],
        addEventListener: () => {},
        createElement: (tag) => el(tag),
        createTextNode: (value) => text(value),
    };
    const window = {
        clearTimeout: (id) => { if (id) { timers[id - 1] = null; } },
        setTimeout: (fn) => { timers.push(fn); return timers.length; },
        location: { assign: (url) => assigned.push(url) },
    };
    const fetch = (url, init) => {
        requests.push(url);
        const reply = responses(url, requests.length);

        if (reply && reply.hold) {
            return new Promise((resolve) => resolvers.push(() => resolve({ ok: true, status: 200, json: () => Promise.resolve(reply.hold) })));
        }

        return Promise.resolve({ ok: !!reply && !reply.status, status: reply && reply.status ? reply.status : 200, json: () => Promise.resolve(reply) });
    };
    new Function('document', 'window', 'fetch', 'AbortController', source)(document, window, fetch, undefined);

    return {
        requests, assigned, resolvers, flush: () => new Promise((resolve) => setTimeout(resolve, 0)),
        timer: () => { const fns = timers.filter(Boolean); timers.length = 0; fns.forEach((fn) => fn()); },
        timerCount: () => timers.filter(Boolean).length,
    };
}

function type(dom, ctx, value) {
    dom.input.value = value;
    dom.input.fire('input');
}

describe('fsc-product-search.js', () => {
    it('turns the input into a combobox and starts closed', () => {
        const dom = build();
        run(dom, () => null);

        expect(dom.input.getAttribute('role')).toBe('combobox');
        expect(dom.input.getAttribute('aria-expanded')).toBe('false');
        expect(dom.input.getAttribute('aria-controls')).toBe('p1-list');
        expect(dom.list.hidden).toBe(true);
    });

    it('debounces, ignores a one letter term and asks the site route with the term and limit', async () => {
        const dom = build({ hubLocale: 'nl-NL' });
        const ctx = run(dom, () => ANSWER);

        type(dom, ctx, 'r');
        expect(ctx.timerCount()).toBe(0);

        type(dom, ctx, 'ry');
        type(dom, ctx, 'ryzen 7');
        expect(ctx.timerCount()).toBe(1);
        expect(ctx.requests.length).toBe(0);
        ctx.timer();
        await ctx.flush();

        expect(ctx.requests).toEqual(['/_fsc/products/search?limit=6&q=ryzen%207&locale=nl-NL']);
    });

    it('draws categories, products with photo, marked name, prices, badge and stock, and the all results link', async () => {
        const dom = build();
        const ctx = run(dom, () => ANSWER);

        type(dom, ctx, 'ryzen');
        ctx.timer();
        await ctx.flush();

        expect(dom.list.hidden).toBe(false);
        expect(dom.input.getAttribute('aria-expanded')).toBe('true');
        const options = dom.list.querySelectorAll('[role=option]');
        expect(options.length).toBe(4);

        const [category, first, second, all] = options;
        expect(category.find('fsc-psearch__cat-name')[0].textContent).toBe('Processors');
        expect(category.children[0].getAttribute('href')).toBe('/zoeken?q=ryzen&category=processors');
        expect(category.find('fsc-psearch__cat-count')[0].textContent).toBe('9');

        expect(first.find('fsc-product-result__name')[0].textContent).toBe('AMD Ryzen 7 9800X3D');
        expect(first.find('fsc-product-result__name')[0].children.some((c) => c.tagName === 'mark' && c.textContent === 'Ryzen')).toBe(true);
        expect(first.find('fsc-product-result__summary')[0].textContent).toBe('Processor voor gamers.');
        expect(first.find('fsc-product-result__amount')[0].textContent.replace(/\u00a0/g, ' ')).toBe('€ 449,00');
        expect(first.find('fsc-product-result__was')[0].textContent.replace(/\u00a0/g, ' ')).toBe('Was € 499,00');
        expect(first.find('fsc-product-result__badge')[0].textContent).toBe('-10%');
        expect(first.find('fsc-product-result__from').length).toBe(0);
        const img = first.find('fsc-product-result__image')[0];
        expect([img.getAttribute('width'), img.getAttribute('height'), img.getAttribute('alt')]).toEqual(['48', '48', '']);
        expect(first.children[0].getAttribute('href')).toBe('/producten/ryzen');
        expect(first._classes.has('fsc-psearch__first')).toBe(true);

        expect(second.find('fsc-product-result__from')[0].textContent).toBe('vanaf');
        expect(second.find('fsc-product-result__stock')[0].textContent).toBe('Niet leverbaar');
        expect(second._classes.has('is-unavailable')).toBe(true);
        expect(second.find('fsc-product-result__image').length).toBe(0);

        expect(all.textContent).toBe('Alle resultaten (12)');
        expect(all.children[0].getAttribute('href')).toBe('/zoeken?q=ryzen');
        expect(dom.status.textContent).toBe('12 resultaten');
    });

    it('never puts server text in as HTML and skips unsafe links and photos', async () => {
        const dom = build();
        const ctx = run(dom, () => ({
            enabled: true, total: 3, categories: [],
            products: [
                { ...PRODUCT, name: '<img src=x onerror=alert(1)>', summary: '<script>x</script>' },
                { ...PRODUCT, id: '3', name: 'Evil', path: 'javascript:alert(1)' },
                { ...PRODUCT, id: '4', name: 'Evil 2', path: '//evil.test/x' },
                { ...PRODUCT, id: '5', name: 'Photo', path: '/p', image: { url: 'javascript:alert(1)' } },
            ],
        }));

        type(dom, ctx, 'zzz');
        ctx.timer();
        await ctx.flush();

        const options = dom.list.querySelectorAll('[role=option]');
        expect(options.length).toBe(3); // two products + all results
        expect(options[0].find('fsc-product-result__name')[0].textContent).toBe('<img src=x onerror=alert(1)>');
        expect(options[0].find('fsc-product-result__summary')[0].textContent).toBe('<script>x</script>');
        expect(options[1].find('fsc-product-result__image').length).toBe(0);
        expect(options.map((o) => o.children[0].getAttribute('href'))).not.toContain('javascript:alert(1)');
    });

    it('keys: arrows move, Enter follows the highlighted link, Escape closes', async () => {
        const dom = build();
        const ctx = run(dom, () => ANSWER);

        type(dom, ctx, 'ryzen');
        ctx.timer();
        await ctx.flush();

        const enterWithoutHighlight = dom.input.fire('keydown', { key: 'Enter' });
        expect(enterWithoutHighlight.prevented).toBeUndefined();
        expect(ctx.assigned).toEqual([]);

        dom.input.fire('keydown', { key: 'ArrowDown' });
        dom.input.fire('keydown', { key: 'ArrowDown' });
        expect(dom.input.getAttribute('aria-activedescendant')).toBe('p1-opt-1');
        dom.input.fire('keydown', { key: 'ArrowUp' });
        dom.input.fire('keydown', { key: 'ArrowUp' });
        expect(dom.input.getAttribute('aria-activedescendant')).toBe('p1-opt-3'); // wraps to "All results"
        dom.input.fire('keydown', { key: 'ArrowDown' });
        dom.input.fire('keydown', { key: 'ArrowDown' });
        dom.input.fire('keydown', { key: 'Enter' });
        expect(ctx.assigned).toEqual(['/producten/ryzen']);

        dom.input.fire('keydown', { key: 'Escape' });
        expect(dom.list.hidden).toBe(true);
        expect(dom.input.getAttribute('aria-expanded')).toBe('false');
        expect(dom.input.getAttribute('aria-activedescendant')).toBe(null);

        // ArrowDown brings the last answer back for the same term, without a new request.
        dom.input.fire('keydown', { key: 'ArrowDown' });
        expect(dom.list.hidden).toBe(false);
        expect(ctx.requests.length).toBe(1);
    });

    it('ignores an answer for an older term and keeps a small cache per term', async () => {
        const dom = build();
        const ctx = run(dom, (url) => (url.includes('q=ryz') && !url.includes('q=ryzen') ? { hold: { ...ANSWER, products: [{ ...PRODUCT, name: 'OLD' }] } } : ANSWER));

        type(dom, ctx, 'ryz');
        ctx.timer();
        type(dom, ctx, 'ryzen');
        ctx.timer();
        await ctx.flush();
        ctx.resolvers.forEach((resolve) => resolve());
        await ctx.flush();

        expect(dom.list.textContent).not.toContain('OLD');
        expect(dom.list.textContent).toContain('AMD Ryzen 7 9800X3D');

        // The same term again: straight from memory.
        type(dom, ctx, 'ry');
        type(dom, ctx, 'Ryzen');
        expect(ctx.timerCount()).toBe(0);
        expect(ctx.requests.length).toBe(2);
        expect(dom.list.hidden).toBe(false);
    });

    it('shows a message without results and closes below two characters', async () => {
        const dom = build();
        const ctx = run(dom, () => ({ enabled: true, total: 0, products: [], categories: [] }));

        type(dom, ctx, 'qqq');
        ctx.timer();
        await ctx.flush();

        expect(dom.list.textContent).toBe('Geen producten gevonden');
        expect(dom.list.querySelectorAll('[role=option]').length).toBe(0);
        expect(dom.status.textContent).toBe('Geen producten gevonden');

        type(dom, ctx, 'q');
        expect(dom.list.hidden).toBe(true);
    });

    it('closes instead of saying "nothing found" when the Hub did not answer', async () => {
        const dom = build();
        const ctx = run(dom, () => ({ enabled: true, unavailable: true, total: 0, products: [], categories: [] }));

        type(dom, ctx, 'ryzen');
        ctx.timer();
        await ctx.flush();

        expect(dom.list.hidden).toBe(true);
        expect(dom.list.textContent).not.toContain('Geen producten');

        // Not remembered: the next time the same term is asked again.
        type(dom, ctx, 'ryze');
        type(dom, ctx, 'ryzen');
        ctx.timer();
        expect(ctx.requests.length).toBe(2);
    });

    it('turns itself off when the route answers enabled:false', async () => {
        const dom = build();
        const ctx = run(dom, () => ({ enabled: false }));

        type(dom, ctx, 'ryzen');
        ctx.timer();
        await ctx.flush();

        expect(dom.list.hidden).toBe(true);
        expect(dom.input.getAttribute('role')).toBe(null);

        type(dom, ctx, 'ryzen 7');
        expect(ctx.timerCount()).toBe(0);
        expect(ctx.requests.length).toBe(1);
    });

    it('a failed or rate limited request leaves the form alone; a 429 pauses new requests', async () => {
        const dom = build();
        const ctx = run(dom, () => ({ status: 429 }));

        type(dom, ctx, 'ryzen');
        ctx.timer();
        await ctx.flush();
        expect(dom.list.hidden).toBe(true);

        type(dom, ctx, 'ryzen 7');
        expect(ctx.timerCount()).toBe(0);
    });

    it('splitName marks every typed word, case-insensitively, and a single letter only at a word start', () => {
        const run2 = (name, term) => {
            const window = {};
            new Function('document', 'window', 'fetch', source)({ readyState: 'complete', querySelectorAll: () => [] }, window, () => {});

            return window.fscProductSearch.splitName(name, term);
        };

        expect(run2('AMD Ryzen 7', 'ryzen')).toEqual([{ text: 'AMD ', mark: false }, { text: 'Ryzen', mark: true }, { text: ' 7', mark: false }]);
        expect(run2('Stoel Pro', 'p')).toEqual([{ text: 'Stoel ', mark: false }, { text: 'P', mark: true }, { text: 'ro', mark: false }]);
        expect(run2('Papier', 'zz')).toEqual([{ text: 'Papier', mark: false }]);
        expect(run2('Ryzen 9 9950X', 'ryzen 9')).toEqual([{ text: 'Ryzen', mark: true }, { text: ' ', mark: false }, { text: '9', mark: true }, { text: ' ', mark: false }, { text: '9', mark: true }, { text: '950X', mark: false }]);
    });
});

describe('fsc-product-search.js placement', () => {
    async function open(rect, viewport) {
        const dom = build();
        dom.list.style = {};
        dom.list.getBoundingClientRect = () => rect;
        const ctx = run(dom, () => ANSWER, viewport);

        type(dom, ctx, 'ryzen');
        ctx.timer();
        await ctx.flush();

        return dom.list.style.marginLeft;
    }

    it('moves a list that sticks out of the window to the left, but never past the left edge', async () => {
        expect(await open({ left: 44, right: 396 }, 390)).toBe('-14px');
        expect(await open({ left: 10, right: 400 }, 390)).toBe('-2px');
    });

    it('leaves a list that fits, or a window of unknown width, alone', async () => {
        expect(await open({ left: 44, right: 300 }, 390)).toBe('');
        expect(await open({ left: 44, right: 900 }, 0)).toBe('');
    });
});
