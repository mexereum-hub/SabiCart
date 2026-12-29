@extends ('policies.base', ['policyTitle' => 'Terms of Service'])
@section ('policy-body')
    <div class="policy-body">
        <p>These terms govern use of SabiCart, operated by {{ config('policies.operator') }}, and purchases made through stores using the platform. By creating an account or placing an order, you agree to the terms applicable to your role. Please review the store's product and delivery information before paying.</p>

        <h2>1. The platform and the merchant</h2>
        <p>SabiCart provides storefronts, WhatsApp shopping conversations, payment administration and tools for merchants. Each merchant chooses its products, prices, descriptions, availability and fulfilment arrangements. The merchant is responsible for supplying its goods or services and addressing product and delivery concerns. We can assist with platform and payment issues through the contact details below.</p>
        <p>We collect customer payments through the platform payment provider and record amounts due to merchants. Merchant settlements are handled by the platform operator outside the automated checkout flow and recorded in the dashboard.</p>

        <h2>2. Eligibility and accounts</h2>
        <p>Merchant accounts must be held by someone able to enter a binding agreement. Provide accurate account and store information, keep account access and connected provider credentials confidential, and tell us promptly about unauthorised use. Children should only shop with a parent or guardian where permitted by law.</p>
        <p>An administrator creates the merchant account. The owner activates it, completes required store setup and submits business or identity information. Verification may be approved, pending review or failed. Pending review may allow setup to continue. We may request corrections or further information.</p>

        <h2>3. Merchant billing</h2>
        <p>Merchants may choose an available subscription plan or agree to the 3% per-order commission model. Subscription prices, currency and duration are shown before checkout. A subscription may renew automatically through Paystack. Under the commission model, the platform deducts 3% of each paid order total, rounded to the applicable minor currency unit. Unpaid orders do not earn commission.</p>
        <p>Merchants can request subscription cancellation in Billing. Access continues through the paid-through date when cancellation is confirmed. If provider confirmation is pending or unavailable, check the cancellation status and contact the platform team if it remains unresolved. A deletion request alone does not stop recurring charges.</p>
        <p>Changing plans may require a new checkout. The dashboard shows paid sales, commission, outstanding amounts and recorded settlements. Refunds or disputes after settlement may require a recorded adjustment. How merchant payouts and withdrawals work is described in the <a href="/payouts">Merchant Payouts &amp; Withdrawals</a> policy.</p>
        <p>The platform may issue access codes (PINs) that grant a store free selling access for a fixed period. While a redeemed PIN is active, no subscription fee or per-order commission applies. PIN access may stack with other access the store already holds, and ends at its recorded end date — after which the merchant must choose a subscription plan or the commission model to keep selling. Codes are intended for their recipients, may be limited in number or time, and can be disabled. We may refuse, revoke or limit promotional access that is obtained or used fraudulently.</p>

        <h2>4. Merchant responsibilities</h2>
        <ul>
            <li>
                Provide accurate prices, descriptions, stock, delivery charges
                and fulfilment information before customers order.
            </li>
            <li>
                Sell lawful goods and services you have the right to sell.
                Honour accepted orders and comply with applicable consumer, tax
                and trading obligations.
            </li>
            <li>
                Handle product questions, complaints, returns and delivery
                arrangements fairly and within applicable law.
            </li>
            <li>
                Use customer information only for legitimate order purposes and
                comply with applicable privacy and WhatsApp messaging rules.
            </li>
            <li>
                Keep connected WhatsApp accounts and provider settings current.
                Obtain any required permissions for messages and uploaded
                content.
            </li>
        </ul>

        <h2>5. Shopping and payment</h2>
        <p>Shoppers can browse the mobile storefront or WhatsApp menu. Storefront carts are transferred to WhatsApp to complete checkout. Physical orders may offer pickup or delivery. Delivery prices may be a merchant rate, a zone rate, a free-delivery threshold or a quoted courier rate. Review the total and any discount or shipping credit before paying through Paystack.</p>
        <p>Payment must be verified before fulfilment. Stock may be reserved when an order is created. Unpaid orders may be cancelled after the configured reservation period, normally 25 hours, and stock released. If a payment arrives after cancellation, the platform and merchant may need to arrange a refund or confirm stock before fulfilling the order.</p>
        <p>Use the order reference with the merchant or the tracking page to check progress. Delivery is arranged by the merchant. Courier quotes and estimated charges may depend on the information provided and provider availability.</p>

        <h2>6. Returns, refunds and disputes</h2>
        <p>Contact the merchant with your order reference to request a return, replacement or refund. The merchant should explain the applicable terms before purchase and comply with your statutory rights. If the issue concerns a payment or remains unresolved, contact the platform team for assistance. Refunds may require action through the payment provider. A local status update alone does not transfer money.</p>
        <p>Disputed or refunded orders may have fulfilment or download access paused or withdrawn. Nothing in these terms removes rights or remedies that cannot lawfully be excluded. Nigerian consumers may contact the <a href="https://fccpc.gov.ng/consumers/complaint-handling/">Federal Competition and Consumer Protection Commission</a> about unresolved complaints.</p>

        <h2>7. Digital products</h2>
        <p>Digital download links are time-limited and may require the order email or WhatsApp number. Send STATUS in the store conversation for fresh links when the order remains paid and eligible. Use the product according to the licence provided by its merchant. Do not redistribute or resell it without permission unless applicable law permits it.</p>

        <h2>8. Advertising and shipping rewards</h2>
        <p>Merchants can create a campaign, pay the displayed fee and submit it for platform approval. Payment does not guarantee approval or a particular number of views or clicks. Campaigns may be paused, rejected or expire. Contact the platform team about campaign payment or cancellation questions.</p>
        <p>Sponsored offers may appear on merchant dashboards and to WhatsApp shoppers who opt in. Shoppers can send ADS OFF to stop optional offers. A qualifying offer interaction may earn pending shipping credit while the campaign budget remains available. Credit becomes available after a paid order and may be applied to a later delivery charge. Credit is not cash and is limited to eligible delivery costs. Credits used on cancelled or refunded orders may be returned to the balance.</p>

        <h2>9. Acceptable use and ownership</h2>
        <p>Do not use the service for unlawful sales, misleading listings, unsolicited messages, infringement, disruption or unauthorised access. We may remove content or suspend access where needed to address a breach or comply with law.</p>
        <p>SabiCart and its licensors retain rights in the platform and branding. Merchants retain rights in their content and grant the permissions needed to host, display and deliver it through the service.</p>

        <h2>10. Privacy and third parties</h2>
        <p>Our <a href="/privacy">Privacy Policy</a> explains personal information handling. Meta, Paystack, Korapay and Sendbox may process information when their services are used. Their availability and terms may affect the service. Contact us if a provider issue affects an order or account.</p>

        <h2>11. Suspension and closure</h2>
        <p>Access may be limited when billing ends, a store is suspended, these terms are breached or law requires it. Where practical, we will explain the reason and available next steps. Merchants can submit a tracked deletion request from Account security. Closure may affect outstanding orders and downloads, and some records must be retained. Cancel recurring billing separately and confirm its status.</p>

        <h2>12. Availability and liability</h2>
        <p>We aim to provide a reliable service, but availability may be affected by maintenance or third-party outages. To the extent permitted by law, we do not guarantee uninterrupted service or sales results. We do not exclude liability or consumer remedies that the law does not allow us to exclude.</p>
        <p>To the extent permitted by law, the operator is not liable for indirect or consequential loss. Any applicable limit on liability must be interpreted subject to mandatory law and the nature of the service and fees paid.</p>

        <h2>13. Changes and disputes</h2>
        <p>We may update these terms and will provide notice of material changes where appropriate or required by law. The date above identifies the current version. Contact us first to seek a resolution. These terms are governed by the laws of {{ config('policies.jurisdiction') }}, subject to mandatory consumer protections and rights to seek a remedy before a competent authority or court.</p>
    </div>
@endsection
