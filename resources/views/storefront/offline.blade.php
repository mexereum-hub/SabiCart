@extends ('storefront.layout', ['title' => 'Store unavailable'])
@section ('content')
    <div class="sf-empty sf-offline">
        <span
            class="sf-avatar sf-avatar-lg"
            aria-hidden="true"
            >{{ mb_strtoupper(mb_substr($store->name, 0, 1)) }}</span
        >
        <h1>{{ $store->name }} is taking a break</h1>
        <p>This storefront is not available right now. Please check back soon.</p>
        @if ($store->whatsapp_number)
            <a
                class="sf-btn"
                href="https://wa.me/{{ \App\Services\Storefront::digits($store->whatsapp_number) }}"
                >Message on WhatsApp</a
            >
        @endif
    </div>
@endsection
