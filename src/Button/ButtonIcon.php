<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\Button;

/**
 * The icon drawn beside the sign-in button's label.
 */
enum ButtonIcon: string
{
    case Microsoft = 'microsoft';
    case None = 'none';
    case Custom = 'custom';

    /**
     * Microsoft's four-square logo, which its sign-in button guidance places
     * beside the label.
     */
    public const string MICROSOFT_SVG = '<svg xmlns="http://www.w3.org/2000/svg" width="21" height="21" viewBox="0 0 21 21" aria-hidden="true" focusable="false">'
        .'<rect x="1" y="1" width="9" height="9" fill="#F25022"/>'
        .'<rect x="11" y="1" width="9" height="9" fill="#7FBA00"/>'
        .'<rect x="1" y="11" width="9" height="9" fill="#00A4EF"/>'
        .'<rect x="11" y="11" width="9" height="9" fill="#FFB900"/>'
        .'</svg>';

    /**
     * The icon a setting names, or Microsoft's for an unknown one.
     *
     * @param  mixed  $value  The `button_icon` setting.
     * @return self The icon to draw.
     */
    public static function fromSetting(mixed $value): self
    {
        return is_string($value) ? (self::tryFrom(mb_strtolower(trim($value))) ?? self::Microsoft) : self::Microsoft;
    }
}
