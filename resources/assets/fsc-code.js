/*
 * Consent loader of the site standards (module `site`), printed inline (with the page nonce) by `<x-content::head />` and
 * `<x-content::body-end />`. `__CONFIG__` is replaced by `{key, event, all}` before printing; this comment is stripped.
 *
 * Customer code that needs consent is an inert `<template data-fsc-code data-consent="analytics|marketing|preferences">`. Once the
 * visitor accepted that category, the template is replaced by its content; every `<script>` is re-created (attributes copied, the
 * nonce added) so the browser runs it, one at a time in source order (an external script without `async` is awaited), and every
 * `<style>` gets the nonce.
 *
 * Consent is read from `localStorage[key]` (default `fsc-consent`, the same key the analytics helper reads) and from the `window`
 * event `event` (default `fsc:consent`). Understood: `accepted`/`all`/`true` (every category), `declined`/`necessary`/`none`/`false`
 * (none), `{categories: [...]}`, `{choice: 'all'|'none'|'custom', categories}`, `{analytics: true, marketing: false, ...}`
 * (`statistics` counts as analytics), a list, and the same as JSON text. Code that ran cannot be unloaded, so a revoked choice stops new
 * code at once and running code from the next page. A stored or announced choice WITHOUT a category also removes the first-party cookies
 * its code left (`_ga`, `_ga_*`, `_gid`, `_gat*` for analytics; `_gcl_*`, `_fbp`, `_fbc` for marketing) and sets Google's `ga-disable-<id>`,
 * so a running tag does not write them again. Without a choice nothing is touched. Idempotent: a second copy on the page only scans again. An element with
 * `data-fsc-code-placeholder` right before a template is removed when that template is activated.
 */
(function (w, d) {
    if (w.fscCode) { w.fscCode.scan(); return; }
    var c = __CONFIG__, cs = d.currentScript, n = cs ? (cs.nonce || cs.getAttribute('nonce') || '') : '', ok = {};
    function cats(v) {
        if (v === true) return c.all;
        if (v === false) return [];
        if (v == null || v === '') return null;
        if (typeof v === 'object') {
            if (Array.isArray(v)) return v.filter(function (x) { return typeof x === 'string'; });
            if (v.choice === 'all') return c.all;
            if (v.choice === 'none') return [];
            if (Array.isArray(v.categories)) return cats(v.categories);
            if ('accepted' in v && typeof v.accepted !== 'object') return cats(v.accepted);
            var r = [], f = false; r.no = [];
            for (var i = 0; i < c.all.length; i++) {
                var k = c.all[i], b = v[k];
                if (k === 'analytics' && typeof b !== 'boolean') b = v.statistics;
                if (typeof b === 'boolean') { f = true; (b ? r : r.no).push(k); }
            }
            return f ? r : null;
        }
        var t = String(v).trim().toLowerCase();
        if (/^(accepted|accept|all|granted|true|1|yes)$/.test(t)) return c.all;
        if (/^(declined|decline|rejected|denied|necessary|none|false|0|no|revoked)$/.test(t)) return [];
        if (t.charAt(0) === '{' || t.charAt(0) === '[') { try { return cats(JSON.parse(String(v))); } catch (e) { return null; } }
        return null;
    }
    function fresh(o) {
        var s = d.createElement('script');
        for (var i = 0; i < o.attributes.length; i++) { var a = o.attributes[i]; if (a.name !== 'nonce') s.setAttribute(a.name, a.value); }
        if (n) s.nonce = n;
        if (!o.hasAttribute('async')) s.async = false;
        s.text = o.text;
        return s;
    }
    // Scripts run strictly in source order, across templates: an external script without `async` is awaited (load or error, at most
    // 15 s) before the next script is inserted, so an inline init after its library works like in the original markup.
    var queue = [], busy = false;
    function next() {
        if (busy) return;
        var job = queue.shift();
        if (!job) return;
        var s = fresh(job[1]), p = job[0];
        if (s.getAttribute('src') && !s.hasAttribute('async')) {
            busy = true;
            var done = false, go = function () { if (done) return; done = true; busy = false; next(); };
            s.onload = go; s.onerror = go;
            w.setTimeout(go, 15000);
            if (p.parentNode) p.parentNode.replaceChild(s, p); else go();
        } else {
            if (p.parentNode) p.parentNode.replaceChild(s, p);
            next();
        }
    }
    function on(t) {
        var f = d.importNode(t.content, true), l = f.querySelectorAll('script,style');
        for (var i = 0; i < l.length; i++) {
            var e = l[i];
            if (e.tagName === 'SCRIPT') { var p = d.createComment(''); e.parentNode.replaceChild(p, e); queue.push([p, e]); }
            else if (n) e.nonce = n;
        }
        // A neutral placeholder right before the template (the page builder's `html` block) goes once the code is in.
        var ph = t.previousElementSibling;
        if (ph && ph.hasAttribute && ph.hasAttribute('data-fsc-code-placeholder') && ph.parentNode) ph.parentNode.removeChild(ph);
        t.parentNode.insertBefore(f, t);
        t.parentNode.removeChild(t);
        next();
    }
    function scan() {
        var l = d.querySelectorAll('template[data-fsc-code]');
        for (var i = 0; i < l.length; i++) if (ok[l[i].getAttribute('data-consent')] === true) on(l[i]);
    }
    var left = { analytics: /^_(ga|gid|ga_.+|gat.*)$/, marketing: /^_(gcl_.+|fbp|fbc)$/ }, off = [];
    function forget(k) {
        if (!left[k]) return;
        try {
            var jar = String(d.cookie || '').split('; '), host = String((w.location || {}).hostname || '').split('.');
            for (var i = 0; i < jar.length; i++) {
                var name = jar[i].split('=')[0], dead = name + '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/';
                if (!left[k].test(name)) continue;
                if (name.indexOf('_ga_') === 0) { var id = 'ga-disable-G-' + name.slice(4); w[id] = true; off.push(id); }
                d.cookie = dead;
                for (var j = 0; j < host.length - 1; j++) d.cookie = dead + '; domain=.' + host.slice(j).join('.');
            }
        } catch (e) {}
    }
    function grant(v) {
        var r = cats(v);
        if (!r) return;
        for (var i = 0; i < c.all.length; i++) {
            var k = c.all[i];
            if (r.indexOf(k) !== -1) { ok[k] = true; if (k === 'analytics') while (off.length) w[off.pop()] = false; }
            // `{marketing: true}` says nothing about analytics: only a category it names as false is revoked.
            else if (!r.no || r.no.indexOf(k) !== -1) { ok[k] = false; forget(k); }
        }
        scan();
    }
    try { grant(w.localStorage.getItem(c.key)); } catch (e) {}
    w.addEventListener(c.event, function (e) { grant(e && 'detail' in e ? e.detail : null); });
    w.addEventListener('storage', function (e) { if (e.key === c.key) grant(e.newValue); });
    if (d.readyState === 'loading') d.addEventListener('DOMContentLoaded', scan);
    w.fscCode = { scan: scan, grant: grant, granted: function (k) { return ok[k] === true; } };
})(window, document);
