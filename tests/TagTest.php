<?php

use Perysee\PrestaShop\Tag;
use PHPUnit\Framework\TestCase;

final class TagTest extends TestCase
{
    const INSTANCE = 'https://analytics.example.com';

    public function testTheTrackerCarriesTheAttributesOfTheInstanceAndThePlatform()
    {
        $html = Tag::script(['script' => 'https://analytics.example.com/lueur.js', 'attributes' => ['data-site' => 'abc', 'data-not-found' => 'auto']], self::INSTANCE, '0.1.0');

        $this->assertSame('<script defer crossorigin="anonymous" referrerpolicy="no-referrer" src="https://analytics.example.com/lueur.js" data-site="abc" data-not-found="auto" data-platform="prestashop" data-plugin-version="0.1.0"></script>', $html);
    }

    public function testNothingCanBreakOutOfTheTagNorComeFromElsewhere()
    {
        $html = Tag::script(['script' => 'https://analytics.example.com/lueur.js', 'attributes' => ['data-exclude-paths' => '"><script>x</script>', 'onload' => 'x']], self::INSTANCE, '0.1.0');
        $this->assertStringContainsString('data-exclude-paths="&quot;&gt;&lt;script&gt;x&lt;/script&gt;"', $html);
        $this->assertStringNotContainsString('onload', $html);
        foreach (['https://evil.example/lueur.js', 'http://analytics.example.com/lueur.js', 'javascript:alert(1)'] as $script) {
            $this->assertSame('', Tag::script(['script' => $script, 'attributes' => []], self::INSTANCE, '0.1.0'), $script);
        }
    }

    public function testAPurchaseCarriesTheTotalTheReferenceAndTheMainProductOnly()
    {
        $event = Tag::purchase([
            ['product_name' => 'Mug', 'product_quantity' => '2', 'total_price_tax_incl' => '39.80'],
            ['product_name' => 'Hummingbird <b>printed</b> t-shirt', 'product_quantity' => '1', 'total_price_tax_incl' => '45.12'],
        ], '84.92', 'XKBKNABJK', 'ps_wirepayment');

        $this->assertSame(['purchase', ['value' => 84.92, 'id' => 'XKBKNABJK', 'props' => ['items' => '3', 'payment' => 'ps_wirepayment', 'product' => 'Hummingbird printed t-shirt']]], $event);
    }

    public function testTheQueueIsSafeInsideAScriptElement()
    {
        $html = Tag::queue([Tag::event('add_to_cart', ['props' => ['product' => '</script><script>alert(1)</script>']])]);

        $this->assertSame(1, substr_count($html, '</script>'));
        $this->assertStringContainsString('window.lueur=window.lueur||[]', $html);
        $this->assertSame('', Tag::queue([]));
    }

    public function testAmountsAreWrittenShortWhateverThePrecisionOfTheShop()
    {
        $before = ini_get('serialize_precision');
        ini_set('serialize_precision', '17');
        $html = Tag::queue([Tag::event('begin_checkout', ['value' => 19.12])]);
        $this->assertSame('17', ini_get('serialize_precision'));
        ini_set('serialize_precision', (string) $before);

        $this->assertStringContainsString('{"value":19.12}', $html);
    }

    public function testEventsKeepWhatTheTrackerKeeps()
    {
        $this->assertNull(Tag::event('9lives'));
        $event = Tag::event('signup', ['value' => -1, 'id' => 'with space', 'props' => ['Plan' => 'pro', 'a' => 1, 'b' => 2, 'c' => 3, 'd' => 4, 'e' => 5, 'long' => str_repeat('é', 70)]]);
        $this->assertSame(['plan' => 'pro', 'a' => '1', 'b' => '2', 'c' => '3', 'd' => '4'], $event[1]['props']);
        $this->assertArrayNotHasKey('value', $event[1]);
        $this->assertArrayNotHasKey('id', $event[1]);
    }

    public function testExcludedAddressesAndRanges()
    {
        $list = "203.0.113.7\n198.51.100.0/24, 2001:db8::/32";

        $this->assertTrue(Tag::ipExcluded('203.0.113.7', $list));
        $this->assertFalse(Tag::ipExcluded('203.0.113.8', $list));
        $this->assertTrue(Tag::ipExcluded('198.51.100.200', $list));
        $this->assertFalse(Tag::ipExcluded('198.51.101.1', $list));
        $this->assertTrue(Tag::ipExcluded('2001:db8:1::5', $list));
        $this->assertFalse(Tag::ipExcluded('2001:db9::1', $list));
        $this->assertFalse(Tag::ipExcluded('not an ip', $list));
        $this->assertTrue(Tag::ipExcluded('10.1.2.3', '10.0.0.0/12'));
        $this->assertFalse(Tag::ipExcluded('10.16.0.1', '10.0.0.0/12'));
    }

    public function testTheInstanceAddressIsHttpsUnlessLocal()
    {
        $this->assertSame('https://analytics.example.com', Tag::instanceUrl(' https://Analytics.example.com/ '));
        $this->assertSame('', Tag::instanceUrl('http://analytics.example.com'));
        $this->assertSame('http://localhost:8000', Tag::instanceUrl('http://localhost:8000/'));
    }
}
