<?php

declare(strict_types=1);

namespace App\Support;

use enshrined\svgSanitize\Sanitizer;

/**
 * Strips everything from an uploaded SVG that could run code or load
 * something from elsewhere.
 *
 * Logos are served by the web server straight from the public disk, on the
 * app's own origin and without its Content-Security-Policy. Opened directly,
 * a script inside one would run with the visitor's session.
 */
class SvgSanitizer
{
    /**
     * The cleaned SVG, or null if the input is not a readable SVG document.
     */
    public function clean(string $svg): ?string
    {
        // built per call: the library keeps state from the last document
        $sanitizer = new Sanitizer;
        $sanitizer->removeRemoteReferences(true);

        $clean = $sanitizer->sanitize($svg);

        return is_string($clean) && str_contains($clean, '<svg') ? $clean : null;
    }
}
