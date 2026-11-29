/*
 | Content module: blog view beacon, store locator (client-side filter + distance sort), map facade.
 */

/** Great-circle distance in km between two latitude / longitude pairs. */
export function haversine(lat1, lng1, lat2, lng2) {
    const rad = Math.PI / 180;
    const dLat = (lat2 - lat1) * rad;
    const dLng = (lng2 - lng1) * rad;
    const a = Math.sin(dLat / 2) ** 2 + Math.cos(lat1 * rad) * Math.cos(lat2 * rad) * Math.sin(dLng / 2) ** 2;

    return 6371 * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
}

export function formatKm(km) {
    return km < 10 ? `${km.toFixed(1).replace('.', ',')} km` : `${Math.round(km)} km`;
}

export default function (Alpine, Shop) {
    Alpine.data('postPage', (config = {}) => ({
        init() {
            // The HTML is cached, so one view per page view is reported from here.
            if (config.viewUrl) {
                const idle = window.requestIdleCallback || ((callback) => setTimeout(callback, 400));

                idle(() => Shop.fetch(config.viewUrl, { method: 'POST' }).catch(() => {}));
            }
        },
    }));

    Alpine.data('storeLocator', () => ({
        region: 'all',
        province: '',
        visible: 0,
        locating: false,
        nearMode: false,
        message: '',
        cards: [],
        original: [],

        init() {
            this.cards = Array.from(this.$root.querySelectorAll('[data-store]'));
            this.original = this.cards.slice();
            this.apply();
        },

        setRegion(region) {
            this.region = region;
            this.province = '';
            this.apply();
        },

        apply() {
            let visible = 0;

            this.cards.forEach((card) => {
                const show = (this.region === 'all' || card.dataset.region === this.region)
                    && (this.province === '' || card.dataset.province === this.province);

                card.hidden = !show;
                visible += show ? 1 : 0;
            });

            this.visible = visible;
        },

        provinceVisible(option) {
            return this.region === 'all' || option === '' || option === undefined;
        },

        locate() {
            if (!navigator.geolocation) {
                this.message = 'Trình duyệt của bạn không hỗ trợ định vị. Hãy chọn tỉnh thành ở bên trên.';

                return;
            }

            this.locating = true;
            this.message = 'Đang xác định vị trí của bạn…';

            navigator.geolocation.getCurrentPosition(
                (position) => {
                    this.locating = false;
                    this.sortByDistance(position.coords.latitude, position.coords.longitude);
                },
                (error) => {
                    this.locating = false;
                    this.message = error && error.code === 1
                        ? 'Bạn chưa cho phép truy cập vị trí. Hãy chọn tỉnh thành để xem cửa hàng gần bạn.'
                        : 'Không xác định được vị trí. Hãy chọn tỉnh thành ở bên trên.';
                },
                { enableHighAccuracy: false, timeout: 10000, maximumAge: 300000 },
            );
        },

        sortByDistance(lat, lng) {
            const list = this.$root.querySelector('[data-store-list]');
            const measured = this.cards.map((card) => {
                const cLat = parseFloat(card.dataset.lat);
                const cLng = parseFloat(card.dataset.lng);
                const km = Number.isFinite(cLat) && Number.isFinite(cLng) ? haversine(lat, lng, cLat, cLng) : Infinity;

                return { card, km };
            });

            measured.sort((a, b) => a.km - b.km);
            this.region = 'all';
            this.province = '';

            measured.forEach(({ card, km }) => {
                list.appendChild(card);
                const label = card.querySelector('[data-distance]');

                if (label) {
                    label.hidden = !Number.isFinite(km);
                    label.textContent = Number.isFinite(km) ? `Cách bạn ${formatKm(km)}` : '';
                }
            });

            this.cards = measured.map((item) => item.card);
            this.nearMode = true;
            this.apply();
            this.message = 'Đã sắp xếp theo khoảng cách từ vị trí của bạn (vị trí chỉ dùng trên trình duyệt, không gửi về máy chủ).';
            list.scrollIntoView({ behavior: 'smooth', block: 'start' });
        },

        resetOrder() {
            const list = this.$root.querySelector('[data-store-list]');

            this.original.forEach((card) => {
                list.appendChild(card);
                const label = card.querySelector('[data-distance]');

                if (label) {
                    label.hidden = true;
                }
            });

            this.cards = this.original.slice();
            this.nearMode = false;
            this.message = '';
            this.apply();
        },
    }));

    /** Map that is loaded only after a click (no third-party request before). */
    Alpine.data('mapFacade', (src) => ({
        loaded: false,
        src,

        load() {
            this.loaded = true;
        },
    }));
}
