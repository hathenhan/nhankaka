/*
 | Quantity stepper (<x-form.qty>).
 |   <div x-data="qty({ value: 1, min: 1, max: 20 })" @qty-change="…">
 */
export default function (Alpine) {
    Alpine.data('qty', (config = {}) => ({
        min: Number.isFinite(config.min) ? config.min : 1,
        max: Number.isFinite(config.max) ? config.max : 20,
        value: 1,

        init() {
            this.value = this.clamp(config.value);
        },

        clamp(value) {
            const number = parseInt(value, 10);

            return Math.min(this.max, Math.max(this.min, Number.isNaN(number) ? this.min : number));
        },

        set(value) {
            const next = this.clamp(value);
            const changed = next !== this.value;

            this.value = next;

            if (changed) {
                this.$dispatch('qty-change', { value: next });
            }
        },

        inc() {
            this.set(this.value + 1);
        },

        dec() {
            this.set(this.value - 1);
        },
    }));
}
