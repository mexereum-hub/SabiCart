@extends ('policies.base', ['policyTitle' => 'Privacy Policy'])
@section ('policy-body')
    <div class="policy-body">
        <p>This Privacy Policy explains how {{ config('policies.operator') }} ("we", "us") collects, uses, shares and protects personal information when you use the SabiCart platform, the stores operated on it, and the WhatsApp shopping conversations they provide. It applies to merchants, their staff, and shoppers who browse, order or pay through a store.</p>

        <h2>1. Who is responsible for your information</h2>
        <p>SabiCart provides the software platform. Each store is operated by its own merchant, who decides what it sells and is responsible for its own relationship with its shoppers. This means:</p>
        <ul>
            <li>
                For information used to run your merchant account, store and
                subscription, we act as the party responsible for that
                information.
            </li>
            <li>
                For shopper information handled to fulfil a store's orders, the
                merchant is responsible, and we process that information on the
                merchant's behalf as the platform provider.
            </li>
            <li>
                If you are a shopper with a question about a specific order,
                contact the merchant you ordered from. We can assist the
                merchant where needed.
            </li>
        </ul>

        <h2>2. Information we collect</h2>
        <p><strong>From merchants and their staff:</strong> your name, email address, WhatsApp number, login and account-activation details, store name and settings, subscription and billing records, and the WhatsApp and payment credentials you connect to your store (which are stored in encrypted form). When you complete store setup we also collect your full store address, the states you deliver to, and your chosen storefront colour. If you register a business, we collect your CAC registration number and registered business name (or, for individuals, your name and BVN-related verification details submitted for Korapay identity verification). Raw BVN numbers are never stored by us — only a masked reference (last four digits) and the verification outcome are retained.</p>
        <p><strong>From shoppers:</strong> your WhatsApp number, the items you add to a cart, order and payment status, the email address you provide for receipts and digital delivery, and — for delivery orders — the delivery address you send in the conversation.</p>
        <p><strong>Automatically:</strong> conversation state needed to run menus and checkout, message identifiers, outbound messages we send, sessions and necessary cookies used to sign you in and keep the platform secure. We also record product shipping weights you set, which are used to calculate delivery rates.</p>
        <p><strong>From our service providers:</strong> WhatsApp message and delivery events from Meta, and payment, reference and subscription records from Paystack. Provider webhook payloads may contain personal information, and we store them to verify payments and investigate problems. We also keep an operational audit trail of important actions. For business verification we use Korapay's Identity API; verification outcomes, references and masked identifiers are returned to us and stored, but Korapay handles the underlying identity check under its own terms.</p>

        <h2>3. How we use information</h2>
        <ul>
            <li>To create and manage accounts, stores and subscriptions.</li>
            <li>
                To run store conversations, take orders, verify payments and
                deliver purchases, including digital downloads.
            </li>
            <li>
                To send transactional messages such as receipts, order and
                delivery updates, and renewal reminders.
            </li>
            <li>
                To provide support, prevent fraud and abuse, keep the platform
                secure, and meet legal and accounting obligations.
            </li>
            <li>To diagnose faults and improve how the platform works.</li>
            <li>
                To manage orders, including automatically cancelling unpaid
                pending orders after a set period (currently 25 hours) so stock
                is released and shoppers are not left waiting indefinitely. You
                will be notified by message when an order is auto-cancelled.
            </li>
            <li>
                To gate dashboard access: newly created stores must complete
                store setup (address, delivery regions, storefront colour and
                business or identity verification) before the merchant workspace
                is unlocked.
            </li>
        </ul>

        <h2>4. Lawful bases</h2>
        <p>Where required, we rely on: <em>performance of a contract</em> (to provide the service you or your merchant asked for), <em>legitimate interests</em> (to keep the platform secure, prevent fraud and improve the service), <em>consent</em> (where we ask for it, for example for optional messages), and <em>legal obligation</em> (for tax, accounting and lawful requests). Consent can be withdrawn at any time.</p>

        <h2>5. Who we share information with</h2>
        <p>We do not sell personal information. We share it only as needed to run the service:</p>
        <ul>
            <li>
                <strong>Meta / WhatsApp Business Platform</strong> — to send and
                receive the messages and webhooks that power store
                conversations.
            </li>
            <li>
                <strong>Paystack</strong> — to host checkout and process
                payments. Card and payment details are entered on Paystack's
                checkout and are not stored by SabiCart.
            </li>
            <li>
                <strong>Merchants</strong> — a merchant receives the order and
                delivery information needed to fulfil its own sales.
            </li>
            <li>
                <strong>Hosting, email and backup providers</strong> — where
                configured, to store data and send email securely.
            </li>
            <li>
                <strong>Professional advisers and authorities</strong> — where
                required by law, or to establish or defend legal claims.
            </li>
            <li>
                <strong>Korapay</strong> — for business (CAC) and individual
                (BVN) identity verification when a merchant completes store
                setup. The details you submit are sent to Korapay for
                verification; Korapay processes them under its own privacy
                policy, and we retain only the verification outcome, reference
                and masked identifier.
            </li>
            <li>
                <strong>Sendbox</strong> — where a merchant enables calculated
                delivery rates, shipment details (origin, destination state and
                parcel weight) are sent to Sendbox to obtain a delivery quote.
                No personal information beyond what is needed for the quote is
                shared.
            </li>
        </ul>

        <h2>6. International transfers</h2>
        <p>Our providers (including Meta and Paystack) may process information outside your country. Where information is transferred internationally, we rely on the providers' safeguards, such as standard contractual clauses and their own data-protection commitments.</p>

        <h2>7. How long we keep information</h2>
        <p>We keep personal information for as long as needed to provide the service and for a reasonable period afterwards. Order, payment, subscription, audit and security records may be kept longer to meet accounting, tax, dispute, fraud-prevention and legal requirements. Digital product files and message records are kept while the store is active and for a limited period afterwards. Verification records (including masked BVN references and CAC outcomes) and shipping data are kept while the store is active and for a reasonable period afterwards to support verification audits and delivery-rate calculations. When information is no longer needed, we delete or anonymise it, subject to the retention described in our <a href="/data-deletion">data deletion instructions</a>.</p>

        <h2>8. How we protect information</h2>
        <p>We use appropriate technical and organisational measures to protect information, including encryption of stored provider credentials, hashed passwords, access controls that keep each store's data separate, and verification of payments and webhook signatures. No method of transmission or storage is completely secure, so we cannot guarantee absolute security.</p>

        <h2>9. Your rights</h2>
        <p>Depending on applicable law, you may have the right to access, correct, delete, restrict or object to the processing of your personal information, and to receive a copy in a portable form. To make a request, use the contact details below or the process in our <a href="/data-deletion">data deletion instructions</a>. We may need to verify your identity first. You may also complain to your local data-protection authority.</p>

        <h2>10. Cookies and sessions</h2>
        <p>The platform uses strictly necessary cookies and sessions to sign you in and keep your account secure. We do not use advertising cookies.</p>

        <h2>11. Children</h2>
        <p>The platform is intended for businesses and adult users. We do not knowingly collect information from children. If you believe a child has provided information, contact us and we will take appropriate steps.</p>

        <h2>12. Changes to this policy</h2>
        <p>We may update this policy from time to time. The "Last updated" date at the top shows when it last changed. Material changes will be notified through the platform or by email where appropriate.</p>
    </div>
@endsection
