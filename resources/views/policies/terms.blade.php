@extends ('policies.base', ['policyTitle' => 'Terms of Service'])
@section ('policy-body')
    <div class="policy-body">
        <p>These Terms of Service govern your use of the SabiCart platform and the stores operated on it. By creating an account, operating a store, or placing an order through a store, you agree to these terms. If you do not agree, do not use the service.</p>

        <h2>1. About the service</h2>
        <p>SabiCart is a platform that lets merchants manage stores, products, orders and subscriptions and serve their shoppers through WhatsApp conversations, with payment handled through Paystack. {{ config('policies.operator') }} provides the platform software. Each merchant runs its own store, sets its own prices, and is solely responsible for its products, fulfilment, customer service, and compliance with the law that applies to it.</p>

        <h2>2. Eligibility and accounts</h2>
        <p>You must be able to enter into a binding contract to use the platform. Merchant accounts are created by a platform administrator and must be activated, and a subscription payment verified, before the store workspace can be used. After activation, newly created stores must complete store setup — including store address, delivery regions, storefront colour, and business or identity verification — before the merchant workspace is unlocked. You must provide accurate information, keep your login and provider credentials secure, and tell us promptly about any unauthorised use of your account.</p>

        <h2>3. Merchant responsibilities</h2>
        <ul>
            <li>
                Provide accurate product, price, stock and fulfilment
                information.
            </li>
            <li>
                Only sell lawful products and services, and honour the orders
                you accept.
            </li>
            <li>
                Comply with all applicable laws and with Meta's WhatsApp
                Business and commerce policies, including the rules on messaging
                consent.
            </li>
            <li>
                Handle your own customer service, returns, refunds, and any
                delivery you arrange.
            </li>
            <li>
                Keep your connected WhatsApp and payment credentials valid and
                secure.
            </li>
        </ul>

        <h2>4. Business and identity verification</h2>
        <p>To complete store setup, merchants must verify their business or identity through Korapay's Identity API. Registered businesses (CAC) undergo business verification; individuals undergo identity verification using BVN details. Verification outcomes may be verified, pending (for manual review) or failed. Pending verifications allow the store to proceed while review is completed; failed verifications can be corrected and resubmitted, or approved manually by a platform administrator. Raw BVN numbers are never stored by SabiCart — only a masked reference and the verification outcome are retained.</p>

        <h2>5. Subscriptions, fees and billing</h2>
        <p>Merchant subscriptions are charged separately from shopper purchases, through Paystack hosted checkout, and may renew automatically for the period you select. The plans, prices and durations available are shown when you choose a plan. Subscriptions are billed in the currency shown at checkout. Cancellation and plan changes are currently not self-service: they require manual reconciliation between Paystack and the platform. Requesting deletion of your account does not by itself cancel a recurring charge. Delayed or failed subscription payments may suspend your store or access.</p>

        <h2>6. Shopper purchases, payment and fulfilment</h2>
        <p>Shoppers browse and order through a merchant's WhatsApp conversation and pay through Paystack hosted checkout. An order is fulfilled only after payment has been verified. For digital products, download links are time-limited and expire after 24 hours; shoppers can send STATUS in the conversation to receive a fresh link. Physical orders may use pickup or delivery arranged by the merchant. Delivery rates may be calculated per order using shipment details (origin, destination state and parcel weight) via Sendbox, or may use a flat delivery fee set by the merchant. Payment details are entered on Paystack and are not handled or stored by SabiCart. Refunds are not automated and are handled between the shopper and the merchant. Unpaid pending orders are automatically cancelled after a set period (currently 25 hours); stock is released and the shopper is notified by message.</p>

        <h2>7. Digital products and licence</h2>
        <p>Where a store sells a digital product, the shopper receives a personal, non-transferable licence to use it for its intended purpose. Download links are personal, expire, and must not be shared, resold or redistributed, except as the merchant's own terms allow.</p>

        <h2>8. Acceptable use</h2>
        <p>You must not use the platform to break the law, to sell prohibited items, to send messages without the consent required by law and WhatsApp rules, to attempt unauthorised access, to interfere with the service, to scrape or overload it, or to infringe the rights of others. We may suspend or remove content or accounts that breach these terms.</p>

        <h2>9. Intellectual property</h2>
        <p>The platform, its software and its branding belong to {{ config('policies.operator') }} and its licensors. Merchants keep ownership of the content, products and files they upload, and grant us the licence needed to host and deliver them through the service.</p>

        <h2>10. Third-party services</h2>
        <p>The service depends on third parties, including Meta's WhatsApp Business Platform, Paystack, Korapay and Sendbox. Your use of those services may also be governed by their own terms. We are not responsible for third-party services, and we do not control their availability or decisions. Korapay is used for business (CAC) and individual (BVN) identity verification; Sendbox is used for calculated delivery rate quotes where enabled.</p>

        <h2>11. Suspension and termination</h2>
        <p>We may suspend or terminate access where a subscription lapses, where these terms are breached, where required by law, or to protect the platform or other users. Merchants may request closure of their store through the contact below. On termination, provisions that by their nature should survive — including payment obligations, disclaimers and liability limits — will continue to apply.</p>

        <h2>12. Disclaimers</h2>
        <p>The service is provided on an "as is" and "as available" basis. To the fullest extent permitted by law, we disclaim all warranties, whether express or implied, including fitness for a particular purpose and uninterrupted or error-free operation. We do not warrant that any store will make sales, or that any message will be delivered by a third-party provider.</p>

        <h2>13. Limitation of liability</h2>
        <p>To the fullest extent permitted by law, {{ config('policies.operator') }} is not liable for indirect, incidental or consequential losses, or for loss of profit, revenue, data or goodwill. Our total liability in connection with the service is limited to the subscription fees paid to us in the three months before the event giving rise to the claim. Nothing in these terms limits liability that cannot be limited by law.</p>

        <h2>14. Indemnity</h2>
        <p>You agree to indemnify and hold {{ config('policies.operator') }} harmless against claims, losses and costs arising from your products, your content, your orders, or your breach of these terms or applicable law.</p>

        <h2>15. Changes to these terms</h2>
        <p>We may update these terms from time to time. The "Last updated" date above shows when they last changed. Continued use of the service after a change means you accept the updated terms.</p>

        <h2>16. Governing law and disputes</h2>
        <p>These terms are governed by the laws of {{ config('policies.jurisdiction') }}. The courts of that jurisdiction have exclusive jurisdiction over any dispute, unless mandatory consumer law provides otherwise. Please contact us first so we can try to resolve the matter informally.</p>
    </div>
@endsection
