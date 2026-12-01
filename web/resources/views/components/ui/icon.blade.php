{{--
    Heroicon from the cached sprite public/images/icons.svg (App\View\Icons): prints a small
    <svg><use href="/images/icons.svg?v=…#o-scale"/></svg> instead of the inline paths.

    @props
      name   string        "o-scale" (outline), "s-bolt" (solid), "m-…" (mini), "c-…" (micro);
                           "heroicon-o-scale" works too
      title  string|null   only for an icon that means something on its own: role="img" + <title>;
                           without it the icon is decorative (aria-hidden="true")

    Every other attribute (class, x-bind:class, x-show…) goes onto the <svg>.
--}}
@props(['name'])
{{ App\View\Icons::svg($name, $attributes) }}