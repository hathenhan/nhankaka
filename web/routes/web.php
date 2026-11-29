<?php

/*
 | Storefront routes. This file only loads the module files, in this order: the
 | first match wins and the catalog catch-alls come last (docs/ARCHITECTURE.md §3).
 | Add routes to the file of your module, never here.
 */

require __DIR__.'/web/seo.php';
require __DIR__.'/web/account.php';
require __DIR__.'/web/cart.php';
require __DIR__.'/web/payment.php';
require __DIR__.'/web/b2b.php';
require __DIR__.'/web/content.php';
require __DIR__.'/web/perf.php';
require __DIR__.'/web/catalog.php';
