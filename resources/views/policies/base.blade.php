@extends ('layout', ['title' => $policyTitle])
@section ('content')
    <article class="policy">
        <p class="eyebrow">{{ config('policies.operator') }} · Policy information</p>
        <h1>{{ $policyTitle }}</h1>
        <p>
            Last updated {{ config('policies.updated') }}
            @if (config('policies.address')) ·{{ config('policies.address') }}@endif
        </p>
        @yield ('policy-body')
        <div class="policy-contact">
            <h2>Contact us</h2>
            <p>
                Questions about this page, or a request made under it, can be
                sent to
                @if (config('policies.contact_email'))
                    <a
                        href="mailto:{{ config('policies.contact_email') }}"
                        >{{ config('policies.contact_email') }}</a
                    >
                @else
                    {{ config('policies.operator') }}
                @endif
                . We aim to respond within 30 days.
            </p>
        </div>
    </article>
@endsection
