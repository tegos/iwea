<?php

namespace Iwea\Tests;

use Iwea\Core\Template;
use PHPUnit\Framework\TestCase;

class HeaderTest extends TestCase
{
    public function testCanonicalFromTheRequestIsEscaped(): void
    {
        $view              = new Template();
        $view->keywords    = $view->description = $view->title = '';
        $view->user        = false;
        $view->canonical   = 'https://example.com/compare/"><script>alert(1)</script>';

        $html = $view->render('header');

        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertStringContainsString('/compare/&quot;&gt;&lt;script&gt;', $html);
    }
}
