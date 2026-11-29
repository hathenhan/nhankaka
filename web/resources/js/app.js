/*
 | Storefront entry point (docs/ARCHITECTURE.md §8).
 |
 | window.Shop and window.Alpine exist before the module scripts run. A module
 | (resources/js/modules/<module>.js) registers its Alpine components either in an
 | `alpine:init` listener or by exporting a default function (Alpine, Shop) => void.
 */
import Shop from './shop.js';
import Alpine from './components/index.js';

const modules = import.meta.glob('./modules/*.js', { eager: true });

Object.values(modules).forEach((module) => {
    if (module && typeof module.default === 'function') {
        module.default(Alpine, Shop);
    }
});

Alpine.start();
