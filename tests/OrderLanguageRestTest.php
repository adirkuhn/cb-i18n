<?php

use CbI18n\LanguageRegistry;
use CbI18n\WooCommerce\OrderLanguage;
use PHPUnit\Framework\TestCase;

// Minimal stand-ins for the two WordPress/WooCommerce classes the REST filter
// touches; the tests run without WordPress.
if (!class_exists('WC_Order')) {
    class WC_Order
    {
        /** @param array<string, string> $meta */
        public function __construct(private array $meta = [])
        {
        }

        public function get_meta(string $key): mixed
        {
            return $this->meta[$key] ?? '';
        }

        public function update_meta_data(string $key, mixed $value): void
        {
            $this->meta[$key] = $value;
        }
    }
}

if (!class_exists('WP_REST_Response')) {
    class WP_REST_Response
    {
        /** @param array<string, mixed> $data */
        public function __construct(private array $data = [])
        {
        }

        /** @return array<string, mixed> */
        public function get_data(): array
        {
            return $this->data;
        }

        /** @param array<string, mixed> $data */
        public function set_data(array $data): void
        {
            $this->data = $data;
        }
    }
}

final class OrderLanguageRestTest extends TestCase
{
    private function orderLanguage(): OrderLanguage
    {
        $registry = LanguageRegistry::fromArray([
            ['code' => 'nl', 'name' => 'Nederlands', 'locale' => 'nl_NL', 'state' => 'live'],
            ['code' => 'en', 'name' => 'English', 'locale' => 'en_GB', 'state' => 'hidden'],
        ]);

        return new OrderLanguage($registry, null);
    }

    /** @return list<array<string, mixed>> */
    private function exposedMeta(string $stored): array
    {
        $meta = $stored === '' ? [] : [OrderLanguage::META => $stored];
        $response = new WP_REST_Response(['id' => 7, 'meta_data' => [['id' => 1, 'key' => 'other', 'value' => 'x']]]);

        $out = $this->orderLanguage()->exposeLanguage($response, new WC_Order($meta));

        return $out->get_data()['meta_data'];
    }

    public function test_the_order_language_is_shown_to_the_rest_api_as_cb_lang(): void
    {
        $meta = $this->exposedMeta('nl');

        $this->assertCount(2, $meta);
        $this->assertSame(['id' => 0, 'key' => 'cb_lang', 'value' => 'nl'], $meta[1]);
    }

    public function test_portuguese_orders_are_shown_as_pt(): void
    {
        $this->assertSame('pt', $this->exposedMeta('pt')[1]['value']);
    }

    public function test_an_order_without_a_language_shows_none(): void
    {
        $this->assertCount(1, $this->exposedMeta(''));
    }

    public function test_an_unknown_language_shows_none(): void
    {
        $this->assertCount(1, $this->exposedMeta('xx'));
    }

    public function test_the_existing_meta_data_is_kept(): void
    {
        $this->assertSame('other', $this->exposedMeta('en')[0]['key']);
    }

    public function test_a_response_without_meta_data_gets_it(): void
    {
        $response = new WP_REST_Response(['id' => 7]);

        $out = $this->orderLanguage()->exposeLanguage($response, new WC_Order([OrderLanguage::META => 'en']));

        $this->assertSame([['id' => 0, 'key' => 'cb_lang', 'value' => 'en']], $out->get_data()['meta_data']);
    }

    public function test_anything_else_passes_through_unchanged(): void
    {
        $response = new WP_REST_Response(['id' => 7]);

        $this->assertSame($response, $this->orderLanguage()->exposeLanguage($response, new stdClass()));
        $this->assertSame('not a response', $this->orderLanguage()->exposeLanguage('not a response', new WC_Order()));
    }

    public function test_checkout_remembers_portuguese_too_and_shows_it(): void
    {
        $order = new WC_Order();
        $this->orderLanguage()->rememberLanguage($order);

        $this->assertSame('pt', $order->get_meta(OrderLanguage::META));
        $out = $this->orderLanguage()->exposeLanguage(new WP_REST_Response(['id' => 7]), $order);
        $this->assertSame([['id' => 0, 'key' => 'cb_lang', 'value' => 'pt']], $out->get_data()['meta_data']);
    }

    public function test_checkout_in_another_language_remembers_that_one(): void
    {
        $order = new WC_Order([OrderLanguage::META => 'pt']);
        (new OrderLanguage(LanguageRegistry::fromArray([]), 'nl'))->rememberLanguage($order);

        $this->assertSame('nl', $order->get_meta(OrderLanguage::META));
    }
}
