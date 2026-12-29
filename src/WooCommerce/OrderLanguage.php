<?php

namespace CbI18n\WooCommerce;

use CbI18n\LanguageRegistry;

/**
 * Remembers which language an order was placed in, and sends emails in the
 * right language: customer emails in the order's language (whenever they are
 * sent: checkout, payment webhook, admin action), admin emails always in the
 * site language.
 */
final class OrderLanguage
{
    public const META = '_cb_lang';

    /**
     * The order's language as the WooCommerce REST API shows it, in meta_data.
     * META starts with an underscore, so WooCommerce hides it from the API;
     * CommerceOS reads this key instead.
     */
    public const REST_META = 'cb_lang';

    /** @var \SplObjectStorage<\WC_Email, true> emails for which we switched locale */
    private \SplObjectStorage $switched;

    public function __construct(private readonly LanguageRegistry $registry, private readonly ?string $currentLang)
    {
        $this->switched = new \SplObjectStorage();
    }

    public function register(): void
    {
        add_action('woocommerce_checkout_create_order', [$this, 'rememberLanguage']);
        add_action('woocommerce_store_api_checkout_update_order_meta', [$this, 'rememberLanguage']);
        add_filter('woocommerce_rest_prepare_shop_order_object', [$this, 'exposeLanguage'], 10, 2);
        add_filter('woocommerce_allow_switching_email_locale', [$this, 'adminEmailInSiteLanguage'], 10, 2);
        add_filter('woocommerce_allow_restoring_email_locale', [$this, 'restore'], 10, 2);
        add_action('woocommerce_email', function (mixed $mailer): void {
            if (!is_object($mailer) || !method_exists($mailer, 'get_emails')) {
                return;
            }
            foreach ($mailer->get_emails() as $email) {
                if ($email instanceof \WC_Email && $email->is_customer_email()) {
                    add_filter('woocommerce_email_recipient_' . $email->id, [$this, 'customerEmailInOrderLanguage'], 99, 3);
                }
            }
        });
    }

    /** No current language means the checkout was in the default one, Portuguese: saved like any other. */
    public function rememberLanguage(mixed $order): void
    {
        if ($order instanceof \WC_Order) {
            $order->update_meta_data(self::META, $this->currentLang ?? $this->registry->default()->code);
        }
    }

    /**
     * Adds the order's language to its REST API answer as meta_data REST_META.
     * An order without a known language gets nothing: it may be older than
     * this plugin, so the language is unknown rather than Portuguese.
     */
    public function exposeLanguage(mixed $response, mixed $order): mixed
    {
        if (!$response instanceof \WP_REST_Response || !$order instanceof \WC_Order) {
            return $response;
        }
        $language = $this->registry->find((string) $order->get_meta(self::META));
        if ($language === null) {
            return $response;
        }
        $data = $response->get_data();
        $meta = is_array($data['meta_data'] ?? null) ? $data['meta_data'] : [];
        $meta[] = ['id' => 0, 'key' => self::REST_META, 'value' => $language->code];
        $data['meta_data'] = $meta;
        $response->set_data($data);

        return $response;
    }

    /** Admin emails get no locale switch from WooCommerce; force the site language. */
    public function adminEmailInSiteLanguage(mixed $allow, mixed $email): mixed
    {
        if ($email instanceof \WC_Email && !$email->is_customer_email() && determine_locale() !== $this->siteLocale()) {
            $this->switchFor($email, $this->siteLocale());
        }

        return $allow;
    }

    /** Runs once the order is attached and before subject/body are built. */
    public function customerEmailInOrderLanguage(mixed $recipient, mixed $order, mixed $email): mixed
    {
        if (!$email instanceof \WC_Email || !$order instanceof \WC_Order || $this->switched->contains($email)) {
            return $recipient;
        }
        // Orders without a language were placed in Portuguese.
        $language = $this->registry->find((string) $order->get_meta(self::META)) ?? $this->registry->default();
        if ($language->locale !== determine_locale()) {
            $this->switchFor($email, $language->locale);
        }

        return $recipient;
    }

    public function restore(mixed $allow, mixed $email): mixed
    {
        if ($email instanceof \WC_Email && $this->switched->contains($email)) {
            $this->switched->detach($email);
            restore_previous_locale();
            WC()->load_plugin_textdomain();
            $email->init_settings();
        }

        return $allow;
    }

    private function switchFor(\WC_Email $email, string $locale): void
    {
        if (switch_to_locale($locale)) {
            $this->switched->attach($email);
            WC()->load_plugin_textdomain();
            // get_option() caches defaults (subject, heading) in the previous language.
            $email->init_settings();
        }
    }

    private function siteLocale(): string
    {
        return $this->registry->default()->locale;
    }
}
