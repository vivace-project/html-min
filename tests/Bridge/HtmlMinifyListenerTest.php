<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Vivace\HtmlMin\Tests\Bridge;

use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\EventListener\ResponseListener;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Vivace\HtmlMin\Bridge\Symfony\HtmlMinifyListener;
use Vivace\HtmlMin\HtmlMin;

final class HtmlMinifyListenerTest extends TestCase
{
    private const HTML = "<!DOCTYPE html>\n<html>\n    <body>\n        <!-- Kommentar -->\n        <p> Hallo </p>\n    </body>\n</html>";

    public function testMinifiesHtmlResponses(): void
    {
        $response = $this->dispatch(new Response(self::HTML));

        self::assertSame('<!DOCTYPE html><html><body><p>Hallo</p></body></html>', $response->getContent());
    }

    public function testUsesTheConfiguredMinifier(): void
    {
        $response = $this->dispatch(new Response(self::HTML), new HtmlMinifyListener((new HtmlMin())->removeOptionalTags()));

        self::assertSame('<!DOCTYPE html><p>Hallo', $response->getContent());
    }

    public function testUpdatesContentLength(): void
    {
        $response = $this->dispatch(new Response(self::HTML, 200, ['Content-Length' => (string) \strlen(self::HTML)]));

        self::assertSame((string) \strlen((string) $response->getContent()), $response->headers->get('Content-Length'));
    }

    public function testSkipsOtherResponses(): void
    {
        $original = new JsonResponse(['html' => self::HTML]);
        $content = $original->getContent();
        self::assertSame($content, $this->dispatch($original)->getContent());

        $encoded = $this->dispatch(new Response(self::HTML, 200, ['Content-Encoding' => 'gzip']));
        self::assertSame(self::HTML, $encoded->getContent());

        $streamed = $this->dispatch(new StreamedResponse(static function (): void {
        }));
        self::assertFalse($streamed->getContent());

        $file = $this->dispatch(new BinaryFileResponse(__FILE__, 200, ['Content-Type' => 'text/html']));
        self::assertFalse($file->getContent());
    }

    public function testSkipsSubRequestsAndCanBeDisabled(): void
    {
        $sub = $this->dispatch(new Response(self::HTML), null, HttpKernelInterface::SUB_REQUEST);
        self::assertSame(self::HTML, $sub->getContent());

        $disabled = $this->dispatch(new Response(self::HTML), new HtmlMinifyListener(new HtmlMin(), false));
        self::assertSame(self::HTML, $disabled->getContent());
    }

    /** Symfony injects the web debug toolbar at -2048; the listener must see the page with it. */
    public function testRunsAfterTheWebDebugToolbarIsInjected(): void
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addSubscriber(new HtmlMinifyListener());
        $dispatcher->addListener(KernelEvents::RESPONSE, static function (ResponseEvent $event): void {
            $html = (string) $event->getResponse()->getContent();
            $event->getResponse()->setContent(str_replace('</body>', "\n<!-- START of Symfony Web Debug Toolbar -->\n<div id=\"sfwdt\"></div>\n</body>", $html));
        }, -2048);
        $event = new ResponseEvent($this->createStub(HttpKernelInterface::class), new Request(), HttpKernelInterface::MAIN_REQUEST, new Response(self::HTML, 200, ['Content-Type' => 'text/html']));
        $dispatcher->dispatch($event, KernelEvents::RESPONSE);

        self::assertSame('<!DOCTYPE html><html><body><p>Hallo</p><div id="sfwdt"></div></body></html>', $event->getResponse()->getContent());
    }

    private function dispatch(Response $response, ?HtmlMinifyListener $listener = null, int $type = HttpKernelInterface::MAIN_REQUEST): Response
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addSubscriber(new ResponseListener('UTF-8')); // sets the default Content-Type, like the framework
        $dispatcher->addSubscriber($listener ?? new HtmlMinifyListener());
        $event = new ResponseEvent($this->createStub(HttpKernelInterface::class), new Request(), $type, $response);
        $dispatcher->dispatch($event, KernelEvents::RESPONSE);

        return $event->getResponse();
    }
}
