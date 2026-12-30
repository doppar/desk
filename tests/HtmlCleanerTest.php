<?php

namespace Doppar\Desk\Tests;

use Doppar\Desk\Support\HtmlCleaner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HtmlCleanerTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function texts(): array
    {
        return [
            'known formatting' => ['<h2>A</h2><p>b <strong>c</strong></p><ul><li>d</li></ul>', '<h2>A</h2><p>b <strong>c</strong></p><ul><li>d</li></ul>'],
            'other names for the same' => ['<h1>A</h1><p><b>b</b> <i>c</i> <strike>d</strike></p>', '<h2>A</h2><p><strong>b</strong> <em>c</em> <s>d</s></p>'],
            'plain text' => ["One & two\nthree\n\nfour", '<p>One &amp; two<br>three</p><p>four</p>'],
            'loose text' => ['a <em>b</em><p>c</p>d', '<p>a <em>b</em></p><p>c</p><p>d</p>'],
            'boxes' => ['<div>a</div><section><div>b<p>c</p></div></section>', '<p>a</p><p>b</p><p>c</p>'],
            'a list in a paragraph' => ['<p><ul><li>a</li></ul></p>', '<ul><li>a</li></ul>'],
            'a loose item' => ['<li>a</li>', '<p>a</p>'],
            'nothing' => ['<p><br></p><p>&nbsp;</p>', ''],
            'blank lines around a text' => ['<p><br></p><p>a</p><p><br></p><p>b</p><hr><p><br></p><p>&nbsp;</p>', '<p>a</p><p><br></p><p>b</p><hr>'],
            'styles and events' => ['<p style="x" class="y" onclick="z">a</p>', '<p>a</p>'],
            'scripts' => ['<p>a</p><script>alert(1)</script><style>p{}</style>', '<p>a</p>'],
            'an address that runs' => ["<p><a href=\"java\tscript:alert(1)\">a</a><a href=\" JavaScript:alert(1)\">b</a><a href=\"data:text/html,x\">c</a></p>", '<p>abc</p>'],
            'an address that is fine' => ['<p><a href="/a?b=c:d" target="_blank">a</a></p>', '<p><a href="/a?b=c:d" target="_blank" rel="noopener">a</a></p>'],
            'a picture that runs' => ['<p>a<img src="x" onerror="alert(1)"><img src="javascript:1"></p>', '<p>a<img src="x" alt=""></p>'],
            'a trick with drawings' => ['<svg><p><style><img src=x onerror=alert(1)></style></p></svg>a', '<p>a</p>'],
            'a trick with formulas' => ['<math><mtext><table><mglyph><style><!--</style><img title="--&gt;&lt;img src=1 onerror=alert(1)&gt;">', ''],
            'code' => ["<pre>a &lt;b&gt;\n  c</pre>", "<pre>a &lt;b&gt;\n  c</pre>"],
            'a table' => ['<table><tr><td colspan="2" width="9">a</td></tr></table>', '<table><tbody><tr><td colspan="2">a</td></tr></tbody></table>'],
        ];
    }

    #[DataProvider('texts')]
    public function test_it_keeps_what_is_safe_and_stays_the_same_after_that(string $html, string $expected): void
    {
        $this->assertSame($expected, (new HtmlCleaner())->clean($html));
        $this->assertSame($expected, (new HtmlCleaner())->clean($expected));
    }

    public function test_it_tells_when_a_part_is_removed(): void
    {
        $cleaner = new HtmlCleaner();
        $cleaner->clean('<p class="x">a</p>');
        $this->assertFalse($cleaner->hasRemoved);

        $cleaner->clean('<p>a</p><iframe src="https://example.org"></iframe>');
        $this->assertTrue($cleaner->hasRemoved);
    }
}
