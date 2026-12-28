# Sprint 54: the payment page opens again

Stripe answered: "payment_method_types is no longer supported". Stripe took this field away on 30 September 2026. Our code asked for a newer version of Stripe and still sent the field, so Stripe said no each time.

- The payment page, the test on Integrations, and both payments with a saved card now send `allowed_payment_method_types`.
- The payments with a saved card had the same fault. Nobody had seen it, because no first payment could be made.
- The stand-in for Stripe in our tests now refuses the old field, as the real Stripe does.
