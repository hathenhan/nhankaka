# Toshiko multi-industry store (Laravel 13)

Read `docs/ARCHITECTURE.md` before changing anything: it is the contract for the data model, URL map,
module ownership and shared components.

- UI text is Vietnamese (with full diacritics). Code, columns and route names are English.
- Money is `int` VND. Format with `App\Support\Money`.
- Storefront: Blade + Tailwind v4 + Alpine. Admin: Filament 5 at `/backend`.
- Laravel 13, Filament 5, Livewire 4 and Intervention Image 4 are recent: check `vendor/` for the real
  API instead of guessing.
- Tests: `php artisan test` (in-memory SQLite). Add tests with every behaviour change.
- Format: `vendor/bin/pint`.
- Never commit `.env`, gateway credentials or customer data.
