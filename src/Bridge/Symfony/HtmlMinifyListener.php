<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\HtmlMin\Bridge\Symfony;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Vivace\HtmlMin\HtmlMin;

/**
 * Minifies HTML responses of the main request.
 *
 * Runs late on kernel.response, after the Content-Type default and after the web debug toolbar is injected
 * (Symfony does that at priority -2048), and skips streamed, binary, already encoded and non-HTML responses.
 */
final class HtmlMinifyListener implements EventSubscriberInterface
{
    public const PRIORITY = -4096;

    public function __construct(
        private readonly HtmlMin $minifier = new HtmlMin(),
        private readonly bool $enabled = true,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::RESPONSE => ['onKernelResponse', self::PRIORITY]];
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$this->enabled || !$event->isMainRequest()) {
            return;
        }
        $response = $event->getResponse();
        if ($response instanceof StreamedResponse || $response instanceof BinaryFileResponse) {
            return;
        }
        if ($response->headers->has('Content-Encoding')) {
            return;
        }
        $contentType = strtolower((string) $response->headers->get('Content-Type', ''));
        if ('' !== $contentType && !str_contains($contentType, 'text/html')) {
            return;
        }
        $content = $response->getContent();
        if (false === $content || '' === $content) {
            return;
        }

        $minified = $this->minifier->minify($content);
        if ($minified === $content) {
            return;
        }
        $response->setContent($minified);
        if ($response->headers->has('Content-Length')) {
            $response->headers->set('Content-Length', (string) \strlen($minified));
        }
    }
}
