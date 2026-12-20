/* Fullstack Content: product search while typing for <x-content::product-search>. Plain JavaScript, no dependencies.
   The component renders a normal <form method="get"> to your results page (it works without this script). This script adds a combobox list
   below the field: matching categories, products (photo, name with the typed part marked, one line of description, price) and "All results".
   It only talks to this site's own search route (data-fsc-config.searchUrl), never to the Hub. Everything that comes from the server is put in
   the page with textContent, never as HTML, and a link is only followed when it is a path on this site or an http(s) URL. */
(function () {
    "use strict";

    var DEBOUNCE_MS = 120;
    var MIN_CHARS = 2;
    var CACHE_MAX = 30;
    var PAUSE_MS = 10000;
    var IMAGE_SIZE = 48;

    function safeUrl(value) {
        return typeof value === "string" && (/^\/(?!\/)/.test(value) || /^https?:\/\//i.test(value)) && !/[\s\\]/.test(value) ? value : null;
    }

    function make(tag, className, text) {
        var node = document.createElement(tag);

        if (className) {
            node.className = className;
        }

        if (text != null) {
            node.textContent = text;
        }

        return node;
    }

    /** The name in pieces, the parts that match a typed word flagged (same rules as the server's ProductResult::split). */
    function splitName(name, term) {
        var words = [];

        String(term || "").toLowerCase().split(/\s+/).forEach(function (word) {
            if (word && words.indexOf(word) < 0) {
                words.push(word);
            }
        });

        var lower = name.toLowerCase();

        if (words.length === 0 || lower.length !== name.length) {
            return [{ text: name, mark: false }];
        }

        var marked = [];
        var i;

        for (i = 0; i < name.length; i++) {
            marked.push(false);
        }

        words.forEach(function (word) {
            var at = lower.indexOf(word);

            while (at >= 0) {
                // A one-letter term only marks the start of a word.
                if (word.length > 1 || at === 0 || !/[a-z0-9\u00c0-\u024f]/i.test(lower.charAt(at - 1))) {
                    for (var k = at; k < at + word.length; k++) {
                        marked[k] = true;
                    }
                }

                at = lower.indexOf(word, at + 1);
            }
        });

        var parts = [];

        marked.forEach(function (flag, index) {
            var last = parts[parts.length - 1];

            if (last && last.mark === flag) {
                last.text += name.charAt(index);
            } else {
                parts.push({ text: name.charAt(index), mark: flag });
            }
        });

        return parts;
    }

    function init(root) {
        if (root.getAttribute("data-fsc-ready") === "1") {
            return;
        }

        var config;

        try {
            config = JSON.parse(root.getAttribute("data-fsc-config") || "{}");
        } catch (error) {
            return;
        }

        var labels = config.labels || {};
        var input = root.querySelector("[data-fsc-q]");
        var list = root.querySelector("[data-fsc-list]");
        var status = root.querySelector("[data-fsc-status]");
        var form = input && input.form ? input.form : root.querySelector("form");

        if (!input || !list || !config.searchUrl) {
            return;
        }

        root.setAttribute("data-fsc-ready", "1");
        root.classList.add("fsc-psearch--enhanced");
        input.setAttribute("role", "combobox");
        input.setAttribute("aria-autocomplete", "list");
        input.setAttribute("aria-expanded", "false");
        input.setAttribute("aria-controls", list.id);

        var items = [];
        var active = -1;
        var timer = null;
        var controller = null;
        var counter = 0;
        var cache = {};
        var cacheKeys = [];
        var last = null;
        var disabled = false;
        var pausedUntil = 0;
        var formats = {};

        function text(key, values) {
            var out = String(labels[key] || "");

            Object.keys(values || {}).forEach(function (name) {
                out = out.replace("{" + name + "}", values[name]);
            });

            return out;
        }

        function pageLocale() {
            var lang = typeof document.documentElement === "object" && document.documentElement ? document.documentElement.lang : "";

            return lang || config.locale || "nl";
        }

        function money(cents, currency) {
            var key = currency;

            if (!formats[key]) {
                try {
                    formats[key] = new Intl.NumberFormat(pageLocale(), { style: "currency", currency: currency });
                } catch (error) {
                    try {
                        formats[key] = new Intl.NumberFormat(config.locale || "nl", { style: "currency", currency: currency });
                    } catch (second) {
                        formats[key] = { format: function (value) { return currency + " " + value.toFixed(2); } };
                    }
                }
            }

            return formats[key].format(cents / 100);
        }

        function resultsHref(query, category) {
            var base = (form && form.getAttribute("action")) || "";
            var href = base + (base.indexOf("?") < 0 ? "?" : "&") + encodeURIComponent(config.name || "q") + "=" + encodeURIComponent(query);

            return category ? href + "&" + encodeURIComponent(config.categoryParam || "category") + "=" + encodeURIComponent(category) : href;
        }

        function closeList() {
            list.hidden = true;
            list.textContent = "";
            items = [];
            active = -1;
            input.setAttribute("aria-expanded", "false");
            input.removeAttribute("aria-activedescendant");
        }

        /** A list wider than a narrow field (min-width in the stylesheet) is moved to the left until it fits in the window. */
        function place() {
            if (typeof list.getBoundingClientRect !== "function" || !list.style) {
                return;
            }

            list.style.marginLeft = "";

            var rect = list.getBoundingClientRect();
            var width = (document.documentElement && document.documentElement.clientWidth) || window.innerWidth || 0;
            var over = width > 0 ? rect.right - (width - 8) : 0;

            if (over > 0) {
                var shift = Math.min(over, Math.max(0, rect.left - 8));

                if (shift > 0) {
                    list.style.marginLeft = -shift + "px";
                }
            }
        }

        function highlight(index, scroll) {
            var options = list.querySelectorAll("[role=option]");

            Array.prototype.forEach.call(options, function (node, i) {
                node.setAttribute("aria-selected", i === index ? "true" : "false");
                node.classList.toggle("is-active", i === index);
            });

            active = index;

            if (index >= 0 && options[index]) {
                input.setAttribute("aria-activedescendant", options[index].id);

                if (scroll !== false) {
                    options[index].scrollIntoView({ block: "nearest" });
                }
            } else {
                input.removeAttribute("aria-activedescendant");
            }
        }

        function option(className, href) {
            var li = make("li", className);
            var link = make("a", "fsc-product-result__link");

            li.id = root.id + "-opt-" + items.length;
            li.setAttribute("role", "option");
            li.setAttribute("aria-selected", "false");
            link.setAttribute("href", href);
            link.setAttribute("tabindex", "-1");
            li.appendChild(link);
            items.push({ href: href, index: items.length });
            (function (index) {
                li.addEventListener("mousemove", function () {
                    if (active !== index) {
                        highlight(index, false);
                    }
                });
            })(items.length - 1);

            return { li: li, link: link };
        }

        function productOption(product, query, firstOfGroup) {
            var href = safeUrl(product.path);

            if (!href || typeof product.name !== "string" || !product.name) {
                return null;
            }

            var parts = option("fsc-product-result" + (firstOfGroup ? " fsc-psearch__first" : "") + (product.inStock === false ? " is-unavailable" : ""), href);
            var link = parts.link;
            var media = make("span", "fsc-product-result__media");
            var image = product.image && safeUrl(product.image.url);

            if (image) {
                var img = make("img", "fsc-product-result__image");
                img.setAttribute("src", image);
                img.setAttribute("width", String(IMAGE_SIZE));
                img.setAttribute("height", String(IMAGE_SIZE));
                img.setAttribute("alt", "");
                img.setAttribute("loading", "lazy");
                img.setAttribute("decoding", "async");
                media.appendChild(img);
            }

            link.appendChild(media);

            var body = make("span", "fsc-product-result__text");
            var name = make("span", "fsc-product-result__name");

            splitName(product.name, query).forEach(function (part) {
                name.appendChild(part.mark ? make("mark", "", part.text) : document.createTextNode(part.text));
            });
            body.appendChild(name);

            if (product.summary) {
                body.appendChild(make("span", "fsc-product-result__summary", String(product.summary)));
            }

            link.appendChild(body);

            var price = make("span", "fsc-product-result__price");
            var currency = typeof product.currency === "string" ? product.currency : "EUR";
            var from = typeof product.priceFromCents === "number" ? product.priceFromCents : null;

            if (from !== null) {
                var main = make("span", "fsc-product-result__main");

                if (typeof product.priceToCents === "number" && product.priceToCents !== from) {
                    main.appendChild(make("span", "fsc-product-result__from", text("from")));
                    main.appendChild(document.createTextNode(" "));
                }

                main.appendChild(make("span", "fsc-product-result__amount", money(from, currency)));
                price.appendChild(main);
            }

            var compare = typeof product.compareAtPriceCents === "number" && from !== null && product.compareAtPriceCents > from ? product.compareAtPriceCents : null;
            var percent = typeof product.discountPercent === "number" && product.discountPercent >= 1 && product.discountPercent <= 100 ? product.discountPercent : null;

            if (compare !== null || percent !== null) {
                var deal = make("span", "fsc-product-result__deal");

                if (compare !== null) {
                    var was = make("s", "fsc-product-result__was");
                    was.appendChild(make("span", "fsc-sr-only", text("was") + " "));
                    was.appendChild(document.createTextNode(money(compare, currency)));
                    deal.appendChild(was);
                }

                if (percent !== null) {
                    deal.appendChild(make("span", "fsc-product-result__badge", "-" + percent + "%"));
                }

                price.appendChild(deal);
            }

            if (product.inStock === false) {
                price.appendChild(make("span", "fsc-product-result__stock", text("outOfStock")));
            }

            link.appendChild(price);

            return parts.li;
        }

        function render(data, query) {
            list.textContent = "";
            items = [];
            active = -1;

            var categories = Array.isArray(data.categories) ? data.categories.slice(0, 3) : [];
            var products = Array.isArray(data.products) ? data.products.slice(0, 8) : [];
            var nodes = [];

            categories.forEach(function (category) {
                if (!category || typeof category.name !== "string" || typeof category.slug !== "string") {
                    return;
                }

                var parts = option("fsc-psearch__cat", resultsHref(query, category.slug));
                parts.link.appendChild(make("span", "fsc-psearch__cat-name", category.name));

                if (typeof category.count === "number") {
                    parts.link.appendChild(make("span", "fsc-psearch__cat-count", String(category.count)));
                }

                nodes.push(parts.li);
            });

            var first = nodes.length > 0;

            products.forEach(function (product) {
                var node = productOption(product, query, first);

                if (node) {
                    nodes.push(node);
                    first = false;
                }
            });

            var total = typeof data.total === "number" ? data.total : products.length;

            if (nodes.length === 0) {
                list.appendChild(make("li", "fsc-psearch__empty", text("noResults")));
                status.textContent = text("noResults");
            } else {
                var all = option("fsc-psearch__all", resultsHref(query));
                all.link.appendChild(document.createTextNode(text("allResults", { count: total })));
                nodes.push(all.li);
                status.textContent = text("results", { count: total });
            }

            nodes.forEach(function (node) {
                list.appendChild(node);
            });

            list.hidden = false;
            input.setAttribute("aria-expanded", "true");
            place();
        }

        function remember(key, data) {
            if (!cache[key]) {
                cacheKeys.push(key);

                if (cacheKeys.length > CACHE_MAX) {
                    delete cache[cacheKeys.shift()];
                }
            }

            cache[key] = data;
        }

        function turnOff() {
            disabled = true;
            closeList();
            input.removeAttribute("role");
            input.removeAttribute("aria-autocomplete");
            input.removeAttribute("aria-expanded");
            input.removeAttribute("aria-controls");
        }

        function show(data, query) {
            last = { data: data, query: query };
            render(data, query);
        }

        function fetchResults(query) {
            if (controller) {
                controller.abort();
            }

            controller = typeof AbortController === "function" ? new AbortController() : null;

            var mine = ++counter;
            var url = config.searchUrl + "?limit=" + encodeURIComponent(String(config.limit || 6)) + "&q=" + encodeURIComponent(query);

            if (config.hubLocale) {
                url += "&locale=" + encodeURIComponent(config.hubLocale);
            }

            fetch(url, { headers: { Accept: "application/json" }, credentials: "omit", signal: controller ? controller.signal : undefined })
                .then(function (response) {
                    if (response.status === 429) {
                        pausedUntil = Date.now() + PAUSE_MS;
                    }

                    return response.ok ? response.json() : null;
                })
                .then(function (data) {
                    // A late answer for an older term is dropped.
                    if (mine !== counter || input.value.trim() !== query) {
                        return;
                    }

                    if (!data || typeof data !== "object" || data.unavailable === true) {
                        closeList();

                        return;
                    }

                    if (data.enabled === false) {
                        turnOff();

                        return;
                    }

                    remember(query.toLowerCase(), data);
                    show(data, query);
                })
                .catch(function () {
                    // Aborted or offline: keep what is shown; the form still works.
                });
        }

        input.addEventListener("input", function () {
            window.clearTimeout(timer);

            if (disabled) {
                return;
            }

            var query = input.value.trim();

            if (query.length < MIN_CHARS) {
                counter++;

                if (controller) {
                    controller.abort();
                }

                closeList();
                last = null;

                return;
            }

            var cached = cache[query.toLowerCase()];

            if (cached) {
                counter++;

                if (controller) {
                    controller.abort();
                }

                show(cached, query);

                return;
            }

            if (Date.now() < pausedUntil) {
                return;
            }

            timer = window.setTimeout(function () {
                fetchResults(query);
            }, DEBOUNCE_MS);
        });

        input.addEventListener("keydown", function (event) {
            var open = !list.hidden && items.length > 0;

            if (event.key === "ArrowDown" || event.key === "ArrowUp") {
                if (!open && last && input.value.trim() === last.query) {
                    event.preventDefault();
                    render(last.data, last.query);
                    highlight(event.key === "ArrowDown" ? 0 : items.length - 1);

                    return;
                }

                if (open) {
                    event.preventDefault();

                    if (event.key === "ArrowDown") {
                        highlight(active + 1 >= items.length ? 0 : active + 1);
                    } else {
                        highlight(active <= 0 ? items.length - 1 : active - 1);
                    }
                }
            } else if (event.key === "Enter" && open && active >= 0) {
                event.preventDefault();
                window.location.assign(items[active].href);
            } else if (event.key === "Escape" && !list.hidden) {
                event.preventDefault();
                closeList();
            }
        });

        // Keep focus in the field while the list is touched, so a tap on a link is not lost to a blur.
        list.addEventListener("mousedown", function (event) {
            event.preventDefault();
        });

        input.addEventListener("blur", function () {
            window.setTimeout(closeList, 120);
        });

        input.addEventListener("focus", function () {
            if (!disabled && last && list.hidden && input.value.trim() === last.query) {
                render(last.data, last.query);
            }
        });
    }

    function initAll() {
        Array.prototype.forEach.call(document.querySelectorAll("[data-fsc-psearch]"), init);
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", initAll);
    } else {
        initAll();
    }

    window.fscProductSearch = { init: initAll, splitName: splitName };
})();
