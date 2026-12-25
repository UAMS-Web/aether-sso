<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Sso\Button;

/**
 * The look of the sign-in button: light or dark.
 *
 * The colors follow Microsoft's sign-in button guidance, and each pair of text
 * and background passes WCAG AA contrast for normal text (4.5:1), which a test
 * checks against the values below.
 */
enum ButtonStyle: string
{
    case Light = 'light';
    case Dark = 'dark';

    /**
     * The style a setting names, or light for an unknown one.
     *
     * @param  mixed  $value  The `button_style` setting.
     * @return self The style to draw.
     */
    public static function fromSetting(mixed $value): self
    {
        return is_string($value) ? (self::tryFrom(mb_strtolower(trim($value))) ?? self::Light) : self::Light;
    }

    /**
     * The button's background color.
     *
     * @return string A six-digit hex color.
     */
    public function background(): string
    {
        return match ($this) {
            self::Light => '#FFFFFF',
            self::Dark => '#2F2F2F',
        };
    }

    /**
     * The color of the label, which the focus outline also takes.
     *
     * @return string A six-digit hex color.
     */
    public function text(): string
    {
        return match ($this) {
            self::Light => '#5E5E5E',
            self::Dark => '#FFFFFF',
        };
    }

    /**
     * The button's border color.
     *
     * @return string A six-digit hex color.
     */
    public function border(): string
    {
        return match ($this) {
            self::Light => '#8C8C8C',
            self::Dark => '#2F2F2F',
        };
    }
}
