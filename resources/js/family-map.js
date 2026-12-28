import 'leaflet/dist/leaflet.css';

// Tiles are requested only after the user opens a map. Leaflet itself is bundled locally.
if (!customElements.get('family-location-map')) customElements.define('family-location-map', class extends HTMLElement {
    connectedCallback() {
        if (this.ready) return;
        this.ready = true;
        this.button = document.createElement('button');
        this.button.type = 'button'; this.button.className = 'hc-btn hc-btn-secondary';
        this.button.textContent = this.getAttribute('open-label');
        this.append(this.button);
        this.button.addEventListener('click', () => this.open());
        this.clear = () => { if(this.marker) { this.marker.remove(); this.marker=null; } };
        window.addEventListener('family-map-clear', this.clear);
    }
    disconnectedCallback() { window.removeEventListener('family-map-clear',this.clear); if(this.map) this.map.remove(); }
    position() {
        const form=this.closest('form');
        const lat=form?.querySelector('[name=latitude]')?.value ?? this.getAttribute('latitude');
        const lng=form?.querySelector('[name=longitude]')?.value ?? this.getAttribute('longitude');
        if(lat===null || lng===null || lat==='' || lng==='') return null;
        const pair=[Number(lat),Number(lng)];
        return Number.isFinite(pair[0]) && Number.isFinite(pair[1]) && Math.abs(pair[0])<=90 && Math.abs(pair[1])<=180 ? pair : null;
    }
    async open() {
        if(this.map) { this.map.invalidateSize(); return; }
        this.button.disabled=true; this.button.textContent=this.getAttribute('loading-label');
        try {
            const L=await import('leaflet');
            const canvas=document.createElement('div'); canvas.className='family-map-canvas'; canvas.setAttribute('aria-label',this.getAttribute('hint')); this.append(canvas);
            const pair=this.position();
            this.map=L.map(canvas).setView(pair ?? [36.2021,37.1343],pair?16:12);
            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png',{maxZoom:19,attribution:'&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'}).addTo(this.map);
            const editable=this.getAttribute('editable')==='true';
            const icon=L.divIcon({className:'family-map-marker',iconSize:[22,22],iconAnchor:[11,11]});
            const pick=(latlng,notify=true)=>{
                if(this.marker) this.marker.setLatLng(latlng);
                else { this.marker=L.marker(latlng,{icon,draggable:editable}).addTo(this.map); if(editable) this.marker.on('dragend',()=>pick(this.marker.getLatLng())); }
                if(notify) this.dispatchEvent(new CustomEvent('coordinates-selected',{bubbles:true,detail:{latitude:Number(latlng.lat??latlng[0]).toFixed(6),longitude:Number(latlng.lng??latlng[1]).toFixed(6)}}));
            };
            if(pair) pick(pair,false);
            if(editable) this.map.on('click',event=>pick(event.latlng));
            this.button.hidden=true;
            const hint=document.createElement('p');hint.className='hc-hint';hint.textContent=this.getAttribute('hint');this.append(hint);
            requestAnimationFrame(()=>this.map.invalidateSize());
        } catch { this.button.textContent=this.getAttribute('error-label');this.button.disabled=false; }
    }
});

// The aggregate view uses canvas markers; popups contain only a family code and a scoped profile link.
if (!customElements.get('family-locations-map')) customElements.define('family-locations-map', class extends HTMLElement {
    connectedCallback() {
        if (this.ready) return;
        this.ready = true;
        this.generation ??= 0;
        this.button = document.createElement('button');
        this.button.type = 'button'; this.button.className = 'hc-btn hc-btn-secondary';
        this.button.textContent = this.getAttribute('open-label');
        this.append(this.button);
        this.button.addEventListener('click', () => this.open());
    }
    disconnectedCallback() {
        this.generation = (this.generation ?? 0) + 1;
        if (this.map) this.map.remove();
        this.map = null; this.ready = false; this.replaceChildren();
    }
    async open() {
        if (this.map) return;
        const generation = this.generation;
        this.button.disabled = true; this.button.textContent = this.getAttribute('loading-label');
        try {
            const L = await import('leaflet');
            if (!this.isConnected || this.generation !== generation) return;
            const points = JSON.parse(this.getAttribute('data-points') || '[]');
            const canvas = document.createElement('div'); canvas.className = 'family-map-canvas';
            canvas.style.height = 'min(65vh, 640px)'; canvas.style.minHeight = '280px';
            canvas.setAttribute('aria-label', this.getAttribute('hint')); this.append(canvas);
            this.map = L.map(canvas, {preferCanvas: true}).setView([36.2021, 37.1343], 12);
            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'}).addTo(this.map);
            const brand = getComputedStyle(document.documentElement).getPropertyValue('--brand-fill').trim();
            const bounds = [];
            for (const point of points) {
                const pair = [point.latitude, point.longitude]; bounds.push(pair);
                const link = document.createElement('a'); link.textContent = point.code; link.href = point.url;
                L.circleMarker(pair, {radius: 7, color: brand, fillColor: brand, fillOpacity: 0.75, weight: 2})
                    .addTo(this.map).bindPopup(link).bindTooltip(point.code);
            }
            if (bounds.length) this.map.fitBounds(bounds, {padding: [25, 25], maxZoom: 16});
            this.button.hidden = true;
            const hint = document.createElement('p'); hint.className = 'hc-hint'; hint.textContent = this.getAttribute('hint'); this.append(hint);
            requestAnimationFrame(() => {
                if (this.isConnected && this.generation === generation) this.map?.invalidateSize();
            });
        } catch {
            if (!this.isConnected || this.generation !== generation) return;
            if (this.map) { this.map.remove(); this.map = null; }
            this.querySelector('.family-map-canvas')?.remove();
            this.button.textContent = this.getAttribute('error-label'); this.button.disabled = false;
        }
    }
});
