/*
 | window.Shop: the small runtime every storefront module shares
 | (docs/ARCHITECTURE.md §8). No dependencies.
 */

const MESSAGES = {
    0: 'Không kết nối được máy chủ. Vui lòng kiểm tra mạng và thử lại.',
    401: 'Vui lòng đăng nhập để tiếp tục.',
    403: 'Bạn không có quyền thực hiện thao tác này.',
    404: 'Không tìm thấy nội dung yêu cầu.',
    419: 'Phiên làm việc đã hết hạn. Vui lòng tải lại trang và thử lại.',
    422: 'Thông tin chưa hợp lệ. Vui lòng kiểm tra lại.',
    429: 'Bạn thao tác quá nhanh. Vui lòng thử lại sau ít phút.',
};
const GENERIC_ERROR = 'Đã có lỗi xảy ra. Vui lòng thử lại sau.';

function cookie(name) {
    const match = document.cookie.match(new RegExp('(?:^|;\\s*)' + name + '=([^;]*)'));

    return match ? decodeURIComponent(match[1]) : '';
}

function httpError(status, data) {
    const error = new Error((data && data.message) || MESSAGES[status] || GENERIC_ERROR);

    error.status = status;
    error.errors = (data && data.errors) || {};
    error.data = data;

    return error;
}

async function send(url, { method = 'GET', body, headers = {}, signal } = {}) {
    const verb = method.toUpperCase();
    const options = {
        method: verb,
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...headers },
        signal,
    };

    if (verb !== 'GET' && verb !== 'HEAD') {
        const token = cookie('XSRF-TOKEN');

        if (token) {
            options.headers['X-XSRF-TOKEN'] = token;
        }
    }

    if (body !== undefined && body !== null) {
        if (typeof body === 'string' || body instanceof FormData || body instanceof URLSearchParams || body instanceof Blob) {
            options.body = body;
        } else {
            options.headers['Content-Type'] = 'application/json';
            options.body = JSON.stringify(body);
        }
    }

    let response;

    try {
        response = await fetch(url, options);
    } catch (cause) {
        if (cause && cause.name === 'AbortError') {
            throw cause;
        }

        throw httpError(0, null);
    }

    let data = null;

    if (response.status !== 204) {
        const text = await response.text();

        try {
            data = text === '' ? null : JSON.parse(text);
        } catch {
            data = null;
        }
    }

    if (!response.ok) {
        throw httpError(response.status, data);
    }

    return data;
}

