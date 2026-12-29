@extends ('policies.base', ['policyTitle' => 'Privacy Policy'])
@section ('policy-body')
    <div class="policy-body">
        <p>This policy explains how {{ config('policies.operator') }} handles personal information when you use SabiCart, a store hosted on it, or a store's WhatsApp shopping conversation. It covers merchants, shoppers and people who contact us.</p>

        <h2>1. Who handles your information</h2>
        <p>{{ config('policies.operator') }} operates the SabiCart platform and determines how information is used for platform accounts, billing, support, administration and platform advertising. Each merchant operates its own store and is generally responsible for deciding how shopper information is used to fulfil its orders. We process order information on the merchant's behalf and may also use it for our own payment administration, dispute handling and legal obligations.</p>
        <p>For a specific purchase, contact the merchant first. You may also contact us about information held by the platform.</p>

        <h2>2. Information we collect</h2>
        <ul>
            <li>
                <strong>Merchant accounts.</strong> Name, email, phone number
                where provided, account and activation details, store name,
                address, delivery regions, preferences, product information and
                connected WhatsApp account details.
            </li>
            <li>
                <strong>Verification.</strong> Business name and CAC
                registration details for registered businesses, or name, date of
                birth and BVN submitted for an individual check. We retain
                verification outcomes, references, names and a masked BVN
                identifier. The raw BVN is submitted to the verification
                provider and is not intended to be stored by SabiCart.
            </li>
            <li>
                <strong>Orders and conversations.</strong> WhatsApp number,
                messages and conversation state, cart items, order reference,
                email, payment and fulfilment status, pickup or delivery choice,
                delivery address and state where needed, tracking information
                and delivery proof supplied by the merchant.
            </li>
            <li>
                <strong>Payments and administration.</strong> Payment
                references, amounts, currency, subscription and cancellation
                status, refunds and disputes, commissions, settlement records
                and external transfer references. Card details are entered with
                the payment provider.
            </li>
            <li>
                <strong>Access codes.</strong> Promotional access PINs issued to
                a merchant, the email address they were sent to where provided,
                and records of each redemption — the store, user, code used and
                the access period granted.
            </li>
            <li>
                <strong>Advertising and rewards.</strong> Campaign content,
                destination and image URLs, campaign payments and moderation
                status, impressions and clicks. For optional WhatsApp offers we
                record the phone number, preference, offer interactions and
                pending or redeemed shipping credits.
            </li>
            <li>
                <strong>Support and operation.</strong> Support case messages,
                deletion requests and their status, audit records, session
                information, message identifiers and operational logs.
                Storefront analytics include daily page-view counts. Your
                browser may store storefront pages and assets for offline
                browsing.
            </li>
        </ul>

        <h2>3. Why we use information</h2>
        <ul>
            <li>
                To set up accounts, verify merchants, administer billing, manage
                store access and apply promotional access codes.
            </li>
            <li>
                To show products, maintain carts, arrange delivery quotes,
                verify payments, issue receipts and deliver digital purchases.
            </li>
            <li>
                To send order updates, renewal reminders and cart reminders
                where the service is configured to do so.
            </li>
            <li>
                To display sponsored offers to opted-in shoppers, calculate
                shipping rewards and report aggregate campaign performance to
                advertisers.
            </li>
            <li>
                To provide support, process rights requests, investigate
                disputes, prevent misuse and meet legal, tax and accounting
                obligations.
            </li>
            <li>To understand store activity and improve the service.</li>
        </ul>
        <p>Depending on the purpose and applicable law, we rely on performance of a contract, consent, legitimate interests or a legal obligation. Where we rely on consent, you can withdraw it without affecting processing already carried out lawfully.</p>

        <h2>4. Sponsored messages and preferences</h2>
        <p>WhatsApp shoppers can send ADS ON to opt in to occasional sponsored offers, ADS OFF to stop them and ADS to check their preference and reward balance. An offer interaction may earn pending shipping credit subject to the campaign budget. Pending credit becomes available after a paid order and can be applied to a later delivery charge. Merchants can manage sponsored placement on their dashboard in Advertising or settings. Advertisers receive aggregate results, not shopper contact details.</p>

        <h2>5. Who receives information</h2>
        <ul>
            <li>
                <strong>Store merchants.</strong> Receive the order and contact
                information needed to fulfil their own orders and respond to
                customers.
            </li>
            <li>
                <strong>Meta / WhatsApp.</strong> Processes messages and related
                delivery information for WhatsApp Business conversations.
            </li>
            <li>
                <strong>Paystack.</strong> Hosts payment checkout and processes
                transactions, subscriptions and payment events.
            </li>
            <li>
                <strong>Korapay.</strong> Receives business or identity details
                for merchant verification.
            </li>
            <li>
                <strong>Sendbox.</strong> Where rate quotes are enabled,
                receives shipment details such as origin, destination, address,
                contact details, weight and order value as needed for a quote.
            </li>
            <li>
                <strong>Service providers.</strong> Hosting, email and backup
                providers may process information to operate the service. We may
                disclose information to advisers or authorities where legally
                required or necessary for legal claims.
            </li>
        </ul>
        <p>Providers have their own privacy notices. Information may be processed outside Nigeria or your country. Where required, appropriate transfer safeguards must be in place.</p>

        <h2>6. Retention and deletion</h2>
        <p>We retain information for as long as needed for the purposes described here. Order, payment, settlement, verification, dispute and audit records may need to be retained for legal, accounting or fraud-prevention reasons. Conversation and order records are not automatically erased when a cart expires. Backups may retain copies until rotation. Retention depends on the record and applicable obligations.</p>
        <p>See <a href="/data-deletion">Data Deletion Instructions</a> for how to request deletion. We will explain any information that must be retained and the reasons.</p>

        <h2>7. Your choices and rights</h2>
        <p>Subject to applicable law, you may request access, correction, deletion, restriction or portability, object to processing, or withdraw consent. Contact us using the details below or contact the relevant merchant for an order. We may need to verify your identity. You may also complain to the <a href="https://ndpc.gov.ng/">Nigeria Data Protection Commission</a> or your applicable data-protection authority.</p>

        <h2>8. Cookies and local storage</h2>
        <p>We use sessions and necessary browser storage for sign-in, carts and service operation. The installable storefront may cache pages, styles and images on your device for offline browsing. You can clear site data in your browser. Sponsored offers are part of the service; the current platform does not use third-party advertising cookies.</p>

        <h2>9. Children</h2>
        <p>Merchant accounts are intended for people able to enter a binding agreement. A child should use shopping services with a parent or guardian where permitted by law. Contact us if you believe a child has provided information without appropriate permission.</p>

        <h2>10. Changes</h2>
        <p>We may update this policy as the service changes. The date above identifies the current version. We will provide notice of material changes through the platform or by email where appropriate or required by law.</p>
    </div>
@endsection
