<?php

namespace Doppar\Desk\Support;

final class Icon
{
    private const POINTING = ['left', 'right', 'arrow-left', 'arrow-right', 'sidebar', 'undo', 'redo', 'logout'];

    private const PATHS = [
        'grid' => '<path d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z"/>',
        'bell' => '<path d="M18 9a6 6 0 0 0-12 0c0 6-3 7-3 8h18c0-1-3-2-3-8M10 21h4"/>',
        'book' => '<path d="M12 6v14M12 6a4 4 0 0 0-4-2H2v14h7a3 3 0 0 1 3 2 3 3 0 0 1 3-2h7V4h-6a4 4 0 0 0-4 2z"/>',
        'github' => '<path d="M9 19c-5 1.500-5-2.500-7-3m14 6v-3.870a3.370 3.370 0 0 0-.940-2.610c3.140-.350 6.440-1.540 6.440-7A5.440 5.440 0 0 0 20 4.770 5.070 5.070 0 0 0 19.910 1S18.730.650 16 2.480a13.380 13.380 0 0 0-7 0C6.270.650 5.090 1 5.090 1A5.070 5.070 0 0 0 5 4.770a5.440 5.440 0 0 0-1.500 3.780c0 5.420 3.300 6.610 6.440 7A3.370 3.370 0 0 0 9 18.130V22"/>',
        'table' => '<path d="M3 4h18v16H3zM3 10h18M9 4v16"/>',
        'file' => '<path d="M5 3h9l5 5v13H5zM14 3v5h5M9 13h6M9 17h6"/>',
        'users' => '<path d="M2 21v-2a4 4 0 0 1 4-4h6a4 4 0 0 1 4 4v2M22 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8"/><circle cx="9" cy="7" r="4"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/>',
        'phone' => '<path d="M7 2h10v20H7zM11 18h2"/>',
        'key' => '<circle cx="8" cy="15" r="5"/><path d="m11.500 11.500 8.500-8.500M16 7l3 3"/>',
        'tag' => '<path d="M3 3h9l9 9-9 9-9-9zM7.5 7.5h.01"/>',
        'building' => '<path d="M4 21V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v16M16 9h2a2 2 0 0 1 2 2v10M2 21h20M8 7h4M8 11h4M8 15h4"/>',
        'box' => '<path d="m12 2 9 5v10l-9 5-9-5V7zM3 7l9 5 9-5M12 12v10"/>',
        'cart' => '<path d="M2 3h3l3 13h11l2-9H6"/><circle cx="9" cy="20" r="1"/><circle cx="18" cy="20" r="1"/>',
        'folder' => '<path d="M3 5h6l2 3h10v11H3z"/>',
        'message' => '<path d="M3 4h18v13H10l-5 4v-4H3z"/>',
        'settings' => '<path d="M4 7h10M18 7h2M4 17h2M10 17h10"/><circle cx="16" cy="7" r="2"/><circle cx="8" cy="17" r="2"/>',
        'filter' => '<path d="M3 5h18M6 12h12M10 19h4"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>',
        'columns' => '<path d="M3 4h18v16H3zM9 4v16M15 4v16"/>',
        'more' => '<path d="M5 12h.01M12 12h.01M19 12h.01"/>',
        'close' => '<path d="M5 5l14 14M19 5 5 19"/>',
        'sidebar' => '<path d="M5 4h14a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zM8 8v8"/>',
        'left' => '<path d="m15 5-7 7 7 7"/>',
        'right' => '<path d="m9 5 7 7-7 7"/>',
        'up' => '<path d="m6 15 6-6 6 6"/>',
        'down' => '<path d="m6 9 6 6 6-6"/>',
        'sort' => '<path d="m8 9 4-4 4 4M8 15l4 4 4-4"/>',
        'pencil' => '<path d="M4 20h4L20 8l-4-4L4 16z"/>',
        'trash' => '<path d="M4 6h16M9 6V3h6v3M6 6l1 15h10l1-15M10 11v6M14 11v6"/>',
        'check' => '<path d="m4 12 5 5L20 6"/>',
        'idea' => '<path d="M9 18h6M10 21h4M8.500 14.500a6 6 0 1 1 7 0c-.600.500-1 1.200-1 2h-5c0-.800-.400-1.500-1-2z"/>',
        'eye' => '<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        'eye-off' => '<path d="M4 4l16 16M9 5.5A9 9 0 0 1 12 5c6 0 10 7 10 7a18 18 0 0 1-3 3.6M6 7.500A18 18 0 0 0 2 12s4 7 10 7a9 9 0 0 0 4-1"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M5 5l1.500 1.500M17.500 17.500 19 19M5 19l1.500-1.500M17.500 6.500 19 5"/>',
        'moon' => '<path d="M20 14A8.500 8.500 0 1 1 10 4a7 7 0 0 0 10 10z"/>',
        'screen' => '<path d="M3 4h18v12H3zM8 21h8M12 16v5"/>',
        'menu' => '<path d="M3 6h18M3 12h18M3 18h18"/>',
        'leave' => '<path d="M14 4h6v16h-6M10 8l-4 4 4 4M6 12h10"/>',
        'text' => '<path d="M5 6V4h14v2M12 4v16M9 20h6"/>',
        'hash' => '<path d="M5 9h15M4 15h15M10 4 8 20M16 4l-2 16"/>',
        'calendar' => '<path d="M4 6h16v14H4zM4 10h16M8 3v4M16 3v4"/>',
        'status' => '<circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="2.500"/>',
        'success' => '<circle cx="12" cy="12" r="9"/><path d="m8 12.500 3 3 5-6"/>',
        'danger' => '<circle cx="12" cy="12" r="9"/><path d="m9 9 6 6M15 9l-6 6"/>',
        'warning' => '<path d="M12 3 2 20h20zM12 10v4M12 17h.01"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
        'draft' => '<circle cx="12" cy="12" r="9" stroke-dasharray="3.500 3.570"/>',
        'spark' => '<path d="M11 4c.600 4.600 2.400 6.400 7 7-4.600.600-6.400 2.400-7 7-.600-4.600-2.400-6.400-7-7 4.600-.600 6.400-2.400 7-7Z"/><path d="M19 16v5M16.500 18.500h5"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'star' => '<path d="m12 3 2.800 5.700 6.200.900-4.500 4.400 1 6.200-5.500-2.900-5.500 2.900 1-6.200L3 9.600l6.200-.900z"/>',
        'shield' => '<path d="M12 3 4 6v6c0 5 3.500 8 8 9 4.500-1 8-4 8-9V6zM8.500 12l2.500 2.500 4.500-5"/>',
        'send' => '<path d="M21 3 3 10l7 4 4 7zM21 3 10 14"/>',
        'lock' => '<path d="M5 11h14v10H5zM8 11V7a4 4 0 0 1 8 0v4"/>',
        'order' => '<path d="M7 4v16M3 16l4 4 4-4M17 20V4M13 8l4-4 4 4"/>',
        'sliders' => '<path d="M4 6h9M17 6h3M4 12h3M11 12h9M4 18h9M17 18h3"/><circle cx="15" cy="6" r="2"/><circle cx="9" cy="12" r="2"/><circle cx="15" cy="18" r="2"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'sum' => '<path d="M18 7V4H6l7 8-7 8h12v-3"/>',
        'grip' => '<path d="M9 6h.01M15 6h.01M9 12h.01M15 12h.01M9 18h.01M15 18h.01"/>',
        'arrow-up' => '<path d="M12 20V4M5 11l7-7 7 7"/>',
        'arrow-down' => '<path d="M12 4v16M5 13l7 7 7-7"/>',
        'arrow-left' => '<path d="M20 12H4M11 5l-7 7 7 7"/>',
        'arrow-right' => '<path d="M4 12h16M13 5l7 7-7 7"/>',
        'code' => '<path d="m8 7-5 5 5 5M16 7l5 5-5 5"/>',
        'open' => '<path d="M4 4h16v16H4zM14 4v16"/>',
        'expand' => '<path d="M14 4h6v6M20 4l-7 7M10 20H4v-6M4 20l7-7"/>',
        'print' => '<path d="M7 9V3h10v6M7 17H3V9h18v8h-4M7 14h10v7H7z"/>',
        'external' => '<path d="M14 4h6v6M20 4l-9 9M18 14v6H4V6h6"/>',
        'bookmark' => '<path d="M6 3h12v18l-6-5-6 5z"/>',
        'keyboard' => '<path d="M2 6h20v12H2zM6 10h.01M10 10h.01M14 10h.01M18 10h.01M8 14h8"/>',
        'palette' => '<path d="M12 3a9 9 0 1 0 0 18c1.500 0 2-1 1.500-2-.800-1.600.300-3 2-3H18a3 3 0 0 0 3-3c0-5.500-4-10-9-10zM7.500 12h.01M9.500 8h.01M14.500 8h.01"/>',
        'copy' => '<path d="M9 9h11v11H9zM5 15H4V4h11v1"/>',
        'download' => '<path d="M12 4v12M7 11l5 5 5-5M5 20h14"/>',
        'upload' => '<path d="M12 16V4M7 9l5-5 5 5M4 16v4h16v-4"/>',
        'image' => '<path d="M3 4h18v16H3zM21 15l-5-5L5 20"/><circle cx="8.500" cy="9" r="1.500"/>',
        'bold' => '<path d="M7 4h6a4 4 0 0 1 0 8H7zM7 12h7a4 4 0 0 1 0 8H7z"/>',
        'italic' => '<path d="M10 4h8M6 20h8M14 4l-4 16"/>',
        'strike' => '<path d="M4 12h16M17 7a4 4 0 0 0-4-3h-2a4 4 0 0 0-4 4M7 17a4 4 0 0 0 4 3h2a4 4 0 0 0 4-4"/>',
        'list' => '<path d="M9 6h12M9 12h12M9 18h12M4 6h.01M4 12h.01M4 18h.01"/>',
        'numbers' => '<path d="M10 6h11M10 12h11M10 18h11M3 5l2-1v5M3 15h3l-3 4h3"/>',
        'quote' => '<path d="M4 5v14M9 7h11M9 12h11M9 17h7"/>',
        'line' => '<path d="M3 12h18"/>',
        'unlink' => '<path d="M9 15l6-6M11 6l1.500-1.500a4 4 0 0 1 6 6L17 12M7 12l-1.500 1.500a4 4 0 0 0 6 6L13 18M4 4l3 3M17 17l3 3"/>',
        'undo' => '<path d="M8 5 3 10l5 5M3 10h11a6 6 0 0 1 0 12h-3"/>',
        'redo' => '<path d="m16 5 5 5-5 5M21 10H10a6 6 0 0 0 0 12h3"/>',
        'link' => '<path d="M10 14a4 4 0 0 0 6 0l4-4a4 4 0 0 0-6-6l-1 1M14 10a4 4 0 0 0-6 0l-4 4a4 4 0 0 0 6 6l1-1"/>',
    ];

    /**
     * Get an icon as HTML
     *
     * @param string $name
     * @return string
     */
    public static function svg(string $name): string
    {
        $path = self::PATHS[$name] ?? self::PATHS['table'];

        $class = in_array($name, self::POINTING, true) ? 'dk-icon dk-icon--way' : 'dk-icon';

        return '<svg class="' . $class . '" viewBox="0 0 24 24" aria-hidden="true">' . $path . '</svg>';
    }

    /**
     * Determine if there is an icon with a name
     *
     * @param string $name
     * @return bool
     */
    public static function exists(string $name): bool
    {
        return isset(self::PATHS[$name]);
    }

    /**
     * Get every icon for the browser
     *
     * @return array<string, string>
     */
    public static function all(): array
    {
        return array_map(self::svg(...), array_combine(array_keys(self::PATHS), array_keys(self::PATHS)));
    }
}