const Shop = {
    /**
     * JSON request. Resolves with the parsed body (null when empty); rejects with an
     * Error carrying `status`, `errors` (validation bag) and `data`.
     * A stale CSRF token (419) is refreshed once and the request repeated.
     */
    async fetch(url, options = {}) {
        try {
            return await send(url, options);
        } catch (error) {
            const verb = (options.method || 'GET').toUpperCase();

            if (error.status !== 419 || verb === 'GET') {
                throw error;
            }

            // Any page of the `web` group hands out a fresh XSRF-TOKEN cookie.
            await fetch('/gio-hang/tom-tat', { credentials: 'same-origin', headers: { Accept: 'application/json' } }).catch(() => null);

            return send(url, options);
        }
    },

    /** First message of an error thrown by Shop.fetch (validation message first). */
    errorMessage(error, fallback = GENERIC_ERROR) {
        const bag = (error && error.errors) || {};
        const first = Object.values(bag)[0];

        return (Array.isArray(first) ? first[0] : first) || (error && error.message) || fallback;
    },

    /** 27990000 → "27.990.000đ" */
    money(amount) {
        const value = Math.round(Number(amount) || 0);

        return (value < 0 ? '-' : '') + String(Math.abs(value)).replace(/\B(?=(\d{3})+(?!\d))/g, '.') + 'đ';
    },

    /** Transient message at the bottom of the screen: success | error | info. */
    toast(message, type = 'success') {
        if (!message) {
            return;
        }

        let region = document.getElementById('toast-region');

        if (!region) {
            region = document.createElement('div');
            region.id = 'toast-region';
            region.className = 'pointer-events-none fixed inset-x-0 bottom-[calc(var(--bottom-bar-h)+var(--sticky-bar-h)+env(safe-area-inset-bottom,0px)+12px)] z-[70] flex flex-col items-center gap-2 px-4';
            document.body.appendChild(region);
        }

        const tones = {
            success: 'bg-ok text-white',
            error: 'bg-sale text-white',
            info: 'bg-brand-dark text-white',
        };
        const icons = {
            success: 'M4.5 12.75l6 6 9-13.5',
            error: 'M12 9v3.75m0 3.75h.008M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
            info: 'M11.25 11.25l.041-.02a.75.75 0 011.063.852l-.708 2.836a.75.75 0 001.063.853l.041-.021M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9-3.75h.008v.008H12V8.25z',
        };
        const tone = tones[type] ? type : 'info';
        const item = document.createElement('div');

        item.setAttribute('role', tone === 'error' ? 'alert' : 'status');
        item.className = `pointer-events-auto flex max-w-md items-start gap-2.5 rounded-md px-4 py-3 text-sm font-medium shadow-pop animate-toast-in ${tones[tone]}`;
        item.innerHTML = `<svg class="mt-0.5 size-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${icons[tone]}"/></svg><span></span>`;
        item.lastChild.textContent = String(message);

        const dismiss = () => item.remove();

        item.addEventListener('click', dismiss);
        region.appendChild(item);
        setTimeout(dismiss, tone === 'error' ? 6500 : 4000);

        while (region.children.length > 3) {
            region.firstChild.remove();
        }
    },

    /** Write a count into every matching badge; an empty cart hides the badge. */
    setCount(selector, count) {
        const value = Math.max(0, parseInt(count, 10) || 0);

        document.querySelectorAll(selector).forEach((element) => {
            element.textContent = value > 99 ? '99+' : String(value);
            element.hidden = value === 0;
        });

        return value;
    },

    setCartCount(count) {
        const value = Shop.setCount('[data-cart-count]', count);

        try {
            sessionStorage.setItem('shop:cart-count', String(value));
        } catch {
            // Storage is blocked (private mode): the badge is simply refreshed on every page.
        }

        document.dispatchEvent(new CustomEvent('cart:updated', { detail: { count: value } }));

        return value;
    },

    /** GET /gio-hang/tom-tat → [data-cart-count]. Never throws. */
    async refreshCart() {
        try {
            const summary = await send('/gio-hang/tom-tat');

            if (summary && typeof summary === 'object' && 'count' in summary) {
                Shop.setCartCount(summary.count);
            }

            return summary;
        } catch {
            return null;
        }
    },

    /** Mark the compare buttons of the listed products and fill [data-compare-count]. */
    setCompare(ids = []) {
        const list = (Array.isArray(ids) ? ids : []).map(String);

        Shop.setCount('[data-compare-count]', list.length);

        document.querySelectorAll('[data-compare-id]').forEach((button) => {
            button.setAttribute('aria-pressed', list.includes(button.dataset.compareId) ? 'true' : 'false');
        });

        document.dispatchEvent(new CustomEvent('compare:updated', { detail: { ids: list, count: list.length } }));
    },

    /** GET /so-sanh/trang-thai → [data-compare-count] and [data-compare-id]. Never throws. */
    async refreshCompare() {
        try {
            const state = await send('/so-sanh/trang-thai');

            if (state && typeof state === 'object') {
                Shop.setCompare(state.ids || []);
            }

            return state;
        } catch {
            return null;
        }
    },

    /** Add a product to the comparison, or remove it when its button is already pressed. */
    async toggleCompare(productId, button = null) {
        const pressed = button && button.getAttribute('aria-pressed') === 'true';

        try {
            const result = await Shop.fetch(pressed ? '/so-sanh/xoa' : '/so-sanh/them', {
                method: 'POST',
                body: { product_id: Number(productId) || productId },
            });

            if (result && Array.isArray(result.ids)) {
                Shop.setCompare(result.ids);
            } else if (button) {
                button.setAttribute('aria-pressed', pressed ? 'false' : 'true');
            }

            if (result && result.message) {
                Shop.toast(result.message, result.ok === false ? 'error' : 'success');
            }

            return result;
        } catch (error) {
            Shop.toast(Shop.errorMessage(error), 'error');

            return null;
        }
    },

    /**
     * Analytics event: pushed to dataLayer (GTM) and mirrored to the pixels that
     * were loaded directly by the layout.
     */
    track(event, payload = {}) {
        window.dataLayer = window.dataLayer || [];

        if (payload && payload.ecommerce) {
            window.dataLayer.push({ ecommerce: null });
        }

        window.dataLayer.push({ event, ...payload });

        const direct = window.__tracking || {};
        const commerce = (payload && payload.ecommerce) || payload || {};
        const value = { value: commerce.value, currency: commerce.currency || 'VND' };

        try {
            if (direct.ga4 && !direct.gtm && typeof window.gtag === 'function') {
                window.gtag('event', event, commerce);
            }

            const meta = { view_item: 'ViewContent', add_to_cart: 'AddToCart', begin_checkout: 'InitiateCheckout', purchase: 'Purchase', generate_lead: 'Lead' }[event];

            if (direct.meta && meta && typeof window.fbq === 'function') {
                window.fbq('track', meta, commerce.value === undefined ? {} : value);
            }

            const tiktok = { view_item: 'ViewContent', add_to_cart: 'AddToCart', begin_checkout: 'InitiateCheckout', purchase: 'CompletePayment', generate_lead: 'SubmitForm' }[event];

            if (direct.tiktok && tiktok && window.ttq && typeof window.ttq.track === 'function') {
                window.ttq.track(tiktok, commerce.value === undefined ? {} : value);
            }
        } catch {
            // A broken third-party pixel must never break the shop.
        }
    },

    /** Products the visitor looked at, newest first (localStorage, max 12). */
    recentlyViewed: {
        key: 'shop:recently-viewed',
        max: 12,

        list() {
            try {
                const items = JSON.parse(localStorage.getItem(this.key) || '[]');

                return Array.isArray(items) ? items.filter((item) => item && item.id && item.url) : [];
            } catch {
                return [];
            }
        },

        add(item) {
            if (!item || !item.id || !item.url) {
                return this.list();
            }

            const entry = {
                id: item.id,
                name: String(item.name || ''),
                url: String(item.url),
                image: item.image || '',
                price_text: item.price_text || '',
            };
            const items = [entry, ...this.list().filter((other) => String(other.id) !== String(entry.id))].slice(0, this.max);

            try {
                localStorage.setItem(this.key, JSON.stringify(items));
            } catch {
                // Storage full or blocked: the list is a convenience only.
            }

            return items;
        },

        clear() {
            try {
                localStorage.removeItem(this.key);
            } catch {
                // Nothing to clear.
            }
        },
    },

    cookie,
};

