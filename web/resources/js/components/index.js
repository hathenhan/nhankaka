import Alpine from 'alpinejs';
import countdown from './countdown.js';
import drawer from './drawer.js';
import filterDrawer from './filter-drawer.js';
import gallery from './gallery.js';
import leadForm from './lead-form.js';
import modal from './modal.js';
import qty from './qty.js';
import searchSuggest from './search-suggest.js';
import stickyBar from './sticky-bar.js';

/*
 | Alpine components of the design system. Importing this file makes Alpine global
 | and registers them; resources/js/app.js starts Alpine afterwards.
 */
window.Alpine = Alpine;

[modal, drawer, filterDrawer, leadForm, gallery, countdown, qty, searchSuggest, stickyBar].forEach((register) => register(Alpine));

export default Alpine;
