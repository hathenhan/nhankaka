# Admin authorization

**One approach: Laravel model policies.** Filament resources, relation managers and the built-in
actions (create / edit / delete / replicate / reorder, bulk delete) ask the policy of the model, so
there is no `canAccess()` logic inside resources. The panel runs with `strictAuthorization()`: a
resource whose model has **no policy throws** instead of being open to every active user.

How to protect a model (part 2: orders, posts, settings… do the same):

1. Add `App\Policies\<Model>Policy extends RolePolicy` (auto-discovered by Laravel's naming
   convention, no registration) and fill the three role lists:

   ```php
   class OrderPolicy extends RolePolicy
   {
       protected const VIEW = [];                                   // read-only roles
       protected const EDIT = [UserRole::Sales];                    // + update
       protected const MANAGE = [UserRole::Manager];                // + create / replicate / reorder / delete
   }
   ```

   `UserRole::Admin` is always allowed and never listed. An inactive user and a storefront
   `Customer` (guard `customer`) are denied everything.
2. Custom actions (approve, reply…) and inline-editable columns are **not** covered automatically:
   give them `->authorize('update')` or
   `->visible(fn ($record) => auth()->user()->can('update', $record))`.
3. Pages that are not resources (settings pages) use
   `App\Filament\Support\RoleAccess::has(UserRole::Manager)` in `canAccess()`.
4. Field-level limits inside a form use `RoleAccess::has(...)` with `->disabled()` (a disabled
   Filament field is not saved), see `ProductForm::commercialLocked()`.

Role matrix:

| Role | Bán hàng | Sản phẩm | Nội dung | Cấu hình |
| --- | --- | --- | --- | --- |
| admin | all | all | all | all |
| manager | all | all | all | all except users and payment secrets |
| sales | all | read-only | – | – |
| content | – | edit text / SEO of products, categories, brands; moderate reviews and questions; no prices, stock, rental plans, promotions | all | – |
