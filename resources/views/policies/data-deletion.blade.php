@extends ('policies.base', ['policyTitle' => 'Data Deletion Instructions'])
@section ('policy-body')
    <div class="policy-body">
        <p>This page explains how to ask us to delete personal information that {{ config('policies.operator') }} holds about you in connection with SabiCart and the WhatsApp stores operated on it. Requests are handled manually by our team; merchants can submit a tracked request from Account security in the dashboard, and shoppers can ask by WhatsApp or email.</p>

        <h2>1. What information may be deleted</h2>
        <p>Depending on whether you are a merchant or a shopper, the following may be subject to deletion:</p>
        <ul>
            <li>
                <strong>Merchants:</strong> account details, store name and
                settings, store address, delivery regions, storefront colour,
                business registration details (CAC number, registered business
                name), verification records (including masked BVN reference and
                verification outcome), shipping weight data, subscription and
                billing records, and product catalogue data.
            </li>
            <li>
                <strong>Shoppers:</strong> WhatsApp number, cart contents, order
                and payment status, email address for receipts and digital
                delivery, delivery address, and conversation state.
            </li>
        </ul>

        <h2>2. Overview</h2>
        <p>You can request deletion of your personal information at any time. You can do this by emailing us at the contact address at the bottom of this page, or — if you are a shopper — by contacting the merchant you ordered from in the same WhatsApp conversation you used to order. We will confirm what can be deleted, what we may need to keep, and how the outcome will be communicated.</p>

        <h2>3. If you are a shopper</h2>
        <ol>
            <li>
                Send your request from, or referring to, the WhatsApp number you
                used to place the order. Include the store name and, if you have
                it, your order reference.
            </li>
            <li>
                Tell us clearly that you want your personal information deleted.
            </li>
            <li>
                You may send the request to the merchant in your order
                conversation, or to us directly using the contact details below.
            </li>
            <li>
                Do not send a password, payment card details, a Paystack secret
                key, or a one-time login code. We will never ask for these.
            </li>
        </ol>

        <h2>4. If you are a merchant</h2>
        <ol>
            <li>
                Sign in and open <strong>Account security</strong> →
                <strong>Delete account &amp; data</strong> to submit a tracked
                request (recommended — it records ownership and status). You can
                also email us from the account email address registered to your
                store, and name the store.
            </li>
            <li>
                State whether the request concerns your account details, your
                store data, or both.
            </li>
            <li>
                Deleting a store can affect order history, digital downloads
                already purchased by shoppers, and any other users attached to
                the store. Deleting your account does not, by itself, cancel a
                recurring subscription; cancellation is a separate step that
                must be reconciled with Paystack. Ask us to cancel it explicitly
                if you want billing to stop.
            </li>
        </ol>

        <h2>5. Verifying your request</h2>
        <p>Before deleting anything, we need to confirm that you control the number or account the request relates to. Verification is kept proportionate to the request and may include confirming details already associated with the account. If we cannot verify a request, we may be unable to act on it.</p>

        <h2>6. What we delete and what we may keep</h2>
        <p>Where your request is verified, we will delete or anonymise the personal information we hold about you. Some records may need to be retained for a period, including:</p>
        <ul>
            <li>
                Order, payment and subscription records that we must keep for
                accounting, tax or legal reasons.
            </li>
            <li>
                Records needed to prevent fraud, resolve disputes, or establish
                and defend legal claims.
            </li>
            <li>Security and audit logs kept to protect the platform.</li>
            <li>
                Copies held in backups, which are removed as those backups are
                rotated out.
            </li>
        </ul>

        <h2>7. Data held by Meta, Paystack, Korapay and Sendbox</h2>
        <p>Some information is held by third parties rather than by us:</p>
        <ul>
            <li>
                <strong>Meta / WhatsApp.</strong> Message content and delivery
                records are handled by Meta's WhatsApp Business Platform. You
                can manage or delete data associated with your Facebook or
                WhatsApp account through Meta's own privacy and data settings,
                or by using Meta's data-deletion process for the relevant app.
            </li>
            <li>
                <strong>Paystack.</strong> Payment and transaction records are
                held by Paystack. Requests about those records should be made to
                Paystack under its own privacy policy, alongside any request to
                us.
            </li>
            <li>
                <strong>Korapay.</strong> Verification records for business
                (CAC) and individual (BVN) checks are processed through Korapay.
                Requests about verification data should be made to Korapay under
                its own privacy policy, alongside any request to us.
            </li>
            <li>
                <strong>Sendbox.</strong> Where calculated delivery rates are
                enabled, shipment details are processed through Sendbox.
                Requests about shipment data should be made to Sendbox under its
                own privacy policy, alongside any request to us.
            </li>
        </ul>
        <p>Deleting your data with us does not automatically delete data held by Meta, Paystack, Korapay or Sendbox.</p>

        <h2>8. How long it takes</h2>
        <p>We aim to acknowledge a request promptly and to complete a verified deletion within 30 days. Where a request is complex or affects records we must retain, we will explain the reason and any extension.</p>
    </div>
@endsection
