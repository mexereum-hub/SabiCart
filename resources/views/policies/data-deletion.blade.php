@extends ('policies.base', ['policyTitle' => 'Data Deletion Instructions'])
@section ('policy-body')
    <div class="policy-body">
        <p>You can ask {{ config('policies.operator') }} to delete personal information held in connection with SabiCart. This page explains how to submit a request, what happens next and why some records may need to be kept.</p>

        <h2>1. If you are a shopper</h2>
        <ol>
            <li>
                Contact the merchant in the WhatsApp conversation used for your
                order, or email us using the contact details below.
            </li>
            <li>
                Include the store name, your order reference if available, and
                whether you want deletion of conversation, contact or order
                information.
            </li>
            <li>
                Use the phone number or email associated with the order where
                possible. We may ask you to confirm ownership before acting.
            </li>
        </ol>
        <p>The merchant is generally responsible for information used to fulfil its orders. We can help route requests about information held by the platform.</p>

        <h2>2. If you are a merchant</h2>
        <ol>
            <li>
                Sign in and open
                <strong>Account security → Delete account &amp; data</strong> to
                submit a tracked request. Its status appears on the account
                page.
            </li>
            <li>
                Alternatively, email us from your registered account address and
                identify the store. Explain whether the request concerns your
                account, store data or both.
            </li>
            <li>
                If you want recurring billing to stop, request cancellation in
                Billing and check the provider confirmation. A deletion request
                alone does not cancel a subscription.
            </li>
        </ol>
        <p>Store closure can affect outstanding orders, settlements and customers' access to digital purchases. We may need to resolve these obligations before deleting records.</p>

        <h2>3. Verification and response</h2>
        <p>We will verify that the request relates to information you control. We may ask for proportionate confirmation using details already associated with the account or order. Do not send passwords, one-time codes, card details or provider secret keys.</p>
        <p>We aim to acknowledge requests promptly and respond within applicable legal time limits. If we need more information, cannot fulfil a request or need additional time, we will explain the reason and available next steps. A request may be declined where the law permits or requires retention.</p>

        <h2>4. What can be deleted or retained</h2>
        <p>After review, we may delete or anonymise eligible account details, store profile information, verification records, contact details and conversation data. We may retain information needed for open orders, payments, refunds, settlements, disputes, tax or accounting obligations, fraud prevention, legal claims and records of billing or promotional access granted.</p>
        <p>Copies in backups may remain until the backup is rotated. We will explain relevant retention criteria and any information that remains. Clearing an abandoned cart does not remove the associated conversation or order records.</p>

        <h2>5. Information held by other providers</h2>
        <p>Meta / WhatsApp, Paystack, Korapay and Sendbox may hold information under their own policies. Deleting information with SabiCart does not automatically delete their records. Contact the relevant provider for requests relating to its independent processing.</p>

        <h2>6. Complaints and further rights</h2>
        <p>Contact us if you disagree with the outcome or want to request access, correction or another privacy right. Subject to applicable law, you may also complain to the <a href="https://ndpc.gov.ng/">Nigeria Data Protection Commission</a> or your local data-protection authority. See our <a href="/privacy">Privacy Policy</a> for more information.</p>
    </div>
@endsection
