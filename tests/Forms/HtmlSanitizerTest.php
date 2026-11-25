<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\Support\HtmlSanitizer;
use Entelechy\Architect\Tests\TestCase;

class HtmlSanitizerTest extends TestCase
{
    public function test_ordinary_editor_output_is_preserved(): void
    {
        $html = '<h2>Title</h2><p>Some <strong>bold</strong>, <em>italic</em> and <a href="https://example.test/a?b=1&amp;c=2" title="T">a link</a>.</p>'
            .'<ul><li>one</li><li>two</li></ul><ol start="3"><li>x</li></ol><blockquote><p>q</p></blockquote>'
            .'<pre><code class="language-php">echo 1;</code></pre><p><img src="https://example.test/i.png" alt="pic" width="10"></p><hr>';

        $this->assertSame($html, HtmlSanitizer::clean($html));
    }

    public function test_script_style_and_embedding_elements_are_removed_with_their_contents(): void
    {
        $out = HtmlSanitizer::clean('<p>a</p><script>alert(1)</script><style>p{}</style><iframe src="https://x.test"></iframe><object data="x"></object><svg onload="x"><circle/></svg><form><input name="x"></form><p>b</p>');

        $this->assertSame('<p>a</p><p>b</p>', $out);
    }

    public function test_event_handlers_styles_and_unknown_attributes_are_stripped(): void
    {
        $out = HtmlSanitizer::clean('<p onclick="x()" style="color:red" id="a" class="big">t</p><img src="https://x.test/a.png" onerror="alert(1)" alt="a"><a href="https://x.test" onmouseover="x()">l</a>');

        $this->assertSame('<p>t</p><img src="https://x.test/a.png" alt="a"><a href="https://x.test">l</a>', $out);
    }

    public function test_dangerous_url_schemes_are_removed_even_when_obfuscated(): void
    {
        foreach (['javascript:alert(1)', 'JaVaScRiPt:alert(1)', " \tjava\tscript:alert(1)", 'java&#x09;script:alert(1)', 'data:text/html;base64,PHNjcmlwdD4=', 'vbscript:x', '&#106;avascript:alert(1)'] as $href) {
            $out = HtmlSanitizer::clean('<a href="'.$href.'">x</a>');

            $this->assertSame('<a>x</a>', $out, $href);
        }

        $this->assertSame('<img alt="x">', HtmlSanitizer::clean('<img src="data:image/svg+xml;base64,AAAA" alt="x">'));
        $this->assertSame('<img alt="x">', HtmlSanitizer::clean('<img src="javascript:alert(1)" alt="x">'));
    }

    public function test_safe_schemes_and_relative_urls_are_kept(): void
    {
        foreach (['https://x.test/a', 'http://x.test', 'mailto:a@b.test', 'tel:+441234', '/relative/path', '../up', '#anchor', 'page.html'] as $href) {
            $this->assertSame('<a href="'.$href.'">x</a>', HtmlSanitizer::clean('<a href="'.$href.'">x</a>'), $href);
        }
    }

    public function test_links_that_open_a_new_tab_get_noopener(): void
    {
        $this->assertSame(
            '<a href="https://x.test" target="_blank" rel="noopener noreferrer">x</a>',
            HtmlSanitizer::clean('<a href="https://x.test" target="_blank">x</a>'),
        );
        $this->assertSame('<a href="https://x.test">x</a>', HtmlSanitizer::clean('<a href="https://x.test" target="_top" rel="opener">x</a>'));
    }

    public function test_unknown_wrapper_elements_are_unwrapped_keeping_their_text(): void
    {
        $this->assertSame('hello <strong>world</strong>', HtmlSanitizer::clean('<div><span style="x">hello <font color="red"><strong>world</strong></font></span></div>'));
    }

    public function test_comments_and_conditional_markup_are_dropped(): void
    {
        $this->assertSame('<p>a</p>', HtmlSanitizer::clean('<!-- x --><p>a<!--[if IE]><script>x</script><![endif]--></p>'));
    }

    public function test_mutation_style_payloads_do_not_survive(): void
    {
        foreach ([
            '<noscript><p title="</noscript><img src=x onerror=alert(1)>">',
            '<math><mtext><table><mglyph><style><!--</style><img title="--&gt;&lt;img src=1 onerror=alert(1)&gt;">',
            '<svg><p><style><g title="</style><img src onerror=alert(1)>">',
            '<img src="x" onerror="alert(1)//',
            '<a href="javascript:alert(1)"><b>x</b></a>',
        ] as $payload) {
            $out = HtmlSanitizer::clean($payload);

            $this->assertDoesNotMatchRegularExpression('/onerror|javascript:|<script|<svg|<style/i', $out, $payload);
        }
    }

    public function test_empty_and_plain_text_input(): void
    {
        $this->assertSame('', HtmlSanitizer::clean(''));
        $this->assertSame('', HtmlSanitizer::clean("  \n"));
        $this->assertSame('just text &amp; more', HtmlSanitizer::clean('just text & more'));
        $this->assertSame('1 &lt; 2', HtmlSanitizer::clean('1 &lt; 2'));
    }

    public function test_multibyte_text_is_preserved(): void
    {
        $this->assertSame('<p>Café – 日本語 🎉</p>', HtmlSanitizer::clean('<p>Café – 日本語 🎉</p>'));
    }
}
