{{-- The sign-in button the {{ sso:login_button }} tag renders. The tag passes the styles with the first button of a request only, so a page may place more than one. --}}
@if ($styles !== [])
<style>
.aether-sso-button { display: inline-flex; align-items: center; gap: 12px; min-height: 41px; padding: 0 12px; border: 1px solid; border-radius: 2px; font: 600 15px/1.2 "Segoe UI", system-ui, sans-serif; text-decoration: none; cursor: pointer; }
@foreach ($styles as $variant)
.aether-sso-button--{{ $variant->value }} { background-color: {{ $variant->background() }}; color: {{ $variant->text() }}; border-color: {{ $variant->border() }}; }
@endforeach
.aether-sso-button:focus-visible { outline: 3px solid currentColor; outline-offset: 2px; }
.aether-sso-button__icon { display: inline-flex; flex: none; width: 21px; height: 21px; }
</style>
@endif
<a href="{{ $url }}" class="aether-sso-button aether-sso-button--{{ $style->value }}{{ $class !== '' ? ' '.$class : '' }}">@if ($iconSvg !== null)<span class="aether-sso-button__icon" aria-hidden="true">{!! $iconSvg !!}</span>@elseif ($iconUrl !== null)<img class="aether-sso-button__icon" src="{{ $iconUrl }}" alt="">@endif<span>{{ $label }}</span></a>
