<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\HtmlMin\Bridge\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Vivace\HtmlMin\HtmlMin;

/**
 * Provides the "html_min" filter, e.g. for e-mail templates or fragments:
 *
 *     {% apply html_min %}
 *         ...
 *     {% endapply %}
 *
 * Untrusted values are escaped before they are minified ("pre_escape"), so `{{ value|html_min }}`
 * can't be used to bypass auto-escaping.
 */
final class HtmlMinExtension extends AbstractExtension
{
    public function __construct(
        private readonly HtmlMin $minifier = new HtmlMin(),
    ) {
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('html_min', $this->minifier->minify(...), ['pre_escape' => 'html', 'is_safe' => ['html']]),
        ];
    }
}
