@php($map = config('geocoding.map'))
<div style="display:grid;gap:.5rem"
     wire:ignore
     x-data="apartmentMap({
        centerLat: {{ (float) $map['center_lat'] }}, centerLng: {{ (float) $map['center_lng'] }}, zoom: {{ (int) $map['zoom'] }},
        tiles: @js($map['tiles']), attribution: @js($map['attribution']),
        searchUrl: @js(route('checkout.geocode.search', [], false)), reverseUrl: @js(route('checkout.geocode.reverse', [], false)),
        csrf: @js(csrf_token()),
     })"
     x-init="init()">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    <style>
        .apt-map-row { display: flex; flex-wrap: wrap; gap: .5rem; }
        .apt-map-input { flex: 1 1 14rem; min-width: 0; padding: .5rem .75rem; font-size: .875rem; border: 1px solid rgb(156 163 175 / .6); border-radius: .5rem; background: transparent; color: inherit; }
        .apt-map-btn { padding: .5rem .75rem; font-size: .875rem; border: 1px solid rgb(156 163 175 / .6); border-radius: .5rem; background: transparent; color: inherit; cursor: pointer; }
        .apt-map-btn:hover { background: rgb(156 163 175 / .15); }
        .apt-map-results { list-style: none; margin: 0; padding: 0; border: 1px solid rgb(156 163 175 / .6); border-radius: .5rem; font-size: .875rem; }
        .apt-map-results button { display: block; width: 100%; padding: .5rem .75rem; text-align: left; background: transparent; color: inherit; border: 0; cursor: pointer; }
        .apt-map-results button:hover { background: rgb(156 163 175 / .15); }
        .apt-map-canvas { height: 400px; width: 100%; border: 1px solid rgb(156 163 175 / .6); border-radius: .5rem; overflow: hidden; position: relative; z-index: 0; }
        .apt-map-status { font-size: .75rem; opacity: .7; margin: 0; }
    </style>
    <div class="apt-map-row">
        <input type="search" class="apt-map-input" x-model="query" x-on:keydown.enter.prevent="search()" maxlength="120" placeholder="{{ __('Manzil qidirish, so\'ng Enter') }}">
        <button type="button" class="apt-map-btn" x-on:click="search()">{{ __('Qidirish') }}</button>
        <button type="button" class="apt-map-btn" x-on:click="locate()">{{ __('Mening joylashuvim') }}</button>
        <button type="button" class="apt-map-btn" x-on:click="clear()">{{ __('Pinni olib tashlash') }}</button>
    </div>
    <ul x-show="results.length" x-cloak class="apt-map-results">
        <template x-for="r in results" :key="r.lat + ',' + r.lng">
            <li><button type="button" x-on:click="pick(r)" x-text="r.display_name || (r.lat + ', ' + r.lng)"></button></li>
        </template>
    </ul>
    <div x-ref="map" class="apt-map-canvas"></div>
    <p class="apt-map-status" x-text="status"></p>
</div>

@once
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <script>
        window.apartmentMap = (cfg) => ({
                map: null, marker: null, query: '', results: [], status: @js(__('Xaritani bosing yoki qidiring. Joylashuv ixtiyoriy.')),
                init() {
                    const boot = () => {
                        if (typeof L === 'undefined') { setTimeout(boot, 150); return; }
                        const lat = parseFloat(this.$wire.data.lat), lng = parseFloat(this.$wire.data.lng);
                        const has = !isNaN(lat) && !isNaN(lng);
                        this.map = L.map(this.$refs.map, { center: has ? [lat, lng] : [cfg.centerLat, cfg.centerLng], zoom: has ? 15 : cfg.zoom, scrollWheelZoom: false });
                        L.tileLayer(cfg.tiles, { maxZoom: 19, attribution: cfg.attribution }).addTo(this.map);
                        this.map.on('click', (e) => this.set(e.latlng.lat, e.latlng.lng, true));
                        this.map.on('focus', () => this.map.scrollWheelZoom.enable());
                        if (has) { this.place(lat, lng); }
                        setTimeout(() => this.map.invalidateSize(), 250); setTimeout(() => this.map.invalidateSize(), 1000);
                        this.$watch('$wire.data.lat', () => this.sync());
                        this.$watch('$wire.data.lng', () => this.sync());
                    };
                    boot();
                },
                sync() {
                    const lat = parseFloat(this.$wire.data.lat), lng = parseFloat(this.$wire.data.lng);
                    if (isNaN(lat) || isNaN(lng)) { if (this.marker) { this.marker.remove(); this.marker = null; } return; }
                    this.place(lat, lng);
                },
                place(lat, lng) {
                    if (!this.marker) {
                        this.marker = L.marker([lat, lng], { draggable: true }).addTo(this.map);
                        this.marker.on('dragend', () => { const p = this.marker.getLatLng(); this.set(p.lat, p.lng, true); });
                    } else if (this.marker.getLatLng().lat !== lat || this.marker.getLatLng().lng !== lng) { this.marker.setLatLng([lat, lng]); }
                },
                set(lat, lng, reverse) {
                    lat = Math.max(-90, Math.min(90, lat)); lng = ((lng + 540) % 360) - 180;
                    this.$wire.data.lat = lat.toFixed(7); this.$wire.data.lng = lng.toFixed(7);
                    this.place(lat, lng);
                    this.status = @js(__('Joylashuv').': ') + lat.toFixed(5) + ', ' + lng.toFixed(5);
                    if (reverse) { this.reverse(lat, lng); }
                },
                async post(url, body) {
                    const r = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': cfg.csrf }, body: JSON.stringify(body) });
                    if (!r.ok) { throw new Error((await r.json().catch(() => ({}))).message || @js(__('Xizmat javob bermadi'))); }
                    return r.json();
                },
                async reverse(lat, lng) {
                    try {
                        const { address } = await this.post(cfg.reverseUrl, { lat, lng });
                        const line = [address.street, address.house_number].filter(Boolean).join(' ') || address.display_name || '';
                        if (line && !this.$wire.data.address) { this.$wire.data.address = line; }
                    } catch (e) { /* manzil avtomatik to'lmasa, qo'lda yoziladi */ }
                },
                async search() {
                    if (this.query.trim().length < 3) { this.status = @js(__('Kamida 3 belgi yozing.')); return; }
                    try {
                        this.results = (await this.post(cfg.searchUrl, { q: this.query.trim() })).results || [];
                        this.status = this.results.length ? @js(__('Variantni tanlang.')) : @js(__('Topilmadi. Xaritani bosing.'));
                    } catch (e) { this.status = e.message; }
                },
                pick(r) { this.results = []; this.set(r.lat, r.lng, false); this.map.setView([r.lat, r.lng], 17); },
                locate() {
                    if (!navigator.geolocation) { this.status = @js(__('Brauzer joylashuvni qo\'llamaydi.')); return; }
                    navigator.geolocation.getCurrentPosition(
                        (p) => { this.set(p.coords.latitude, p.coords.longitude, true); this.map.setView([p.coords.latitude, p.coords.longitude], 17); },
                        () => { this.status = @js(__('Joylashuvga ruxsat berilmadi.')); });
                },
                clear() { this.$wire.data.lat = null; this.$wire.data.lng = null; this.status = @js(__('Joylashuv olib tashlandi (ixtiyoriy).')); },
        });
    </script>
@endonce