window.Shop = Shop;

/*
 | Page wiring. The HTML of cacheable pages carries no visitor state, so the
 | badges are filled here; a visitor without a session cookie has nothing to load.
 */
function boot() {
    // Images that failed before this script ran.
    document.querySelectorAll('img[data-fallback]').forEach((image) => image.complete && image.naturalWidth === 0 && image.getAttribute('src') && useFallback(image));

    try {
        const cached = sessionStorage.getItem('shop:cart-count');

        if (cached !== null) {
            Shop.setCount('[data-cart-count]', cached);
        }
    } catch {
        // No storage: wait for the request below.
    }

    const idle = window.requestIdleCallback || ((callback) => setTimeout(callback, 200));

    idle(() => {
        if (!cookie('XSRF-TOKEN')) {
            return;
        }

        if (document.querySelector('[data-cart-count]')) {
            Shop.refreshCart();
        }

        if (document.querySelector('[data-compare-count], [data-compare-id]')) {
            Shop.refreshCompare();
        }
    });
}

// <x-img> names its placeholder in data-fallback: a missing file never leaves a broken image.
function useFallback(image) {
    const fallback = image.dataset && image.dataset.fallback;

    if (!fallback || image.dataset.fallbackUsed) {
        return;
    }

    image.dataset.fallbackUsed = '1';
    image.removeAttribute('srcset');
    image.removeAttribute('sizes');
    image.src = fallback;
}

document.addEventListener('error', (event) => event.target.tagName === 'IMG' && useFallback(event.target), true);

// Compare buttons work wherever a product card is rendered.
document.addEventListener('click', (event) => {
    const button = event.target.closest && event.target.closest('[data-compare-id]');

    if (!button || event.defaultPrevented) {
        return;
    }

    event.preventDefault();
    Shop.toggleCompare(button.dataset.compareId, button);
});

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
} else {
    boot();
}

export default Shop;
