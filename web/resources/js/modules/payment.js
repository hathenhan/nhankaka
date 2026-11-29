/*
 | Payment module scripts (docs/ARCHITECTURE.md §8): the instalment calculator of
 | /tra-gop/{product}. Loaded by resources/js/app.js through the modules glob.
 |
 | Every amount comes from the server (InstallmentController::offers()); this
 | script only picks the schedule that matches the chosen plan and down payment.
 */
export default function (Alpine, Shop) {
    /*
     | <form x-data="installmentCalculator({ offers, planId, percent })">
     |
     | offers: [{ id, provider, type, tenor, zero_interest, interest_label, fee_label, min_percent,
     |            schedules: [{ percent, down, financed, fee, interest, monthly, total, difference }] }]
     | The radio groups `plan_id` and `down_payment_percent` are bound to `planId` and `percent`.
     */
    Alpine.data('installmentCalculator', (config = {}) => ({
        offers: Array.isArray(config.offers) ? config.offers : [],
        planId: config.planId ?? null,
        percent: Number.isFinite(config.percent) ? config.percent : 0,
        type: null,
        provider: null,

        init() {
            if (!this.plan && this.offers.length > 0) {
                this.planId = this.offers[0].id;
            }

            this.sync();
            this.$watch('planId', () => this.sync());
        },

        /** The chosen plan. */
        get plan() {
            return this.offers.find((offer) => offer.id === this.planId) || null;
        },

        /** Schedule of the chosen plan at the chosen down payment. */
        get schedule() {
            return this.plan ? this.scheduleOf(this.plan, this.percent) : null;
        },

        /** Provider names of the chosen type, in display order. */
        get providers() {
            return [...new Set(this.offers.filter((offer) => offer.type === this.type).map((offer) => offer.provider))];
        },

        /** Keep type, provider and down payment consistent with the chosen plan. */
        sync() {
            const plan = this.plan;

            if (!plan) {
                return;
            }

            this.type = plan.type;
            this.provider = plan.provider;
            this.percent = this.scheduleOf(plan, this.percent).percent;
        },

        pickType(type) {
            if (type === this.type) {
                return;
            }

            const first = this.offers.find((offer) => offer.type === type);

            if (first) {
                this.pickProvider(first.provider, type);
            }
        },

        /** Switch provider, keeping the tenor when the provider offers it. */
        pickProvider(provider, type = this.type) {
            const candidates = this.offers.filter((offer) => offer.type === type && offer.provider === provider);
            const tenor = this.plan ? this.plan.tenor : null;
            const next = candidates.find((offer) => offer.tenor === tenor) || candidates[0];

            if (next) {
                this.planId = next.id;
                this.sync();
            }
        },

        /** The chosen plan accepts this down payment. */
        allows(percent) {
            return this.plan ? this.plan.schedules.some((schedule) => schedule.percent === percent) : true;
        },

        /** Monthly instalment of another plan at (or closest above) the chosen down payment. */
        monthlyFor(planId) {
            const offer = this.offers.find((candidate) => candidate.id === planId);

            return offer ? this.scheduleOf(offer, this.percent).monthly : 0;
        },

        /** The schedule at a down payment, else the next higher one the plan accepts, else its highest. */
        scheduleOf(offer, percent) {
            return offer.schedules.find((schedule) => schedule.percent >= percent) || offer.schedules[offer.schedules.length - 1];
        },

        money(amount) {
            return Shop.money(amount);
        },
    }));

    // Thank-you state of an instalment request: report the lead once per page view.
    const report = () => {
        const submitted = document.querySelector('[data-installment-submitted]');

        if (submitted) {
            Shop.track('generate_lead', {
                lead_type: 'installment',
                currency: 'VND',
                value: Number(submitted.dataset.value) || 0,
                item_id: submitted.dataset.productId || null,
                item_name: submitted.dataset.productName || null,
            });
        }
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', report, { once: true });
    } else {
        report();
    }
}
