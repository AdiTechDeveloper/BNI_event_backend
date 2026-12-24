<?php

namespace App\Support;

/**
 * The look of an event's public pages: registration page, ticket, attendee login and pass.
 * The admin panel always keeps its own look.
 */
class EventTheme
{
    /** Google Fonts the admin can choose from */
    public const FONTS = [
        'Archivo',
        'Inter',
        'Outfit',
        'Manrope',
        'Poppins',
        'Montserrat',
        'DM Sans',
        'Space Grotesk',
        'Playfair Display',
        'Cormorant Garamond',
        'Big Shoulders Display',
    ];

    public const PRESETS = [
        // The app's own soft pastel look
        'default' => [
            'primary' => '#7258DD',
            'background' => '#F7F7FB',
            'text' => '#1B1E30',
            'muted' => '#5D6480',
            'heading_font' => 'Outfit',
            'body_font' => 'Manrope',
            'heading_uppercase' => false,
        ],
        // TRIDENT 2.0 brand book: Trident Red, Ink, Bone, Steel, Archivo and Inter
        'trident' => [
            'primary' => '#C8102E',
            'background' => '#F2F0E6',
            'text' => '#111111',
            'muted' => '#5C5A57',
            'heading_font' => 'Archivo',
            'body_font' => 'Inter',
            'heading_uppercase' => true,
        ],
    ];

    /**
     * The saved theme with every missing value filled from its preset.
     */
    public static function resolve(?array $saved): array
    {
        $saved = $saved ?? [];
        $preset = array_key_exists($saved['preset'] ?? '', self::PRESETS) ? $saved['preset'] : 'default';
        $base = self::PRESETS[$preset];

        $theme = ['preset' => $preset];

        foreach (['primary', 'background', 'text', 'muted'] as $key) {
            $value = $saved[$key] ?? null;
            $theme[$key] = is_string($value) && preg_match('/^#[0-9A-Fa-f]{6}$/', $value) ? strtoupper($value) : $base[$key];
        }

        foreach (['heading_font', 'body_font'] as $key) {
            $value = $saved[$key] ?? null;
            $theme[$key] = in_array($value, self::FONTS, true) ? $value : $base[$key];
        }

        $theme['heading_uppercase'] = array_key_exists('heading_uppercase', $saved)
            ? (bool) $saved['heading_uppercase']
            : $base['heading_uppercase'];

        // Small text shown next to the second logo, for example "Presented by"
        $theme['partner_label'] = trim((string) ($saved['partner_label'] ?? '')) ?: null;

        // Line at the bottom of the event pages, for example "Presented by BNI Poseidon · LT X4"
        $theme['footer_text'] = trim((string) ($saved['footer_text'] ?? '')) ?: null;

        return $theme;
    }
}
