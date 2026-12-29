@extends ('policies.base', ['policyTitle' => 'Merchant Payouts & Withdrawals'])
@section ('policy-body')
    <div class="policy-body">
        <p>This policy explains how merchants on {{ config('policies.operator') }} receive the money their customers pay. It covers how earnings are calculated, the clearing period, withdrawal requests and fees, and how refunds, disputes and adjustments affect your balance.</p>

        <h2>1. How customer payments reach you</h2>
        <p>When a customer pays through your store, Paystack collects the payment on the platform's behalf. The platform then owes you your share of each paid order. Your dashboard shows two balances at all times: <strong>outstanding</strong> (paid sales not yet covered by a payout) and <strong>settled</strong> (amounts already paid out to you).</p>
        <p>Your earnings per order are the order total minus any applicable SabiCart commission. Under the 3% per-order commission plan, SabiCart keeps 3% of each paid order total, rounded to the nearest minor currency unit. Under a subscription plan, or while a redeemed access PIN is active, no per-order commission applies and you keep the full order total. Unpaid, cancelled, refunded and disputed orders do not earn you anything until they are paid and resolved.</p>

        <h2>2. The 36-hour clearing period</h2>
        <p>To protect both sides against chargebacks and payment disputes, a paid order only becomes withdrawable <strong>36 hours after the payment is confirmed</strong>. During this window the funds show as "still in clearing" on your Billing page. If an order is disputed or refunded inside the window, it simply never becomes withdrawable. Once the window passes, the order's net amount joins your withdrawable balance automatically — no action is needed on your side.</p>

        <h2>3. Requesting a withdrawal</h2>
        <p>When your withdrawable balance meets the minimum, open <strong>Billing &amp; earnings</strong> and select <strong>Request payout</strong>. A request:</p>
        <ul>
            <li>
                Snapshots every eligible paid order at that moment, so later
                sales do not change the amount you asked for.
            </li>
            <li>
                Deducts a flat <strong>₦120 transfer fee</strong> (or the
                equivalent configured amount in your store's currency) from the
                payout. The fee is charged once per withdrawal, not per order.
            </li>
            <li>
                Requires a minimum payout of
                <strong>₦1,000 after the fee</strong>
                (equivalent amounts apply for other store currencies).
            </li>
            <li>
                Reserves those orders so they cannot be paid out twice. You may
                cancel a pending request at any time before it is processed —
                its orders return to your withdrawable balance.
            </li>
        </ul>
        <p>An operator reviews each request and sends the transfer to your payout account. When the transfer is made, the request is marked paid with the bank transfer reference, and a settlement batch is recorded covering exactly the orders included. Processing time depends on operator and banking hours; we aim to action requests promptly.</p>

        <h2>4. Rejected requests and changed orders</h2>
        <p>If an order inside a pending request is refunded or disputed before the transfer is sent, the operator may reject the request with a reason. Rejection releases all of its orders back to your withdrawable balance so you can request again once things settle. Contact the platform team if a rejection looks wrong.</p>

        <h2>5. What affects your balance</h2>
        <ul>
            <li>
                <strong
                    >Coupon discounts, delivery fees and ad-reward
                    credits</strong
                >
                are components of the order total, not separate deductions —
                your earnings are calculated on what the customer actually paid.
            </li>
            <li>
                <strong>Refunds and disputes.</strong> If a paid order is
                refunded or disputed after it has been paid out, the platform
                records a signed adjustment against your balance. A negative
                adjustment reduces what you are owed; a positive one restores
                it.
            </li>
            <li>
                <strong>Voided settlements.</strong> If a settlement batch is
                voided because an order's payment status changed, those orders
                return to your outstanding balance.
            </li>
            <li>
                <strong>Store suspension.</strong> Suspending a store stops new
                sales. Earnings already accrued remain owed to you and are
                settled subject to review of open orders, disputes and legal
                obligations.
            </li>
        </ul>

        <h2>6. Your responsibilities</h2>
        <ul>
            <li>
                Provide accurate and current payout account details. The
                platform is not responsible for transfers sent to incorrect
                details you supplied.
            </li>
            <li>
                Keep your store, order and payment records accurate. Report
                discrepancies — missing orders, wrong amounts, unexpected
                deductions — to the platform team promptly with the order
                reference.
            </li>
            <li>
                You are responsible for your own tax, business registration and
                remittance obligations on amounts you earn. SabiCart does not
                withhold taxes.
            </li>
            <li>
                Refund and dispute activity on your store may delay or reduce
                withdrawals while it is being resolved.
            </li>
        </ul>

        <h2>7. Records and reconciliation</h2>
        <p>Your Billing page shows withdrawable and clearing balances, pending requests, payout history with fees and transfer references, and settled batches. Order exports are available as CSV for your own accounting. Settlement, withdrawal and audit records are retained for legal, accounting and dispute purposes even if your account is later closed, as described in the <a href="/data-deletion">Data Deletion Instructions</a>.</p>

        <h2>8. Changes to this policy</h2>
        <p>We may update this policy as the service changes — including the clearing window, fee and minimum amounts. The date above identifies the current version, and material changes will be communicated through the platform or by email where required by law. Questions about a specific payout or balance can be sent to the contact details on this page.</p>
    </div>
@endsection
