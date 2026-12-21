@if ($sponsoredAd ?? null)
    @php ($adId = (int) $sponsoredAd['id'])
    <section class="sponsored-card" data-ad-id="{{ $adId }}">
        <div class="sponsored-head">
            <span class="badge">Sponsored</span>
            <form
                method="post"
                action="/merchant/ads/{{ $adId }}/dismiss"
                class="sponsored-dismiss"
            >
                @csrf
                <button
                    type="submit"
                    class="quiet"
                    title="Hide this ad for 24 hours"
                    aria-label="Hide this ad"
                >
                    Hide
                </button>
            </form>
        </div>
        <div class="sponsored-body">
            @if (! empty($sponsoredAd['image_url']))
                <img
                    class="sponsored-img"
                    src="{{ $sponsoredAd['image_url'] }}"
                    alt="{{ $sponsoredAd['title'] }}"
                    loading="lazy"
                    referrerpolicy="no-referrer"
                    onerror="this.remove()"
                />
            @endif
            <div class="sponsored-text">
                <strong>{{ $sponsoredAd['title'] }}</strong>
                @if ($sponsoredAd['body'] ?? null)
                    <p>{{ $sponsoredAd['body'] }}</p>
                @endif
                @if ($sponsoredAd['expires_at'] ?? null)
                    <small class="muted"
                        >Offer ends {{ \Illuminate\Support\Carbon::parse($sponsoredAd['expires_at'])->format('j M Y') }}</small
                    >
                @endif
            </div>
        </div>
        <a
            class="button sponsored-cta"
            href="/merchant/ads/{{ $adId }}/click"
            target="_blank"
            rel="noopener noreferrer sponsored"
            >View offer →</a
        >
    </section>
    <script>
        // View-based impression: fire once per card when it is actually
        // scrolled into view, not on every page load.
        (function () {
            var card = document.currentScript.previousElementSibling;
            if (!("IntersectionObserver" in window)) {
                return;
            }
            var sent = false;
            new IntersectionObserver(function (entries) {
                if (sent || !entries[0].isIntersecting) {
                    return;
                }
                sent = true;
                fetch("/merchant/ads/impression", {
                    method: "POST",
                    headers: {
                        "Content-Type": "application/json",
                        "X-CSRF-TOKEN":
                            document
                                .querySelector('meta[name="csrf-token"]')
                                ?.getAttribute("content") || "",
                        Accept: "application/json",
                    },
                    body: JSON.stringify({
                        ad_id: card.getAttribute("data-ad-id"),
                    }),
                    credentials: "same-origin",
                }).catch(function () {});
            }).observe(card);
        })();
    </script>
@endif
