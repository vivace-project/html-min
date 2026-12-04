Symfony and Twig
================

HtmlMin brings two optional bridges: a response listener that minifies the
HTML responses of a Symfony application, and a Twig extension with the
``html_min`` filter. Neither is a bundle: you register them as services.

Minifying Responses
-------------------

``Vivace\HtmlMin\Bridge\Symfony\HtmlMinifyListener`` minifies the HTML
responses of the main request. It needs ``symfony/http-kernel``. Register the
minifier and the listener in your services, with the options you want:

.. code-block:: yaml

    # config/services.yaml
    services:
        # ... _defaults with autowire and autoconfigure, as Symfony creates them

        Vivace\HtmlMin\HtmlMin:
            calls:
                - removeOptionalTags: []   # optional, see the options

        Vivace\HtmlMin\Bridge\Symfony\HtmlMinifyListener:
            arguments:
                $minifier: '@Vivace\HtmlMin\HtmlMin'
                $enabled: '%env(bool:HTML_MINIFY)%'

The listener is an event subscriber, so ``autoconfigure`` registers it. Without
autoconfiguration, add the tag yourself:

.. code-block:: yaml

    # config/services.yaml
    services:
        Vivace\HtmlMin\Bridge\Symfony\HtmlMinifyListener:
            arguments:
                $minifier: '@Vivace\HtmlMin\HtmlMin'
                $enabled: '%env(bool:HTML_MINIFY)%'
            tags: [kernel.event_subscriber]

The listener has two constructor arguments:

``$minifier``
    **default**: ``new HtmlMin()``

    The minifier to use. Pass your configured ``HtmlMin`` service, or the
    listener minifies with the default options.

``$enabled``
    **default**: ``true``

    Turns the listener on and off. An environment variable lets you minify in
    production only:

    .. code-block:: env

        # .env
        HTML_MINIFY=0

    .. code-block:: env

        # .env.prod
        HTML_MINIFY=1

Which Responses Are Minified
~~~~~~~~~~~~~~~~~~~~~~~~~~~~

The listener subscribes to ``kernel.response`` with the priority -4096
(``HtmlMinifyListener::PRIORITY``). It runs after Symfony has set the default
``Content-Type`` header and after the web debug toolbar was injected (at
-2048), so it sees the page as it is sent.

It minifies a response only if all of these are true:

* it is the response of the main request, not of a sub-request;
* it is neither a ``StreamedResponse`` nor a ``BinaryFileResponse``;
* it has no ``Content-Encoding`` header, that is, it is not compressed yet;
* its ``Content-Type`` contains ``text/html``, or it has no ``Content-Type`` at
  all;
* its content is not empty.

If the response has a ``Content-Length`` header, the listener updates it to the
length of the minified content.

.. tip::

    A response that the listener skips keeps its content byte for byte. JSON
    responses, file downloads and streamed responses are therefore safe.

The Twig Filter
---------------

``Vivace\HtmlMin\Bridge\Twig\HtmlMinExtension`` adds the ``html_min`` filter.
It needs ``twig/twig``. Register it with your minifier:

.. code-block:: yaml

    # config/services.yaml
    services:
        Vivace\HtmlMin\Bridge\Twig\HtmlMinExtension:
            arguments:
                $minifier: '@Vivace\HtmlMin\HtmlMin'

With ``autoconfigure``, TwigBundle registers the extension; otherwise add
``tags: [twig.extension]``. Without the ``$minifier`` argument, the extension
uses ``new HtmlMin()`` with the default options.

Use the filter with ``apply`` for a part of a template:

.. code-block:: html+twig

    {# templates/order/_items.html.twig #}
    {% apply html_min %}
        <ul>
            {% for item in order.items %}
                <li> {{ item.name }} </li>
            {% endfor %}
        </ul>
    {% endapply %}

For two items, this renders ``<ul><li>Hammer</li><li>Saw</li></ul>``.

Values are escaped before they are minified, so ``{{ value|html_min }}`` cannot
bypass Twig's auto-escaping: ``<script>`` in ``value`` comes out as
``&lt;script&gt;``.

Minifying Emails
~~~~~~~~~~~~~~~~

Emails do not pass the response listener. To minify the HTML of an email,
apply the filter in its template:

.. code-block:: html+twig

    {# templates/emails/order_confirmation.html.twig #}
    {% apply html_min %}
        <!DOCTYPE html>
        <html>
            <body>
                <!--[if mso]><table role="presentation"><tr><td><![endif]-->
                <p>Thank you for your order {{ order.number }}.</p>
                <!--[if mso]></td></tr></table><![endif]-->
            </body>
        </html>
    {% endapply %}

Conditional comments, which Outlook reads, are kept.
